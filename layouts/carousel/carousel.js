/**
 * The Carousel layout of Taselo Gallery: its own script (arrows that follow the scroll, autoplay with a pause button), loaded only where a gallery shows it.
 */
( function () {
	'use strict';
	const G = window.TaseloGalleryLayouts;
	if ( ! G ) {
		return;
	}
	const { byTab, lasting, reduceMotion, written } = G.kit;

	G.layout( 'carousel', ( self, gal ) => {
		const list = gal.querySelector( '.tsl-gal__list' );
		const [ prev, next ] = gal.querySelectorAll( '.tsl-gal__arrow' );
		const step = () => list.clientWidth;
		let frame = 0;
		const update = () => {
			cancelAnimationFrame( frame );
			frame = requestAnimationFrame( mark );
			const max = list.scrollWidth - list.clientWidth - 2;
			const at = Math.abs( list.scrollLeft );
			// At an end an arrow is off, not disabled: a disabled button would drop the keyboard's focus, and the arrow keys with it.
			prev.setAttribute( 'aria-disabled', String( at <= 2 ) );
			next.setAttribute( 'aria-disabled', String( at >= max ) );
		};
		// The dots: one for each photo, those on the screen lit. More than ten would run off the sides: a number then.
		const foot = gal.querySelector( '.tsl-gal__foot' );
		const steps = gal.querySelector( '.tsl-gal__steps' );
		let marks = [];
		const shown = () => [ ...list.children ].filter( ( li ) => ! li.hidden && li.offsetWidth );
		const mark = () => {
			if ( ! steps ) {
				return;
			}
			const items = shown();
			const box = list.getBoundingClientRect();
			const seen = items.map( ( li ) => {
				const r = li.getBoundingClientRect();
				return ( Math.min( r.right, box.right ) - Math.max( r.left, box.left ) ) / Math.min( r.width, box.width );
			} );
			const most = Math.max( ...seen );
			const on = items.map( ( li, i ) => i ).filter( ( i ) => seen[ i ] > 0.6 || seen[ i ] === most );
			const all = list.scrollWidth <= list.clientWidth + 2; // nothing to go to
			steps.hidden = all;
			if ( foot ) {
				foot.hidden = all && ! foot.querySelector( '[data-pause]:not([hidden])' );
			}
			if ( items.length > 10 ) {
				const from = on[ 0 ] + 1;
				const to = on[ on.length - 1 ] + 1;
				marks = [];
				steps.textContent = ( to > from ? from + '–' + to : from ) + ' / ' + items.length;
				return;
			}
			if ( marks.length !== items.length ) {
				marks = items.map( ( li, i ) => {
					const dot = document.createElement( 'button' );
					dot.type = 'button';
					dot.className = 'tsl-gal__step';
					dot.setAttribute( 'aria-label', steps.dataset.photo.replace( '%d', i + 1 ) );
					dot.addEventListener( 'click', () => {
						const to = shown()[ i ].getBoundingClientRect();
						const now = list.getBoundingClientRect();
						list.scrollBy( { left: rtl > 0 ? to.left - now.left : to.right - now.right } );
					} );
					return dot;
				} );
				steps.replaceChildren( ...marks );
			}
			marks.forEach( ( dot, i ) => {
				dot.classList.toggle( 'is-on', on.includes( i ) );
				dot.setAttribute( 'aria-current', String( i === on[ 0 ] ) );
			} );
		};
		const off = ( arrow ) => arrow.getAttribute( 'aria-disabled' ) === 'true';
		const go = ( dir, around ) => {
			const max = list.scrollWidth - list.clientWidth - 2;
			if ( dir > 0 && Math.abs( list.scrollLeft ) >= max ) {
				list.scrollTo( { left: 0 } );
			} else if ( dir < 0 && around && Math.abs( list.scrollLeft ) <= 2 ) {
				list.scrollTo( { left: rtl * max } );
			} else {
				list.scrollBy( { left: by( dir * rtl ) } );
			}
		};
		// By whole photos: the one cut at the edge becomes the first one seen, not a page that cuts others.
		const by = ( way ) => {
			const box = list.getBoundingClientRect();
			const rects = [ ...list.children ].filter( ( li ) => ! li.hidden && li.offsetWidth ).map( ( li ) => li.getBoundingClientRect() );
			if ( way > 0 ) {
				const cut = rects.filter( ( r ) => r.right > box.right + 2 ).sort( ( a, b ) => a.left - b.left )[ 0 ];
				return cut && cut.left - box.left > 20 ? cut.left - box.left : step();
			}
			const cut = rects.filter( ( r ) => r.left < box.left - 2 ).sort( ( a, b ) => b.right - a.right )[ 0 ];
			return cut && box.right - cut.right > 20 ? cut.right - box.right : -step();
		};
		// In right-to-left pages the list scrolls the other way.
		const rtl = getComputedStyle( list ).direction === 'rtl' ? -1 : 1;
		// A press on an arrow that is off does nothing. A click made by a script (a layout that moves by itself) goes round.
		prev.addEventListener( 'click', ( e ) => ( off( prev ) ? ! e.isTrusted && go( -1, true ) : go( -1 ) ) );
		next.addEventListener( 'click', ( e ) => ( ! off( next ) || ! e.isTrusted ) && go( 1 ) );
		list.addEventListener( 'scroll', update, { passive: true } );
		// With the mouse, the strip is dragged like with a finger; a drag is not a click on a photo.
		let drag = null;
		let dragged = false;
		list.addEventListener( 'pointerdown', ( e ) => {
			if ( e.pointerType !== 'mouse' || e.button || e.target.closest( 'button, input, select, textarea' ) ) {
				return;
			}
			drag = { x: e.clientX, left: list.scrollLeft, id: e.pointerId };
			dragged = false;
		} );
		list.addEventListener( 'pointermove', ( e ) => {
			if ( ! drag ) {
				return;
			}
			const dx = e.clientX - drag.x;
			if ( ! dragged && Math.abs( dx ) > 6 ) {
				dragged = true;
				Object.assign( list.style, { scrollSnapType: 'none', scrollBehavior: 'auto', cursor: 'grabbing' } );
				try {
					list.setPointerCapture( drag.id );
				} catch ( err ) {}
			}
			if ( dragged ) {
				drag.dx = dx;
				list.scrollLeft = drag.left - dx;
			}
		} );
		const drop = () => {
			if ( drag && dragged ) {
				const first = [ ...list.children ].find( ( li ) => ! li.hidden );
				// Photos as wide as the strip (a slider): a short drag is enough to go to the next one, as with a finger.
				const slides = first && first.offsetWidth >= list.clientWidth * 0.8 && Math.abs( drag.dx || 0 ) > 40;
				const left = slides ? drag.left : list.scrollLeft;
				const way = drag.dx < 0 ? rtl : -rtl;
				list.scrollLeft = left; // at once, from where the drag began or ended
				Object.assign( list.style, { scrollSnapType: '', cursor: '' } );
				list.scrollLeft = left; // from here it settles on a photo
				setTimeout( () => {
					list.style.scrollBehavior = '';
					if ( slides ) {
						go( way );
					}
				} );
			}
			drag = null;
		};
		list.addEventListener( 'pointerup', drop );
		list.addEventListener( 'pointercancel', drop );
		list.addEventListener( 'dragstart', ( e ) => e.preventDefault() );
		gal.addEventListener( 'click', ( e ) => {
			if ( dragged && list.contains( e.target ) ) {
				dragged = false;
				e.preventDefault();
				e.stopImmediatePropagation();
			}
		}, true );
		// The arrow keys, with the focus on a photo or on an arrow.
		gal.addEventListener( 'keydown', ( e ) => {
			if ( ( e.key === 'ArrowLeft' || e.key === 'ArrowRight' ) && e.target.closest( '.tsl-gal__list, .tsl-gal__nav' ) ) {
				e.preventDefault();
				go( ( e.key === 'ArrowLeft' ? -1 : 1 ) * rtl );
			}
		} );
		lasting( gal, window, 'resize', update, { passive: true } );
		gal.addEventListener( 'tsl:filter', update );
		update();

		if ( Number( gal.dataset.autoplay ) > 0 && ! reduceMotion() ) {
			let paused = false;
			let stopped = written( gal );
			const button = gal.querySelector( '[data-pause]' );
			if ( button ) {
				const pauseLabel = button.getAttribute( 'aria-label' );
				button.hidden = false;
				button.addEventListener( 'click', () => {
					stopped = ! stopped;
					button.classList.toggle( 'is-paused', stopped );
					button.setAttribute( 'aria-label', stopped ? button.dataset.play : pauseLabel );
				} );
			}
			const pause = () => ( paused = true );
			const resume = () => ( paused = false );
			if ( gal.dataset.rest !== '0' ) {
				gal.addEventListener( 'mouseenter', pause );
				gal.addEventListener( 'mouseleave', resume );
			}
			gal.addEventListener( 'focusin', () => byTab() && pause() );
			gal.addEventListener( 'focusout', resume );
			// A finger on the photos holds them, and for a moment after it lifts: a touch has no mouseenter, and its
			// pointer events end as soon as the strip scrolls, so the touch itself is followed.
			let held = false;
			let lift = 0;
			gal.addEventListener( 'touchstart', () => {
				clearTimeout( lift );
				held = true;
			}, { passive: true } );
			[ 'touchend', 'touchcancel' ].forEach( ( type ) => gal.addEventListener( type, ( e ) => {
				if ( ! e.touches.length ) {
					clearTimeout( lift );
					lift = setTimeout( () => ( held = false ), 2500 );
				}
			}, { passive: true } ) );
			const tick = setInterval( () => {
				if ( ! gal.isConnected ) {
					clearInterval( tick );
				} else if ( ! paused && ! held && ! stopped && ! document.hidden && ! document.querySelector( 'dialog[open]' ) ) { // not behind an open lightbox
					go( gal.dataset.direction === 'back' ? -1 : 1, true );
				}
			}, Number( gal.dataset.autoplay ) * 1000 );
		}
	} );
} )();
