/**
 * FlowRead – "Listen" column in the posts list: play a post's audio inline.
 */
( function ( wp ) {
	'use strict';

	var cfg     = window.flowreadVoiceList || { i18n: {} };
	var audio   = null;
	var current = null;

	function reset( button ) {
		if ( button ) {
			button.classList.remove( 'is-playing', 'is-loading' );
			button.setAttribute( 'aria-pressed', 'false' );
		}
	}

	document.addEventListener( 'click', function ( e ) {
		var button = e.target.closest( '[data-frvn-list-play]' );
		if ( ! button ) {
			return;
		}
		e.preventDefault();

		if ( current === button && audio && ! audio.paused ) {
			audio.pause();
			return;
		}

		if ( audio ) {
			audio.pause();
		}
		reset( current );
		current = button;
		button.classList.add( 'is-loading' );

		wp.apiFetch( { path: '/flowread/v1/voice/' + button.getAttribute( 'data-frvn-list-play' ) + '/token', method: 'POST' } )
			.then( function ( data ) {
				if ( ! audio ) {
					audio = new Audio();
					audio.addEventListener( 'pause', function () { reset( current ); } );
					audio.addEventListener( 'ended', function () { reset( current ); } );
					audio.addEventListener( 'playing', function () {
						if ( current ) {
							current.classList.remove( 'is-loading' );
							current.classList.add( 'is-playing' );
							current.setAttribute( 'aria-pressed', 'true' );
						}
					} );
				}
				audio.src = data.url;
				return audio.play();
			} )
			.catch( function () {
				reset( button );
				button.title = cfg.i18n.error || 'Error';
			} );
	} );
}( window.wp ) );
