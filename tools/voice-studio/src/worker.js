/**
 * FlowRead Studio Voice – Web Worker (Piper).
 *
 * Runs open-source Piper voices (VITS, ONNX) fully inside the browser:
 *   text → eSpeak-NG phonemes (piper_phonemize WASM) → ONNX Runtime Web (CPU/WASM) → PCM
 *
 * The same script runs in two roles:
 *   - voice worker:   'load' a model, then 'synth' text → PCM. Several run in parallel.
 *   - encoder worker: 'begin' / 'encode' / 'end' – one MP3 stream (LAME via lamejs),
 *                     fed in order with the PCM of the voice workers.
 *
 * All runtime code (ONNX Runtime, phonemizer, encoder) ships with the plugin. Voice
 * models are downloaded once (from this site, or Hugging Face as a fallback) and kept
 * in the browser: Cache Storage on HTTPS, IndexedDB where Cache Storage is missing
 * (plain-http sites such as local dev).
 *
 * Messages in:
 *   { type: 'has',    key }                                       is a voice stored in this browser?
 *   { type: 'load',   model, config, key, speaker, paths }        load a voice (download once)
 *   { type: 'synth',  id, text, speed }                           → PCM
 *   { type: 'begin',  kbps, sampleRate }                          start an MP3 stream
 *   { type: 'encode', id, pcm, pauseMs }                          → MP3 bytes
 *   { type: 'end' }                                               flush the MP3 stream
 * Messages out:
 *   { type: 'has', cached }
 *   { type: 'progress', loaded, total }
 *   { type: 'loaded', sampleRate, stored, ms }
 *   { type: 'synth', id, pcm, sampleRate, ms, phonemeMs, inferMs }
 *   { type: 'begin' }
 *   { type: 'encode', id, mp3, seconds }
 *   { type: 'end', mp3 }
 *   { type: 'error', id?, message }
 */
// The bundled ONNX Runtime build (ort.bundle.min.mjs) has its WASM glue code built in.
// The plain 'onnxruntime-web/wasm' build loads that glue with a dynamic import() of
// ort-wasm-simd-threaded.mjs, which browsers refuse when a server sends .mjs files
// as application/octet-stream (many live hosts, Cloudflare setups, TasteWP…).
// With the bundle there is no import() at all, so it works on every server.
import * as ort from 'onnxruntime-web';
import createPiperPhonemize from '@diffusionstudio/piper-wasm/build/piper_phonemize.js';
import { Mp3Encoder } from '@breezystack/lamejs';

const CACHE_NAME = 'flowread-voices-v2';
const IDB_NAME   = 'flowread-voices';

const state = {
	session: null,
	config: null,
	speaker: 0,
	paths: null,
	encoder: null,
	sampleRate: 22050,
	modelKey: '',
	phonemizeWasm: null,
	ortReady: false,
	phonemeMs: 0,
};

// ---------------------------------------------------------------------------
// Voice storage in this browser (Cache Storage → IndexedDB fallback)
// ---------------------------------------------------------------------------

// Cache keys are based on the voice file name, not its URL, so a voice stays cached
// when its source moves (Hugging Face → this site).
function cacheUrl( key ) {
	return new URL( '/__flowread-voice/' + encodeURIComponent( key ), self.location.origin ).href;
}

function idb() {
	return new Promise( ( resolve, reject ) => {
		const req = indexedDB.open( IDB_NAME, 1 );
		req.onupgradeneeded = () => req.result.createObjectStore( 'files' );
		req.onsuccess = () => resolve( req.result );
		req.onerror = () => reject( req.error );
	} );
}

function idbRequest( mode, run ) {
	return idb().then( ( db ) => new Promise( ( resolve, reject ) => {
		const tx  = db.transaction( 'files', mode );
		const req = run( tx.objectStore( 'files' ) );
		tx.oncomplete = () => {
			db.close();
			resolve( req.result );
		};
		tx.onerror = tx.onabort = () => {
			db.close();
			reject( tx.error );
		};
	} ) );
}

const store = {
	async get( key ) {
		if ( self.caches ) {
			try {
				const cache = await caches.open( CACHE_NAME );
				const hit   = await cache.match( cacheUrl( key ) );
				if ( hit ) {
					return await hit.arrayBuffer();
				}
			} catch ( e ) {}
		}
		try {
			const blob = await idbRequest( 'readonly', ( s ) => s.get( key ) );
			return blob ? await blob.arrayBuffer() : null;
		} catch ( e ) {
			return null;
		}
	},

	async has( key ) {
		if ( self.caches ) {
			try {
				const cache = await caches.open( CACHE_NAME );
				if ( await cache.match( cacheUrl( key ) ) ) {
					return true;
				}
			} catch ( e ) {}
		}
		try {
			return ( await idbRequest( 'readonly', ( s ) => s.count( key ) ) ) > 0;
		} catch ( e ) {
			return false;
		}
	},

	/** @return {Promise<boolean>} stored */
	async put( key, blob ) {
		if ( self.caches ) {
			try {
				const cache = await caches.open( CACHE_NAME );
				await cache.put( cacheUrl( key ), new Response( blob ) );
				return true;
			} catch ( e ) {}
		}
		try {
			await idbRequest( 'readwrite', ( s ) => s.put( blob, key ) );
			return true;
		} catch ( e ) {
			return false; // Quota exceeded / private mode: works, just not kept.
		}
	},
};

