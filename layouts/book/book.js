/**
 * The Book layout of Taselo Gallery: pages that turn, of photos or of a PDF (Pdf.php). Loaded only on the pages that show it, and
 * in the panel.
 *
 * Other scripts join in before this one: window.taseloGalleryBook = [ ( book ) => ( { … } ) ]. Each is asked once for
 * every book, and may answer with: page( li ) a page is in the book; click( e, li ) a click on a page, true when it is
 * its own; count() other pages are open; shelf, what decides which pages are in the book (see build()).
 */
( function () {
	'use strict';

	const G = window.TaseloGalleryLayouts;
	if ( ! G ) {
		return;
	}
	const t = ( text ) => ( window.taseloI18n || {} )[ text ] || text;

	/** Two fingers sideways on a trackpad: one step at a time. */
	function sideways( gal, step ) {
		let sum = 0;
		let rest = 0;
		gal.addEventListener( 'wheel', ( e ) => {
			if ( Math.abs( e.deltaX ) <= Math.abs( e.deltaY ) || e.ctrlKey ) {
				return; // the page scrolls, or zooms
			}
			e.preventDefault();
			if ( e.timeStamp < rest ) {
				return;
			}
			sum += e.deltaX;
			if ( Math.abs( sum ) > 40 ) {
				step( sum > 0 ? 1 : -1 );
				sum = 0;
				rest = e.timeStamp + 650;
			}
		}, { passive: false } );
	}

	/* Book: pages that turn. A click on a page turns it; the button on each page opens it in the lightbox.
	   On a phone one page at a time. */
	function start( gal ) {
		const view = gal.querySelector( '.tsl-gal__view' );
		const list = gal.querySelector( '.tsl-gal__list' );
		const [ prev, next ] = gal.querySelectorAll( '.tsl-gal__arrow' );
		const shapeNow = () => {
			if ( JSON.parse( gal.dataset.layout || '{}' ).ratio === 'original' ) {
				// The shape of the first photo: the cover.
				const first = own[ 0 ] || list.querySelector( '.tsl-gal__item' );
				return ( first && parseFloat( first.style.getPropertyValue( '--r' ) ) ) || 0.8;
			}
			const v = String( JSON.parse( gal.dataset.layout || '{}' ).ratio || '4/5' ).split( '/' ).map( Number );
			return v.length === 2 && v[ 1 ] ? v[ 0 ] / v[ 1 ] : v[ 0 ] || 0.8;
		};
		let pages = [];
		let at = 0; // leaves turned
		let single = false;
		// In the panel's preview the gallery is drawn again at each change: the book stays open where it was.
		const kept = window.taseloGalleryPart ? ( window.taseloBookAt = window.taseloBookAt || { at: 0 } ) : null;
		// It opens closed, its first page alone on the right, and it ends closed, every page turned, on the left. When
		// the last page is on the right (an odd number of pages) it turns like the others, and its back is white paper.
		// One page at a time (a narrow screen) needs none. A PDF has the pages it has: its last page stays on the right.
		const blank = Object.assign( document.createElement( 'li' ), { className: 'tsl-gal__item tsl-gal__item--blank', inert: true } );
		blank.setAttribute( 'aria-hidden', 'true' );
		blank.append( Object.assign( document.createElement( 'div' ), { className: 'tsl-gal__fig' } ) );
		let own = [];
		/** A window opens in the clothes of the gallery: dark when its words are light. */
		const dress = ( box ) => {
			const c = document.createElement( 'canvas' ).getContext( '2d', { willReadFrequently: true } );
			c.fillStyle = getComputedStyle( gal ).color;
			c.fillRect( 0, 0, 1, 1 );
			const [ red, green, blue ] = c.getImageData( 0, 0, 1, 1 ).data;
			box.classList.toggle( 'is-dark', red * 0.3 + green * 0.59 + blue * 0.11 > 140 );
		};
		let shape = shapeNow();
		const bar = pdfBar();
		// Which pages are open, for who cannot see them: said on the visitor's own turn, not when the book turns by itself.
		const say = Object.assign( document.createElement( 'p' ), { className: 'tsl-gal__said' } );
		say.setAttribute( 'role', 'status' );
		view.after( say );
		const tell = () => {
			const open = own.filter( ( li ) => li.classList.contains( 'is-seen' ) ).map( ( li ) => own.indexOf( li ) + 1 );
			say.textContent = ! open.length ? '' : open.length > 1
				? t( 'Pages %1$s and %2$s of %3$s' ).replace( '%1$s', open[ 0 ] ).replace( '%2$s', open[ 1 ] ).replace( '%3$s', own.length )
				: t( 'Page %1$s of %2$s' ).replace( '%1$s', open[ 0 ] ).replace( '%2$s', own.length );
		};
		/* What add-ons add to this book. */
		const book = {
			gal, view, list, prev, next, blank, kept, bar, say, dress, tell,
			get own() {
				return own;
			},
			get at() {
				return at;
			},
			set at( n ) {
				at = n;
			},
			get shelf() {
				return shelf;
			},
			refocus: () => refocus(),
			build: () => build(),
			lay: () => lay(),
			go: ( ...x ) => go( ...x ),
			end: () => end(),
			/** Other pages take the place of these: the ones near the cover are drawn at once. */
			anew() {
				gal.classList.remove( 'is-drawn' );
				shownAt = 0;
			},
		};
		const extra = [].concat( window.taseloGalleryBook || [] ).map( ( add ) => add( book ) ).filter( Boolean );
		const each = ( what, ...about ) => extra.forEach( ( x ) => x[ what ] && x[ what ]( ...about ) );
		const shelf = ( extra.find( ( x ) => x.shelf ) || {} ).shelf || null;
		/** The pages of one of the PDFs; with one, all of them. */
		const pagesOf = ( n ) => ( shelf || keys.length < 2 ? own : own.filter( ( li ) => li.dataset.book === String( n ) ) );
		const keys = bar ? ( gal.querySelector( '.tsl-gal__pdf' ).dataset.keys || '' ).split( ',' ) : [];
		const paginate = () => {
			pages = own.slice();
			if ( ! bar && ! single && pages.length > 1 && pages.length % 2 === 1 ) {
				pages.push( blank );
				pages[ pages.length - 2 ].after( blank );
			} else {
				blank.remove();
			}
		};
		const leaves = () => ( single ? pages.length : Math.ceil( pages.length / 2 ) );
		const end = () => ( single ? pages.length - 1 : pages.length < 2 ? 0 : bar ? Math.floor( pages.length / 2 ) : leaves() ); // closed, on the left
		const place = () => {
			if ( shelf && ! shelf.isOpen() ) {
				return;
			}
			list.style.height = ''; // measured at its full height, then no taller than its pages
			// Read from right to left (the site's language, or the gallery's choice): the whole book is drawn as in a mirror, and its pages the right way round (CSS).
			gal.classList.toggle( 'is-rtl', getComputedStyle( list ).direction === 'rtl' );
			const w = list.clientWidth;
			const h = list.clientHeight;
			const was = single;
			single = w < 600;
			if ( was !== single ) {
				paginate();
				// From two pages to one, or back (a phone turned, a window made narrower): the same page stays open.
				at = single ? Math.max( 0, 2 * at - 1 ) : Math.floor( ( at + 1 ) / 2 );
			}
			const pw = Math.min( single ? w - 24 : ( w - 24 ) / 2, ( h - 16 ) * shape );
			list.style.setProperty( '--pw', pw + 'px' );
			list.style.setProperty( '--ph', pw / shape + 'px' );
			gal.classList.toggle( 'is-single', single );
			// No taller than its pages: in a narrow column the book does not leave an empty band above and below
			// them, and the buttons of a PDF are right under them.
			list.style.height = pw / shape + 16 + 'px';
			if ( bar ) {
				gal.classList.toggle( 'is-tight', single || ( w - 2 * pw ) / 2 < 56 ); // the arrows would cover the page
				bar.fit();
			}
			at = Math.min( at, end() );
		};
		// Only the pages near the open ones are drawn, and so loaded; the others wait. From one place of the book to
		// another, both are drawn until the pages have turned.
		const leafOf = ( p ) => ( single ? p : Math.floor( p / 2 ) );
		let shownAt = 0;
		let resting = 0;
		const draw = () => {
			const from = shownAt;
			shownAt = at;
			const near = ( p ) => Math.abs( leafOf( p ) - at ) < 3;
			let woken = false;
			pages.forEach( ( li, p ) => {
				if ( near( p ) && li.classList.contains( 'is-far' ) ) {
					li.classList.remove( 'is-far' );
					woken = true;
				}
			} );
			if ( woken && from !== at ) {
				list.getBoundingClientRect(); // they turn from where they were
			}
			clearTimeout( resting );
			const rest = () => pages.forEach( ( li, p ) => li.classList.toggle( 'is-far', ! near( p ) ) );
			if ( from === at && pages[ 0 ] && ! gal.classList.contains( 'is-drawn' ) ) {
				gal.classList.add( 'is-drawn' );
				rest(); // at once: what is drawn, even for a moment, is loaded
			} else {
				resting = setTimeout( rest, 1100 );
			}
		};
		const lay = () => {
			if ( shelf && ! shelf.isOpen() ) {
				return;
			}
			const n = leaves();
			draw();
			pages.forEach( ( li, p ) => {
				const leaf = single ? p : Math.floor( p / 2 );
				const back = ! single && p % 2 === 1;
				const turned = leaf < at;
				const z = ( turned ? leaf : n - leaf ) * 0.5;
				const turn = turned ? ( single ? -112 : -180 ) : 0;
				li.style.transform = 'translateZ(' + z + 'px) rotateY(' + turn + 'deg)' + ( back ? ' translateX(50%) rotateY(180deg) translateX(-50%)' : '' );
				const seen = single ? leaf === at : ( back ? leaf === at - 1 : leaf === at );
				const page = ! seen && li.querySelector( '.tsl-sound.is-playing' );
				if ( page ) {
					page.taseloSound.stop(); // its page is turned: the sound stops with it
				}
				if ( ! seen ) {
					li.querySelectorAll( '.tsl-gal__player' ).forEach( ( x ) => x.remove() ); // and a video started in it
				}
				li.inert = ! seen;
				li.classList.toggle( 'is-seen', seen );
				li.classList.toggle( 'is-left', back );
				// A side turned away from the reader is hidden, halfway through the turn (CSS): Safari would show it,
				// mirrored, whatever backface-visibility says.
				li.style.visibility = ( single ? ! turned : turned ? back : ! back ) ? '' : 'hidden';
				li.classList.toggle( 'is-turned', turned );
				li.style.zIndex = String( Math.round( z * 2 ) + 1 ); // the same order where depth is not drawn (Safari without 3D layers)
			} );
			prev.disabled = at <= 0;
			next.disabled = at >= end();
			// Closed, on its cover or on its last page, the book stands in the middle, as a real one; open, its two
			// pages are in the middle.
			gal.classList.toggle( 'is-closed-front', ! single && at <= 0 );
			gal.classList.toggle( 'is-closed-back', ! single && at > 0 && at >= leaves() );
			if ( kept ) {
				kept.at = at;
			}
			if ( bar ) {
				bar.count();
			}
		};
		/** The page the keyboard was on is turned and cannot have the focus: it goes to the first page open now. */
		let refocusing = 0;
		const refocus = () => {
			if ( document.activeElement && document.activeElement.closest( '.is-seen' ) ) {
				return;
			}
			const first = own.find( ( li ) => li.classList.contains( 'is-seen' ) );
			const link = first && first.querySelector( 'a[href], button:not([hidden])' );
			if ( link ) {
				link.focus( { preventScroll: true } );
				// The side of a page that is turning shows halfway through: until then it takes no focus.
				clearTimeout( refocusing );
				refocusing = setTimeout( () => {
					const on = document.activeElement;
					if ( ! on || on === document.body || on.closest( '.tsl-gal__item:not(.is-seen)' ) ) {
						link.focus( { preventScroll: true } );
					}
				}, 560 );
			}
		};
		/** Turn one leaf (1, -1); by itself, when the book turns without the visitor. */
		const go = ( d, alone ) => {
			if ( shelf && ( ! shelf.isOpen() || shelf.moving() ) ) {
				return;
			}
			const was = list.contains( document.activeElement );
			at = Math.max( 0, Math.min( end(), at + d ) );
			lay();
			if ( was ) {
				refocus();
			}
			if ( alone ) {
				say.textContent = '';
			} else {
				tell();
			}
		};
		// Open at the page of this photo (the panel's preview, when a photo is chosen there).
		gal.taseloShow = ( li ) => {
			if ( shelf && shelf.of( li ) !== null && ! shelf.isOpen( li ) ) {
				shelf.open( shelf.of( li ), true );
			}
			const p = pages.indexOf( li );
			if ( p < 0 || li.classList.contains( 'is-seen' ) ) {
				return;
			}
			at = Math.max( 0, Math.min( end(), single ? p : Math.floor( p / 2 ) + ( p % 2 ) ) );
			lay();
		};
		const build = ( e ) => {
			const all = [ ...list.children ].filter( ( li ) => li !== blank );
			if ( shelf ) {
				shelf.share( all, !! ( e && e.type ) );
				if ( ! shelf.isOpen() ) {
					if ( kept && kept.book !== undefined && shelf.has( kept.book ) ) {
						shelf.open( kept.book, true, kept.at );
					}
					return;
				}
			}
			own = all.filter( ( li ) => ! li.hidden );
			shape = shapeNow();
			paginate();
			own.forEach( ( li ) => {
				const fig = li.querySelector( '.tsl-gal__fig' );
				const link = fig && fig.querySelector( 'a.tsl-gal__link, a.tsl-gal__open' );
				if ( link && ! fig.querySelector( '.tsl-gal__zoom' ) ) {
					const b = Object.assign( document.createElement( 'button' ), { type: 'button', className: 'tsl-gal__zoom', innerHTML: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 4h6v6M10 20H4v-6M20 4l-7 7M4 20l7-7"/></svg>' } );
					b.setAttribute( 'aria-label', t( 'Open in the lightbox' ) );
					b.addEventListener( 'click', () => link.click() );
					fig.append( b );
				}
				const img = li.querySelector( 'img.tsl-gal__img' );
				if ( img ) {
					img.draggable = false;
				}
				each( 'page', li );
			} );
			at = 0;
			place();
			if ( kept && kept.at && ( ! shelf || kept.book === shelf.book() ) ) {
				at = Math.min( kept.at, end() );
				list.classList.add( 'is-quick' ); // there at once, no pages turning
				requestAnimationFrame( () => requestAnimationFrame( () => list.classList.remove( 'is-quick' ) ) );
			}
			lay();
		};
		prev.addEventListener( 'click', () => go( -1 ) );
		next.addEventListener( 'click', () => go( 1 ) );
		gal.addEventListener( 'keydown', ( e ) => {
			if ( ( e.key === 'ArrowLeft' || e.key === 'ArrowRight' ) && e.target.closest( '.tsl-gal__view, .tsl-gal__nav, .tsl-gal__pdf' ) ) {
				e.preventDefault();
				go( ( e.key === 'ArrowRight' ) === ( getComputedStyle( list ).direction !== 'rtl' ) ? 1 : -1 );
			}
		} );
		sideways( gal, ( way ) => go( ( way > 0 ) === ( getComputedStyle( list ).direction !== 'rtl' ) ? 1 : -1 ) );
		// A click on the page turns it. The keyboard and the button open the photo.
		let swiped = false; // the click that ends a drag turns nothing more
		gal.addEventListener( 'click', ( e ) => {
			const li = e.target.closest( '.tsl-gal__item' );
			if ( swiped && li ) {
				swiped = false;
				e.preventDefault();
				e.stopImmediatePropagation();
				return;
			}
			if ( li && extra.some( ( x ) => x.click && x.click( e, li ) ) ) {
				return;
			}
			if ( ! li || ! list.contains( li ) || e.target.closest( '.tsl-gal__zoom, input, .tsl-sound__bar' ) || ! e.detail ) {
				return;
			}
			e.preventDefault();
			e.stopImmediatePropagation();
			go( li.classList.contains( 'is-left' ) ? -1 : 1 );
		}, true );
		// A drag turns the page, with a finger and with the mouse.
		let x = null;
		list.addEventListener( 'pointerdown', ( e ) => ( x = e.button ? null : e.clientX ) );
		list.addEventListener( 'pointerup', ( e ) => {
			if ( x !== null && Math.abs( e.clientX - x ) > 50 ) {
				swiped = true;
				setTimeout( () => ( swiped = false ), 400 );
				go( ( e.clientX < x ) === ( getComputedStyle( list ).direction !== 'rtl' ) ? 1 : -1 );
			}
			x = null;
		} );
		list.addEventListener( 'dragstart', ( e ) => e.preventDefault() );
		const watch = window.ResizeObserver ? new ResizeObserver( () => {
			place();
			lay();
		} ) : null;
		if ( watch ) {
			watch.observe( view );
		}
		gal.addEventListener( 'tsl:filter', build );
		gal.classList.add( 'is-book' );
		build();
		gal.taseloFront = {
			front( li ) {
				if ( shelf && ! shelf.isOpen( li ) ) {
					return; // the lightbox, opened from a link to one photo, while the books are closed
				}
				const p = pages.indexOf( li );
				if ( p >= 0 ) {
					at = single ? p : Math.floor( ( p + 1 ) / 2 );
					list.classList.add( 'is-quick' );
					lay();
					requestAnimationFrame( () => list.classList.remove( 'is-quick' ) );
				}
			},
		};

		/* A link to a book, at one of its pages: #book-12-5 is page 5 of the book called 12 (Pdf.php). */
		let last = ''; // the link followed last: the lightbox leaves it and comes back to it when it closes
		const follow = ( quick ) => {
			const m = /^#book-(\d+)(?:-(\d+))?$/.exec( location.hash );
			const book = m ? keys.indexOf( m[ 1 ] ) : -1;
			// The same book twice in a page: the first one opens.
			const twin = m && [ ...document.querySelectorAll( '.tsl-gal__pdf' ) ].find( ( x ) => ( x.dataset.keys || '' ).split( ',' ).includes( m[ 1 ] ) );
			if ( book < 0 || ! gal.contains( twin ) || ( shelf && ( shelf.moving() || ! shelf.has( String( book ) ) ) ) ) {
				return;
			}
			last = location.hash;
			const turn = () => {
				const mine = pagesOf( book );
				const li = mine[ Math.max( 1, Math.min( mine.length, Number( m[ 2 ] ) || 1 ) ) - 1 ];
				if ( quick ) {
					list.classList.add( 'is-quick' );
					requestAnimationFrame( () => requestAnimationFrame( () => list.classList.remove( 'is-quick' ) ) );
				}
				if ( li ) {
					gal.taseloShow( li );
					if ( ! quick ) {
						tell();
					}
				}
			};
			const before = shelf ? shelf.book() : null;
			if ( shelf ) {
				shelf.open( String( book ), quick );
			}
			if ( ! shelf || before === String( book ) || quick ) {
				turn();
			} else {
				setTimeout( turn, 800 ); // it has come forward
			}
			const see = ( how ) => {
				const r = gal.getBoundingClientRect();
				if ( r.top < 0 || r.top > innerHeight * 0.4 ) {
					gal.scrollIntoView( { behavior: how, block: 'start' } );
				}
			};
			if ( quick ) {
				// What comes late above the book moves it, until the page is whole: it is looked for again, unless the visitor has gone elsewhere.
				let gone = false;
				const away = () => ( gone = true );
				[ 'wheel', 'touchstart', 'keydown', 'pointerdown' ].forEach( ( x ) => addEventListener( x, away, { once: true, passive: true } ) );
				requestAnimationFrame( () => see( 'instant' ) );
				if ( document.readyState !== 'complete' ) {
					addEventListener( 'load', () => requestAnimationFrame( () => ! gone && see( 'instant' ) ), { once: true } );
				}
			} else if ( ! shelf || before !== null ) {
				see( matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth' );
			}
		};
		if ( bar && ! kept ) {
			follow( true );
			addEventListener( 'hashchange', () => gal.isConnected && location.hash !== last && ! document.querySelector( 'dialog.tsl-lightbox' ) && follow() );
			// A link followed already, chosen again: the address does not change.
			document.addEventListener( 'click', ( e ) => {
				const a = e.target.closest && e.target.closest( 'a[href*="#book-"]' );
				if ( a && gal.isConnected && a.href === location.href ) {
					follow();
				}
			} );
		}

		/* The buttons under a book made from a PDF (Pdf.php): all its pages, where it is open, the full screen. */
		function pdfBar() {
			const node = gal.querySelector( '.tsl-gal__pdf' );
			if ( ! node ) {
				return null;
			}
			view.after( node );
			const svg = ( d ) => '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="' + d + '"/></svg>';
			const make = ( label, d, act ) => {
				const b = Object.assign( document.createElement( 'button' ), { type: 'button', className: 'tsl-gal__pdf-btn', innerHTML: svg( d ) } );
				b.dataset.tool = 'book'; // as the arrows, in the panel's preview
				const name = ( text ) => {
					b.setAttribute( 'aria-label', text );
					b.title = text;
				};
				name( label );
				b.addEventListener( 'click', act );
				return Object.assign( b, { taseloName: name } );
			};
			const seen = () => own.filter( ( li ) => li.classList.contains( 'is-seen' ) );
			const where = Object.assign( document.createElement( 'span' ), { className: 'tsl-gal__pdf-n' } );
			const OPEN = 'M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5';
			const SHUT = 'M9 4v5H4M15 4v5h5M9 20v-5H4M15 20v-5h5';
			const canFill = () => ! single && !! gal.requestFullscreen && document.fullscreenEnabled;
			const isFull = () => document.fullscreenElement === gal;
			// On a computer the book fills the screen; on a phone the page opens in the lightbox, where two fingers enlarge it.
			const full = make( t( 'Full screen' ), OPEN, () => {
				if ( isFull() ) {
					document.exitFullscreen();
				} else if ( canFill() ) {
					gal.requestFullscreen().catch( () => {} );
				} else {
					const page = seen()[ 0 ];
					const link = page && page.querySelector( 'a.tsl-gal__link, a.tsl-gal__open' );
					if ( link ) {
						link.click();
					}
				}
			} );
			const fit = () => {
				const lens = ! canFill() && ! isFull();
				const page = own[ 0 ];
				full.hidden = lens && !! page && ! page.querySelector( 'a.tsl-gal__link, a.tsl-gal__open' );
				full.taseloName( t( isFull() ? 'Leave full screen' : lens ? 'Enlarge the page' : 'Full screen' ) );
				full.innerHTML = svg( isFull() ? SHUT : OPEN );
			};
			gal.addEventListener( 'fullscreenchange', fit );
			const index = make( t( 'All the pages' ), 'M4 5h6v6H4zM14 5h6v6h-6zM4 15h6v4H4zM14 15h6v4h-6z', () => {
				const box = Object.assign( document.createElement( 'dialog' ), { className: 'tsl-gal__index' } );
				box.dataset.tool = 'book';
				box.setAttribute( 'aria-label', t( 'All the pages' ) );
				const shut = Object.assign( document.createElement( 'button' ), { type: 'button', className: 'tsl-gal__index-x', innerHTML: svg( 'M6 6l12 12M18 6L6 18' ) } );
				shut.setAttribute( 'aria-label', t( 'Close' ) );
				const grid = Object.assign( document.createElement( 'div' ), { className: 'tsl-gal__index-grid' } );
				let mark = null;
				own.forEach( ( li, i ) => {
					const img = li.querySelector( 'img.tsl-gal__img' );
					const b = Object.assign( document.createElement( 'button' ), { type: 'button', className: 'tsl-gal__index-page' } );
					b.setAttribute( 'aria-label', t( 'Page %1$s of %2$s' ).replace( '%1$s', i + 1 ).replace( '%2$s', own.length ) );
					if ( img ) {
						const small = Object.assign( document.createElement( 'img' ), { alt: '', loading: 'lazy', decoding: 'async' } );
						small.width = img.getAttribute( 'width' ) || 3;
						small.height = img.getAttribute( 'height' ) || 4;
						small.sizes = '140px';
						small.srcset = img.getAttribute( 'srcset' ) || '';
						small.src = img.getAttribute( 'src' );
						b.append( small );
					}
					b.append( Object.assign( document.createElement( 'span' ), { textContent: String( i + 1 ) } ) );
					if ( li.classList.contains( 'is-seen' ) ) {
						b.setAttribute( 'aria-current', 'page' );
						mark = mark || b;
					}
					b.addEventListener( 'click', () => {
						box.close();
						gal.taseloShow( li );
						tell();
					} );
					grid.append( b );
				} );
				shut.addEventListener( 'click', () => box.close() );
				box.addEventListener( 'click', ( e ) => e.target === box && box.close() );
				box.addEventListener( 'keydown', ( e ) => e.stopPropagation() );
				box.addEventListener( 'close', () => box.remove() );
				box.append( shut, grid );
				dress( box );
				gal.append( box );
				box.showModal();
				if ( mark ) {
					mark.focus( { preventScroll: true } );
					// Not scrollIntoView(): it would move the page behind too.
					box.scrollTop += mark.getBoundingClientRect().top - box.getBoundingClientRect().top - ( box.clientHeight - mark.offsetHeight ) / 2;
				}
			} );
			const back = make( prev.getAttribute( 'aria-label' ), 'M15 5l-7 7 7 7', () => go( -1 ) );
			const on = make( next.getAttribute( 'aria-label' ), 'M9 5l7 7-7 7', () => go( 1 ) );
			back.classList.add( 'tsl-gal__pdf-turn' );
			on.classList.add( 'tsl-gal__pdf-turn' );
			// The link to this page. The gallery that has no "Link to each photo" has none.
			let light = {};
			try {
				light = JSON.parse( gal.dataset.lightbox || '{}' );
			} catch ( e ) {}
			const sheet = !! navigator.share && matchMedia( '(pointer: coarse)' ).matches;
			const SEND = 'M12 15V4M8 8l4-4 4 4M7 12H5.5v8h13v-8H17';
			const CHAIN = 'M10 14a4 4 0 0 0 6 .4l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-6-.4l-3 3a4 4 0 0 0 5.7 5.7l1-1';
			let noting = 0;
			const note = ( text, done ) => {
				clearTimeout( noting );
				where.textContent = text;
				say.textContent = text;
				link.innerHTML = svg( done ? 'M5 12.5l4.5 4.5L19 7.5' : sheet ? SEND : CHAIN );
				noting = setTimeout( () => {
					link.innerHTML = svg( sheet ? SEND : CHAIN );
					noting = 0;
					count();
				}, 2200 );
			};
			const link = light.share === false || ! node.dataset.keys ? null : make( t( sheet ? 'Share this page' : 'Copy the link to this page' ), sheet ? SEND : CHAIN, async () => {
				if ( kept ) {
					note( t( 'The link is on your site' ) ); // in the panel the page has not its address
					return;
				}
				const page = seen()[ 0 ];
				const photo = page && page.querySelector( 'a[data-id]' );
				const n = Number( shelf ? shelf.book() : ( page && page.dataset.book ) || 0 );
				// In an album the gallery has an address of its own: the page opens as its photos do.
				const url = location.href.split( '#' )[ 0 ] + ( gal.closest( '.tsl-album' ) && photo ? '#photo-' + photo.dataset.id : '#book-' + keys[ n ] + '-' + ( pagesOf( n ).indexOf( page ) + 1 || 1 ) );
				if ( sheet ) {
					try {
						await navigator.share( { title: document.title, url } );
						return;
					} catch ( e ) {
						if ( e.name === 'AbortError' ) {
							return; // closed without sharing
						}
					}
				}
				let done = false;
				try {
					await navigator.clipboard.writeText( url );
					done = true;
				} catch ( e ) {
					// Older browsers and pages without https.
					const field = Object.assign( document.createElement( 'input' ), { value: url } );
					gal.append( field );
					field.select();
					try {
						done = document.execCommand( 'copy' );
					} catch ( err ) {}
					field.remove();
					link.focus( { preventScroll: true } );
				}
				if ( done ) {
					note( t( 'Link copied' ), true );
				} else {
					window.prompt( t( 'Copy the link to this page' ), url );
				}
			} );
			node.prepend( ...[ index, back, where, on, link, full ].filter( Boolean ) );
			node.querySelectorAll( 'a' ).forEach( ( a ) => ( a.title = a.textContent ) );
			const count = () => {
				each( 'count' );
				const open = seen().map( ( li ) => own.indexOf( li ) + 1 );
				// Not disabled while the keyboard is on it: the focus would be lost.
				back.setAttribute( 'aria-disabled', String( at <= 0 ) );
				on.setAttribute( 'aria-disabled', String( at >= end() ) );
				if ( noting ) {
					clearTimeout( noting ); // a page turned
					noting = 0;
					link.innerHTML = svg( sheet ? SEND : CHAIN );
				}
				where.textContent = open.join( '–' ) + ' / ' + own.length;
			};
			return { fit, count, tool: ( b ) => index.after( b ) };
		}
	}

	G.layout( 'book', ( self, gal ) => start( gal ) );
} )();
