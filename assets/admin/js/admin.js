/**
 * FlowRead – Admin app
 *
 * Vanilla JS (no jQuery). Handles:
 *  - feature on/off switches (AJAX)
 *  - AJAX save with dirty tracking, discard, Ctrl/Cmd+S
 *  - conditional fields (data-fr-show-if)
 *  - color / range / chips controls
 *  - in-page tabs
 *  - live previews per feature
 *  - toasts
 */
( function () {
	'use strict';

	var cfg  = window.flowreadAdmin || { i18n: {} };
	var i18n = cfg.i18n || {};

	// ---------------------------------------------------------------------
	// Helpers
	// ---------------------------------------------------------------------

	function $( sel, ctx ) {
		return ( ctx || document ).querySelector( sel );
	}

	function $$( sel, ctx ) {
		return Array.prototype.slice.call( ( ctx || document ).querySelectorAll( sel ) );
	}

	function escapeName( name ) {
		return window.CSS && CSS.escape ? CSS.escape( name ) : name.replace( /(["\\\[\]])/g, '\\$1' );
	}

	/**
	 * Current value of a named input inside a form.
	 * - radios: checked value
	 * - toggles (hidden 0 + checkbox 1): '1' / '0'
	 * - checkbox lists (name[]): array
	 */
	function getValue( form, name ) {
		var list = $$( '[name="' + escapeName( name + '[]' ) + '"]', form );
		if ( list.length ) {
			return list.filter( function ( el ) { return el.checked; } ).map( function ( el ) { return el.value; } );
		}

		var els = $$( '[name="' + escapeName( name ) + '"]', form );
		if ( ! els.length ) {
			return '';
		}

		var radios = els.filter( function ( el ) { return 'radio' === el.type; } );
		if ( radios.length ) {
			var checked = radios.filter( function ( el ) { return el.checked; } )[ 0 ];
			return checked ? checked.value : '';
		}

		var box = els.filter( function ( el ) { return 'checkbox' === el.type; } )[ 0 ];
		if ( box ) {
			return box.checked ? '1' : '0';
		}

		return els[ els.length - 1 ].value;
	}

	function isHex( value ) {
		return /^#[0-9a-f]{6}$/i.test( value );
	}

	function post( data ) {
		var body = data instanceof FormData ? data : new FormData();
		if ( ! ( data instanceof FormData ) ) {
			Object.keys( data ).forEach( function ( key ) {
				body.append( key, data[ key ] );
			} );
		}

		return fetch( cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: body
		} ).then( function ( response ) {
			return response.json().catch( function () {
				return { success: false };
			} );
		} ).then( function ( json ) {
			if ( ! json || ! json.success ) {
				var message = json && json.data && json.data.message ? json.data.message : i18n.error;
				throw new Error( message );
			}
			return json.data;
		} );
	}

	// ---------------------------------------------------------------------
	// Toasts
	// ---------------------------------------------------------------------

	var CHECK_SVG = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>';
	var CROSS_SVG = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>';

	function toast( message, type ) {
		var holder = $( '.fr-toasts' );
		if ( ! holder ) {
			return;
		}

		var el = document.createElement( 'div' );
		el.className = 'fr-toast' + ( 'error' === type ? ' fr-toast--error' : '' );
		el.setAttribute( 'role', 'error' === type ? 'alert' : 'status' );
		el.innerHTML = '<span class="fr-toast__icon">' + ( 'error' === type ? CROSS_SVG : CHECK_SVG ) + '</span><span></span>';
		el.lastChild.textContent = message;
		holder.appendChild( el );

		requestAnimationFrame( function () {
			el.classList.add( 'is-visible' );
		} );

		setTimeout( function () {
			el.classList.remove( 'is-visible' );
			setTimeout( function () { el.remove(); }, 300 );
		}, 'error' === type ? 5000 : 2600 );
	}

	// ---------------------------------------------------------------------
	// Feature state (switches, chips, nav dots, ring)
	// ---------------------------------------------------------------------

	function applyFeatureState( state ) {
		var id = state.id;

		$$( '[data-fr-toggle="' + id + '"]' ).forEach( function ( input ) {
			input.checked = !! state.enabled;
		} );

		$$( '[data-fr-switch-text]' ).forEach( function ( el ) {
			var input = el.parentNode.querySelector( '[data-fr-toggle="' + id + '"]' );
			if ( input ) {
				el.textContent = state.enabled ? i18n.on : i18n.off;
			}
		} );

		$$( '[data-fr-nav="' + id + '"] .fr-dot' ).forEach( function ( dot ) {
			dot.classList.toggle( 'is-on', !! state.enabled );
		} );

		$$( '[data-fr-feature-card="' + id + '"]' ).forEach( function ( card ) {
			card.classList.toggle( 'is-on', !! state.enabled );
		} );

		$$( '[data-fr-off-notice="' + id + '"]' ).forEach( function ( notice ) {
			notice.hidden = !! state.enabled;
		} );

		$$( '[data-fr-status="' + id + '"]' ).forEach( function ( chip ) {
			var tone = ! state.enabled ? 'off' : ( state.needsSetup ? 'warning' : 'on' );
			chip.className = 'fr-status fr-status--' + tone;
			var text = ! state.enabled ? i18n.off : ( state.status || '' );
			$( '[data-fr-status-text]', chip ).textContent = text;
		} );
	}

	function updateRing( active, total ) {
		var ring = $( '[data-fr-ring]' );
		if ( ! ring || ! total ) {
			return;
		}
		ring.style.setProperty( '--fr-ring', Math.round( ( active / total ) * 100 ) );
		$( '[data-fr-active-count]', ring ).textContent = active;
	}

	function initToggles() {
		$$( '[data-fr-toggle]' ).forEach( function ( input ) {
			input.addEventListener( 'change', function () {
				var id      = input.getAttribute( 'data-fr-toggle' );
				var title   = input.getAttribute( 'data-fr-title' ) || '';
				var enabled = input.checked;
				var label   = input.closest( '.fr-switch' );

				input.disabled = true;
				if ( label ) {
					label.classList.add( 'is-busy' );
				}

				post( {
					action: 'flowread_toggle_feature',
					_fr_nonce: cfg.nonce,
					feature: id,
					enabled: enabled ? '1' : '0'
				} ).then( function ( data ) {
					applyFeatureState( data.feature );
					updateRing( data.active, data.total );
					toast( title + ' ' + ( data.feature.enabled ? i18n.enabled : i18n.disabled ) );
				} ).catch( function ( err ) {
					input.checked = ! enabled;
					toast( err.message || i18n.error, 'error' );
				} ).then( function () {
					input.disabled = false;
					if ( label ) {
						label.classList.remove( 'is-busy' );
					}
				} );
			} );
		} );
	}

	// ---------------------------------------------------------------------
	// Controls
	// ---------------------------------------------------------------------

	function syncRange( input ) {
		var min = parseFloat( input.min ) || 0;
		var max = parseFloat( input.max ) || 100;
		var val = parseFloat( input.value ) || 0;
		input.style.setProperty( '--fr-fill', ( ( val - min ) / ( max - min ) ) * 100 + '%' );

		var out = input.parentNode.querySelector( '.fr-range__value' );
		if ( out ) {
			out.textContent = input.value + ( out.getAttribute( 'data-unit' ) || '' );
		}
	}

	function syncColorFromHex( hex ) {
		var valid = isHex( hex.value );
		hex.classList.toggle( 'is-invalid', !! hex.value && ! valid );

		// Keep the Coloris swatch button in sync (e.g. after Discard / reset).
		if ( hex.parentNode.classList.contains( 'clr-field' ) ) {
			hex.parentNode.style.color = valid ? hex.value : '';
		}
	}

	/**
	 * Coloris colour picker on every colour field.
	 */
	function initColorPicker() {
		var fields = $$( '.fr-color__hex' );
		if ( ! fields.length || ! window.Coloris ) {
			return;
		}

		// Coloris writes lowercase hex; normalise up front so the form isn't flagged dirty by case alone.
		fields.forEach( function ( el ) {
			el.value        = el.value.toLowerCase();
			el.defaultValue = el.value;
		} );

		window.Coloris.init();
		window.Coloris( {
			el: '.fr-color__hex',
			wrap: true,
			theme: 'default',
			themeMode: 'light',
			format: 'hex',
			alpha: false,
			margin: 8,
			focusInput: true,
			selectInput: false,
			closeButton: true,
			closeLabel: i18n.done || 'Done',
			swatches: [
				'#4f46e5', '#7c3aed', '#db2777', '#dc2626', '#ea580c', '#d97706',
				'#16a34a', '#0d9488', '#0284c7', '#007cba', '#0f172a', '#94a3b8',
				'#f5f5f5', '#ffffff'
			]
		} );
	}

	function syncChips( group ) {
		var any = $$( 'input[type="checkbox"]', group ).some( function ( el ) { return el.checked; } );
		group.classList.toggle( 'is-empty', ! any );
	}

	function syncAllControls( scope ) {
		$$( '.fr-range input[type="range"]', scope ).forEach( syncRange );
		$$( '.fr-color__hex', scope ).forEach( syncColorFromHex );
		$$( '.fr-chips', scope ).forEach( syncChips );
	}

	function initControls( scope ) {
		scope.addEventListener( 'input', function ( e ) {
			var t = e.target;
			if ( 'range' === t.type ) {
				syncRange( t );
			} else if ( t.classList.contains( 'fr-color__hex' ) ) {
				syncColorFromHex( t );
			}
		} );

		scope.addEventListener( 'change', function ( e ) {
			var group = e.target.closest( '.fr-chips' );
			if ( group ) {
				syncChips( group );
			}
		} );

		syncAllControls( scope );
	}

	// ---------------------------------------------------------------------
	// Conditional fields
	// ---------------------------------------------------------------------

	function evaluateConditions( form ) {
		$$( '[data-fr-show-if]', form ).forEach( function ( row ) {
			var rules;
			try {
				rules = JSON.parse( row.getAttribute( 'data-fr-show-if' ) );
			} catch ( err ) {
				return;
			}

			var visible = Object.keys( rules ).every( function ( name ) {
				var expected = [].concat( rules[ name ] ).map( String );
				var actual   = getValue( form, name );
				actual       = Array.isArray( actual ) ? actual : [ String( actual ) ];
				return actual.some( function ( v ) { return expected.indexOf( v ) !== -1; } );
			} );

			if ( visible ) {
				row.removeAttribute( 'data-fr-hidden' );
			} else {
				row.setAttribute( 'data-fr-hidden', '' );
			}
		} );
	}

	// ---------------------------------------------------------------------
	// Tabs
	// ---------------------------------------------------------------------

	var activeTab = {};

	function initTabs( form, onChange ) {
		$$( '[data-fr-tabs]', form ).forEach( function ( list ) {
			var tabs = $$( '[data-fr-tab]', list );

			function activate( tab, focus ) {
				var key = tab.getAttribute( 'data-fr-tab' );
				tabs.forEach( function ( t ) {
					var on = t === tab;
					t.classList.toggle( 'is-active', on );
					t.setAttribute( 'aria-selected', on ? 'true' : 'false' );
					t.tabIndex = on ? 0 : -1;
				} );
				$$( '[data-fr-panel]', form ).forEach( function ( panel ) {
					panel.hidden = panel.getAttribute( 'data-fr-panel' ) !== key;
				} );
				if ( focus ) {
					tab.focus();
				}
				activeTab[ form.getAttribute( 'data-fr-form' ) ] = key;
				onChange();
			}

			tabs.forEach( function ( tab, index ) {
				tab.addEventListener( 'click', function () {
					activate( tab );
				} );
				tab.addEventListener( 'keydown', function ( e ) {
					if ( 'ArrowRight' === e.key || 'ArrowLeft' === e.key ) {
						e.preventDefault();
						var next = tabs[ ( index + ( 'ArrowRight' === e.key ? 1 : tabs.length - 1 ) ) % tabs.length ];
						activate( next, true );
					}
				} );
			} );

			activate( tabs.filter( function ( t ) { return t.classList.contains( 'is-active' ); } )[ 0 ] || tabs[ 0 ] );
		} );
	}

	// ---------------------------------------------------------------------
	// Live previews
	// ---------------------------------------------------------------------

	function colorOr( value, fallback ) {
		return isHex( value ) ? value : fallback;
	}

	var previews = {
		progressbar: function ( root, get ) {
			var key  = 'flowread_reading_bar';
			var bar  = $( '[data-pb-bar]', root );
			var fill = bar.firstElementChild;

			var primary   = colorOr( get( key + '[primary_color]' ), '#007cba' );
			var secondary = colorOr( get( key + '[secondary_color]' ), '#72aee6' );

			bar.classList.toggle( 'is-bottom', 'bottom' === get( key + '[display_position]' ) );
			bar.style.height     = Math.max( 1, parseInt( get( key + '[height]' ), 10 ) || 4 ) + 'px';
			bar.style.background = colorOr( get( key + '[background_color]' ), '#f0f0f0' );
			fill.style.background = 'gradient' === get( key + '[style]' )
				? 'linear-gradient(to right, ' + primary + ', ' + secondary + ')'
				: primary;
		},

		article_read_time: function ( root, get ) {
			var key   = 'flowread_article_read_time';
			var badge = $( '.fr-rt-preview', root );
			var words = parseInt( root.getAttribute( 'data-words' ), 10 ) || 1200;
			var wpm   = Math.max( 1, parseInt( get( key + '[words_per_minute]' ), 10 ) || 200 );
			var after = 'after_content' === get( key + '[position]' );

			$( after ? '[data-rt-after]' : '[data-rt-before]', root ).appendChild( badge );

			$( '[data-rt-before-text]', badge ).textContent = get( key + '[before_text]' );
			$( '[data-rt-after-text]', badge ).textContent  = get( key + '[after_text]' );
			$( '[data-rt-time]', badge ).textContent        = Math.ceil( words / wpm );

			var text = colorOr( get( key + '[text_color]' ), '#333333' );
			badge.style.fontSize        = ( parseInt( get( key + '[font_size]' ), 10 ) || 14 ) + 'px';
			badge.style.padding         = ( parseInt( get( key + '[padding]' ), 10 ) || 0 ) + 'px';
			badge.style.margin          = ( parseInt( get( key + '[margin]' ), 10 ) || 0 ) + 'px 0';
			badge.style.backgroundColor = colorOr( get( key + '[background_color]' ), '#f5f5f5' );
			badge.style.color           = text;
			$( '[data-rt-time]', badge ).style.color = text;
		},

		dynamic_word_counter: function ( root, get, form ) {
			var context = activeTab[ form.getAttribute( 'data-fr-form' ) ] || 'editor';
			var key     = 'frontend' === context ? 'flowread_dwc_frontend' : 'flowread_dwc_backend';
			var widget  = $( '[data-dwc-widget]', root );
			var input   = $( '[data-dwc-input]', root );

			var min = parseInt( get( key + '[min_words]' ), 10 ) || 0;
			var max = parseInt( get( key + '[max_words]' ), 10 ) || 0;

			var text = input.value;
			if ( '1' === get( key + '[exclude_shortcodes]' ) ) {
				text = text.replace( /\[.*?\]/g, ' ' );
			}
			if ( '1' === get( key + '[exclude_html]' ) ) {
				text = text.replace( /<[^>]*>/g, ' ' );
			}
			var words = text.trim().split( /\s+/ ).filter( Boolean );
			if ( '1' === get( key + '[exclude_numbers]' ) ) {
				words = words.filter( function ( w ) { return ! /^\d+$/.test( w ); } );
			}
			var count = words.length;

			var status = 'ok';
			if ( min > 0 && count < min ) {
				status = 'short';
			} else if ( max > 0 && count > max ) {
				status = 'long';
			}

			$( '[data-dwc-context]', root ).textContent = $( '[data-fr-tab="' + context + '"]', form ).textContent.trim();
			$( '[data-dwc-count]', root ).textContent   = count;

			var limits = [];
			if ( min > 0 ) { limits.push( 'Min: ' + min ); }
			if ( max > 0 ) { limits.push( 'Max: ' + max ); }
			$( '[data-dwc-limits]', root ).textContent = limits.join( ' · ' );

			var statusText = '';
			if ( 'short' === status ) {
				statusText = i18n.tooShort;
			} else if ( 'long' === status ) {
				statusText = i18n.tooLong;
			} else if ( min > 0 || max > 0 ) {
				statusText = i18n.withinRange;
			}
			var statusEl = $( '[data-dwc-status]', root );
			statusEl.textContent = statusText;
			statusEl.hidden      = ! statusText;

			var floating = 'floating' === get( key + '[display_mode]' );
			var corner   = get( key + '[floating_position]' ) || 'bottom-right';
			widget.className = 'fr-dwc-widget is-' + status + ( floating ? ' is-floating is-' + corner : '' );

			// Reserve room for the floating badge so it never covers the text.
			var field = widget.parentNode;
			field.classList.toggle( 'has-float-top', floating && 0 === corner.indexOf( 'top' ) );
			field.classList.toggle( 'has-float-bottom', floating && 0 === corner.indexOf( 'bottom' ) );
			widget.style.background = colorOr( get( key + '[bg_color]' ), '#ffffff' );
			widget.style.color      = colorOr( get( key + '[text_color]' ), '#333333' );
			widget.style.fontSize   = ( parseInt( get( key + '[font_size]' ), 10 ) || 13 ) + 'px';

			var track = $( '[data-dwc-track]', root );
			track.hidden = '1' !== get( key + '[show_progress_bar]' );
			track.style.background = colorOr( get( key + '[progress_bg_color]' ), '#e0e0e0' );

			var target  = max > 0 ? max : min;
			var percent = target > 0 ? Math.min( 100, Math.round( ( count / target ) * 100 ) ) : 0;
			var fillEl  = $( '[data-dwc-fill]', root );
			fillEl.style.width      = percent + '%';
			fillEl.style.background = colorOr( get( key + '[progress_color]' ), '#007cba' );
		},

		voice_narrator: function ( root, get, form ) {
			var key      = 'flowread_voicecraft';
			var wrap     = $( '[data-vn-player]', root );
			var player   = $( '.frvn', wrap );
			var position = get( key + '[position]' );
			var manual   = 'manual' === position;
			if ( ! player ) {
				return;
			}

			var skin = get( key + '[player_skin]' ) || 'card';
			player.className = player.className.replace( /\bfrvn--(card|minimal|bar|pill)\b/g, '' ).replace( /\s+/g, ' ' ).trim() + ' frvn--' + skin;
			player.classList.toggle( 'frvn--shadow', '1' === get( key + '[shadow]' ) );
			player.classList.toggle( 'frvn--theme-font', '1' === get( key + '[theme_font]' ) );
			player.style.setProperty( '--frvn-accent', colorOr( get( key + '[accent_color]' ), '#4f46e5' ) );
			player.style.setProperty( '--frvn-bg', colorOr( get( key + '[bg_color]' ), '#ffffff' ) );
			player.style.setProperty( '--frvn-text', colorOr( get( key + '[text_color]' ), '#1e293b' ) );
			player.style.setProperty( '--frvn-track', colorOr( get( key + '[track_color]' ), '#e2e8f0' ) );
			player.style.setProperty( '--frvn-radius', ( parseInt( get( key + '[radius]' ), 10 ) || 0 ) + 'px' );

			$( '.frvn__label', player ).textContent = get( key + '[player_label]' ) || 'Listen to this article';

			var iconName = get( key + '[player_icon]' ) || 'headphones';
			var iconBox  = $( '.frvn__icon', player );
			var iconSrc  = form.querySelector( '[data-vn-icons] [data-icon="' + iconName + '"]' );
			if ( iconBox ) {
				iconBox.hidden    = 'none' === iconName;
				iconBox.innerHTML = iconSrc ? iconSrc.innerHTML : '';
			}

			var meta = $( '.frvn__meta', player );
			if ( meta ) {
				meta.hidden = '1' !== get( key + '[show_duration]' );
			}
			[ '[data-frvn-back]', '[data-frvn-forward]' ].forEach( function ( sel ) {
				var b = $( sel, player );
				if ( b ) {
					b.hidden = '1' !== get( key + '[skip_control]' );
				}
			} );
			var speed = $( '[data-frvn-speed]', player );
			if ( speed ) {
				speed.hidden = '1' !== get( key + '[speed_control]' );
			}

			// Demo progress.
			$( '[data-frvn-fill]', player ).style.width = '35%';
			$( '[data-frvn-progress]', player ).style.setProperty( '--frvn-pos', '35%' );
			$( '[data-frvn-current]', player ).textContent = '2:21';

			$( 'after_content' === position ? '[data-vn-after]' : '[data-vn-before]', root ).appendChild( wrap );
			wrap.hidden = manual;
			$( '[data-vn-manual]', root ).hidden = ! manual;
		}
	};

	function renderPreview( form ) {
		var root = $( '[data-fr-preview]', form );
		if ( ! root ) {
			return;
		}
		var fn = previews[ root.getAttribute( 'data-fr-preview' ) ];
		if ( fn ) {
			fn( root, function ( name ) { return getValue( form, name ); }, form );
		}
	}

	// ---------------------------------------------------------------------
	// Form: dirty tracking + save
	// ---------------------------------------------------------------------

	function serialize( form ) {
		return new URLSearchParams( new FormData( form ) ).toString();
	}

	function commitDefaults( form ) {
		$$( 'input, select, textarea', form ).forEach( function ( el ) {
			if ( 'checkbox' === el.type || 'radio' === el.type ) {
				el.defaultChecked = el.checked;
			} else if ( 'SELECT' === el.tagName ) {
				$$( 'option', el ).forEach( function ( opt ) {
					opt.defaultSelected = opt.selected;
				} );
			} else if ( 'hidden' !== el.type ) {
				el.defaultValue = el.value;
			}
		} );
	}

	function initForm( form ) {
		var savebar    = $( '[data-fr-savebar]', form );
		var statusText = $( '[data-fr-savebar-text]', form );
		var saveBtn    = $( '[data-fr-save]', form );
		var saveLabel  = $( '[data-fr-save-label]', form );
		var discardBtn = $( '[data-fr-discard]', form );
		var savedText  = statusText ? statusText.textContent : '';
		var baseline   = serialize( form );
		var busy       = false;

		function refresh() {
			evaluateConditions( form );
			renderPreview( form );

			var dirty = serialize( form ) !== baseline;
			savebar.classList.toggle( 'is-dirty', dirty );
			statusText.textContent = dirty ? i18n.unsaved : savedText;
			discardBtn.disabled    = ! dirty || busy;
			form.dataset.dirty     = dirty ? '1' : '';
		}

		initControls( form );
		initTabs( form, refresh );

		form.addEventListener( 'input', refresh );
		form.addEventListener( 'change', refresh );

		discardBtn.addEventListener( 'click', function () {
			form.reset();
			syncAllControls( form );
			refresh();
		} );

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			if ( busy ) {
				return;
			}

			var invalid = $( '.fr-color__hex.is-invalid', form );
			if ( invalid ) {
				invalid.focus();
				toast( i18n.error, 'error' );
				return;
			}

			busy = true;
			saveBtn.classList.add( 'is-busy' );
			saveBtn.disabled      = true;
			saveLabel.textContent = i18n.saving;

			post( new FormData( form ) ).then( function ( data ) {
				baseline = serialize( form );
				commitDefaults( form );
				if ( data.feature ) {
					applyFeatureState( data.feature );
				}
				toast( data.message || i18n.saved );
			} ).catch( function ( err ) {
				toast( err.message || i18n.error, 'error' );
			} ).then( function () {
				busy = false;
				saveBtn.classList.remove( 'is-busy' );
				saveBtn.disabled      = false;
				saveLabel.textContent = i18n.save;
				refresh();
			} );
		} );

		// The preview textarea has no name, so typing there never marks the form dirty.
		var previewInput = $( '[data-dwc-input]', form );
		if ( previewInput ) {
			previewInput.addEventListener( 'input', function ( e ) {
				e.stopPropagation();
				renderPreview( form );
			} );
		}

		document.addEventListener( 'keydown', function ( e ) {
			if ( ( e.ctrlKey || e.metaKey ) && 's' === e.key.toLowerCase() ) {
				e.preventDefault();
				if ( form.dataset.dirty ) {
					form.requestSubmit ? form.requestSubmit() : saveBtn.click();
				}
			}
		} );

		window.addEventListener( 'beforeunload', function ( e ) {
			if ( form.dataset.dirty && ! busy ) {
				e.preventDefault();
				e.returnValue = i18n.leaveWarning;
				return i18n.leaveWarning;
			}
		} );

		refresh();
	}

	// ---------------------------------------------------------------------
	// Boot
	// ---------------------------------------------------------------------

	function boot() {
		initColorPicker();
		initToggles();
		$$( '[data-fr-form]' ).forEach( initForm );

		// Remove the ?fr-saved flag so a refresh doesn't show the notice again.
		if ( window.history && window.history.replaceState && /[?&]fr-saved=/.test( window.location.search ) ) {
			var url = window.location.href.replace( /([?&])fr-saved=1&?/, '$1' ).replace( /[?&]$/, '' );
			window.history.replaceState( null, '', url );
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
