/**
 * FlowRead release build.
 *
 *   npm run build     → check versions, regenerate languages/flowread.pot,
 *                       then write ../dist/flowread-{version}.zip
 *                       (zip contains a single "flowread/" plugin folder).
 *   npm run makepot   → only regenerate the translation template.
 *
 * What goes into the zip is decided by .distignore (the same list used for
 * WordPress.org SVN), so there is one place to maintain exclusions.
 * Dotfiles are never copied.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const { spawnSync } = require( 'child_process' );

const SLUG = 'flowread'; // WordPress.org slug = folder name inside the zip.
const TEXT_DOMAIN = 'flowread';
const MAIN_FILE = 'flow-read.php';
const DIST_DIR = '../dist/'; // wp-content/plugins/dist/
const STAGE_DIR = DIST_DIR + SLUG + '/';
const WP_CLI = process.env.WP_CLI_PHAR || 'C:/wp-cli/wp-cli.phar';

/** Version from the plugin header (single source of truth). */
function readVersion() {
	const header = fs.readFileSync( MAIN_FILE, 'utf8' );
	const match = header.match( /^\s*\*\s*Version:\s*([^\s]+)/m );
	if ( ! match ) {
		throw new Error( `No "Version:" header found in ${ MAIN_FILE }` );
	}
	return match[ 1 ];
}

/**
 * .distignore lines → grunt exclusion globs.
 *   "docs"            → anywhere in the tree
 *   "/package.json"   → only at the plugin root
 *   "tools/x/y"       → that path (relative to the plugin root)
 */
function distignoreGlobs() {
	if ( ! fs.existsSync( '.distignore' ) ) {
		return [];
	}
	const globs = [];
	fs.readFileSync( '.distignore', 'utf8' )
		.split( /\r?\n/ )
		.map( ( line ) => line.trim() )
		.filter( ( line ) => line && ! line.startsWith( '#' ) )
		.forEach( ( entry ) => {
			const rooted = entry.startsWith( '/' ) || entry.slice( 0, -1 ).includes( '/' );
			const p = entry.replace( /^\/+|\/+$/g, '' );
			globs.push( '!' + p, '!' + p + '/**' );
			if ( ! rooted ) {
				globs.push( '!**/' + p, '!**/' + p + '/**' );
			}
		} );
	return globs;
}

module.exports = ( grunt ) => {
	'use strict';

	const version = readVersion();
	const zipFile = DIST_DIR + SLUG + '-' + version + '.zip';

	grunt.initConfig( {
		clean: {
			options: { force: true },
			before: [ STAGE_DIR, zipFile ],
			stage: [ STAGE_DIR ],
		},

		copy: {
			dist: {
				files: [
					{
						expand: true,
						dot: false,
						src: [
							'**',
							// Build output and tooling are never shipped.
							'!dist/**',
							'!node_modules/**',
							'!**/node_modules/**',
							...distignoreGlobs(),
						],
						dest: STAGE_DIR,
					},
				],
			},
		},

		compress: {
			dist: {
				options: {
					mode: 'zip',
					archive: zipFile,
				},
				expand: true,
				cwd: STAGE_DIR,
				src: [ '**' ],
				dest: SLUG + '/',
			},
		},
	} );

	require( 'load-grunt-tasks' )( grunt );

	/**
	 * Stop the build when the plugin header, the VERSION constant and the
	 * readme Stable tag disagree (WordPress.org would ship the wrong code).
	 */
	grunt.registerTask( 'check-version', 'Check that all version numbers match.', function () {
		const constant = ( fs.readFileSync( 'app/Plugin.php', 'utf8' ).match( /const\s+VERSION\s*=\s*'([^']+)'/ ) || [] )[ 1 ];
		const stable = ( fs.readFileSync( 'readme.txt', 'utf8' ).match( /^Stable tag:\s*(\S+)/mi ) || [] )[ 1 ];
		const pkg = grunt.file.readJSON( 'package.json' ).version;

		const found = {
			[ MAIN_FILE + ' Version' ]: version,
			'app/Plugin.php VERSION': constant,
			'readme.txt Stable tag': stable,
			'package.json version': pkg,
		};
		const wrong = Object.entries( found ).filter( ( [ , v ] ) => v !== version );

		Object.entries( found ).forEach( ( [ k, v ] ) => grunt.log.writeln( `  ${ k.padEnd( 26 ) } ${ v }` ) );

		if ( wrong.length ) {
			grunt.fail.warn( `Version mismatch. Update these to ${ version }: ${ wrong.map( ( [ k ] ) => k ).join( ', ' ) }` );
		}
		grunt.log.ok( `All versions are ${ version }.` );
	} );

	/** Regenerate languages/flowread.pot with WP-CLI (skipped with a warning if WP-CLI is missing). */
	grunt.registerTask( 'makepot', 'Generate the translation template.', function () {
		if ( ! fs.existsSync( WP_CLI ) ) {
			grunt.log.warn( `WP-CLI not found at ${ WP_CLI }; the .pot file was not updated. Set WP_CLI_PHAR to its path.` );
			return;
		}

		const result = spawnSync(
			'php',
			[
				'-d', 'memory_limit=1024M',
				WP_CLI,
				'i18n', 'make-pot', '.', `languages/${ TEXT_DOMAIN }.pot`,
				`--domain=${ TEXT_DOMAIN }`,
				`--package-name=FlowRead`,
				'--exclude=node_modules,vendor,dist,docs,tools,.wordpress-org,Claude outputs,assets/voice-studio,assets/vendor',
			],
			{ stdio: 'inherit' }
		);

		if ( result.error || 0 !== result.status ) {
			grunt.fail.warn( 'make-pot failed (see the output above).' );
		}
	} );

	grunt.registerTask( 'report', function () {
		const size = fs.statSync( zipFile ).size;
		grunt.log.ok( `Release zip: ${ path.resolve( zipFile ) } (${ ( size / 1048576 ).toFixed( 1 ) } MB)` );
	} );

	grunt.registerTask( 'build', [
		'check-version',
		'makepot',
		'clean:before',
		'copy:dist',
		'compress:dist',
		'clean:stage',
		'report',
	] );

	grunt.registerTask( 'default', [ 'build' ] );
};
