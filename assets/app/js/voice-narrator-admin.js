/**
 * FlowVoice – Generate Audio meta box JS
 *
 * Populates the voice dropdown from the browser's Web Speech API voices,
 * detects gender/language from the selected voice, and sends those to the
 * server-side TTS engine.
 *
 * Fixes: preserve user's manual voice selection across multiple
 * onvoiceschanged callbacks; use HTML data-* attributes (not jQuery
 * .data()) so values survive DOM re-insertion.
 */
( function ( $ ) {
	'use strict';

	if ( ! window.FlowReadVoice ) {
		return;
	}

	var cfg             = window.FlowReadVoice;
	var vcAllVoices     = [];
	var voicesLoaded    = false;  // true once we've built the list at least once
	var userPicked      = false;  // true after the user manually changes the select

	// ── Gender / language detection ───────────────────────────────────────────

	var femaleKw = [
		'female', 'woman', 'fiona', 'samantha', 'karen', 'tessa', 'zira',
		'hazel', 'susan', 'linda', 'helen', 'ava', 'allison', 'kate',
		'joanna', 'amy', 'emma', 'kimberly', 'kendra', 'ivy', 'salli',
		'nicole', 'celine', 'conchita', 'carla', 'marlene', 'moira',
		'nicky', 'victoria', 'cortana'
	];

	var maleKw = [
		'male', 'man', 'david', 'mark', 'daniel', 'jorge', 'luca',
		'thomas', 'reed', 'alex', 'fred', 'brian', 'matthew', 'russell',
		'hans', 'mathieu', 'enrique', 'giorgio', 'rishi', 'diego', 'james'
	];

	function detectGender( name ) {
		var n = ( name || '' ).toLowerCase();
		if ( femaleKw.some( function ( k ) { return n.indexOf( k ) !== -1; } ) ) return 'female';
		if ( maleKw.some(   function ( k ) { return n.indexOf( k ) !== -1; } ) ) return 'male';
		return 'female';
	}

	function mapLang( browserLang ) {
		var l = ( browserLang || '' ).toLowerCase().replace( '_', '-' );
		if ( l.indexOf( 'en-gb' ) === 0 ) return 'en-gb';
		if ( l.indexOf( 'en-au' ) === 0 ) return 'en-au';
		if ( l.indexOf( 'en'    ) === 0 ) return 'en';
		if ( l.indexOf( 'fr'    ) === 0 ) return 'fr';
		if ( l.indexOf( 'de'    ) === 0 ) return 'de';
		if ( l.indexOf( 'es'    ) === 0 ) return 'es';
		if ( l.indexOf( 'pt-br' ) === 0 ) return 'pt-br';
		if ( l.indexOf( 'pt'    ) === 0 ) return 'pt';
		if ( l.indexOf( 'it'    ) === 0 ) return 'it';
		if ( l.indexOf( 'nl'    ) === 0 ) return 'nl';
		if ( l.indexOf( 'pl'    ) === 0 ) return 'pl';
		if ( l.indexOf( 'ru'    ) === 0 ) return 'ru';
		if ( l.indexOf( 'ja'    ) === 0 ) return 'ja';
		if ( l.indexOf( 'ko'    ) === 0 ) return 'ko';
		if ( l.indexOf( 'zh'    ) === 0 ) return 'zh-cn';
		if ( l.indexOf( 'ar'    ) === 0 ) return 'ar';
		if ( l.indexOf( 'hi'    ) === 0 ) return 'hi';
		if ( l.indexOf( 'tr'    ) === 0 ) return 'tr';
		if ( l.indexOf( 'sv'    ) === 0 ) return 'sv';
		return 'en';
	}

	function ucfirst( s ) {
		return s ? s.charAt( 0 ).toUpperCase() + s.slice( 1 ) : s;
	}

	// ── Voice dropdown ────────────────────────────────────────────────────────

	function populateBrowserVoices() {
		if ( ! window.speechSynthesis ) return;
		var voices = window.speechSynthesis.getVoices();
		if ( ! voices.length ) return;

		vcAllVoices = voices;

		var $select   = $( '#fv-voice-select' );
		if ( ! $select.length ) return;

		// Remember what the user already picked so we can restore it
		var savedVal    = userPicked ? $select.val() : null;
		var savedGender = userPicked ? $select.find( 'option:selected' ).attr( 'data-gender' ) : null;
		var savedLang   = userPicked ? $select.find( 'option:selected' ).attr( 'data-lang' )   : null;

		$select.empty();

		// Group by engine language code
		var grouped = {};
		voices.forEach( function ( v, i ) {
			var lang = mapLang( v.lang );
			if ( ! grouped[ lang ] ) grouped[ lang ] = [];
			grouped[ lang ].push( { voice: v, index: i } );
		} );

		// English first, then alphabetical
		var langKeys = Object.keys( grouped ).sort( function ( a, b ) {
			var aEn = a.indexOf( 'en' ) === 0, bEn = b.indexOf( 'en' ) === 0;
			if ( aEn && ! bEn ) return -1;
			if ( bEn && ! aEn ) return 1;
			return a.localeCompare( b );
		} );

		langKeys.forEach( function ( lang ) {
			var sampleLang = grouped[ lang ][ 0 ].voice.lang;
			var $group     = $( '<optgroup>' ).attr( 'label', sampleLang.toUpperCase() );

			grouped[ lang ].forEach( function ( item ) {
				var gender = detectGender( item.voice.name );
				// Use HTML data-* attributes (reliable across DOM re-insertion)
				$( '<option>' )
					.val( item.index )
					.attr( 'data-gender', gender )
					.attr( 'data-lang',   lang )
					.text( item.voice.name + ' (' + ucfirst( gender ) + ')' )
					.appendTo( $group );
			} );

			$group.appendTo( $select );
		} );

		// Restore user's previous selection, or apply settings default
		var restored = false;
		if ( savedVal !== null ) {
			var $match = $select.find( 'option[value="' + savedVal + '"]' );
			if ( $match.length ) {
				$match.prop( 'selected', true );
				restored = true;
			}
		}

		if ( ! restored ) {
			// First load: pre-select voice matching settings defaults
			var defaultLang   = cfg.defaultLang   || 'en';
			var defaultGender = cfg.defaultGender || 'female';
			var found         = false;

			$select.find( 'option' ).each( function () {
				if ( ! found &&
					$( this ).attr( 'data-lang' )   === defaultLang &&
					$( this ).attr( 'data-gender' ) === defaultGender
				) {
					$( this ).prop( 'selected', true );
					found = true;
				}
			} );
		}

		voicesLoaded = true;
	}

	// ── UI helpers ────────────────────────────────────────────────────────────

	function setLoading( loading ) {
		var $btn      = $( '#fv-generate-btn' );
		var $progress = $( '#fv-progress' );
		var $fill     = $progress.find( '.fv-progress-fill' );

		if ( loading ) {
			$btn.prop( 'disabled', true ).text( cfg.i18n.generating );
			$( '#fv-error' ).hide();
			$progress.show();
			$fill.stop( true ).css( 'width', '0%' )
				.animate( { width: '80%' }, { duration: 12000, easing: 'linear' } );
		} else {
			$btn.prop( 'disabled', false ).text( cfg.i18n.generate );
			$fill.stop( true ).css( 'width', '100%' );
			setTimeout( function () { $progress.fadeOut( 200 ); }, 350 );
		}
	}

	function showError( msg ) {
		$( '#fv-error' ).text( msg ).show();
	}

	function showPlayer( data ) {
		var html =
			'<div class="fv-audio-info">' +
				'<span class="fv-badge">&#10003; Audio Ready</span>' +
				'<span class="fv-meta">' + ( data.size || '' ) + '</span>' +
			'</div>' +
			'<audio controls src="' + data.url + '" style="width:100%;margin:8px 0 4px;border-radius:4px;"></audio>' +
			'<button type="button" id="fv-delete-btn" class="button fv-delete-btn">Delete Audio</button>';

		$( '#fv-result' ).addClass( 'fv-has-audio' ).html( html );
	}

	// ── Generate ──────────────────────────────────────────────────────────────

	function generateAudio() {
		setLoading( true );

		var $sel    = $( '#fv-voice-select' );
		var $selOpt = $sel.find( 'option:selected' );

		// Read from HTML data-* attributes (set via .attr(), NOT .data())
		var lang   = $selOpt.attr( 'data-lang' )   || cfg.defaultLang   || 'en';
		var gender = $selOpt.attr( 'data-gender' ) || cfg.defaultGender || 'female';

		$.post( cfg.ajaxUrl, {
			action:      'flowread_generate_voice',
			nonce:       cfg.nonce,
			post_id:     cfg.postId,
			language:    lang,
			gender:      gender,
			custom_text: $( '#fv-custom-text' ).val()
		} )
		.done( function ( res ) {
			if ( res.success ) {
				showPlayer( res.data );
			} else {
				showError( res.data && res.data.message ? res.data.message : 'Unknown error.' );
			}
		} )
		.fail( function () {
			showError( 'Request failed. Please check your connection and try again.' );
		} )
		.always( function () {
			setLoading( false );
		} );
	}

	// ── Delete ────────────────────────────────────────────────────────────────

	function deleteAudio() {
		if ( ! window.confirm( cfg.i18n.deleteConfirm ) ) return;

		$.post( cfg.ajaxUrl, {
			action:  'flowread_delete_voice',
			nonce:   cfg.nonce,
			post_id: cfg.postId
		} )
		.done( function ( res ) {
			if ( res.success ) {
				$( '#fv-result' )
					.removeClass( 'fv-has-audio' )
					.html( '<p class="fv-no-audio">' + cfg.i18n.noAudio + '</p>' );
			}
		} );
	}

	// ── Init ──────────────────────────────────────────────────────────────────

	$( function () {
		// Track when the user manually changes the voice
		$( document ).on( 'change', '#fv-voice-select', function () {
			userPicked = true;
		} );

		if ( window.speechSynthesis ) {
			// onvoiceschanged fires 1–3 times in some browsers; populateBrowserVoices
			// preserves the user's selection after the first load.
			window.speechSynthesis.onvoiceschanged = populateBrowserVoices;
			populateBrowserVoices(); // immediate attempt (Chrome has voices ready)

			var poll = setInterval( function () {
				if ( window.speechSynthesis.getVoices().length ) {
					clearInterval( poll );
					if ( ! voicesLoaded ) {
						populateBrowserVoices();
					}
				}
			}, 100 );
			setTimeout( function () { clearInterval( poll ); }, 5000 );
		}

		$( document )
			.on( 'click', '#fv-generate-btn', generateAudio )
			.on( 'click', '#fv-delete-btn',   deleteAudio );
	} );

} )( jQuery );