// Old cache (keyed by Hugging Face URL) is no longer used.
if ( self.caches ) {
	caches.delete( 'flowread-voices-v1' ).catch( () => {} );
}

async function download( url, onProgress ) {
	const response = await fetch( url );
	if ( ! response.ok ) {
		throw new Error( 'Download failed (' + response.status + '): ' + url );
	}

	const total  = Number( response.headers.get( 'content-length' ) ) || 0;
	const reader = response.body.getReader();
	const chunks = [];
	let loaded   = 0;

	for ( ;; ) {
		const { done, value } = await reader.read();
		if ( done ) {
			break;
		}
		chunks.push( value );
		loaded += value.length;
		if ( onProgress ) {
			onProgress( loaded, total );
		}
	}
	return new Blob( chunks );
}

/**
 * Get a voice file from this browser, or download and keep it.
 *
 * @return {Promise<{ buffer: ArrayBuffer, stored: boolean }>}
 */
async function voiceFile( key, url, onProgress ) {
	const hit = await store.get( key );
	if ( hit ) {
		return { buffer: hit, stored: true };
	}
	const blob   = await download( url, onProgress );
	const stored = await store.put( key, blob );
	return { buffer: await blob.arrayBuffer(), stored };
}

/**
 * Fetch a .wasm file as raw bytes.
 *
 * Emscripten normally uses WebAssembly.instantiateStreaming(), which refuses any
 * response not served as `application/wasm`. Many hosts (and Local/nginx setups)
 * send `application/octet-stream`, so we fetch the bytes ourselves and pass them
 * in as `wasmBinary`, which works whatever the server's MIME type is.
 */
async function fetchWasm( url ) {
	const response = await fetch( url, { credentials: 'same-origin' } );
	if ( ! response.ok ) {
		throw new Error( 'Download failed (' + response.status + '): ' + url );
	}
	return new Uint8Array( await response.arrayBuffer() );
}

// ---------------------------------------------------------------------------
// Piper
// ---------------------------------------------------------------------------

function phonemize( text ) {
	return new Promise( ( resolve, reject ) => {
		let settled  = false;
		const stderr = [];
		createPiperPhonemize( {
			wasmBinary: state.phonemizeWasm,
			print: ( data ) => {
				if ( settled ) {
					return;
				}
				settled = true;
				try {
					resolve( JSON.parse( data ).phoneme_ids );
				} catch ( e ) {
					reject( e );
				}
			},
			// Emscripten also logs harmless notices here (e.g. streaming-compile
			// fallbacks), so stderr is only an error if no phonemes come back.
			printErr: ( message ) => {
				if ( message ) {
					stderr.push( String( message ) );
				}
			},
			locateFile: ( file ) => {
				if ( file.endsWith( '.wasm' ) ) {
					return state.paths.phonemizeWasm;
				}
				if ( file.endsWith( '.data' ) ) {
					return state.paths.phonemizeData;
				}
				return file;
			},
		} ).then( ( module ) => {
			module.callMain( [ '-l', state.config.espeak.voice, '--input', JSON.stringify( [ { text } ] ), '--espeak_data', '/espeak-ng-data' ] );
			if ( ! settled ) {
				settled = true;
				const errors = stderr.filter( ( m ) => ! /warning|wasm streaming|falling back/i.test( m ) );
				reject( new Error( errors.join( '\n' ) || 'Phonemizer returned no output.' ) );
			}
		} ).catch( ( e ) => {
			if ( ! settled ) {
				settled = true;
				reject( e );
			}
		} );
	} );
}

async function synthesize( text, speed ) {
	const t0  = performance.now();
	const ids = await phonemize( text );
	state.phonemeMs += performance.now() - t0;
	if ( ! ids || ! ids.length ) {
		return new Float32Array( 0 );
	}

	const inf   = state.config.inference || {};
	const scale = ( inf.length_scale || 1 ) / ( speed > 0 ? speed : 1 );
	const feeds = {
		input: new ort.Tensor( 'int64', BigInt64Array.from( ids.map( BigInt ) ), [ 1, ids.length ] ),
		input_lengths: new ort.Tensor( 'int64', BigInt64Array.from( [ BigInt( ids.length ) ] ), [ 1 ] ),
		scales: new ort.Tensor( 'float32', Float32Array.from( [ inf.noise_scale ?? 0.667, scale, inf.noise_w ?? 0.8 ] ), [ 3 ] ),
	};

	if ( state.config.num_speakers > 1 || Object.keys( state.config.speaker_id_map || {} ).length ) {
		feeds.sid = new ort.Tensor( 'int64', BigInt64Array.from( [ BigInt( state.speaker || 0 ) ] ), [ 1 ] );
	}

	const result = await state.session.run( feeds );
	return result.output.data;
}

