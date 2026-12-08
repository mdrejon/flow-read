/**
 * FlowRead – Voice Narrator editor panel.
 *
 * Block editor: document sidebar panel. Classic editor: meta box. One component.
 *
 * Generation runs in Web Workers (assets/voice-studio/studio-worker.js, driven by
 * voice-studio-client.js) with a free Piper voice: text → audio → MP3, uploaded to the
 * site in ~1 MB parts, then joined, encrypted and stored by the server. Long posts are
 * split across several workers (CPU cores). No API key, no paid service.
 */
( function ( wp ) {
	'use strict';

	var cfg = window.flowreadVoiceEditor;
	if ( ! cfg || ! wp || ! wp.element ) {
		return;
	}

	var el         = wp.element.createElement;
	var useState   = wp.element.useState;
	var useEffect  = wp.element.useEffect;
	var useRef     = wp.element.useRef;
	var __         = wp.i18n.__;
	var sprintf    = wp.i18n.sprintf;
	var apiFetch   = wp.apiFetch;
	var C          = wp.components;

	// ---------------------------------------------------------------------
	// Text → speakable chunks
	// ---------------------------------------------------------------------

	function sentences( text, tag ) {
		var seg = null;
		try {
			seg = window.Intl && Intl.Segmenter ? new Intl.Segmenter( tag || 'en', { granularity: 'sentence' } ) : null;
		} catch ( e ) {}
		var parts = seg
			? Array.from( seg.segment( text ) ).map( function ( s ) { return s.segment.trim(); } )
			: ( text.match( /[^.!?]+[.!?]+["')\]]*|\S[^.!?]*$/g ) || [ text ] ).map( function ( s ) { return s.trim(); } );
		return parts.filter( Boolean );
	}

	function splitLong( s, max ) {
		var out = [];
		while ( s.length > max ) {
			var cut = Math.max( s.lastIndexOf( ', ', max ), s.lastIndexOf( '; ', max ), s.lastIndexOf( ': ', max ) );
			if ( cut < max * 0.4 ) {
				cut = s.lastIndexOf( ' ', max );
			}
			if ( cut <= 0 ) {
				cut = max;
			}
			out.push( s.slice( 0, cut + 1 ).trim() );
			s = s.slice( cut + 1 ).trim();
		}
		if ( s ) {
			out.push( s );
		}
		return out;
	}

	/**
	 * Paragraphs → [{ text, pauseMs }] with natural pauses.
	 */
	function buildSegments( paragraphs, tag ) {
		var segments = [];
		paragraphs.forEach( function ( paragraph, pIndex ) {
			var chunks  = [];
			var current = '';
			sentences( paragraph, tag ).forEach( function ( s ) {
				splitLong( s, 350 ).forEach( function ( part ) {
					if ( current && current.length + 1 + part.length > 380 ) {
						chunks.push( current );
						current = part;
					} else {
						current = current ? current + ' ' + part : part;
					}
				} );
			} );
			if ( current ) {
				chunks.push( current );
			}
			chunks.forEach( function ( chunk, cIndex ) {
				var last = cIndex === chunks.length - 1;
				segments.push( { text: chunk, pauseMs: last ? ( 0 === pIndex ? 700 : 450 ) : 120 } );
			} );
		} );
		return segments;
	}

	// ---------------------------------------------------------------------
	// Helpers
	// ---------------------------------------------------------------------

	function duration( sec ) {
		sec = Math.round( sec );
		return sec >= 60 ? Math.floor( sec / 60 ) + ' min ' + ( sec % 60 ) + ' s' : sec + ' s';
	}

	function postId() {
		if ( cfg.blockEditor && wp.data && wp.data.select( 'core/editor' ) ) {
			return wp.data.select( 'core/editor' ).getCurrentPostId() || cfg.postId;
		}
		return cfg.postId;
	}

	function saveIfNeeded() {
		if ( ! cfg.blockEditor ) {
			return Promise.resolve();
		}
		var editor = wp.data.select( 'core/editor' );
		if ( ! editor.isEditedPostDirty() && ! editor.isEditedPostNew() ) {
			return Promise.resolve();
		}
		return wp.data.dispatch( 'core/editor' ).savePost();
	}

	/**
	 * Language / voice the panel shows. A saved non-studio language falls back to Auto.
	 */
	function pick( status, lang, gender, voice ) {
		if ( ! status ) {
			return null;
		}
		var studio = status.languages.filter( function ( x ) { return x.studio; } ).map( function ( x ) { return x.code; } );
		if ( 'auto' !== lang && -1 === studio.indexOf( lang ) ) {
			lang = 'auto';
		}
		var langCode = 'auto' === lang ? status.detected.code : lang;
		var langInfo = status.languages.filter( function ( x ) { return x.code === langCode; } )[ 0 ] || { label: langCode, studio: false };
		var voices   = ( status.voices[ langCode ] || [] ).filter( function ( x ) { return x.gender === gender; } );
		var chosen   = voices.filter( function ( x ) { return x.key === voice; } )[ 0 ]
			|| voices.filter( function ( x ) { return status.defaults[ langCode ] && x.key === status.defaults[ langCode ][ gender ]; } )[ 0 ]
			|| voices[ 0 ];
		return { lang: lang, langCode: langCode, langInfo: langInfo, voices: voices, chosen: chosen };
	}

	function voiceHelp( chosen, cached ) {
		if ( ! chosen ) {
			return '';
		}
		if ( cached[ chosen.file ] ) {
			return sprintf( __( 'Free voice · %s · ready in this browser, no download needed.', 'flowread' ), chosen.licence );
		}
		if ( chosen.onSite ) {
			return sprintf( __( 'Free voice · %1$s · saved on your site; this browser loads it once (about %2$d MB).', 'flowread' ), chosen.licence, chosen.size );
		}
		return sprintf( __( 'Free voice · %1$s · first use saves it to your site and this browser (about %2$d MB, one time).', 'flowread' ), chosen.licence, chosen.size );
	}

	// ---------------------------------------------------------------------
	// Panel component
	// ---------------------------------------------------------------------

	function VoicePanel() {
		var s = useState( null );
		var status = s[ 0 ], setStatus = s[ 1 ];
		var e = useState( '' );
		var error = e[ 0 ], setError = e[ 1 ];
		var l = useState( 'auto' );
		var lang = l[ 0 ], setLang = l[ 1 ];
		var g = useState( '' );
		var gender = g[ 0 ], setGender = g[ 1 ];
		var v = useState( '' );
		var voice = v[ 0 ], setVoice = v[ 1 ];
		var p = useState( null );
		var progress = p[ 0 ], setProgress = p[ 1 ];
		var pl = useState( false );
		var playing = pl[ 0 ], setPlaying = pl[ 1 ];
		var ck = useState( {} );
		var cachedVoices = ck[ 0 ], setCachedVoices = ck[ 1 ];

		var audioRef  = useRef( null );
		var cancelRef = useRef( false );
		var workerRef = useRef( null );

		function markCached( file, cached ) {
			setCachedVoices( function ( map ) {
				var next = Object.assign( {}, map );
				next[ file ] = cached;
				return next;
			} );
		}

		function load() {
			var id = postId();
			if ( ! id ) {
				return;
			}
			apiFetch( { path: '/flowread/v1/voice/' + id } ).then( function ( data ) {
				setStatus( data );
				setGender( function ( prev ) { return prev || data.prefs.gender || 'female'; } );
				setLang( function ( prev ) { return 'auto' !== prev ? prev : ( data.prefs.lang || 'auto' ); } );
			} ).catch( function ( err ) {
				setError( err.message || __( 'Could not load the voice status.', 'flowread' ) );
			} );
		}

		useEffect( load, [] );

		// Block editor: refresh after each save (updates the "content changed" flag).
		useEffect( function () {
			if ( ! cfg.blockEditor || ! wp.data ) {
				return;
			}
			var wasSaving = false;
			return wp.data.subscribe( function () {
				var editor = wp.data.select( 'core/editor' );
				var saving = editor.isSavingPost() && ! editor.isAutosavingPost();
				if ( wasSaving && ! saving && ! workerRef.current ) {
					load();
				}
				wasSaving = saving;
			} );
		}, [] );

		// Open the panel when coming from the posts list ("Generate audio" row action).
		useEffect( function () {
			if ( /[?&]flowread_voice=1/.test( window.location.search ) && cfg.blockEditor && wp.data ) {
				var ui = wp.data.dispatch( 'core/edit-post' ) || wp.data.dispatch( 'core/editor' );
				if ( ui && ui.openGeneralSidebar ) {
					ui.openGeneralSidebar( 'edit-post/document' );
				}
			}
		}, [] );

		var picked     = pick( status, lang, gender, voice );
		var chosenFile = picked && picked.chosen ? picked.chosen.file : '';

		// Is the chosen voice already stored in this browser? (Shows "no download needed".)
		useEffect( function () {
			if ( ! chosenFile || undefined !== cachedVoices[ chosenFile ] || ! window.FlowReadStudio ) {
				return;
			}
			new window.FlowReadStudio.Session( cfg ).isCached( { file: chosenFile } ).then( function ( cached ) {
				markCached( chosenFile, cached );
			} );
		}, [ chosenFile ] );

		if ( ! status ) {
			return el( 'div', { className: 'frvn-panel' },
				error ? el( C.Notice, { status: 'error', isDismissible: false }, error ) : el( C.Spinner )
			);
		}

		var detected  = status.detected;
		var langCode  = picked.langCode;
		var langInfo  = picked.langInfo;
		var voices    = picked.voices;
		var chosen    = picked.chosen;
		var audio     = status.audio;
		var busy      = !! progress;

		// ------------------------------------------------------------------
		// Actions
		// ------------------------------------------------------------------

		function stopPlayback() {
			if ( audioRef.current ) {
				audioRef.current.pause();
			}
			if ( 'speechSynthesis' in window ) {
				window.speechSynthesis.cancel();
			}
			setPlaying( false );
		}

		function togglePlay() {
			if ( playing ) {
				stopPlayback();
				return;
			}
			setError( '' );
			apiFetch( { path: '/flowread/v1/voice/' + postId() + '/token', method: 'POST' } ).then( function ( data ) {
				if ( ! audioRef.current ) {
					audioRef.current = new Audio();
					audioRef.current.addEventListener( 'ended', function () { setPlaying( false ); } );
					audioRef.current.addEventListener( 'pause', function () { setPlaying( false ); } );
				}
				audioRef.current.src = data.url;
				return audioRef.current.play();
			} ).then( function () {
				setPlaying( true );
			} ).catch( function ( err ) {
				setError( err.message || __( 'Could not play the audio.', 'flowread' ) );
			} );
		}

		function previewDevice() {
			if ( ! ( 'speechSynthesis' in window ) ) {
				setError( __( 'This browser cannot read text aloud.', 'flowread' ) );
				return;
			}
			if ( playing ) {
				stopPlayback();
				return;
			}
			var u  = new SpeechSynthesisUtterance( status.sample || '' );
			u.lang = ( status.languages.filter( function ( x ) { return x.code === langCode; } )[ 0 ] || {} ).tag || detected.tag;
			u.onend = function () { setPlaying( false ); };
			window.speechSynthesis.cancel();
			window.speechSynthesis.speak( u );
			setPlaying( true );
		}

		function remove() {
			// eslint-disable-next-line no-alert
			if ( ! window.confirm( __( 'Delete this audio? You can generate it again later.', 'flowread' ) ) ) {
				return;
			}
			stopPlayback();
			apiFetch( { path: '/flowread/v1/voice/' + postId(), method: 'DELETE' } ).then( setStatus ).catch( function ( err ) {
				setError( err.message );
			} );
		}

		function cancel() {
			cancelRef.current = true;
			if ( workerRef.current ) {
				workerRef.current.close();
				workerRef.current = null;
			}
			apiFetch( { path: '/flowread/v1/voice/' + postId() + '/cancel', method: 'POST' } ).catch( function () {} );
			setProgress( null );
		}

		function generate() {
			if ( ! chosen || ! window.FlowReadStudio ) {
				return;
			}
			setError( '' );
			stopPlayback();
			cancelRef.current = false;
			setProgress( { phase: 'prepare', value: 0, text: __( 'Preparing…', 'flowread' ) } );

			var session, segments, job, file;
			var engines  = 1;
			var parts    = 0;
			var buffer   = [];
			var buffered = 0;
			var seconds  = 0;
			var started  = 0;

			function check() {
				if ( cancelRef.current ) {
					throw new Error( 'cancelled' );
				}
			}

			function flush( force ) {
				if ( ! buffered || ( ! force && buffered < cfg.part ) ) {
					return Promise.resolve();
				}
				var blob = new Blob( buffer, { type: 'audio/mpeg' } );
				buffer   = [];
				buffered = 0;
				parts++;
				return apiFetch( {
					path: '/flowread/v1/voice/' + postId() + '/upload?job=' + job + '&part=' + parts,
					method: 'POST',
					body: blob,
					headers: { 'Content-Type': 'application/octet-stream' }
				} );
			}

			saveIfNeeded().then( function () {
				check();
				return apiFetch( {
					path: '/flowread/v1/voice/' + postId() + '/prepare',
					method: 'POST',
					data: { lang: langCode, voice: chosen.key }
				} );
			} ).then( function ( data ) {
				check();
				job      = data.job;
				file     = data.voice.file;
				segments = buildSegments( data.paragraphs, data.tag );

				session = workerRef.current = new window.FlowReadStudio.Session( cfg );
				return session.open( data.voice, {
					maxWorkers: segments.length,
					onStatus: function ( st ) {
						if ( ! cancelRef.current ) {
							setProgress( st );
						}
					}
				} );
			} ).then( function ( info ) {
				check();
				markCached( file, true );
				engines = info.workers;
				started = performance.now();
				setProgress( { phase: 'generate', value: 0, text: __( 'Generating…', 'flowread' ) } );

				return session.render( segments, {
					kbps: cfg.kbps,
					onProgress: function ( fraction ) {
						if ( cancelRef.current ) {
							return;
						}
						var elapsed = performance.now() - started;
						var left    = fraction > 0 ? ( elapsed / fraction ) * ( 1 - fraction ) : 0;
						var text    = sprintf( __( 'Generating %1$d%% · about %2$s left', 'flowread' ), Math.round( fraction * 100 ), duration( left / 1000 ) );
						if ( engines > 1 ) {
							text += ' · ' + sprintf( __( '%d voice engines', 'flowread' ), engines );
						}
						setProgress( { phase: 'generate', value: fraction, text: text } );
					},
					onMp3: function ( mp3 ) {
						check();
						buffer.push( mp3 );
						buffered += mp3.byteLength;
						return flush( false );
					}
				} );
			} ).then( function ( total ) {
				check();
				seconds = total;
				setProgress( { phase: 'save', value: 1, text: __( 'Saving audio securely…', 'flowread' ) } );
				return flush( true );
			} ).then( function () {
				return apiFetch( {
					path: '/flowread/v1/voice/' + postId() + '/finish',
					method: 'POST',
					data: { job: job, parts: parts, duration: Math.round( seconds * 10 ) / 10 }
				} );
			} ).then( function ( data ) {
				setStatus( data );
				setProgress( null );
			} ).catch( function ( err ) {
				if ( cancelRef.current || ( err && 'cancelled' === err.message ) ) {
					return;
				}
				setProgress( null );
				setError( ( err && err.message ) || __( 'Audio generation failed.', 'flowread' ) );
				apiFetch( { path: '/flowread/v1/voice/' + postId() + '/cancel', method: 'POST' } ).catch( function () {} );
			} ).finally( function () {
				if ( session ) {
					session.close();
				}
				if ( workerRef.current === session ) {
					workerRef.current = null;
				}
			} );
		}

		// ------------------------------------------------------------------
		// Render
		// ------------------------------------------------------------------

		var langOptions = [ {
			value: 'auto',
			label: detected.studio
				? sprintf( __( 'Auto — %s', 'flowread' ), detected.label )
				: sprintf( __( 'Auto — %s (no studio voice)', 'flowread' ), detected.label )
		} ].concat( status.languages.filter( function ( x ) { return x.studio; } ).map( function ( x ) {
			return { value: x.code, label: x.label };
		} ) );

		var children = [];

		// Status card.
		if ( audio ) {
			children.push( el( 'div', { key: 'status', className: 'frvn-panel__status' + ( audio.outdated ? ' is-outdated' : '' ) },
				el( 'div', { className: 'frvn-panel__status-row' },
					el( 'button', {
						type: 'button',
						className: 'frvn-panel__play' + ( playing ? ' is-playing' : '' ),
						onClick: togglePlay,
						'aria-label': playing ? __( 'Pause', 'flowread' ) : __( 'Play', 'flowread' )
					} ),
					el( 'div', null,
						el( 'strong', null, '✓ ' + __( 'Audio ready', 'flowread' ) + ' · ' + audio.durationTxt ),
						el( 'span', null, [ audio.voiceName, audio.langLabel, audio.size, audio.generated ].filter( Boolean ).join( ' · ' ) )
					)
				),
				audio.outdated ? el( 'p', { className: 'frvn-panel__warn' }, __( 'The content changed after this audio was made. Regenerate to update it; readers hear the old audio until then.', 'flowread' ) ) : null
			) );
		} else if ( status.saved ) {
			children.push( el( 'p', { key: 'none', className: 'frvn-panel__muted' },
				langInfo.studio ? __( 'No audio yet.', 'flowread' ) : null
			) );
		}

		children.push( el( C.SelectControl, {
			key: 'lang',
			label: __( 'Language', 'flowread' ),
			value: picked.lang,
			options: langOptions,
			disabled: busy,
			onChange: function ( val ) { setLang( val ); setVoice( '' ); },
			__nextHasNoMarginBottom: true
		} ) );

		if ( langInfo.studio ) {
			children.push( el( 'div', { key: 'gender', className: 'frvn-panel__field' },
				el( 'span', { className: 'frvn-panel__label' }, __( 'Voice', 'flowread' ) ),
				el( 'div', { className: 'frvn-panel__segmented', role: 'radiogroup' },
					[ [ 'female', __( 'Female', 'flowread' ) ], [ 'male', __( 'Male', 'flowread' ) ] ].map( function ( opt ) {
						return el( 'button', {
							key: opt[ 0 ],
							type: 'button',
							role: 'radio',
							'aria-checked': gender === opt[ 0 ],
							className: gender === opt[ 0 ] ? 'is-active' : '',
							disabled: busy,
							onClick: function () { setGender( opt[ 0 ] ); setVoice( '' ); }
						}, opt[ 1 ] );
					} )
				)
			) );

			children.push( el( C.SelectControl, {
				key: 'voice',
				label: __( 'Studio voice', 'flowread' ),
				value: chosen ? chosen.key : '',
				options: voices.map( function ( x ) { return { value: x.key, label: x.name + ' (' + x.accent + ')' }; } ),
				disabled: busy,
				help: voiceHelp( chosen, cachedVoices ),
				onChange: setVoice,
				__nextHasNoMarginBottom: true
			} ) );

			if ( progress ) {
				children.push( el( 'div', { key: 'progress', className: 'frvn-panel__progress' },
					el( 'div', { className: 'frvn-panel__bar' }, el( 'span', { style: { width: Math.round( progress.value * 100 ) + '%' } } ) ),
					el( 'p', null, progress.text ),
					el( C.Button, { variant: 'secondary', isDestructive: true, onClick: cancel }, __( 'Cancel', 'flowread' ) )
				) );
			} else {
				children.push( el( 'div', { key: 'actions', className: 'frvn-panel__actions' },
					el( C.Button, {
						variant: 'primary',
						onClick: generate,
						disabled: ! chosen || ( ! status.saved && ! cfg.blockEditor )
					}, audio ? __( 'Regenerate audio', 'flowread' ) : __( 'Generate audio', 'flowread' ) ),
					audio ? el( C.Button, { variant: 'tertiary', isDestructive: true, onClick: remove }, __( 'Delete', 'flowread' ) ) : null
				) );
				if ( ! status.saved && ! cfg.blockEditor ) {
					children.push( el( 'p', { key: 'save', className: 'frvn-panel__muted' }, __( 'Save the draft first, then generate audio.', 'flowread' ) ) );
				} else {
					children.push( el( 'p', { key: 'note', className: 'frvn-panel__muted' },
						sprintf( __( '%d words. The audio is made in this browser and saved encrypted on your site; it is reused until you regenerate.', 'flowread' ), status.words )
					) );
				}
			}
		} else {
			children.push( el( 'div', { key: 'device', className: 'frvn-panel__device' },
				el( 'p', null, sprintf( __( '%s has no studio voice yet. Readers will hear this post with their own device voice — nothing to generate.', 'flowread' ), langInfo.label ) ),
				el( C.Button, { variant: 'secondary', onClick: previewDevice }, playing ? __( 'Stop preview', 'flowread' ) : __( 'Preview device voice', 'flowread' ) )
			) );
		}

		if ( error ) {
			children.push( el( C.Notice, { key: 'error', status: 'error', isDismissible: true, onRemove: function () { setError( '' ); } }, error ) );
		}

		children.push( el( 'a', { key: 'settings', className: 'frvn-panel__link', href: cfg.settingsUrl }, __( 'Voice Narrator settings', 'flowread' ) ) );

		return el( 'div', { className: 'frvn-panel' }, children );
	}

	// ---------------------------------------------------------------------
	// Mount
	// ---------------------------------------------------------------------

	if ( cfg.blockEditor && wp.plugins ) {
		var Panel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) || ( wp.editPost && wp.editPost.PluginDocumentSettingPanel );
		if ( Panel ) {
			// FlowRead brand icon next to the panel title.
			var brandIcon = cfg.brandIcon
				? el( 'img', { src: cfg.brandIcon, width: 20, height: 20, alt: '', style: { borderRadius: '5px' } } )
				: null;

			wp.plugins.registerPlugin( 'flowread-voice-narrator', {
				icon: brandIcon,
				render: function () {
					return el( Panel, { name: 'flowread-voice', title: __( 'Voice Narrator', 'flowread' ), className: 'frvn-panel-wrap', icon: brandIcon }, el( VoicePanel ) );
				}
			} );
		}
	} else {
		var mount = function () {
			var root = document.querySelector( '[data-frvn-editor]' );
			if ( ! root ) {
				return;
			}
			if ( wp.element.createRoot ) {
				wp.element.createRoot( root ).render( el( VoicePanel ) );
			} else {
				wp.element.render( el( VoicePanel ), root );
			}
		};
		if ( 'loading' === document.readyState ) {
			document.addEventListener( 'DOMContentLoaded', mount );
		} else {
			mount();
		}
	}
}( window.wp ) );
