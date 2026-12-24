/**
 * <tsl-gallery> — behaviour for taselo.gallery, on the shared Taselo engine.
 *
 * The server HTML is complete (responsive srcset, lazy loading, captions). The script adds:
 *  - lightbox (shared Taselo lightbox), also opened by a link to one photo (#photo-12)
 *  - one cover for the whole gallery: the lightbox gets the photos from a <template>, then in parts
 *  - the script of the gallery's layout (layouts/<key>/<key>.js), started by its name
 *  - "Show more" moves the focus to the first new photo (it opens without JavaScript too)
 *  - images fade in once loaded
 *  - an album shows its covers, then the gallery chosen, each at its own address (#album-…)
 * In the universal widget (no server HTML) it renders a grid from the JSON data.
 *
 * Other scripts join in before this one: window.taseloGallery = [ ( kit ) => ( { … } ) ], each with any
 * of these (self = the element; kit = what this file shares):
 *   page( self )             every gallery of the element is wired
 *   gal( self, gal )         one gallery is wired
 *   arrive( self, gal, box ) tiles have just arrived
 *   waits( link )            whether a photo must wait for a script still on its way
 *   play( self, link )       plays a video in its own way: true when it does
 *   item( self, it, a, fig ) more about one item of the lightbox
 *   bar( self, gal, bar )    a bar of filters of its own: { choose( chosen, id ), inside( tags, chosen ), wire( run ) }
 *   pages( self, kit )       another way through a large gallery: { fill, click, page, whole }
 */
