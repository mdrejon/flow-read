/**
 * VoiceFlow – AI Audio Narrator | Frontend Player JS
 *
 * Handles play/pause, progress bar scrubbing, and time display
 * for every .flowread-vn-player element on the page.
 * Vanilla JS – zero dependencies.
 */
( function () {
	'use strict';

	function formatTime( seconds ) {
		if ( isNaN( seconds ) || ! isFinite( seconds ) ) return '–:––';
		var m = Math.floor( seconds / 60 );
		var s = Math.floor( seconds % 60 );
		return m + ':' + ( s < 10 ? '0' : '' ) + s;
	}

	function initPlayer( wrap ) {
		var audio    = wrap.querySelector( '.flowread-vn-audio-source' );
		var playBtn  = wrap.querySelector( '.flowread-vn-play-btn' );
		var iconPlay = wrap.querySelector( '.flowread-vn-icon-play' );
		var iconPause = wrap.querySelector( '.flowread-vn-icon-pause' );
		var fill     = wrap.querySelector( '.flowread-vn-progress-fill' );
		var bar      = wrap.querySelector( '.flowread-vn-progress-bar' );
		var timeCur  = wrap.querySelector( '.flowread-vn-time-current' );
		var timeTot  = wrap.querySelector( '.flowread-vn-time-total' );

		if ( ! audio || ! playBtn ) return;

		// ── Play / Pause ──────────────────────────────────────

		playBtn.addEventListener( 'click', function () {
			if ( audio.paused ) {
				// Pause all other players on the page
				document.querySelectorAll( '.flowread-vn-audio-source' ).forEach( function ( a ) {
					if ( a !== audio && ! a.paused ) {
						a.pause();
						var w = a.closest( '.flowread-vn-player' );
						if ( w ) w.classList.remove( 'is-playing' );
						var ip = w && w.querySelector( '.flowread-vn-icon-play' );
						var iP = w && w.querySelector( '.flowread-vn-icon-pause' );
						if ( ip ) ip.style.display = '';
						if ( iP ) iP.style.display = 'none';
					}
				} );

				audio.play().then( function () {
					wrap.classList.add( 'is-playing' );
					iconPlay.style.display  = 'none';
					iconPause.style.display = '';
				} ).catch( function () {} );
			} else {
				audio.pause();
				wrap.classList.remove( 'is-playing' );
				iconPlay.style.display  = '';
				iconPause.style.display = 'none';
			}
		} );

		// ── Time Update ───────────────────────────────────────

		audio.addEventListener( 'timeupdate', function () {
			if ( ! audio.duration ) return;
			var pct = ( audio.currentTime / audio.duration ) * 100;
			fill.style.width = pct + '%';
			if ( bar ) bar.setAttribute( 'aria-valuenow', Math.round( pct ) );
			if ( timeCur ) timeCur.textContent = formatTime( audio.currentTime );
		} );

		audio.addEventListener( 'loadedmetadata', function () {
			if ( timeTot ) timeTot.textContent = formatTime( audio.duration );
		} );

		audio.addEventListener( 'ended', function () {
			wrap.classList.remove( 'is-playing' );
			iconPlay.style.display  = '';
			iconPause.style.display = 'none';
			fill.style.width = '0%';
			if ( timeCur ) timeCur.textContent = formatTime( 0 );
		} );

		// ── Progress Bar Scrubbing ────────────────────────────

		if ( bar ) {
			var seeking = false;

			function seek( e ) {
				if ( ! audio.duration ) return;
				var rect = bar.getBoundingClientRect();
				var x    = ( e.type === 'touchmove' || e.type === 'touchstart' )
					? ( e.touches[0].clientX - rect.left )
					: ( e.clientX - rect.left );
				var pct  = Math.max( 0, Math.min( 1, x / rect.width ) );
				audio.currentTime = pct * audio.duration;
			}

			bar.addEventListener( 'mousedown',  function ( e ) { seeking = true; seek( e ); } );
			bar.addEventListener( 'touchstart', function ( e ) { seeking = true; seek( e ); }, { passive: true } );

			document.addEventListener( 'mousemove',  function ( e ) { if ( seeking ) seek( e ); } );
			document.addEventListener( 'touchmove',  function ( e ) { if ( seeking ) seek( e ); }, { passive: true } );
			document.addEventListener( 'mouseup',    function ()    { seeking = false; } );
			document.addEventListener( 'touchend',   function ()    { seeking = false; } );
		}
	}

	// ── Init all players on DOMContentLoaded ─────────────────

	function initAll() {
		document.querySelectorAll( '.flowread-vn-player' ).forEach( initPlayer );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', initAll );
	} else {
		initAll();
	}

} )();
