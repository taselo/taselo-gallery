/**
 * Lightbox for every image of the site (Taselo Gallery, switched on in Taselo Hub).
 *
 * The photos of posts and pages open in the lightbox of the galleries: a photo that links to its own
 * file, or a photo with no link. Photos that lead to another page, small icons, and the galleries of
 * Taselo (which have their own lightbox) are left alone. The photos of one WordPress gallery, or of one
 * post, go together. The lightbox is loaded with the first click.
 */
( function () {
	'use strict';

	const cfg = window.taseloEverywhere || {};
	const FILE = /\.(jpe?g|png|gif|webp|avif)(\?.*)?$/i;
	const SKIP = '.tsl-gal, .tsl, .tsl-lightbox, .wp-lightbox-container, [data-no-lightbox], header, nav, footer, .site-header, .site-footer, .widget';
	const AREA = '.wp-block-gallery, .gallery, .entry-content, .wp-block-post-content, .post-content, article, main';
	const t = ( text ) => ( window.taseloI18n || {} )[ text ] || text;

	/** The photo a click opens: the image itself, and the link around it when it goes to its file. */
	function photoOf( img ) {
		if ( img.closest( SKIP ) ) {
			return null;
		}
		const a = img.closest( 'a[href]' );
		if ( a && ! FILE.test( a.getAttribute( 'href' ) ) ) {
			return null; // It leads to a page.
		}
		if ( a && a.hasAttribute( 'data-elementor-open-lightbox' ) && 'no' !== a.getAttribute( 'data-elementor-open-lightbox' ) ) {
			return null; // Elementor opens it in its own lightbox: one lightbox is enough.
		}
		const w = img.naturalWidth || img.width;
		if ( w && w < 120 ) {
			return null; // An icon, a logo.
		}
		return { img, a };
	}

	/** The biggest file the image offers, and how wide it is when the page says so. */
	function biggest( img, a ) {
		let best = img.currentSrc || img.src;
		let most = 0;
		( img.getAttribute( 'srcset' ) || '' ).split( ',' ).forEach( ( part ) => {
			const [ url, size ] = part.trim().split( /\s+/ );
			const n = parseInt( size, 10 );
			if ( url && n > most ) {
				most = n;
				best = url;
			}
		} );
		return { url: a ? a.href : best, wide: Math.max( most, Number( img.getAttribute( 'width' ) ) || 0, img.naturalWidth || 0 ) };
	}

	function itemOf( p ) {
		const img = p.img;
		const fig = img.closest( 'figure' );
		const cap = fig && fig.querySelector( 'figcaption' );
		const ratio = img.naturalWidth && img.naturalHeight ? img.naturalWidth / img.naturalHeight : ( Number( img.getAttribute( 'width' ) ) || 4 ) / ( Number( img.getAttribute( 'height' ) ) || 3 );
		const big = biggest( img, p.a );
		// A link to the file is often the original: the lightbox may make it as big as the screen.
		const wide = p.a ? Math.max( big.wide, 2000 ) : big.wide || 1200;
		return {
			type: 'image',
			src: big.url,
			srcset: p.a ? '' : img.getAttribute( 'srcset' ) || '',
			width: Math.round( wide ),
			height: Math.round( wide / ratio ),
			ratio,
			alt: img.alt || '',
			caption: cap ? cap.textContent.trim() : '',
			thumb: img.currentSrc || img.src,
			tile: img,
		};
	}

	/** Its companions: the photos of the same gallery, or else of the same post. */
	function groupOf( img ) {
		const area = img.closest( AREA ) || document.body;
		return [ ...area.querySelectorAll( 'img' ) ].map( photoOf ).filter( Boolean );
	}

	let loading = null;
	function lightbox() {
		if ( window.TaseloLightbox ) {
			return Promise.resolve();
		}
		if ( window.taseloLightboxLoad ) {
			return window.taseloLightboxLoad(); // a gallery on the page: one loader, one copy of the lightbox
		}
		if ( ! loading ) {
			loading = new Promise( ( done, fail ) => {
				if ( ! document.querySelector( 'link[href*="tsl-base.css"]' ) ) {
					document.head.append( Object.assign( document.createElement( 'link' ), { rel: 'stylesheet', href: cfg.css } ) );
				}
				document.head.append( Object.assign( document.createElement( 'script' ), { src: cfg.js, onload: done, onerror: fail } ) );
			} );
		}
		return loading;
	}

	function open( img, e ) {
		const own = photoOf( img );
		if ( ! own ) {
			return;
		}
		e.preventDefault();
		const group = groupOf( img );
		const index = Math.max( 0, group.findIndex( ( p ) => p.img === img ) );
		img.style.cursor = 'progress';
		lightbox().then( () => {
			img.style.cursor = '';
			window.TaseloLightbox.open( group.map( itemOf ), index, img, Object.assign( { share: false }, cfg.lightbox || {}, { from: img } ) );
		}, () => {
			img.style.cursor = '';
			if ( own.a ) {
				location.href = own.a.href; // Without the lightbox, the link does what it always did.
			}
		} );
	}

	/** The photos that open say so: a zoom pointer, and a name and a key for those with no link. */
	function mark( root ) {
		root.querySelectorAll( 'img:not([data-tsl-everywhere])' ).forEach( ( img ) => {
			img.dataset.tslEverywhere = '';
			const p = photoOf( img );
			if ( ! p ) {
				return;
			}
			img.style.cursor = 'zoom-in';
			if ( ! p.a ) {
				img.tabIndex = 0;
				img.setAttribute( 'role', 'button' );
				img.setAttribute( 'aria-label', t( 'Open in the lightbox' ) + ( img.alt ? ': ' + img.alt : '' ) );
			}
		} );
	}

	document.addEventListener( 'click', ( e ) => {
		const img = e.target.closest && e.target.closest( 'img' );
		if ( img && ! e.defaultPrevented && e.button === 0 && ! e.metaKey && ! e.ctrlKey && ! e.shiftKey ) {
			open( img, e );
		}
	} );
	document.addEventListener( 'keydown', ( e ) => {
		const img = e.target;
		if ( ( e.key === 'Enter' || e.key === ' ' ) && img.matches && img.matches( 'img[role="button"][data-tsl-everywhere]' ) ) {
			open( img, e );
		}
	} );
	const start = () => mark( document );
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
	// Images that load late (lazy themes) still get their marks when they are known.
	window.addEventListener( 'load', start );
} )();