( function () {
	'use strict';

	/* The lightbox comes when it is wanted: the pointer on a photo, a finger, the keyboard.
	   The page does not wait for it, and pages where nobody opens a photo never load it. */
	let loading = null;
	const lightbox = () => {
		if ( window.TaseloLightbox ) {
			return Promise.resolve();
		}
		if ( ! loading ) {
			loading = new Promise( ( done, fail ) => {
				if ( ! window.taseloLightboxSrc ) {
					fail();
					return;
				}
				document.head.append( Object.assign( document.createElement( 'script' ), { src: window.taseloLightboxSrc, onload: done, onerror: () => {
					loading = null;
					fail();
				} } ) );
			} );
		}
		return loading;
	};
	window.taseloLightboxLoad = lightbox;

	/* Protected photos: no menu to save them and no dragging them away. It stops most visitors, not all. */
	const guard = ( e ) => e.target.closest && e.target.closest( '.tsl-gal--protect' ) && ( e.type === 'dragstart' || e.target.closest( 'img, video, canvas, picture, .tsl-gal__fig' ) ) && e.preventDefault();
	[ 'contextmenu', 'dragstart' ].forEach( ( type ) => document.addEventListener( type, guard ) );
	const soon = ( e ) => e.target.closest && e.target.closest( '.tsl-gal a' ) && lightbox().catch( () => {} );
	[ 'pointerover', 'focusin', 'touchstart' ].forEach( ( type ) => document.addEventListener( type, soon, { passive: true, capture: true } ) );

	if ( ! window.TaseloElement || customElements.get( 'tsl-gallery' ) ) {
		return;
	}
	const esc = window.TaseloElement.escape;
	// In the Elementor editor a click chooses the widget: nothing opens.
	/* The focus stops what moves only when it comes with the Tab key: when the lightbox closes, it goes on. */
	let tabbed = 0;
	document.addEventListener( 'keydown', ( e ) => {
		if ( e.key === 'Tab' ) {
			tabbed = Date.now();
		}
	}, true );
	const byTab = () => Date.now() - tabbed < 200;

	/** In the block editor what moves stays still: the same look, without distracting who writes. */
	const written = ( gal ) => !! gal.closest( '.block-editor-block-list__block' );
	const editing = () => !! ( window.elementorFrontend && window.elementorFrontend.isEditMode && window.elementorFrontend.isEditMode() );
	const reduceMotion = () => window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

	/** A listener on the window or the page that ends with its gallery: the panel's preview makes new galleries all the time. */
	const lasting = ( gal, target, type, fn, opts ) => {
		const run = ( e ) => ( gal.isConnected ? fn( e ) : target.removeEventListener( type, run, opts ) );
		target.addEventListener( type, run, opts );
	};

	const kit = { byTab, written, editing, reduceMotion, lasting };

	/**
	 * When photos appear: each photo plays the gallery's way once, for the time chosen, as it comes into view.
	 * Photos already in view play at once, those of one row a moment after each other. A photo is only held
	 * back once this script has it in hand, so without it (or for who prefers less motion) photos are simply there.
	 */
	function enter( gal, box ) {
		if ( ! /\btsl-gal--enter-/.test( gal.className ) || reduceMotion() || ! ( 'IntersectionObserver' in window ) ) {
			return;
		}
		// With the scroll, CSS does it all where it can.
		if ( gal.classList.contains( 'tsl-gal--enter-scroll' ) && window.CSS && CSS.supports( 'animation-timeline: view()' ) ) {
			return;
		}
		const figs = [ ...box.querySelectorAll( '.tsl-gal__fig' ) ].filter( ( fig ) => ! fig.dataset.entered && fig.closest( '.tsl-gal' ) === gal );
		if ( ! figs.length ) {
			return;
		}
		const done = ( fig ) => fig.classList.remove( 'is-waiting', 'is-in' );
		const seen = gal.taseloSeen || ( gal.taseloSeen = new IntersectionObserver( ( entries ) => {
			let n = 0;
			entries.filter( ( e ) => e.isIntersecting ).forEach( ( e ) => {
				const fig = e.target.taseloFig || e.target;
				seen.unobserve( e.target );
				// Those seen together go one a moment after the other. The wait is kept here: a held animation whose
				// delay changes jumps to its end in Chromium, and the photo would simply be there.
				const wait = Math.min( n++, 5 ) * 70;
				// Its own way only: a video or a layout may move things of their own inside it.
				const end = ( ev ) => /^tsl-gal-(enter|focus|develop|wipe|aperture)/.test( ev.animationName ) && ( fig.removeEventListener( 'animationend', end ), done( fig ) );
				fig.addEventListener( 'animationend', end );
				setTimeout( () => done( fig ), 2500 + wait ); // in case it was hidden on the way and never ended
				setTimeout( () => fig.classList.add( 'is-in' ), wait );
			} );
		}, { rootMargin: '0px 0px -6% 0px', threshold: 0.12 } ) );
		figs.forEach( ( fig ) => {
			fig.dataset.entered = '1';
			fig.classList.add( 'is-waiting' );
			// Its place is watched, not the photo: one that waits lower, smaller or lying back is already in view.
			const place = fig.parentElement || fig;
			place.taseloFig = fig;
			seen.observe( place );
		} );
	}

	/* Album: covers first, then the chosen gallery. Each gallery has its own address
	   (#album-…), so Back and shared links work; without JavaScript CSS does the same. */
	function wireAlbum( album ) {
		album.classList.add( 'is-js' );
		const covers = album.querySelector( '.tsl-album__covers' );
		const galleries = [ ...album.querySelectorAll( '.tsl-album__gallery' ) ];
		let first = true;
		const show = ( focus ) => {
			const id = location.hash.slice( 1 );
			const photo = /^photo-\d+$/.test( id ) && album.querySelector( 'a[data-id="' + id.slice( 6 ) + '"]' );
			const on = galleries.find( ( g ) => g.id === id || ( photo && g.contains( photo ) ) );
			const swap = () => {
				galleries.forEach( ( g ) => g.classList.toggle( 'is-open', g === on ) );
				covers.hidden = !! on;
				if ( focus ) {
					( on || covers ).focus( { preventScroll: true } );
					album.scrollIntoView( { block: 'nearest', behavior: reduceMotion() ? 'auto' : 'smooth' } );
				}
			};
			// Covers and gallery fade one into the other (also with Back), where movement is welcome: not on arrival, not when nothing changes.
			const soft = ! first && ! reduceMotion() && ! document.hidden && galleries.some( ( g ) => g.classList.contains( 'is-open' ) !== ( g === on ) );
			first = false;
			if ( soft && document.startViewTransition ) {
				const going = document.startViewTransition( swap );
				// A fade the browser gives up (the tab goes away, another one starts) is not an error: the swap has happened all the same.
				[ going.ready, going.finished ].forEach( ( p ) => p && p.catch( () => {} ) );
			} else {
				swap();
				if ( soft ) {
					album.classList.remove( 'is-swapped' );
					void album.offsetWidth; // the fade starts again
					album.classList.add( 'is-swapped' );
				}
			}
		};
		album.addEventListener( 'click', ( e ) => {
			const a = e.target.closest( 'a.tsl-gal__cover, a.tsl-album__back' );
			if ( ! a || e.metaKey || e.ctrlKey || e.shiftKey ) {
				return;
			}
			e.preventDefault();
			try {
				// What other scripts keep there stays: without its own mark WordPress reloads the page on Back.
				history.pushState( Object.assign( {}, history.state, { taseloAlbum: 1 } ), '', a.matches( '.tsl-album__back' ) ? location.pathname + location.search : a.getAttribute( 'href' ) );
			} catch ( err ) {}
			show( true );
		} );
		[ 'popstate', 'hashchange' ].forEach( ( type ) => lasting( album, window, type, () => ! document.querySelector( 'dialog.tsl-lightbox' ) && show() ) );
		show();
	}

	/* The layouts with a script of their own (layouts/<key>/<key>.js) start here, each by its name. */
	const started = new Map();
	const waiting = new Map();
	const startLayout = ( self, gal ) => {
		// By its classes: its layout (tsl-gal--curtains), and the Carousel for those that go sideways as it does.
		const names = [ ...gal.classList ].filter( ( c ) => c.startsWith( 'tsl-gal--' ) ).map( ( c ) => c.slice( 9 ) );
		names.forEach( ( name ) => {
			if ( started.has( name ) ) {
				started.get( name )( self, gal );
			} else {
				waiting.set( name, ( waiting.get( name ) || [] ).filter( ( [ , g ] ) => g.isConnected ).concat( [ [ self, gal ] ] ) );
			}
		} );
	};
	window.TaseloGalleryLayouts = {
		kit,
		layout( name, start ) {
			started.set( name, start );
			( waiting.get( name ) || [] ).forEach( ( [ self, gal ] ) => gal.isConnected && start( self, gal ) );
			waiting.delete( name );
		},
	};
	const adds = [].concat( window.taseloGallery || [] ).map( ( add ) => add( kit ) );
	/** Everyone is asked, until someone answers. */
	const ask = ( what, ...about ) => {
		for ( const x of adds ) {
			const said = x[ what ] ? x[ what ]( ...about ) : null;
			if ( said ) {
				return said;
			}
		}
		return null;
	};

	/* A large gallery by page number: each number shows its photos in place of the others. */
	function numbered( { gal, set, view, state, nav, get, run, take, leave, draft } ) {
		const numbers = ( at ) => {
			const last = Math.ceil( state.total / set.per );
			const n = nav();
			if ( ! n ) {
				return;
			}
			n.hidden = last < 2;
			const word = ( n.querySelector( '.screen-reader-text' ) || {} ).textContent || '';
			let prev = 0;
			n.replaceChildren( ...[ ...new Set( [ 1, at - 1, at, at + 1, last ] ) ].filter( ( x ) => x >= 1 && x <= last ).flatMap( ( x ) => {
				const a = Object.assign( document.createElement( 'a' ), { className: 'tsl-gal__page', href: '#' } );
				a.dataset.page = x;
				const hidden = Object.assign( document.createElement( 'span' ), { className: 'screen-reader-text', textContent: word } );
				a.append( hidden, String( x ) );
				if ( x === at ) {
					a.setAttribute( 'aria-current', 'page' );
				}
				const dots = prev && x > prev + 1 ? [ Object.assign( document.createElement( 'span' ), { textContent: '…', ariaHidden: 'true' } ) ] : [];
				prev = x;
				return dots.concat( a );
			} ) );
		};
		const page = ( n ) => run( async () => {
			take( await get( ( n - 1 ) * set.per ), true );
			numbers( n );
		} );
		const click = ( num ) => {
			page( Number( num.dataset.page ) ).then( () => {
				const top = gal.getBoundingClientRect().top;
				const behavior = reduceMotion() ? 'auto' : 'smooth';
				if ( top < 0 || top > window.innerHeight ) {
					// In the panel only the preview scrolls, not the panel around it.
					draft ? window.scrollBy( { top: top - 24, behavior } ) : gal.scrollIntoView( { block: 'start', behavior } );
				}
				const now = view.querySelector( '[aria-current="page"]' );
				if ( now ) {
					now.focus( { preventScroll: true } );
				}
			} ).catch( () => leave( num ) );
		};
		return { click, page: numbers, whole: true };
	}

	/* Words in a tile that does not grow with them (a shape, a card, a cover): when they do not fit, their letters
	   get smaller, a pixel at a time, down to 11 px, so nothing is cut. Again whenever the tile changes size. */
	const MIN_WORDS = 11;
	function fitWords( where ) {
		const boxes = [ ...where.querySelectorAll( '.tsl-gal__note-in' ) ];
		if ( ! boxes.length ) {
			return;
		}
		const room = ( box ) => box.parentElement; // the tile, or the layer over a cover: both hold the words' place
		// Where the last line ends, in the tile; or more lines than the room a shape gives them.
		const over = ( box ) => {
			const last = box.lastElementChild;
			return !! last && ( last.offsetTop + last.offsetHeight > room( box ).clientHeight + 1 || box.scrollHeight > box.clientHeight + 1 || box.scrollWidth > box.clientWidth + 1 );
		};
		const fit = ( box ) => {
			box.style.fontSize = '';
			box.classList.remove( 'is-short' );
			let size = parseFloat( getComputedStyle( box ).fontSize );
			while ( size > MIN_WORDS && over( box ) ) {
				size -= 1;
				box.style.fontSize = size + 'px';
			}
			// Still too much: the title and the button stay, the longer text goes.
			if ( over( box ) && box.querySelector( '.tsl-gal__note-text' ) && box.childElementCount > 1 ) {
				box.classList.add( 'is-short' );
			}
		};
		boxes.forEach( fit );
		if ( window.ResizeObserver ) {
			let wait = 0;
			const again = new Set();
			const watch = new ResizeObserver( ( list ) => {
				list.forEach( ( e ) => again.add( e.target.querySelector( '.tsl-gal__note-in' ) ) );
				cancelAnimationFrame( wait );
				wait = requestAnimationFrame( () => {
					again.forEach( ( box ) => box && box.isConnected && fit( box ) );
					again.clear();
				} );
			} );
			boxes.forEach( ( box ) => watch.observe( room( box ) ) );
		}
	}

	/* A text whose title takes the font of the site's headings: the theme says it on its h2, so a hidden one is asked once. */
	function headingFont( gal ) {
		if ( document.documentElement.style.getPropertyValue( '--tsl-heading-font' ) || ! gal.querySelector( '.tsl-gal__note--head' ) ) {
			return;
		}
		const h2 = Object.assign( document.createElement( 'h2' ), { hidden: true } );
		gal.parentNode.insertBefore( h2, gal );
		h2.hidden = false;
		h2.style.cssText = 'position:absolute;visibility:hidden;margin:0';
		document.documentElement.style.setProperty( '--tsl-heading-font', getComputedStyle( h2 ).fontFamily );
		h2.remove();
	}

	class TaseloGallery extends window.TaseloElement {
		load( envelope ) {
			// A shortcode inside a paragraph: the browser ends the paragraph there, and leaves the gallery after it.
			const after = this.querySelector( '.tsl-body' ) || ! this.closest( 'p' ) ? null : this.closest( 'p' ).nextElementSibling;
			if ( after && after.matches( '.tsl-body' ) ) {
				this.append( after );
			}
			if ( ! this.querySelector( '.tsl-body > *' ) ) {
				super.load( envelope );
			}
			this.envelope = envelope;
			this.setAttribute( 'data-ready', '' );
			this.wire();
		}

		/* Simple grid for the universal widget. */
		template( data ) {
			const o = ( this.envelope && this.envelope.options ) || {};
			const items = ( data.items || [] ).filter( ( item ) => item.kind === 'photo' )
				.map( ( img ) =>
					`<li class="tsl-gal__item" style="--r:${ ( Number( img.width ) || 1 ) / ( Number( img.height ) || 1 ) }"><figure class="tsl-gal__fig"><a class="tsl-gal__link" href="${ esc( img.full ) }" data-caption="${ esc( img.caption ) }"><img class="tsl-gal__img" src="${ esc( img.src ) }" alt="${ esc( img.alt ) }" loading="lazy" decoding="async"></a></figure></li>`
				)
				.join( '' );
			return `<div class="tsl-gal tsl-gal--grid tsl-gal--flow tsl-gal--hover-${ esc( o.hover || 'zoom' ) }" style="--tsl-cols:${ Number( o.columns ) || 3 };--tsl-gap:${ Number( o.gap ) || 12 }px;--tsl-radius:${ Number( o.radius ) || 8 }px"><div class="tsl-gal__view"><ul class="tsl-gal__list">${ items }</ul></div></div>`;
		}

		wire() {
			this.querySelectorAll( '.tsl-gal' ).forEach( ( gal ) => this.wireOne( gal ) );
			const album = this.querySelector( '[data-album]' );
			if ( album && ! album.dataset.wired ) {
				album.dataset.wired = '1';
				wireAlbum( album );
			}
			ask( 'page', this );
		}

		wireOne( gal ) {
			if ( gal.dataset.wired ) {
				return;
			}
			gal.dataset.wired = '1';

			this.arrive( gal, gal );
			headingFont( gal );
			gal.classList.add( 'is-ready' );
			if ( gal.dataset.paged ) {
				this.pages( gal );
			}

			// Lightbox.
			gal.addEventListener( 'click', ( e ) => {
				const link = e.target.closest( 'a.tsl-gal__link:not(.tsl-gal__link--out), a.tsl-gal__open' );
				if ( ! link || e.metaKey || e.ctrlKey || e.shiftKey || e.button > 0 ) {
					return;
				}
				e.preventDefault();
				if ( editing() ) {
					return;
				}
				if ( gal.dataset.all ) {
					this.viewAll( gal, null, true );
				} else if ( ! ask( 'play', this, link ) ) {
					this.view( gal, link, true );
				}
			} );

			// A link to one photo opens it.
			const wanted = /^#photo-(\d+)$/.exec( location.hash );
			const linked = wanted && ! document.querySelector( 'dialog.tsl-lightbox' ) && this.inside( gal ).querySelector( 'a[data-id="' + wanted[ 1 ] + '"]' );
			const show = () => ( gal.dataset.all ? this.viewAll( gal, linked ) : this.view( gal, linked ) );
			// The photo is further on in a large gallery, among those that come a part at a time: they are brought until it is there.
			if ( wanted && ! linked && ! document.querySelector( 'a[data-id="' + wanted[ 1 ] + '"]' ) && ! window.taseloGalleryPart ) {
				const none = () => {};
				if ( gal.dataset.all ) {
					this.viewAll( gal, null, false, wanted[ 1 ] ).catch( none );
				} else if ( gal.taseloPages ) {
					gal.taseloPages.seek( wanted[ 1 ] ).then( ( a ) => a && ! document.querySelector( 'dialog.tsl-lightbox' ) && this.view( gal, a ) ).catch( none );
				}
			}
			const waits = linked && ask( 'waits', linked );
			if ( waits && document.readyState !== 'complete' ) {
				// What shows it is still on its way.
				let late = false;
				const open = () => {
					if ( late ) {
						return;
					}
					late = true;
					if ( ! document.querySelector( 'dialog.tsl-lightbox' ) ) {
						show();
					}
				};
				document.addEventListener( 'DOMContentLoaded', open );
				window.addEventListener( 'load', open );
			} else if ( linked ) {
				show();
			}

			const bar = gal.querySelector( '.tsl-gal__filters' );
			if ( bar ) {
				this.filters( gal, bar );
			}

			// Show more: the button goes away, so the focus moves to the first new photo.
			gal.querySelectorAll( '.tsl-gal__rest' ).forEach( ( rest ) => {
				rest.addEventListener( 'toggle', () => {
					if ( rest.dataset.quiet ) {
						delete rest.dataset.quiet;
						return;
					}
					const first = rest.open && ( rest.querySelector( 'a.tsl-gal__link' ) || rest.querySelector( '.tsl-gal__item' ) );
					if ( first ) {
						if ( ! first.matches( 'a' ) ) {
							first.tabIndex = -1;
						}
						first.focus( { preventScroll: true } );
					}
				} );
			} );

			startLayout( this, gal ); // its layout's own script (Carousel, Curtains, …), which may come after this one
			ask( 'gal', this, gal );
		}

		/* Tiles just added to the page, at the start or with "Show more". */
		arrive( gal, box ) {
			fitWords( box ); // the first ones, and those that come with Show more
			enter( gal, box );
			// Fade images in when they arrive (already-loaded ones show at once).
			box.querySelectorAll( '.tsl-gal__img' ).forEach( ( img ) => {
				const done = () => img.classList.add( 'is-loaded' );
				if ( ! img.matches( 'img' ) || img.complete ) {
					done();
				} else {
					img.addEventListener( 'load', done, { once: true } );
					img.addEventListener( 'error', done, { once: true } );
				}
			} );

			this.notes( gal, box );
			if ( gal.taseloCurtains ) {
				gal.taseloCurtains();
			}

			ask( 'arrive', this, gal, box );
		}

		/* Texts between the photos. The server has chosen tiles that hold them with most fonts. If a
		   text is still too long (a very large font, letters spaced out, a very narrow column) its
		   letters become a little smaller; after that the gallery lets its rows grow with it. */
		notes( gal, box ) {
			const all = [ ...box.querySelectorAll( '.tsl-gal__note' ) ];
			if ( ! all.length || ! window.ResizeObserver ) {
				return;
			}
			const fit = ( note ) => {
				const inside = note.firstElementChild;
				if ( ! gal.classList.contains( 'tsl-gal--placed' ) || ! note.clientWidth ) {
					return;
				}
				note.style.removeProperty( '--note-k' );
				const over = () => inside.offsetHeight > note.clientHeight + 1 || inside.scrollWidth > note.clientWidth + 1;
				let k = parseFloat( getComputedStyle( note ).getPropertyValue( '--note-k' ) ) || 1;
				while ( over() && k > 0.8 ) {
					k = Math.max( 0.8, k * 0.94 );
					note.style.setProperty( '--note-k', k.toFixed( 3 ) );
				}
				if ( over() ) {
					note.style.removeProperty( '--note-k' );
					gal.classList.replace( 'tsl-gal--placed', 'tsl-gal--flow' );
					gal.classList.add( 'is-grown' );
					gal.classList.toggle( 'is-narrow', gal.clientWidth < 600 );
				}
			};
			const seen = new WeakMap();
			const check = ( note ) => {
				// While a filter moves the tiles their size means nothing: they are looked at when it ends.
				if ( ! note.isConnected || ! note.clientHeight || gal.classList.contains( 'is-filtering' ) ) {
					return;
				}
				// The same words in the same place: nothing to do.
				const size = note.clientWidth + 'x' + note.clientHeight + 'x' + note.firstElementChild.offsetHeight;
				if ( seen.get( note ) !== size ) {
					fit( note );
					seen.set( note, note.clientWidth + 'x' + note.clientHeight + 'x' + note.firstElementChild.offsetHeight );
				}
			};
			const watch = new ResizeObserver( ( list ) => requestAnimationFrame( () => list.forEach( ( { target } ) => check( target.closest( '.tsl-gal__note' ) ) ) ) );
			( gal.taseloNotes = gal.taseloNotes || [] ).push( () => all.forEach( check ) );
			all.forEach( ( note ) => {
				watch.observe( note );
				watch.observe( note.firstElementChild );
			} );
		}

		/* Filters. Small galleries: the tiles are here, and TaseloLayout places them with no gaps.
		   Large ones: the server sends the photos of the chosen categories. */
		filters( gal, bar ) {
			const t = ( text, n ) => ( ( window.taseloI18n || {} )[ text ] || text ).replace( '%d', n );
			const status = gal.querySelector( '.tsl-gal__status' );
			const own = ask( 'bar', this, gal, bar );
			const buttons = [ ...bar.querySelectorAll( '[data-filter]' ) ];
			const layout = JSON.parse( gal.dataset.layout || '{}' );
			const inside = ( tags, now ) => ! now.length || ( own ? own.inside( tags, now ) : tags.includes( now[ 0 ] ) );
			let chosen = [];
			const press = () => buttons.forEach( ( b ) => b.setAttribute( 'aria-pressed', String( b.dataset.filter ? chosen.includes( b.dataset.filter ) : ! chosen.length ) ) );
			const run = async ( next ) => {
				const before = chosen;
				chosen = next;
				press();
				let shown = null;
				try {
					shown = gal.dataset.paged ? await gal.taseloPages.filter( chosen ) : await this.filterHere( gal, chosen, inside, layout );
				} catch ( e ) {
					// The photos did not come: the buttons say again what is on the page, and the visitor is told.
					if ( chosen === next ) {
						chosen = before;
						press();
						status.textContent = t( 'The photos could not be loaded. Try again.' );
					}
					return;
				}
				if ( shown === null ) {
					return; // another choice came while the photos were leaving: that one says the rest
				}
				status.textContent = t( 'Photos: %d', shown );
				gal.dispatchEvent( new CustomEvent( 'tsl:filter', { bubbles: true, detail: { filters: chosen } } ) );
			};
			bar.hidden = false;
			if ( own && own.wire && own.wire( run ) ) {
				return;
			}
			bar.addEventListener( 'click', ( e ) => {
				const b = e.target.closest( '[data-filter]' );
				if ( ! b ) {
					return;
				}
				const f = b.dataset.filter;
				run( ! f ? [] : own ? own.choose( chosen, f ) : chosen[ 0 ] === f ? [] : [ f ] );
			} );
		}

		async filterHere( gal, chosen, inside, layout ) {
			if ( ! gal.taseloTiles ) {
				gal.taseloTiles = [ ...gal.querySelectorAll( '.tsl-gal__list' ) ].map( ( ul ) => ( {
					ul,
					css: ul.style.cssText,
					// Photos, videos and texts: not copies, and not what a layout puts between them.
					items: [ ...ul.children ].filter( ( li ) => li.matches( '.tsl-gal__item:not(.is-copy)' ) ).map( ( li ) => ( { li, css: li.style.cssText, ratio: parseFloat( li.style.getPropertyValue( '--r' ) ) || 1, size: li.dataset.size || '', words: li.dataset.words ? li.dataset.words.split( ',' ).map( Number ) : null, tags: ( li.dataset.tags || '' ).split( ' ' ) } ) ),
				} ) );
			}
			// The photos that leave fade away first; then the others take their places. → null when another choice came meanwhile.
			const turn = ( gal.taseloTurn = ( gal.taseloTurn || 0 ) + 1 );
			const tiles = gal.taseloTiles.flatMap( ( list ) => list.items );
			const going = tiles.filter( ( x ) => ! x.li.hidden && x.li.offsetWidth && ! inside( x.tags, chosen ) );
			tiles.forEach( ( x ) => x.li.classList.toggle( 'is-leaving', going.includes( x ) ) );
			if ( going.length && ! reduceMotion() && ! document.hidden ) {
				await new Promise( ( done ) => setTimeout( done, 200 ) );
				if ( turn !== gal.taseloTurn ) {
					return null;
				}
			}
			tiles.forEach( ( x ) => x.li.classList.remove( 'is-leaving' ) );
			const placed = gal.classList.contains( 'tsl-gal--placed' );
			const rests = gal.querySelectorAll( '.tsl-gal__rest' );
			gal.classList.add( 'is-filtering' );
			clearTimeout( gal.taseloTimer );
			gal.taseloTimer = setTimeout( () => {
				gal.classList.remove( 'is-filtering' );
				( gal.taseloNotes || [] ).forEach( ( again ) => again() );
			}, 700 );
			// Photos behind "Show more" take part too.
			rests.forEach( ( rest ) => {
				if ( chosen.length && ! rest.open ) {
					rest.dataset.quiet = '1';
					rest.dataset.back = '1';
					rest.open = true;
				} else if ( ! chosen.length && rest.dataset.back ) {
					delete rest.dataset.back;
					rest.dataset.quiet = '1';
					rest.open = false;
				}
			} );
			let shown = 0;
			gal.taseloTiles.forEach( ( list ) => {
				const here = list.items.filter( ( x ) => inside( x.tags, chosen ) );
				const plan = chosen.length && placed && here.length && window.TaseloLayout ? window.TaseloLayout.build( layout.recipe || {}, here.map( ( x ) => x.ratio ), layout, here.map( ( x ) => x.size ), here.map( ( x ) => x.words ) ) : null;
				list.ul.hidden = ! here.length;
				list.ul.style.cssText = plan ? window.TaseloLayout.listCss( plan ) : list.css;
				list.items.forEach( ( x ) => {
					const n = here.indexOf( x );
					const was = x.li.hidden;
					x.li.hidden = n < 0;
					x.li.style.cssText = plan && n >= 0 ? '--r:' + x.ratio + ';' + window.TaseloLayout.tileCss( plan, n ) : x.css;
					x.li.classList.toggle( 'is-new', n >= 0 && was );
				} );
				shown += here.filter( ( x ) => ! x.words ).length;
				list.ul.scrollTo( { left: 0, behavior: 'instant' } ); // at once: Safari may leave a smooth one half way, when the strip becomes shorter
			} );
			// A tile that is now larger asks for a larger picture.
			gal.querySelectorAll( '.tsl-gal__item:not([hidden]) img.tsl-gal__img' ).forEach( ( img ) => {
				const box = img.closest( '.tsl-gal__fig' );
				const need = Math.ceil( Math.max( box.clientWidth, box.clientHeight * ( img.naturalWidth ? img.naturalWidth / img.naturalHeight : 1 ) ) );
				if ( img.srcset && need > ( Number( img.dataset.need ) || 0 ) ) {
					img.dataset.need = need;
					img.sizes = need + 'px';
				}
			} );
			return shown;
		}

		/* Some of the photos of a gallery, from the server. In the panel's preview, from the draft. */
		async part( set, from, tags ) {
			if ( window.taseloGalleryPart ) {
				return window.taseloGalleryPart( { collection: set.collection, from, tags, seed: set.seed } );
			}
			const url = new URL( set.url, location.href );
			Object.entries( { collection: set.collection, attributes: JSON.stringify( set.attributes ), from, tags: tags.join( ',' ), seed: set.seed } ).forEach( ( [ k, v ] ) => url.searchParams.set( k, v ) );
			const res = await fetch( url, { credentials: 'same-origin' } );
			if ( ! res.ok ) {
				throw new Error( res.status );
			}
			return res.json();
		}

		/* A large gallery, in parts. */
		pages( gal ) {
			const set = JSON.parse( gal.dataset.paged );
			const view = gal.querySelector( '.tsl-gal__view' );
			const state = { next: set.next, total: set.total, tags: [], busy: null, more: null };
			const nav = () => view.querySelector( '.tsl-gal__pages' );
			const draft = window.taseloGalleryPart; // the panel's preview
			const get = ( from ) => this.part( set, from, state.tags );
			// One request at a time.
			const run = ( job ) => {
				const mine = ( state.busy || Promise.resolve() )
					.catch( () => {} )
					.then( () => {
						view.setAttribute( 'aria-busy', 'true' );
						return job();
					} )
					.finally( () => {
						if ( state.busy === mine ) {
							state.busy = null;
							view.removeAttribute( 'aria-busy' );
						}
					} );
				state.busy = mine;
				return mine;
			};
			const leave = ( link ) => {
				if ( ! draft ) {
					location.href = link.href;
				}
			};
			const put = ( html, clear ) => {
				const box = document.createElement( 'div' );
				box.innerHTML = html;
				const list = box.firstElementChild;
				if ( clear ) {
					view.querySelectorAll( '.tsl-gal__list' ).forEach( ( ul ) => ul.remove() );
				}
				if ( ! list ) {
					return null;
				}
				view.insertBefore( list, nav() );
				this.arrive( gal, list );
				return list;
			};
			const take = ( r, clear ) => {
				state.next = r.next;
				state.total = r.total;
				const list = put( r.html, clear );
				const n = nav();
				if ( n && ! ( own && own.whole ) ) {
					n.hidden = state.next >= state.total;
					const button = n.querySelector( '[data-next]' );
					if ( button && r.label && ! n.hidden ) {
						button.textContent = r.label;
					}
				}
				return list;
			};
			const more = () => {
				if ( ! state.more && state.next < state.total ) {
					state.more = run( async () => ( state.next < state.total ? take( await get( state.next ) ) : null ) ).finally( () => ( state.more = null ) );
				}
				return state.more || Promise.resolve( null );
			};
			view.addEventListener( 'click', ( e ) => {
				const next = e.target.closest( '[data-next]' );
				const num = own && own.click ? e.target.closest( '[data-page]' ) : null;
				if ( ( ! next && ! num ) || e.metaKey || e.ctrlKey || e.shiftKey ) {
					return;
				}
				e.preventDefault();
				if ( next ) {
					more().then( ( list ) => {
						const first = list && list.querySelector( 'a' );
						if ( first ) {
							first.focus( { preventScroll: true } );
						}
					} ).catch( () => leave( next ) );
				} else {
					own.click( num );
				}
			} );
			const own = set.mode === 'numbers' && ! gal.classList.contains( 'tsl-gal--drawn' )
				? numbered( { gal, set, view, state, nav, get, run, take, leave, draft } )
				: ask( 'pages', this, { gal, set, view, state, nav, get, run, take, more, leave, draft } );
			gal.taseloPages = {
				more,
				get total() {
					return own && own.whole ? 0 : state.total;
				},
				get next() {
					return state.next;
				},
				/** A photo a link asks for, among those not yet here: its part is brought, and its link given. */
				async seek( id ) {
					const has = () => view.querySelector( 'a[data-id="' + id + '"]' );
					if ( own && own.whole ) {
						// By page number: the pages are looked into one by one, and only the one with the photo is shown.
						for ( let from = set.per, n = 2; from < state.total && n <= 40; from += set.per, n++ ) {
							const r = await get( from );
							if ( r.html.includes( 'data-id="' + id + '"' ) ) {
								await run( async () => {
									take( r, true );
									if ( own.page ) {
										own.page( n );
									}
								} );
								break;
							}
						}
						return has();
					}
					for ( let i = 0; i < 40 && ! has() && state.next < state.total; i++ ) {
						await more();
					}
					return has();
				},
				async filter( tags ) {
					const total = await run( async () => {
						const before = state.tags;
						state.tags = tags;
						try {
							take( await get( 0 ), true );
						} catch ( e ) {
							state.tags = before; // "Show more" goes on with the photos that are here
							throw e;
						}
						if ( own && own.page ) {
							own.page( 1 );
						}
						return state.total;
					} );
					if ( own && own.fill ) {
						own.fill();
					}
					return total;
				},
			};
		}

		/* Where the links to the photos are: in the page or, behind one cover, in the template. */
		inside( gal ) {
			const all = gal.querySelector( 'template.tsl-gal__all' );
			return all ? all.content : gal;
		}

		/* One photo or video, for the lightbox. tones: the filters of single photos, when they stay in the lightbox. */
		item( a, tones ) {
			const fig = a.closest( '.tsl-gal__fig' );
			const img = fig.querySelector( 'img.tsl-gal__img' );
			const it = {
				type: a.dataset.type || 'image',
				src: a.dataset.video || new URL( a.getAttribute( 'href' ), location.href ).href,
				caption: a.dataset.caption || '',
				alt: img ? img.alt : '',
				thumb: a.dataset.thumb || ( img ? img.getAttribute( 'src' ) : '' ),
				poster: a.dataset.poster || '',
				ratio: Number( a.dataset.ratio ) || 0,
				info: a.dataset.info || '',
				tile: img,
			};
			if ( it.type === 'image' ) {
				const own = tones && a.closest( '.tsl-gal__item' ).dataset.fx;
				if ( own ) {
					it.filter = tones[ own ] || own;
				}
				it.width = Number( a.dataset.w ) || 0;
				it.height = Number( a.dataset.h ) || 0;
				it.srcset = img ? img.getAttribute( 'srcset' ) || '' : '';
				it.hash = a.dataset.id ? 'photo-' + a.dataset.id : '';
			}
			ask( 'item', this, it, a, fig );
			return it;
		}

		/* One cover for the whole gallery: the lightbox, from the first photo or from a linked one. */
		async viewAll( gal, linked, grows, wanted ) {
			const cover = gal.querySelector( 'a.tsl-gal__one' );
			if ( ! window.TaseloLightbox ) {
				// A photo only looked for (wanted) may not be of this gallery: then nothing opens, and no one is sent away.
				lightbox().then( () => this.viewAll( gal, linked, grows, wanted ), () => ( wanted ? null : ( window.location.href = cover.href ) ) );
				return;
			}
			const set = JSON.parse( gal.dataset.all );
			const tile = cover.querySelector( 'img.tsl-gal__img' );
			const links = ( box ) => [ ...box.querySelectorAll( 'a.tsl-gal__link:not(.tsl-gal__link--out), a.tsl-gal__open' ) ];
			// Every photo goes back to the cover.
			const here = links( this.inside( gal ) );
			const all = ( list ) => list.map( ( a ) => Object.assign( this.item( a, options.tones ), { tile } ) );
			const options = Object.assign( JSON.parse( gal.dataset.lightbox || '{}' ), { from: grows ? tile : null } );
			let next = set.next;
			if ( next < set.total ) {
				options.total = set.total;
				options.more = async () => {
					if ( next >= set.total ) {
						return [];
					}
					const r = await this.part( set, next, [] );
					const box = document.createElement( 'template' );
					box.innerHTML = r.html;
					next = r.next;
					return all( links( box.content ) );
				};
			}
			let list = all( here );
			let at = Math.max( 0, here.indexOf( linked ) );
			if ( wanted ) {
				// A link to a photo further on: the parts before it are brought first.
				at = -1;
				for ( let i = 0; i < 40 && at < 0 && next < set.total; i++ ) {
					const r = await this.part( set, next, [] );
					const box = document.createElement( 'template' );
					box.innerHTML = r.html;
					next = r.next;
					const fresh = links( box.content );
					const found = fresh.findIndex( ( a ) => a.dataset.id === wanted );
					at = found < 0 ? -1 : list.length + found;
					list = list.concat( all( fresh ) );
				}
				if ( at < 0 || document.querySelector( 'dialog.tsl-lightbox' ) ) {
					return;
				}
			}
			window.TaseloLightbox.open( list, at, cover, options );
		}

		/* The lightbox, with every photo and video of this gallery. */
		view( gal, link, grows ) {
			if ( ! window.TaseloLightbox ) {
				lightbox().then( () => this.view( gal, link, grows ), () => ( window.location.href = link.href ) );
				return;
			}
			const links = [ ...gal.querySelectorAll( 'a.tsl-gal__link:not(.tsl-gal__link--out), a.tsl-gal__open' ) ].filter( ( a ) => ! a.closest( '.tsl-gal__item[hidden], .is-copy' ) );
			let options = {};
			try {
				options = JSON.parse( gal.dataset.lightbox || '{}' );
			} catch ( e ) {}
			const items = links.map( ( a ) => this.item( a, options.tones ) );
			const pages = gal.taseloPages;
			if ( pages && pages.total ) {
				options.total = pages.total;
				options.more = async () => {
					const list = await pages.more();
					return list ? [ ...list.querySelectorAll( 'a.tsl-gal__link:not(.tsl-gal__link--out), a.tsl-gal__open' ) ].map( ( a ) => this.item( a, options.tones ) ) : [];
				};
			}
			// A copy stands for the photo it copies.
			const real = link.closest( '.is-copy' ) ? links.find( ( a ) => a.closest( '.tsl-gal__item' ).dataset.key === link.closest( '.tsl-gal__item' ).dataset.key ) || link : link;
			options.from = grows ? link.closest( '.tsl-gal__fig' ).querySelector( 'img.tsl-gal__img' ) : null;
			window.TaseloLightbox.open( items, links.indexOf( real ), real, options );
		}

	}

	/* The arrow keys page the gallery under the mouse pointer, when nothing else has the focus:
	   the gallery itself answers them as when one of its arrows has the focus. */
	let under = null;
	document.addEventListener( 'pointerover', ( e ) => ( under = e.target.closest ? e.target.closest( '.tsl-gal' ) : null ), { passive: true } );
	function page( key ) {
		const gal = under && under.isConnected ? under : null;
		if ( ! gal || document.querySelector( 'dialog[open]' ) ) {
			return false;
		}
		const updown = key === 'ArrowUp' || key === 'ArrowDown';
		if ( updown && ! gal.matches( '[data-updown]' ) ) {
			return false; // up and down scroll the page, except in a list of names (Index)
		}
		const at = updown ? gal.querySelector( '.tsl-gal__list' ) || gal : gal.querySelector( '.tsl-gal__nav .tsl-gal__arrow' ) || gal;
		const ev = new KeyboardEvent( 'keydown', { key, bubbles: true, cancelable: true } );
		at.dispatchEvent( ev );
		return ev.defaultPrevented;
	}
	document.addEventListener( 'keydown', ( e ) => {
		const free = ! document.activeElement || document.activeElement === document.body;
		if ( /^Arrow(Left|Right|Up|Down)$/.test( e.key ) && free && ! e.defaultPrevented && ! e.altKey && ! e.ctrlKey && ! e.metaKey && ! e.shiftKey && page( e.key ) ) {
			e.preventDefault();
		}
	} );
	window.TaseloGalleryKeys = page; // the preview of the panel passes them on

	customElements.define( 'tsl-gallery', TaseloGallery );
} )();
