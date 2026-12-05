/**
 * FlowRead – Studio voice client (shared by the editor panel and the settings voice test).
 *
 *   var session = new FlowReadStudio.Session( cfg );
 *   session.open( voice, { maxWorkers: n, onStatus } )  → load the voice (once per browser)
 *   session.synth( text )                               → PCM (short previews)
 *   session.render( segments, { kbps, onProgress, onMp3 } ) → MP3 stream, in order
 *   session.close()
 *
 * Voice loading, in order:
 *   1. already stored in this browser?            → load it, no download.
 *   2. not on this site yet?                      → the server saves it once (uploads/flowread-voices).
 *   3. download from this site (or Hugging Face if the server could not save it), keep in browser.
 *
 * Speed: a long article is split across several voice workers (one CPU core each),
 * a separate encoder worker joins their audio into one MP3 in the right order.
 */
( function ( window ) {
	'use strict';

	var wp      = window.wp || {};
	var __      = wp.i18n ? wp.i18n.__ : function ( s ) { return s; };
	var sprintf = wp.i18n ? wp.i18n.sprintf : function ( s ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i    = 0;
		return s.replace( /%(\d+\$)?[sd]/g, function () { return args[ i++ ]; } );
	};

	function mb( bytes ) {
		return Math.round( bytes / 1048576 ) + ' MB';
	}

	// ---------------------------------------------------------------------
	// Worker wrapper
	// ---------------------------------------------------------------------

	function StudioWorker( url ) {
		var self        = this;
		this.worker     = new Worker( url, { type: 'module' } );
		this.waiting    = {};
		this.nextId     = 1;
		this.onProgress = null;

		this.worker.addEventListener( 'message', function ( e ) {
			var msg = e.data || {};
			if ( 'progress' === msg.type ) {
				if ( self.onProgress ) {
					self.onProgress( msg.loaded, msg.total );
				}
				return;
			}
			var key = msg.id ? 'id' + msg.id : msg.type;
			if ( 'error' === msg.type && ! msg.id ) {
				key = Object.keys( self.waiting )[ 0 ];
			}
			var job = self.waiting[ key ];
			if ( ! job ) {
				return;
			}
			delete self.waiting[ key ];
			if ( 'error' === msg.type ) {
				job.reject( new Error( msg.message ) );
			} else {
				job.resolve( msg );
			}
		} );
		this.worker.addEventListener( 'error', function ( e ) {
			self.rejectAll( new Error( e.message || 'Worker error' ) );
		} );
	}

	StudioWorker.prototype.call = function ( type, payload, expect, transfer ) {
		var self = this;
		var msg  = Object.assign( { type: type }, payload || {} );
		var key  = expect || type;
		if ( 'synth' === type || 'encode' === type ) {
			msg.id = this.nextId++;
			key    = 'id' + msg.id;
		}
		return new Promise( function ( resolve, reject ) {
			self.waiting[ key ] = { resolve: resolve, reject: reject };
			self.worker.postMessage( msg, transfer || [] );
		} );
	};

	StudioWorker.prototype.rejectAll = function ( err ) {
		var waiting  = this.waiting;
		this.waiting = {};
		Object.keys( waiting ).forEach( function ( key ) {
			waiting[ key ].reject( err );
		} );
	};

	StudioWorker.prototype.terminate = function () {
		this.worker.terminate();
		this.rejectAll( new Error( 'cancelled' ) );
	};

	// ---------------------------------------------------------------------
	// How many voice workers this device can run well.
	// ---------------------------------------------------------------------

	function poolSize( max ) {
		var cores = navigator.hardwareConcurrency || 2;
		var n     = Math.max( 1, Math.min( 4, Math.floor( cores / 2 ) ) );
		// Each worker holds its own copy of the voice (~150–250 MB of memory).
		if ( navigator.deviceMemory && navigator.deviceMemory <= 4 ) {
			n = Math.min( n, 2 );
		}
		return Math.max( 1, Math.min( n, max || 1 ) );
	}

	// ---------------------------------------------------------------------
	// Session
	// ---------------------------------------------------------------------

	/**
	 * @param {Object} cfg { worker, paths, installPath }
	 */
	function Session( cfg ) {
		this.cfg        = cfg;
		this.workers    = [];
		this.encoder    = null;
		this.sampleRate = 22050;
		this.voiceKey   = '';
	}

	Session.prototype.spawn = function () {
		return new StudioWorker( this.cfg.worker );
	};

	/**
	 * Is this voice already stored in this browser?
	 */
	Session.prototype.isCached = function ( voice ) {
		var probe = this.workers[ 0 ] || this.spawn();
		var own   = probe !== this.workers[ 0 ];
		return probe.call( 'has', { key: voice.file }, 'has' ).then( function ( res ) {
			return !! res.cached;
		} ).catch( function () {
			return false;
		} ).finally( function () {
			if ( own ) {
				probe.terminate();
			}
		} );
	};

	/**
	 * Load a voice into the session's workers.
	 *
	 * @param {Object} voice { key, file, name, size, model, config, speaker, onSite }
	 * @param {Object} opts  { maxWorkers, onStatus( { phase, value, text } ) }
	 */
	Session.prototype.open = async function ( voice, opts ) {
		opts = opts || {};
		var cfg    = this.cfg;
		var status = opts.onStatus || function () {};

		if ( ! this.workers.length ) {
			this.workers.push( this.spawn() );
		}
		var first = this.workers[ 0 ];

		status( { phase: 'check', value: 0, text: __( 'Checking voice…', 'flowread' ) } );
		var cached = ( await first.call( 'has', { key: voice.file }, 'has' ) ).cached;

		// Save the voice on this site once, so no browser needs Hugging Face again.
		if ( ! cached && ! voice.onSite && cfg.installPath && wp.apiFetch ) {
			status( {
				phase: 'install',
				value: 0,
				text: sprintf( __( 'Saving the voice to your site (one time, about %d MB)…', 'flowread' ), voice.size )
			} );
			try {
				voice = Object.assign( {}, voice, await wp.apiFetch( { path: cfg.installPath, method: 'POST', data: { voice: voice.key } } ) );
			} catch ( e ) {
				// The server could not download it (blocked outbound requests, no disk space…):
				// the browser downloads it from Hugging Face instead.
			}
		}

		if ( ! cached ) {
			first.onProgress = function ( loaded, total ) {
				status( {
					phase: 'download',
					value: total ? loaded / total : 0,
					text: total
						? sprintf(
							voice.onSite
								? __( 'Loading the voice from your site: %1$s of %2$s (once per browser)…', 'flowread' )
								: __( 'Downloading the voice: %1$s of %2$s (once per browser)…', 'flowread' ),
							mb( loaded ),
							mb( total )
						)
						: __( 'Downloading the voice…', 'flowread' )
				} );
			};
		}
		status( { phase: 'load', value: cached ? 1 : 0, text: __( 'Loading voice…', 'flowread' ) } );

		var msg = { model: voice.model, config: voice.config, key: voice.file, speaker: voice.speaker, paths: cfg.paths };
		var res = await first.call( 'load', msg, 'loaded' );
		first.onProgress = null;

		this.sampleRate = res.sampleRate;
		this.voiceKey   = voice.key;

		// Extra workers read the voice from this browser's storage. If it could not be
		// stored, they would each download it again, so stay with one.
		var want = res.stored ? poolSize( opts.maxWorkers ) : 1;

		// Drop extra workers from an earlier voice (they would need reloading anyway).
		this.workers.splice( 1 ).forEach( function ( w ) { w.terminate(); } );

		if ( want > 1 ) {
			status( { phase: 'start', value: 1, text: sprintf( __( 'Starting %d voice engines…', 'flowread' ), want ) } );
			var self  = this;
			var extra = [];
			for ( var i = 1; i < want; i++ ) {
				extra.push( this.spawn() );
			}
			var results = await Promise.all( extra.map( function ( w ) {
				return w.call( 'load', msg, 'loaded' ).then( function () { return true; }, function () { return false; } );
			} ) );
			extra.forEach( function ( w, index ) {
				if ( results[ index ] ) {
					self.workers.push( w );
				} else {
					w.terminate(); // Out of memory etc.: carry on with fewer workers.
				}
			} );
		}

		return { workers: this.workers.length, sampleRate: this.sampleRate };
	};

	/**
	 * Short text → PCM (first worker).
	 */
	Session.prototype.synth = function ( text, speed ) {
		return this.workers[ 0 ].call( 'synth', { text: text, speed: speed || 1 } );
	};

	/**
	 * Segments → one MP3, in order, using every worker.
	 *
	 * @param {Array}  segments [ { text, pauseMs } ]
	 * @param {Object} opts     { kbps, speed, onProgress( fraction ), onMp3( Uint8Array ) → Promise }
	 * @return {Promise<number>} audio seconds
	 */
	Session.prototype.render = async function ( segments, opts ) {
		var enc = this.encoder = this.encoder || this.spawn();
		await enc.call( 'begin', { kbps: opts.kbps, sampleRate: this.sampleRate }, 'begin' );

		var total   = segments.reduce( function ( n, s ) { return n + s.text.length; }, 0 ) || 1;
		var next    = 0;
		var emit    = 0;
		var done    = 0;
		var seconds = 0;
		var ready   = {};
		var chain   = Promise.resolve();
		var failed  = null;

		// Encode finished segments strictly in order (workers finish out of order).
		function drain() {
			chain = chain.then( async function () {
				while ( ready[ emit ] ) {
					var pcm = ready[ emit ];
					delete ready[ emit ];
					var res = await enc.call( 'encode', { pcm: pcm, pauseMs: segments[ emit ].pauseMs }, null, [ pcm.buffer ] );
					seconds += res.seconds;
					emit++;
					if ( res.mp3.byteLength ) {
						await opts.onMp3( res.mp3 );
					}
				}
			} );
			chain.catch( function ( e ) {
				failed = failed || e;
			} );
			return chain;
		}

		await Promise.all( this.workers.map( async function ( worker ) {
			while ( next < segments.length && ! failed ) {
				var index = next++;
				var res   = await worker.call( 'synth', { text: segments[ index ].text, speed: opts.speed || 1 } );
				ready[ index ] = res.pcm;
				done += segments[ index ].text.length;
				if ( opts.onProgress ) {
					opts.onProgress( done / total );
				}
				drain();
			}
		} ) );

		await drain();

		var end = await enc.call( 'end', {}, 'end' );
		if ( end.mp3 && end.mp3.byteLength ) {
			await opts.onMp3( end.mp3 );
		}
		return seconds;
	};

	Session.prototype.close = function () {
		this.workers.forEach( function ( w ) { w.terminate(); } );
		this.workers = [];
		if ( this.encoder ) {
			this.encoder.terminate();
			this.encoder = null;
		}
	};

	window.FlowReadStudio = {
		Session: Session,
		poolSize: poolSize
	};
}( window ) );
