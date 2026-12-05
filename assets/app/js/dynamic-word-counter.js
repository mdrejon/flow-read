/* global jQuery, flowreadDWC */
/**
 * FlowRead – Dynamic Word Counter (Frontend)
 *
 * Attaches to CSS selectors configured in the plugin settings. A selector
 * may point at either:
 *   - a form field (textarea / input / contenteditable) → live count of what
 *     the visitor types, with the min/max submit guard; or
 *   - any other element (e.g. `.entry-content`, `main.prose`, `article`) →
 *     count of that element's text content, with min/max status only.
 * Selectors that match nothing on the page are skipped silently.
 *
 * Display modes:
 *   inline   → counter inserted directly after the field / content element
 *   floating → field:   badge anchored to a corner of the field (absolute)
 *              content: badge fixed to the chosen screen corner
 */
( function ( $ ) {
	'use strict';

	if ( typeof flowreadDWC === 'undefined' ) {
		return;
	}

	var cfg = flowreadDWC;

	// ─── Word counting ────────────────────────────────────────────────────────

	function countWords( text ) {
		if ( cfg.excludeHtml ) {
			text = text.replace( /<[^>]*>/g, ' ' );
		}
		if ( cfg.excludeShortcodes ) {
			text = text.replace( /\[.*?\]/gs, ' ' );
		}
		if ( cfg.excludeNumbers ) {
			text = text.replace( /\b\d+\b/g, ' ' );
		}
		text = text.replace( /\s+/g, ' ' ).trim();
		if ( ! text ) {
			return 0;
		}
		return text.split( /\s+/ ).length;
	}

	// ─── Status helpers ───────────────────────────────────────────────────────

	function getStatus( count ) {
		var min = cfg.minWords || 0;
		var max = cfg.maxWords || 0;
		if ( min > 0 && count < min ) { return 'too-short'; }
		if ( max > 0 && count > max ) { return 'too-long';  }
		return 'ok';
	}

	function getProgressPercent( count ) {
		var max = cfg.maxWords || 0;
		var min = cfg.minWords || 0;
		if ( max > 0 ) {
			return Math.min( 100, Math.round( ( count / max ) * 100 ) );
		}
		if ( min > 0 ) {
			return Math.min( 100, Math.round( ( count / min ) * 100 ) );
		}
		return 0;
	}

	// ─── UI builder ──────────────────────────────────────────────────────────

	/**
	 * @param {string} id      Unique badge ID suffix.
	 * @param {string} mode    'inline' or 'floating'.
	 * @param {string} posKey  Corner key for floating (e.g. 'bottom-right').
	 */
	function buildUI( id, mode, posKey ) {
		var modeClass = 'flowread-dwc-' + ( mode || 'inline' );
		var posClass  = 'floating' === mode
			? 'flowread-dwc-pos-' + ( posKey || 'bottom-right' )
			: '';

		var html = '<div id="flowread-dwc-fe-' + id + '" class="flowread-dwc-wrap ' + modeClass + ' ' + posClass + '">';

		html += '<div class="flowread-dwc-row flowread-dwc-row-count">';
		html += '<span class="flowread-dwc-label">' + cfg.i18n.wordCount + ': </span>';
		html += '<span class="flowread-dwc-count">0</span>';
		html += ' <span class="flowread-dwc-unit">' + cfg.i18n.words + '</span>';

		if ( cfg.minWords > 0 || cfg.maxWords > 0 ) {
			html += '<span class="flowread-dwc-limits">';
			if ( cfg.minWords > 0 ) {
				html += '<span class="flowread-dwc-min">' + cfg.i18n.minLabel + ': ' + cfg.minWords + '</span>';
			}
			if ( cfg.maxWords > 0 ) {
				html += '<span class="flowread-dwc-max">' + cfg.i18n.maxLabel + ': ' + cfg.maxWords + '</span>';
			}
			html += '</span>';
		}

		html += '<span class="flowread-dwc-status"></span>';
		html += '</div>';

		if ( cfg.showProgressBar ) {
			html += '<div class="flowread-dwc-row flowread-dwc-row-progress">';
			html += '<div class="flowread-dwc-progress-bar-track">';
			html += '<div class="flowread-dwc-progress-bar-inner" style="width:0%"></div>';
			html += '</div>';
			html += '</div>';
		}

		html += '</div>';
		return html;
	}

	// ─── UI updater ──────────────────────────────────────────────────────────

	function updateUI( $wrap, count ) {
		if ( ! $wrap || ! $wrap.length ) {
			return;
		}

		var status = getStatus( count );

		$wrap.find( '.flowread-dwc-count' ).text( count );
		$wrap.removeClass( 'flowread-dwc-ok flowread-dwc-too-short flowread-dwc-too-long' )
		     .addClass( 'flowread-dwc-' + status );

		var statusText = '';
		if ( 'too-short' === status ) {
			statusText = cfg.i18n.tooShort;
		} else if ( 'too-long' === status ) {
			statusText = cfg.i18n.tooLong;
		} else if ( cfg.minWords > 0 || cfg.maxWords > 0 ) {
			statusText = cfg.i18n.withinRange;
		}
		$wrap.find( '.flowread-dwc-status' ).text( statusText );

		if ( cfg.showProgressBar ) {
			$wrap.find( '.flowread-dwc-progress-bar-inner' ).css( 'width', getProgressPercent( count ) + '%' );
		}
	}

	// ─── Element type helpers ─────────────────────────────────────────────────

	function isFormField( $el ) {
		return $el.is( 'textarea, input, [contenteditable=""], [contenteditable="true"]' );
	}

	function readField( $field ) {
		return $field.is( 'textarea, input' ) ? $field.val() : $field.text();
	}

	/**
	 * Visible text of a content element. Script/style nodes and FlowRead
	 * widgets rendered inside the content (counter, read time, voice player)
	 * are left out so they don't inflate the count.
	 */
	function readContent( $el ) {
		var $clone = $el.clone();
		$clone.find( 'script, style, noscript, template, .flowread-dwc-wrap, .flowread-article-read-time, .frvn' ).remove();
		// Keep block boundaries as word boundaries ("end.</p><p>Next" → 2 words).
		$clone.find( 'p, div, li, h1, h2, h3, h4, h5, h6, br, td, th, blockquote, figcaption, pre' ).after( ' ' );
		return $clone.text();
	}

	// ─── Per-content init (non-form elements) ─────────────────────────────────

	function initContent( $el, id ) {
		var mode   = cfg.displayMode || 'inline';
		var posKey = cfg.floatingPos || 'bottom-right';

		if ( 'floating' === mode ) {
			// position: fixed in the chosen screen corner (CSS default for floating).
			$( 'body' ).append( buildUI( id, 'floating', posKey ) );
		} else {
			$el.after( buildUI( id, 'inline', '' ) );
		}

		updateUI( $( '#flowread-dwc-fe-' + id ), countWords( readContent( $el ) ) );
	}

	// ─── Per-field init ───────────────────────────────────────────────────────

	function initField( $field, id ) {
		var mode    = cfg.displayMode  || 'inline';
		var posKey  = cfg.floatingPos  || 'bottom-right';
		var $uiWrap;

		if ( 'floating' === mode ) {
			/*
			 * Floating: wrap the field in a position:relative container so we
			 * can anchor the badge to the chosen corner of the textarea.
			 * Guard against double-wrapping (e.g. multiple matching selectors).
			 */
			if ( ! $field.parent().hasClass( 'flowread-dwc-field-wrapper' ) ) {
				$field.wrap( '<div class="flowread-dwc-field-wrapper"></div>' );
			}
			var $wrapper = $field.closest( '.flowread-dwc-field-wrapper' );
			$wrapper.append( buildUI( id, 'floating', posKey ) );
			$uiWrap = $wrapper.find( '#flowread-dwc-fe-' + id );

		} else {
			/*
			 * Inline: insert the counter block directly after the field.
			 */
			$field.after( buildUI( id, 'inline', '' ) );
			$uiWrap = $( '#flowread-dwc-fe-' + id );
		}

		// Live count on every keystroke / paste
		$field.on( 'input keyup', function () {
			updateUI( $uiWrap, countWords( readField( $( this ) ) ) );
		} );

		// Submission guard
		if ( cfg.minWords > 0 || cfg.maxWords > 0 ) {
			var $form = $field.closest( 'form' );
			if ( $form.length ) {
				$form.on( 'submit.flowreadDWC', function ( e ) {
					if ( 'ok' !== getStatus( countWords( readField( $field ) ) ) ) {
						e.preventDefault();
						// eslint-disable-next-line no-alert
						window.alert( cfg.i18n.submitError );
						$field.trigger( 'focus' );
						return false;
					}
				} );
			}
		}

		// Initial count on page load
		updateUI( $uiWrap, countWords( readField( $field ) ) );
	}

	// ─── Boot ─────────────────────────────────────────────────────────────────

	$( function () {
		var contentFloatingUsed = false;

		function attach( $el, id ) {
			// Never attach twice to one element (overlapping selectors).
			if ( ! $el.length || $el.data( 'flowreadDwc' ) ) {
				return;
			}
			$el.data( 'flowreadDwc', true );

			if ( isFormField( $el ) ) {
				initField( $el, id );
				return;
			}

			// Only one screen-corner badge for content; several fixed
			// badges in the same corner would stack on top of each other.
			if ( 'floating' === cfg.displayMode ) {
				if ( contentFloatingUsed ) {
					return;
				}
				contentFloatingUsed = true;
			}
			initContent( $el, id );
		}

		// 1) Post content (theme-independent). PHP appends an empty anchor to
		//    the end of the_content(); its parent is the content container.
		if ( cfg.contentAnchor ) {
			attach( $( '.flowread-dwc-content-anchor' ).first().parent(), 'content' );
		}

		// 2) Custom CSS selectors (form fields or other elements).
		var selectors = ( cfg.selectors || '' )
			.split( ',' )
			.map( function ( s ) { return s.trim(); } )
			.filter( Boolean );

		selectors.forEach( function ( selector, si ) {
			var $matches;
			try {
				$matches = $( selector );
			} catch ( err ) {
				return; // Invalid selector → skip it, keep the others working.
			}

			$matches.each( function ( fi ) {
				attach( $( this ), si + '-' + fi );
			} );
		} );
	} );

} )( jQuery );
