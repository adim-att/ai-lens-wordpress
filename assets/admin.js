/* AI Lens admin script: access presets and scan progress message. */
( function () {
	'use strict';

	// Presets on the Bot Access page.
	var presets = {
		'allow-all': function () { return 'allow'; },
		'no-training': function ( type, canBlock ) {
			return 'training' === type ? ( canBlock ? 'block' : 'robots' ) : 'allow';
		},
		'block-all': function ( type, canBlock ) { return canBlock ? 'block' : 'robots'; }
	};

	document.querySelectorAll( '[data-ai-lens-preset]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			var pick = presets[ button.getAttribute( 'data-ai-lens-preset' ) ];
			if ( ! pick ) {
				return;
			}
			document.querySelectorAll( 'select[data-ai-lens-type]' ).forEach( function ( select ) {
				var canBlock = !! select.querySelector( 'option[value="block"]' );
				select.value = pick( select.getAttribute( 'data-ai-lens-type' ), canBlock );
			} );
		} );
	} );

	// Show a "scanning" message and avoid double submits.
	var form = document.querySelector( '.ai-lens-scan-form' );
	if ( form ) {
		form.addEventListener( 'submit', function () {
			var button = form.querySelector( '.ai-lens-scan-button' );
			var note = form.querySelector( '.ai-lens-scanning' );
			if ( button ) {
				button.disabled = true;
			}
			if ( note ) {
				note.hidden = false;
			}
		} );
	}
}() );

/* AI Lens 1.1: confirmations, "asking" message, site scan progress. */
( function () {
	'use strict';

	// Ask before destructive Tools actions.
	document.querySelectorAll( 'form[data-ai-lens-confirm]' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( event ) {
			if ( ! window.confirm( form.getAttribute( 'data-ai-lens-confirm' ) ) ) {
				event.preventDefault();
			}
		} );
	} );

	// "Asking..." message on the Ask AI form.
	var ask = document.querySelector( '.ai-lens-ask-form' );
	if ( ask ) {
		ask.addEventListener( 'submit', function () {
			var button = ask.querySelector( 'button' );
			var note = ask.querySelector( '.ai-lens-asking' );
			if ( button ) {
				button.disabled = true;
			}
			if ( note ) {
				note.hidden = false;
			}
		} );
	}

	// Site scan: scan the next pages while this page is open.
	var box = document.querySelector( '[data-ai-lens-site-scan]' );
	if ( ! box || ! window.fetch ) {
		return;
	}
	var bar = box.querySelector( '.ai-lens-progress-bar span' );
	var text = box.querySelector( '.ai-lens-progress-text' );
	var failures = 0;

	function step() {
		var body = new FormData();
		body.append( 'action', 'ai_lens_site_scan_step' );
		body.append( '_ajax_nonce', box.getAttribute( 'data-nonce' ) );

		fetch( box.getAttribute( 'data-ajax' ), { method: 'POST', body: body, credentials: 'same-origin' } )
			.then( function ( response ) { return response.json(); } )
			.then( function ( json ) {
				if ( ! json || ! json.success ) {
					throw new Error( 'step failed' );
				}
				failures = 0;
				var d = json.data;
				if ( bar && d.total ) {
					bar.style.width = Math.round( 100 * d.done / d.total ) + '%';
				}
				if ( text ) {
					text.textContent = d.done + ' / ' + d.total;
				}
				if ( 'running' === d.status ) {
					window.setTimeout( step, 1500 );
				} else {
					window.location.reload();
				}
			} )
			.catch( function () {
				failures++;
				if ( failures < 5 ) {
					window.setTimeout( step, 5000 );
				}
			} );
	}
	window.setTimeout( step, 500 );
}() );
