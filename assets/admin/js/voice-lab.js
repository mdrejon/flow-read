/**
 * FlowRead – Voice test on the Voice Narrator settings page.
 *
 * Generates a short sample with any studio voice (Piper, in a Web Worker) and plays it,
 * so owners can choose voices by ear. Nothing is saved.
 */
( function () {
	'use strict';

	var cfg  = window.flowreadVoiceLab;
	var root = document.querySelector( '[data-fr-lab]' );
	if ( ! cfg || ! root || ! window.FlowReadStudio ) {
		return;
	}

	function $( sel ) {
		return root.querySelector( sel );
	}

	var el = {
		lang: $( '[data-lab-lang]' ),
		voice: $( '[data-lab-voice]' ),
		play: $( '[data-lab-play]' ),
		playLabel: $( '[data-lab-play-label]' ),
		text: $( '[data-lab-text]' ),
		progress: $( '[data-lab-progress]' ),
		bar: $( '[data-lab-bar]' ),
		progressText: $( '[data-lab-progress-text]' ),
		result: $( '[data-lab-result]' ),
		audio: $( '[data-lab-audio]' ),
		error: $( '[data-lab-error]' )
	};

	var session  = new window.FlowReadStudio.Session( cfg );
	var loaded   = '';
	var audioUrl = '';
	var playText = el.playLabel.textContent;

	function showError( msg ) {
		el.error.textContent = msg || '';
		el.error.hidden = ! msg;
	}

	function fillVoices() {
		var list = cfg.voices[ el.lang.value ] || [];
		el.voice.innerHTML = '';
		[ [ 'female', 'Female' ], [ 'male', 'Male' ] ].forEach( function ( g ) {
			var group = document.createElement( 'optgroup' );
			group.label = g[ 1 ];
			list.filter( function ( v ) { return v.gender === g[ 0 ]; } ).forEach( function ( v ) {
				var opt = document.createElement( 'option' );
				opt.value = v.key;
				opt.textContent = v.name + ' (' + v.accent + ') · ' + v.size + ' MB';
				group.appendChild( opt );
			} );
			el.voice.appendChild( group );
		} );
		el.text.value = cfg.samples[ el.lang.value ] || '';
	}

	function toWav( pcm, rate ) {
		var buffer = new ArrayBuffer( 44 + pcm.length * 2 );
		var view   = new DataView( buffer );
		function str( o, s ) { for ( var i = 0; i < s.length; i++ ) { view.setUint8( o + i, s.charCodeAt( i ) ); } }
		str( 0, 'RIFF' ); view.setUint32( 4, 36 + pcm.length * 2, true ); str( 8, 'WAVE' ); str( 12, 'fmt ' );
		view.setUint32( 16, 16, true ); view.setUint16( 20, 1, true ); view.setUint16( 22, 1, true );
		view.setUint32( 24, rate, true ); view.setUint32( 28, rate * 2, true ); view.setUint16( 32, 2, true );
		view.setUint16( 34, 16, true ); str( 36, 'data' ); view.setUint32( 40, pcm.length * 2, true );
		for ( var i = 0; i < pcm.length; i++ ) {
			var s = Math.max( -1, Math.min( 1, pcm[ i ] ) );
			view.setInt16( 44 + i * 2, s < 0 ? s * 0x8000 : s * 0x7fff, true );
		}
		return new Blob( [ buffer ], { type: 'audio/wav' } );
	}

	el.lang.addEventListener( 'change', fillVoices );

	el.play.addEventListener( 'click', function () {
		var text  = el.text.value.trim();
		var voice = ( cfg.voices[ el.lang.value ] || [] ).filter( function ( v ) { return v.key === el.voice.value; } )[ 0 ];
		if ( ! text || ! voice ) {
			return;
		}

		showError( '' );
		el.play.disabled = true;
		el.play.classList.add( 'is-busy' );
		el.progress.hidden = false;
		el.bar.style.width = '5%';
		el.progressText.textContent = 'Loading voice…';

		var started = 0;
		var load = loaded === voice.key
			? Promise.resolve()
			: session.open( voice, {
				onStatus: function ( st ) {
					el.bar.style.width = Math.max( 5, Math.round( st.value * 100 ) ) + '%';
					el.progressText.textContent = st.text;
				}
			} );

		load.then( function () {
			loaded = voice.key;
			el.bar.style.width = '100%';
			el.progressText.textContent = 'Generating…';
			started = performance.now();
			return session.synth( text, 1 );
		} ).then( function ( res ) {
			if ( audioUrl ) {
				URL.revokeObjectURL( audioUrl );
			}
			audioUrl = URL.createObjectURL( toWav( res.pcm, res.sampleRate ) );
			el.audio.src = audioUrl;
			el.result.hidden = false;
			el.audio.play().catch( function () {} );
			var secs = res.pcm.length / res.sampleRate;
			el.progressText.textContent = voice.name + ' · ' + secs.toFixed( 1 ) + ' s of audio made in ' + ( ( performance.now() - started ) / 1000 ).toFixed( 1 ) + ' s.';
		} ).catch( function ( err ) {
			loaded = '';
			showError( err.message || 'Could not generate the sample.' );
		} ).then( function () {
			el.play.disabled = false;
			el.play.classList.remove( 'is-busy' );
			el.playLabel.textContent = playText;
		} );
	} );

	fillVoices();
}() );
