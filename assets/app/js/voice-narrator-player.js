/**
 * FlowRead – Voice Narrator player (frontend).
 *
 * studio mode: plays the post's encrypted MP3 through a short-lived signed URL that is
 *              requested only when the reader presses play (works on cached pages).
 * device mode: reads the article with the reader's own device voice (Web Speech API).
 *
 * Vanilla JS, no dependencies.
 */
( function () {
	'use strict';

	var cfg  = window.flowreadVoice || {};
	var i18n = cfg.i18n || {};
	var SPEEDS = cfg.speeds || [ 0.75, 1, 1.25, 1.5, 2 ];
	var current = null; // The controller that is playing.
	var mini = null;

	// ---------------------------------------------------------------------
	// Helpers
	// ---------------------------------------------------------------------

	function fmt( sec ) {
		sec = Math.max( 0, Math.round( sec || 0 ) );
		return Math.floor( sec / 60 ) + ':' + ( '0' + ( sec % 60 ) ).slice( -2 );
	}

	function store( key, value ) {
		try {
			if ( undefined === value ) {
				return JSON.parse( window.localStorage.getItem( key ) || 'null' );
			}
			if ( null === value ) {
				window.localStorage.removeItem( key );
			} else {
				window.localStorage.setItem( key, JSON.stringify( value ) );
			}
		} catch ( e ) {}
		return null;
	}

	function splitSentences( paragraphs, tag ) {
		var out = [];
		var seg = null;
		try {
			seg = window.Intl && Intl.Segmenter ? new Intl.Segmenter( tag || undefined, { granularity: 'sentence' } ) : null;
		} catch ( e ) {
			seg = null;
		}
		paragraphs.forEach( function ( p ) {
			var parts = seg
				? Array.from( seg.segment( p ) ).map( function ( s ) { return s.segment.trim(); } )
				: ( p.match( /[^.!?।؟。！？]+[.!?।؟。！？]*["')\]]*/g ) || [ p ] ).map( function ( s ) { return s.trim(); } );
			parts.filter( Boolean ).forEach( function ( s ) {
				// Very long sentences are split at commas so speech engines don't cut them off.
				while ( s.length > 220 ) {
					var cut = s.lastIndexOf( ', ', 200 );
					if ( cut < 60 ) {
						cut = s.lastIndexOf( ' ', 200 );
					}
					if ( cut < 1 ) {
						cut = 200;
					}
					out.push( s.slice( 0, cut + 1 ).trim() );
					s = s.slice( cut + 1 ).trim();
				}
				if ( s ) {
					out.push( s );
				}
			} );
		} );
		return out;
	}

	// ---------------------------------------------------------------------
	// Controller
	// ---------------------------------------------------------------------

	function Player( el ) {
		this.el       = el;
		this.post     = el.getAttribute( 'data-post' );
		this.mode     = el.getAttribute( 'data-mode' );
		this.duration = parseFloat( el.getAttribute( 'data-duration' ) ) || 0;
		this.gender   = el.getAttribute( 'data-gender' ) || 'female';
		this.lang     = el.getAttribute( 'data-lang' ) || '';
		this.speedIx  = SPEEDS.indexOf( 1 );
		this.playing  = false;
		this.position = 0; // seconds (studio) or sentence index (device)
		this.restored = false;

		this.ui = {
			play: el.querySelector( '[data-frvn-play]' ),
			progress: el.querySelector( '[data-frvn-progress]' ),
			fill: el.querySelector( '[data-frvn-fill]' ),
			current: el.querySelector( '[data-frvn-current]' ),
			total: el.querySelector( '[data-frvn-total]' ),
			back: el.querySelector( '[data-frvn-back]' ),
			forward: el.querySelector( '[data-frvn-forward]' ),
			speed: el.querySelector( '[data-frvn-speed]' ),
			error: el.querySelector( '[data-frvn-error]' ),
			label: el.querySelector( '.frvn__label' )
		};

		if ( 'device' === this.mode ) {
			var data = {};
			try {
				data = JSON.parse( ( el.querySelector( '[data-frvn-text]' ) || {} ).textContent || '{}' );
			} catch ( e ) {}
			this.tag       = data.tag || this.lang || document.documentElement.lang || 'en';
			this.sentences = splitSentences( data.paragraphs || [], this.tag );
			this.totalChars = this.sentences.reduce( function ( n, s ) { return n + s.length; }, 0 ) || 1;
			this.charsBefore = [];
			var sum = 0;
			for ( var i = 0; i < this.sentences.length; i++ ) {
				this.charsBefore.push( sum );
				sum += this.sentences[ i ].length;
			}
			if ( ! ( 'speechSynthesis' in window ) ) {
				this.showError( i18n.noSpeech );
				this.ui.play.disabled = true;
			}
		}

		this.bind();
	}

	Player.prototype.bind = function () {
		var self = this;

		this.ui.play.addEventListener( 'click', function () {
			self.toggle();
		} );

		if ( this.ui.back ) {
			this.ui.back.addEventListener( 'click', function () { self.skip( -10 ); } );
		}
		if ( this.ui.forward ) {
			this.ui.forward.addEventListener( 'click', function () { self.skip( 10 ); } );
		}
		if ( this.ui.speed ) {
			this.ui.speed.addEventListener( 'click', function () {
				self.speedIx = ( self.speedIx + 1 ) % SPEEDS.length;
				self.applySpeed();
			} );
		}

		// Seeking: click / drag / touch / keyboard.
		var bar = this.ui.progress;
		var dragging = false;
		function seekFromEvent( e ) {
			var rect = bar.getBoundingClientRect();
			var x    = ( e.touches ? e.touches[ 0 ].clientX : e.clientX ) - rect.left;
			var frac = Math.max( 0, Math.min( 1, x / rect.width ) );
			if ( 'rtl' === getComputedStyle( bar ).direction ) {
				frac = 1 - frac;
			}
			self.seek( frac );
		}
		bar.addEventListener( 'pointerdown', function ( e ) {
			dragging = true;
			bar.setPointerCapture && bar.setPointerCapture( e.pointerId );
			seekFromEvent( e );
		} );
		bar.addEventListener( 'pointermove', function ( e ) {
			if ( dragging ) {
				seekFromEvent( e );
			}
		} );
		bar.addEventListener( 'pointerup', function () { dragging = false; } );
		bar.addEventListener( 'pointercancel', function () { dragging = false; } );
		bar.addEventListener( 'keydown', function ( e ) {
			var keys = { ArrowLeft: -5, ArrowDown: -5, ArrowRight: 5, ArrowUp: 5 };
			if ( keys[ e.key ] ) {
				e.preventDefault();
				self.skip( keys[ e.key ] );
			} else if ( 'Home' === e.key ) {
				e.preventDefault();
				self.seek( 0 );
			} else if ( 'End' === e.key ) {
				e.preventDefault();
				self.seek( 0.999 );
			} else if ( ' ' === e.key || 'k' === e.key ) {
				e.preventDefault();
				self.toggle();
			}
		} );
	};

	Player.prototype.showError = function ( msg ) {
		if ( this.ui.error ) {
			this.ui.error.textContent = msg || '';
			this.ui.error.hidden = ! msg;
		}
	};

	Player.prototype.setLoading = function ( on ) {
		this.el.classList.toggle( 'is-loading', !! on );
		syncMini();
	};

	Player.prototype.setPlaying = function ( on ) {
		this.playing = on;
		this.el.classList.toggle( 'is-playing', on );
		this.el.classList.toggle( 'is-active', on || this.el.classList.contains( 'is-active' ) );
		this.ui.play.setAttribute( 'aria-label', on ? i18n.pause : i18n.play );
		if ( on ) {
			if ( current && current !== this ) {
				current.pause();
			}
			current = this;
			if ( mini ) {
				mini.dataset.closed = '';
			}
		}
		syncMini();
	};

	Player.prototype.render = function ( seconds ) {
		var total = this.duration || 0;
		var frac  = total ? Math.min( 1, seconds / total ) : 0;
		this.ui.fill.style.width = ( frac * 100 ) + '%';
		this.ui.progress.style.setProperty( '--frvn-pos', ( frac * 100 ) + '%' );
		this.ui.progress.setAttribute( 'aria-valuenow', Math.round( frac * 100 ) );
		this.ui.progress.setAttribute( 'aria-valuetext', fmt( seconds ) + ' / ' + fmt( total ) );
		if ( this.ui.current ) {
			this.ui.current.textContent = fmt( seconds );
		}
		if ( this.ui.total ) {
			this.ui.total.textContent = fmt( total );
		}
		syncMini();
	};

	Player.prototype.remember = function ( value ) {
		if ( cfg.remember ) {
			store( 'frvn:' + this.post, null === value ? null : { v: value, t: Date.now() } );
		}
	};

	Player.prototype.recall = function () {
		if ( ! cfg.remember || this.restored ) {
			return 0;
		}
		this.restored = true;
		var saved = store( 'frvn:' + this.post );
		return saved && ( Date.now() - saved.t ) < 30 * 864e5 ? saved.v : 0;
	};

	Player.prototype.toggle = function () {
		if ( this.playing ) {
			this.pause();
		} else {
			this.play();
		}
	};

	Player.prototype.applySpeed = function () {
		var speed = SPEEDS[ this.speedIx ];
		if ( this.ui.speed ) {
			this.ui.speed.textContent = speed + '×';
		}
		if ( this.audio ) {
			this.audio.playbackRate = speed;
		}
		if ( 'device' === this.mode && this.playing ) {
			this.speakFrom( this.position ); // Restart the current sentence at the new rate.
		}
	};

	// ---------------------------------------------------------------------
	// Studio mode (encrypted MP3 through a signed URL)
	// ---------------------------------------------------------------------

	Player.prototype.token = function () {
		var headers = { 'Content-Type': 'application/json' };
		if ( cfg.nonce ) {
			headers[ 'X-WP-Nonce' ] = cfg.nonce;
		}
		return fetch( cfg.rest + this.post + '/token', { method: 'POST', credentials: 'same-origin', headers: headers, body: '{}' } )
			.then( function ( r ) {
				return r.json().then( function ( json ) {
					if ( ! r.ok || ! json.url ) {
						throw new Error( ( json && json.message ) || i18n.error );
					}
					return json;
				} );
			} );
	};

	Player.prototype.ensureAudio = function () {
		var self = this;
		if ( this.audio && this.expires > Date.now() / 1000 + 30 ) {
			return Promise.resolve( this.audio );
		}

		this.setLoading( true );
		return this.token().then( function ( data ) {
			var resumeAt = self.audio ? self.audio.currentTime : 0;
			self.expires = data.expires;
			if ( data.duration ) {
				self.duration = data.duration;
			}

			if ( ! self.audio ) {
				self.audio = new Audio();
				self.audio.preload = 'auto';
				self.audio.setAttribute( 'controlsList', 'nodownload' );
				self.wireAudio();
			}
			self.audio.src = data.url;
			self.audio.playbackRate = SPEEDS[ self.speedIx ];
			if ( resumeAt ) {
				self.audio.currentTime = resumeAt;
			}
			return self.audio;
		} ).finally( function () {
			self.setLoading( false );
		} );
	};

	Player.prototype.wireAudio = function () {
		var self  = this;
		var audio = this.audio;

		audio.addEventListener( 'loadedmetadata', function () {
			if ( isFinite( audio.duration ) && audio.duration > 0 ) {
				self.duration = audio.duration;
			}
			self.render( audio.currentTime );
		} );
		audio.addEventListener( 'timeupdate', function () {
			self.position = audio.currentTime;
			self.render( audio.currentTime );
			if ( Math.round( audio.currentTime ) % 5 === 0 ) {
				self.remember( audio.currentTime );
			}
		} );
		audio.addEventListener( 'waiting', function () { self.setLoading( true ); } );
		audio.addEventListener( 'playing', function () { self.setLoading( false ); } );
		audio.addEventListener( 'pause', function () { self.setPlaying( false ); } );
		audio.addEventListener( 'play', function () { self.setPlaying( true ); } );
		audio.addEventListener( 'ended', function () {
			self.setPlaying( false );
			self.remember( null );
			self.render( 0 );
			audio.currentTime = 0;
		} );
		audio.addEventListener( 'error', function () {
			// The signed link may have expired: get a fresh one and continue.
			if ( self.retried ) {
				self.setLoading( false );
				self.setPlaying( false );
				self.showError( i18n.error );
				return;
			}
			self.retried = true;
			self.expires = 0;
			self.ensureAudio().then( function ( a ) {
				return a.play();
			} ).catch( function () {
				self.showError( i18n.error );
			} );
		} );
	};

	// ---------------------------------------------------------------------
	// Device mode (Web Speech API)
	// ---------------------------------------------------------------------

	var FEMALE = /female|woman|zira|aria|jenny|samantha|karen|victoria|susan|hazel|libby|sonia|natasha|nabanita|tanishaa|swara|heera|kalpana|salma|zariyah|hoda|dalia|elsa|isabella|lucia|helena|denise|katja|amala|paulina|google uk english female|google us english/i;
	var MALE   = /\bmale\b|guy|david|mark|george|ryan|thomas|daniel|alex|fred|pradeep|bashkar|madhur|hemant|ravi|naayf|hamed|asad|jorge|pablo|henri|stefan|conrad|google uk english male/i;

	Player.prototype.pickVoice = function () {
		var voices = window.speechSynthesis.getVoices() || [];
		var tag    = ( this.tag || 'en' ).toLowerCase();
		var base   = tag.split( '-' )[ 0 ];
		var gender = this.gender;

		var matching = voices.filter( function ( v ) {
			var l = ( v.lang || '' ).toLowerCase().replace( '_', '-' );
			return l === tag || l.split( '-' )[ 0 ] === base;
		} );
		if ( ! matching.length ) {
			return null;
		}

		function score( v ) {
			var s = 0;
			var l = ( v.lang || '' ).toLowerCase().replace( '_', '-' );
			if ( l === tag ) { s += 4; }
			if ( /natural|online|neural|premium|enhanced|google/i.test( v.name ) ) { s += 3; }
			if ( 'female' === gender && FEMALE.test( v.name ) && ! MALE.test( v.name ) ) { s += 5; }
			if ( 'male' === gender && MALE.test( v.name ) ) { s += 5; }
			if ( v.localService === false ) { s += 1; }
			return s;
		}
		matching.sort( function ( a, b ) { return score( b ) - score( a ); } );
		return matching[ 0 ];
	};

	Player.prototype.deviceSeconds = function ( index ) {
		return ( ( this.charsBefore[ index ] || 0 ) / this.totalChars ) * this.duration;
	};

	Player.prototype.speakFrom = function ( index ) {
		var self  = this;
		var synth = window.speechSynthesis;
		synth.cancel();

		if ( index >= this.sentences.length ) {
			this.setPlaying( false );
			this.position = 0;
			this.remember( null );
			this.render( 0 );
			return;
		}

		this.position = index;
		this.render( this.deviceSeconds( index ) );
		this.remember( index );

		var u   = new SpeechSynthesisUtterance( this.sentences[ index ] );
		var run = ( this.runId = ( this.runId || 0 ) + 1 );
		u.lang  = this.tag;
		u.rate  = SPEEDS[ this.speedIx ];
		if ( this.voice ) {
			u.voice = this.voice;
		}
		u.onend = function () {
			if ( self.playing && run === self.runId ) {
				self.speakFrom( index + 1 );
			}
		};
		u.onerror = function ( e ) {
			if ( e && ( 'interrupted' === e.error || 'canceled' === e.error ) ) {
				return;
			}
			if ( self.playing && run === self.runId ) {
				self.speakFrom( index + 1 );
			}
		};
		synth.speak( u );
	};

	Player.prototype.startDevice = function ( from ) {
		var self = this;
		var synth = window.speechSynthesis;

		function go() {
			self.voice = self.pickVoice();
			if ( ! self.voice && ! ( synth.getVoices() || [] ).length ) {
				self.showError( i18n.noVoice );
			}
			self.setPlaying( true );
			self.speakFrom( from );
		}

		// Voices load asynchronously in some browsers.
		if ( ( synth.getVoices() || [] ).length ) {
			go();
		} else {
			var done = false;
			synth.onvoiceschanged = function () {
				if ( ! done ) {
					done = true;
					go();
				}
			};
			setTimeout( function () {
				if ( ! done ) {
					done = true;
					go();
				}
			}, 800 );
		}
	};

	// ---------------------------------------------------------------------
	// Shared actions
	// ---------------------------------------------------------------------

	Player.prototype.play = function () {
		var self = this;
		this.showError( '' );
		this.el.classList.add( 'is-active' );

		if ( 'device' === this.mode ) {
			var from = this.position || this.recall() || 0;
			if ( from >= this.sentences.length ) {
				from = 0;
			}
			this.startDevice( from );
			return;
		}

		var resume = ! this.audio ? this.recall() : 0;
		this.ensureAudio().then( function ( audio ) {
			if ( resume && resume < self.duration - 5 ) {
				audio.currentTime = resume;
			}
			return audio.play();
		} ).catch( function ( err ) {
			self.setPlaying( false );
			self.showError( ( err && err.message ) || i18n.error );
		} );
	};

	Player.prototype.pause = function () {
		if ( 'device' === this.mode ) {
			this.runId = ( this.runId || 0 ) + 1; // Invalidate pending callbacks.
			window.speechSynthesis.cancel();
			this.setPlaying( false );
			return;
		}
		if ( this.audio ) {
			this.audio.pause();
		}
	};

	Player.prototype.seek = function ( frac ) {
		if ( 'device' === this.mode ) {
			var target = frac * this.totalChars;
			var index  = 0;
			while ( index < this.sentences.length - 1 && this.charsBefore[ index + 1 ] <= target ) {
				index++;
			}
			this.position = index;
			if ( this.playing ) {
				this.speakFrom( index );
			} else {
				this.render( this.deviceSeconds( index ) );
			}
			return;
		}

		var self = this;
		this.ensureAudio().then( function ( audio ) {
			var total = audio.duration && isFinite( audio.duration ) ? audio.duration : self.duration;
			audio.currentTime = Math.max( 0, Math.min( total - 0.1, frac * total ) );
			self.render( audio.currentTime );
		} ).catch( function () {} );
	};

	Player.prototype.skip = function ( seconds ) {
		if ( 'device' === this.mode ) {
			var perSentence = this.duration / Math.max( 1, this.sentences.length );
			var step  = Math.max( 1, Math.round( Math.abs( seconds ) / Math.max( 1, perSentence ) ) );
			var index = Math.max( 0, Math.min( this.sentences.length - 1, this.position + ( seconds < 0 ? -step : step ) ) );
			this.position = index;
			if ( this.playing ) {
				this.speakFrom( index );
			} else {
				this.render( this.deviceSeconds( index ) );
			}
			return;
		}
		var total = this.duration || 1;
		var now   = this.audio ? this.audio.currentTime : 0;
		this.seek( Math.max( 0, Math.min( total, now + seconds ) ) / total );
	};

	Player.prototype.progressFraction = function () {
		if ( 'device' === this.mode ) {
			return ( this.charsBefore[ this.position ] || 0 ) / this.totalChars;
		}
		return this.audio && this.duration ? this.audio.currentTime / this.duration : 0;
	};

	// ---------------------------------------------------------------------
	// Mini player (shown while playing and the main player is off-screen)
	// ---------------------------------------------------------------------

	function buildMini() {
		var el = document.createElement( 'div' );
		el.className = 'frvn-mini';
		el.setAttribute( 'role', 'region' );
		el.setAttribute( 'aria-label', i18n.nowPlaying || 'Now playing' );
		el.innerHTML =
			'<button type="button" class="frvn-mini__play" aria-label="' + ( i18n.pause || 'Pause' ) + '"><span class="frvn-mini__icon"></span></button>' +
			'<span class="frvn-mini__label"></span>' +
			'<span class="frvn-mini__time"></span>' +
			'<button type="button" class="frvn-mini__close" aria-label="' + ( i18n.close || 'Close' ) + '">×</button>' +
			'<span class="frvn-mini__bar"><span></span></span>';
		document.body.appendChild( el );

		el.querySelector( '.frvn-mini__play' ).addEventListener( 'click', function () {
			if ( current ) {
				current.toggle();
			}
		} );
		el.querySelector( '.frvn-mini__close' ).addEventListener( 'click', function () {
			if ( current ) {
				current.pause();
			}
			el.classList.remove( 'is-visible' );
			el.dataset.closed = '1';
		} );
		return el;
	}

	function syncMini() {
		if ( ! cfg.sticky || ! current ) {
			return;
		}
		if ( ! mini ) {
			mini = buildMini();
		}

		var p = current;
		var visible = p.playing && ! p.inView && '1' !== mini.dataset.closed;
		mini.classList.toggle( 'is-visible', visible );
		mini.classList.toggle( 'is-playing', p.playing );
		mini.style.setProperty( '--frvn-accent', getComputedStyle( p.el ).getPropertyValue( '--frvn-accent' ) );
		mini.querySelector( '.frvn-mini__label' ).textContent = document.title.split( /[–|-]/ )[ 0 ].trim();
		mini.querySelector( '.frvn-mini__play' ).setAttribute( 'aria-label', p.playing ? i18n.pause : i18n.play );
		mini.querySelector( '.frvn-mini__icon' ).className = 'frvn-mini__icon ' + ( p.playing ? 'is-pause' : 'is-play' );
		mini.querySelector( '.frvn-mini__bar span' ).style.width = ( p.progressFraction() * 100 ) + '%';
		mini.querySelector( '.frvn-mini__time' ).textContent = p.ui.current ? p.ui.current.textContent + ' / ' + fmt( p.duration ) : '';
	}

	// ---------------------------------------------------------------------
	// Boot
	// ---------------------------------------------------------------------

	function init() {
		var players = [];
		document.querySelectorAll( '[data-frvn]' ).forEach( function ( el ) {
			if ( el.__frvn || '0' === el.getAttribute( 'data-post' ) ) {
				return;
			}
			el.__frvn = new Player( el );
			el.__frvn.inView = true;
			players.push( el.__frvn );
		} );

		if ( 'IntersectionObserver' in window ) {
			var io = new IntersectionObserver( function ( entries ) {
				entries.forEach( function ( entry ) {
					if ( entry.target.__frvn ) {
						entry.target.__frvn.inView = entry.isIntersecting;
					}
				} );
				if ( mini ) {
					mini.dataset.closed = mini.dataset.closed || '';
				}
				syncMini();
			} );
			players.forEach( function ( p ) {
				io.observe( p.el );
			} );
		}

		// Stop device speech when leaving the page.
		window.addEventListener( 'pagehide', function () {
			if ( 'speechSynthesis' in window ) {
				window.speechSynthesis.cancel();
			}
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