// ---------------------------------------------------------------------------
// MP3
// ---------------------------------------------------------------------------

function toInt16( float32 ) {
	const out = new Int16Array( float32.length );
	for ( let i = 0; i < float32.length; i++ ) {
		const s = Math.max( -1, Math.min( 1, float32[ i ] ) );
		out[ i ] = s < 0 ? s * 0x8000 : s * 0x7fff;
	}
	return out;
}

function encode( int16 ) {
	const parts = [];
	const block = 1152 * 8;
	for ( let i = 0; i < int16.length; i += block ) {
		const buf = state.encoder.encodeBuffer( int16.subarray( i, i + block ) );
		if ( buf.length ) {
			parts.push( buf );
		}
	}
	return concat( parts );
}

function concat( parts ) {
	const size = parts.reduce( ( n, p ) => n + p.length, 0 );
	const out  = new Uint8Array( size );
	let offset = 0;
	parts.forEach( ( p ) => {
		out.set( p, offset );
		offset += p.length;
	} );
	return out;
}

// ---------------------------------------------------------------------------
// Messages
// ---------------------------------------------------------------------------

self.addEventListener( 'message', async ( event ) => {
	const msg = event.data || {};

	try {
		if ( 'has' === msg.type ) {
			// The model is the big file; its .json is stored right after it.
			self.postMessage( { type: 'has', cached: await store.has( msg.key + '.onnx' ) } );
			return;
		}

		if ( 'load' === msg.type ) {
			const started = performance.now();
			state.paths   = msg.paths;
			state.speaker = msg.speaker || 0;

			if ( ! state.phonemizeWasm ) {
				state.phonemizeWasm = await fetchWasm( msg.paths.phonemizeWasm );
			}
			if ( ! state.ortReady ) {
				// ONNX Runtime is initialised once per worker, so these only need setting once.
				// wasmBinary: the bytes are passed in directly, so the server's MIME type
				// for .wasm files never matters either.
				ort.env.wasm.wasmPaths  = msg.paths.ort;
				ort.env.wasm.wasmBinary = await fetchWasm( msg.paths.ort + 'ort-wasm-simd-threaded.wasm' );
				ort.env.wasm.numThreads = self.crossOriginIsolated ? Math.min( 4, navigator.hardwareConcurrency || 1 ) : 1;
				ort.env.wasm.proxy      = false;
				state.ortReady          = true;
			}

			let stored = true;
			if ( state.modelKey !== msg.key ) {
				const config = await voiceFile( msg.key + '.json', msg.config );
				state.config = JSON.parse( new TextDecoder().decode( config.buffer ) );

				const model = await voiceFile( msg.key + '.onnx', msg.model, ( loaded, total ) => {
					self.postMessage( { type: 'progress', loaded, total } );
				} );
				stored = model.stored;

				if ( state.session ) {
					try {
						await state.session.release();
					} catch ( e ) {}
				}
				state.session  = await ort.InferenceSession.create( model.buffer, { executionProviders: [ 'wasm' ] } );
				state.modelKey = msg.key;
			}

			self.postMessage( { type: 'loaded', sampleRate: state.config.audio.sample_rate, stored, ms: performance.now() - started } );
			return;
		}

		if ( 'synth' === msg.type ) {
			const started   = performance.now();
			state.phonemeMs = 0;
			const pcm       = await synthesize( msg.text, msg.speed );
			const copy      = new Float32Array( pcm );
			const ms        = performance.now() - started;
			self.postMessage(
				{ type: 'synth', id: msg.id, pcm: copy, sampleRate: state.config.audio.sample_rate, ms, phonemeMs: state.phonemeMs, inferMs: ms - state.phonemeMs },
				[ copy.buffer ]
			);
			return;
		}

		if ( 'begin' === msg.type ) {
			state.sampleRate = msg.sampleRate || 22050;
			state.encoder    = new Mp3Encoder( 1, state.sampleRate, msg.kbps || 48 );
			self.postMessage( { type: 'begin' } );
			return;
		}

		if ( 'encode' === msg.type ) {
			const pcm   = msg.pcm || new Float32Array( 0 );
			const pause = Math.round( state.sampleRate * ( msg.pauseMs || 0 ) / 1000 );
			const whole = new Float32Array( pcm.length + pause );
			whole.set( pcm, 0 );

			const mp3 = encode( toInt16( whole ) );
			self.postMessage(
				{ type: 'encode', id: msg.id, mp3, seconds: whole.length / state.sampleRate },
				[ mp3.buffer ]
			);
			return;
		}

		if ( 'end' === msg.type ) {
			const mp3 = state.encoder ? state.encoder.flush() : new Uint8Array( 0 );
			state.encoder = null;
			const out = new Uint8Array( mp3 );
			self.postMessage( { type: 'end', mp3: out }, [ out.buffer ] );
		}
	} catch ( err ) {
		self.postMessage( { type: 'error', id: msg.id, message: ( err && err.message ) || String( err ) } );
	}
} );
