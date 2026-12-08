/**
 * Build FlowRead Studio Voice (Piper) assets.
 *
 *   cd tools/voice-studio && npm install && npm run build
 *
 * Output (shipped with the plugin):
 *   assets/voice-studio/studio-worker.js               worker: Piper runner + MP3 encoder
 *   assets/voice-studio/ort/ort-wasm-simd-threaded.wasm  ONNX Runtime Web (CPU/WASM; JS glue is bundled
 *                                                      into the worker, so no .mjs file is shipped)
 *   assets/voice-studio/piper/piper_phonemize.*        eSpeak-NG phonemizer (WASM + data)
 *   assets/voice-studio/THIRD-PARTY-LICENSES.txt
 */
import { build } from 'esbuild';
import { copyFileSync, mkdirSync, writeFileSync, statSync, readFileSync, rmSync, existsSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname( fileURLToPath( import.meta.url ) );
const out  = resolve( here, '../../assets/voice-studio' );
const nm   = resolve( here, 'node_modules' );

if ( existsSync( out ) ) {
	rmSync( out, { recursive: true, force: true } );
}
mkdirSync( resolve( out, 'ort' ), { recursive: true } );
mkdirSync( resolve( out, 'piper' ), { recursive: true } );

// The Emscripten glue has Node-only branches (fs/path) that never run in a browser worker.
const nodeShims = {
	name: 'node-shims',
	setup( b ) {
		b.onResolve( { filter: /^(fs|path|crypto|url|worker_threads|perf_hooks)$/ }, ( args ) => ( { path: args.path, namespace: 'shim' } ) );
		b.onLoad( { filter: /.*/, namespace: 'shim' }, () => ( { contents: 'export default {};', loader: 'js' } ) );
	},
};

await build( {
	entryPoints: [ resolve( here, 'src/worker.js' ) ],
	outfile: resolve( out, 'studio-worker.js' ),
	bundle: true,
	format: 'esm',
	platform: 'browser',
	target: [ 'es2020' ],
	minify: true,
	legalComments: 'eof',
	plugins: [ nodeShims ],
	logLevel: 'info',
} );

const copies = [
	[ 'onnxruntime-web/dist/ort-wasm-simd-threaded.wasm', 'ort/ort-wasm-simd-threaded.wasm' ],
	[ '@diffusionstudio/piper-wasm/build/piper_phonemize.wasm', 'piper/piper_phonemize.wasm' ],
	[ '@diffusionstudio/piper-wasm/build/piper_phonemize.data', 'piper/piper_phonemize.data' ],
];
for ( const [ from, to ] of copies ) {
	copyFileSync( resolve( nm, from ), resolve( out, to ) );
}

const pkg = ( p ) => JSON.parse( readFileSync( resolve( nm, p, 'package.json' ), 'utf8' ) ).version;
writeFileSync(
	resolve( out, 'THIRD-PARTY-LICENSES.txt' ),
	[
		'FlowRead Studio Voice bundles the following open-source software:',
		'',
		`onnxruntime-web@${ pkg( 'onnxruntime-web' ) }  —  MIT (Microsoft)`,
		`@diffusionstudio/piper-wasm@${ pkg( '@diffusionstudio/piper-wasm' ) }  —  MIT (Piper phonemizer build; includes eSpeak NG data, GPL-3.0)`,
		`@breezystack/lamejs@${ pkg( '@breezystack/lamejs' ) }  —  LGPL-3.0 (LAME MP3 encoder port)`,
		'Piper (rhasspy/piper)  —  MIT',
		'',
		'Voice models are NOT bundled. They are downloaded from https://huggingface.co/rhasspy/piper-voices',
		'in the editor when audio is generated. Only voices whose dataset licence allows commercial use are',
		'offered (see app/Addons/VoiceNarrator/LanguageRegistry.php for each voice and licence).',
		'',
		'Source for this build: tools/voice-studio in the FlowRead repository.',
		'',
	].join( '\n' )
);

const size = ( f ) => ( statSync( resolve( out, f ) ).size / 1048576 ).toFixed( 2 ) + ' MB';
console.log( 'studio-worker.js       ', size( 'studio-worker.js' ) );
console.log( 'ort wasm               ', size( 'ort/ort-wasm-simd-threaded.wasm' ) );
console.log( 'piper_phonemize.wasm   ', size( 'piper/piper_phonemize.wasm' ) );
console.log( 'piper_phonemize.data   ', size( 'piper/piper_phonemize.data' ) );
