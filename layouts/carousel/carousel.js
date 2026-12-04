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
		const update = () => {
			const max = list.scrollWidth - list.clientWidth - 2;
			const at = Math.abs( list.scrollLeft );
			prev.disabled = at <= 2;
			next.disabled = at >= max;
		};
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
		prev.addEventListener( 'click', () => go( -1 ) );
		next.addEventListener( 'click', () => go( 1 ) );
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
			const tick = setInterval( () => {
				if ( ! gal.isConnected ) {
					clearInterval( tick );
				} else if ( ! paused && ! stopped && ! document.hidden ) {
					go( gal.dataset.direction === 'back' ? -1 : 1, true );
				}
			}, Number( gal.dataset.autoplay ) * 1000 );
		}
	} );
} )();
