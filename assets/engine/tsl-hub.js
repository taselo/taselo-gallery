/**
 * Taselo Hub: opens its windows, copies the technical summary, and plays or stops the moving logo.
 */
( function () {
	'use strict';

	const T = window.taseloHub || {};
	document.addEventListener( 'click', ( e ) => {
		const open = e.target.closest( '[data-hub-open]' );
		if ( open ) {
			document.getElementById( open.dataset.hubOpen ).showModal();
			return;
		}
		// Its button, or a click outside it, closes a window (Escape too, by itself).
		const box = e.target.closest( '.tsl-hub__box' );
		if ( box && ( e.target === box || e.target.closest( '[data-hub-close]' ) ) ) {
			box.close();
			return;
		}
		const copy = e.target.closest( '[data-copy]' );
		if ( copy ) {
			const card = copy.closest( 'dialog' );
			const lines = card.querySelector( '.tsl-hub__lines' );
			const done = () => ( card.querySelector( '.tsl-hub__say' ).textContent = T.copied );
			const byHand = () => {
				const range = document.createRange();
				range.selectNodeContents( lines );
				const s = window.getSelection();
				s.removeAllRanges();
				s.addRange( range );
				if ( document.execCommand( 'copy' ) ) {
					done();
				}
			};
			if ( navigator.clipboard ) {
				navigator.clipboard.writeText( lines.textContent ).then( done, byHand );
			} else {
				byHand();
			}
		}
	} );

	// The moving logos: gallery plays once, and a click stops it while it moves and plays it again when it is
	// still; a logo that goes on is stopped or started by a click.
	// With less motion it never starts: then the label must not offer to stop it.
	if ( window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
		document.querySelectorAll( '.tsl-hub__logo[data-logo="again"]' ).forEach( ( logo ) => logo.setAttribute( 'aria-label', T.again || 'Play the animation again' ) );
	}
	document.addEventListener( 'animationend', ( e ) => {
		const logo = e.target.closest && e.target.closest( '.tsl-hub__logo[data-logo="again"]' );
		if ( logo ) {
			logo.setAttribute( 'aria-label', T.again || 'Play the animation again' );
		}
	}, true );
	document.addEventListener( 'click', ( e ) => {
		const logo = e.target.closest( '.tsl-hub__logo[data-logo]' );
		if ( ! logo ) {
			return;
		}
		if ( 'again' === logo.dataset.logo ) {
			const moving = [ ...logo.querySelectorAll( 'rect, g' ) ].some( ( el ) => el.getAnimations().some( ( a ) => 'running' === a.playState ) );
			logo.classList.add( 'is-again' ); // still, as at the end
			if ( ! moving ) {
				void logo.offsetWidth; // without it, the browser sees no change and does not start again
				logo.classList.remove( 'is-again' );
			}
			logo.setAttribute( 'aria-label', moving ? T.again || 'Play the animation again' : T.stop || 'Stop the animation' );
			return;
		}
		const stopped = logo.classList.toggle( 'is-stopped' );
		logo.setAttribute( 'aria-label', stopped ? T.start || 'Start the animation' : T.stop || 'Stop the animation' );
	} );
}() );
