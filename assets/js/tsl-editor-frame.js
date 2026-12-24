/**
 * Inside the preview frame of the gallery panel (see Editor.php). Talks to the panel:
 *
 *   panel → frame   { html }              show this gallery
 *                   { edit: true|false }  choose and drag photos (always, in the panel of today)
 *                   { pick: key, grow }   mark the chosen photo; grow says how far its corner may go
 *                   { lightbox: true|false } the lightbox open on a photo (the Lightbox tab), or not
 *                   { part: { id, r } }   one part of the draft, or no r after an error
 *   frame → panel   { size: [ key, size ] } the chosen photo dragged by its corner to a new size
 *                   { part: { id, … } }   asks for one part of the draft
 *                   { ready } { pick: key } { move: [ key, in place of key ] } { key } { files, lost }
 *                   { lightboxShut }      the lightbox of the Lightbox tab closed by its ✕ or Escape
 */
( function () {
	'use strict';

	const box = document.getElementById( 'tsl-frame' );
	if ( ! box || window.parent === window ) {
		return;
	}
	const origin = window.location.origin;
	const send = ( message ) => window.parent.postMessage( Object.assign( { taselo: 'frame' }, message ), origin );
	let edit = true;
	let picked = '';

	// Parts of the gallery come from the draft, through the panel.
	const asked = new Map();
	let count = 0;
	window.taseloGalleryPart = ( part ) => new Promise( ( resolve, reject ) => {
		asked.set( ++count, [ resolve, reject ] );
		send( { part: Object.assign( { id: count }, part ) } );
	} );

	const tile = ( node ) => ( node && node.closest ? node.closest( '.tsl-gal__item[data-key]' ) : null );
	// What a visitor uses inside an item (a player, and what an add-on names in window.taseloGalleryUse): on the chosen one it works as on the site.
	const control = () => [ 'button, input, select, textarea, label, video, audio, iframe, canvas, [role="slider"]' ].concat( window.taseloGalleryUse || [] ).join( ', ' );
	const inUse = ( node, li ) => {
		const c = li && li.dataset.key === picked && node.closest ? node.closest( control() ) : null;
		return !! c && li.contains( c );
	};
	// Galleries that the hand moves (a pile thrown away, a space travelled, a strip dragged, pages turned): their photos are put in order in the list.
	const handMoved = ( li ) => !! li.closest( '.tsl-gal--hand, .tsl-gal--carousel' ); // tsl-gal--hand: layout.php says so
	// Where the pointer went down: a click after the hand moved a gallery chooses nothing.
	let downAt = null;
	document.addEventListener( 'pointerdown', ( e ) => ( downAt = [ e.clientX, e.clientY ] ), true );
	// Arrows, dots, the pause button, filters and "Show more" work as for a visitor.
	const NAV = 'summary, .tsl-gal__filters, .tsl-gal__pages, [data-tool], .tsl-gal__arrow, .tsl-gal__nav, .tsl-gal__dots, .tsl-gal__pause, .tsl-gal__thumbs, .tsl-gal__more-btn';

	/* The lightbox, open by itself while the Lightbox tab of the panel is open ---------------- */
	// In the preview the lightbox is wanted at once (the Lightbox tab shows it): not only at the first click.
	window.addEventListener( 'load', () => window.taseloLightboxLoad && window.taseloLightboxLoad().catch( () => {} ) );
	let lightbox = false;
	let at = 0;
	const opened = () => [ ...document.querySelectorAll( 'dialog.tsl-lightbox[open]' ) ].pop() || null;
	const where = ( d ) => Math.max( 0, ( parseInt( ( d.querySelector( '.tsl-lightbox__count' ) || {} ).textContent || '', 10 ) || 1 ) - 1 );
	function shut() {
		const d = opened();
		if ( ! d ) {
			return;
		}
		at = where( d );
		d.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Escape', bubbles: true } ) );
		closeFully( d );
	}
	/** A lightbox closed for good: the browser does not always say so, and then the page would stay unscrollable. */
	function closeFully( d ) {
		if ( d.open ) {
			d.close();
		}
		if ( d.isConnected ) {
			d.dispatchEvent( new Event( 'close' ) );
		}
	}
	/** Closed by its own ✕ or Escape while the Lightbox tab shows it: the panel leaves that tab, and it stays closed.
	    A lightbox that takes the place of another (swap) opens before the old one goes, so it is not counted. */
	let shutTimer = 0;
	new MutationObserver( ( list ) => {
		if ( ! lightbox || ! list.some( ( r ) => [ ...r.removedNodes ].some( ( n ) => n.matches && n.matches( 'dialog.tsl-lightbox' ) ) ) ) {
			return;
		}
		clearTimeout( shutTimer );
		shutTimer = setTimeout( () => {
			if ( lightbox && ! opened() ) {
				lightbox = false;
				send( { lightboxShut: true } );
			}
		}, 400 );
	} ).observe( document.body, { childList: true } );
	/** Closing goes back one step in the history of the frame: the lightbox opens once that is done, and stays. */
	function again( tries ) {
		setTimeout( () => {
			show();
			setTimeout( () => lightbox && ! opened() && tries > 1 && again( tries - 1 ), 250 );
		}, 150 );
	}
	function show( again2 ) {
		if ( ! lightbox || ( ! again2 && opened() ) ) {
			return;
		}
		const items = [ ...box.querySelectorAll( '.tsl-gal__item[data-key]' ) ];
		const li = items[ Math.min( at, items.length - 1 ) ];
		const a = li && li.querySelector( 'a[href], button, [tabindex]' );
		if ( ! a ) {
			return;
		}
		const was = edit;
		edit = false; // a click of the frame itself, as a visitor would
		window.taseloLightboxQuiet = true; // no motion, no history: see tsl-lightbox.js
		a.click();
		window.taseloLightboxQuiet = false;
		edit = was;
	}
	/** After a change: the new lightbox opens unseen over the old one, which goes once the new one shows its photo. */
	function swap( old ) {
		show( true );
		const since = Date.now();
		const wait = () => {
			const now = opened();
			if ( now && now !== old && now.classList.contains( 'is-hold' ) && Date.now() - since < 2000 ) {
				requestAnimationFrame( wait );
				return;
			}
			if ( old.open && now !== old ) {
				closeFully( old );
			} else if ( now === old ) {
				shut(); // it did not open again: as before
				again( 6 );
			}
		};
		requestAnimationFrame( wait );
	}
	const mark = () => {
		box.querySelectorAll( '[data-key]' ).forEach( ( li ) => li.classList.toggle( 'is-picked', edit && li.dataset.key === picked ) );
		placeGrip();
	};

	/* The corner of the chosen photo: drag it to make the photo span more columns and rows ---------- */
	let grow = null; // { size, most: [ columns, rows ] } from the panel, or null where the layout has no sizes
	const look = document.createElement( 'style' );
	// Sizes are divided by --k, how much smaller the panel shows this page: on screen they stay as drawn.
	const DASH = 'calc(10px / var(--k, 1))';
	const W = 'calc(3px / var(--k, 1))';
	const dash = ( turn ) => 'repeating-linear-gradient(' + turn + ',#111 0 ' + DASH + ',#fff 0 calc(' + DASH + ' * 2))';
	look.textContent = '.tsl-frame-grips{position:absolute;inset:0;z-index:30;pointer-events:none;box-shadow:0 0 0 calc(1px / var(--k, 1)) rgba(0,0,0,.3);background:'
		+ dash( '90deg' ) + ' top/100% ' + W + ' no-repeat,' + dash( '90deg' ) + ' bottom/100% ' + W + ' no-repeat,'
		+ dash( '180deg' ) + ' left/' + W + ' 100% no-repeat,' + dash( '180deg' ) + ' right/' + W + ' 100% no-repeat}'
		+ '.tsl-frame-grip{--s:calc(16px / var(--k, 1));position:absolute;width:var(--s);height:var(--s);padding:0;box-sizing:border-box;border:calc(2px / var(--k, 1)) solid #111;border-radius:calc(4px / var(--k, 1));background:#fff;box-shadow:0 1px 4px rgba(0,0,0,.4);pointer-events:auto;touch-action:none;translate:-50% -50%}'
		+ '.tsl-frame-grip[data-c="t"],.tsl-frame-grip[data-c="b"]{width:calc(var(--s) * 1.75)}.tsl-frame-grip[data-c="l"],.tsl-frame-grip[data-c="r"]{height:calc(var(--s) * 1.75)}'
		+ '.tsl-frame-grip[data-c*="t"]{top:0}.tsl-frame-grip[data-c*="b"]{top:100%}.tsl-frame-grip[data-c="l"],.tsl-frame-grip[data-c="r"]{top:50%}'
		+ '.tsl-frame-grip[data-c*="l"]{left:0}.tsl-frame-grip[data-c*="r"]{left:100%}.tsl-frame-grip[data-c="t"],.tsl-frame-grip[data-c="b"]{left:50%}'
		+ '.tsl-frame-grip[data-c="tl"],.tsl-frame-grip[data-c="br"]{cursor:nwse-resize}.tsl-frame-grip[data-c="tr"],.tsl-frame-grip[data-c="bl"]{cursor:nesw-resize}'
		+ '.tsl-frame-grip[data-c="t"],.tsl-frame-grip[data-c="b"]{cursor:ns-resize}.tsl-frame-grip[data-c="l"],.tsl-frame-grip[data-c="r"]{cursor:ew-resize}'
		+ '.tsl-frame-grips.is-flat :is([data-c="t"],[data-c="b"]){display:none}'
		+ '.tsl-gal__item.is-picked:has(.tsl-frame-grips){outline:none!important;box-shadow:none!important}'
		+ '.tsl-frame-ghost{position:fixed;z-index:40;box-sizing:border-box;border:' + W + ' solid #fff;outline:calc(1px / var(--k, 1)) solid #111;border-radius:calc(6px / var(--k, 1));background:rgba(255,255,255,.28);pointer-events:none;display:grid;place-items:center}'
		+ '.tsl-frame-ghost span{padding:calc(6px / var(--k, 1)) calc(12px / var(--k, 1));border-radius:999px;background:#111;color:#fff;font:600 calc(15px / var(--k, 1))/1 system-ui,sans-serif;box-shadow:0 2px 8px rgba(0,0,0,.35)}'
		+ '.tsl-frame-snap{position:fixed;z-index:39;box-sizing:border-box;border:' + W + ' dashed rgba(17,17,17,.55);border-radius:calc(6px / var(--k, 1));background:rgba(17,17,17,.12);pointer-events:none;transition:left .12s,top .12s,width .12s,height .12s}'
		+ '.tsl-frame-float{position:fixed;z-index:50;pointer-events:none;translate:-50% -50%;rotate:-2deg;border-radius:calc(8px / var(--k, 1));background:#ddd center/cover no-repeat;box-shadow:0 calc(14px / var(--k, 1)) calc(34px / var(--k, 1)) rgba(0,0,0,.45);outline:calc(2px / var(--k, 1)) solid #fff}'
		+ '.tsl-frame-edit .tsl-gal__item.is-moving{opacity:1!important}'
		+ '.tsl-gal__item.is-moving > *{visibility:hidden}'
		+ '.tsl-gal__item.is-moving::before{content:"";position:absolute;inset:0;z-index:5;border-radius:var(--tsl-radius, 0);background:' + dash( '90deg' ) + ' top/100% ' + W + ' no-repeat,' + dash( '90deg' ) + ' bottom/100% ' + W + ' no-repeat,' + dash( '180deg' ) + ' left/' + W + ' 100% no-repeat,' + dash( '180deg' ) + ' right/' + W + ' 100% no-repeat,rgba(17,17,17,.07)}'
		+ '.tsl-frame-edit .tsl-gal__item.is-moving::after{display:none}'
		+ 'body.is-dragging .tsl-frame-grips{display:none}body.is-dragging,body.is-dragging *{cursor:grabbing!important}'
		+ '.tsl-frame-lines{position:fixed;z-index:-1;pointer-events:none;background-image:linear-gradient(90deg,rgba(17,17,17,.16) calc(1px / var(--k, 1)),transparent 0),linear-gradient(rgba(17,17,17,.16) calc(1px / var(--k, 1)),transparent 0)}'
		+ '.tsl-gal__item.is-picked{overflow:visible}';
	document.head.append( look );
	// A dashed frame with a handle at each corner and side; with the keyboard: Size in the layout, in the panel.
	const grip = document.createElement( 'span' );
	grip.className = 'tsl-frame-grips';
	grip.setAttribute( 'aria-hidden', 'true' );
	[ 'tl', 't', 'tr', 'r', 'br', 'b', 'bl', 'l' ].forEach( ( c ) => {
		const one = document.createElement( 'span' );
		one.className = 'tsl-frame-grip';
		one.dataset.c = c;
		grip.append( one );
	} );
	const spanOf = ( v ) => ( { wide: [ 2, 1 ], tall: [ 1, 2 ], big: [ 2, 2 ] }[ v ] || ( /^[1-3]x[1-3]$/.test( v ) ? v.split( 'x' ).map( Number ) : [ 1, 1 ] ) );
	const sizeOf = ( w, h ) => ( { '1x1': '', '2x1': 'wide', '1x2': 'tall', '2x2': 'big' }[ w + 'x' + h ] ?? w + 'x' + h );
	function placeGrip() {
		const li = edit && grow && picked ? box.querySelector( '[data-key="' + picked + '"]' ) : null;
		if ( ! li ) {
			grip.remove();
			return;
		}
		if ( grip.parentNode !== li ) {
			li.append( grip );
		}
		grip.classList.toggle( 'is-flat', grow.most[ 1 ] < 2 );
		scaled();
	}
	/** How much smaller the panel shows this page. */
	function scaled() {
		const frame = window.frameElement;
		const k = frame ? frame.getBoundingClientRect().width / ( window.innerWidth || 1 ) : 1;
		document.documentElement.style.setProperty( '--k', String( k > 0.1 && k < 4 ? Math.round( k * 1000 ) / 1000 : 1 ) );
	}
	window.addEventListener( 'resize', scaled );
	let redraw = null; // while a handle is held: draws its frame again where the photo now is
	grip.addEventListener( 'pointerdown', ( e ) => {
		const corner = e.target.closest( '.tsl-frame-grip' );
		if ( e.button !== 0 || ! grow || ! corner ) {
			return;
		}
		e.preventDefault();
		e.stopPropagation();
		// Away from the photo makes it larger, from whichever corner; a side changes one way only.
		const c = corner.dataset.c;
		const sx = c.includes( 'l' ) ? -1 : c.includes( 'r' ) ? 1 : 0;
		const sy = c.includes( 't' ) ? -1 : c.includes( 'b' ) ? 1 : 0;
		const r = grip.parentNode.getBoundingClientRect();
		const [ sw, sh ] = spanOf( grow.size );
		const unit = [ r.width / sw, r.height / sh ];
		const key = picked;
		const tall = grow.most[ 1 ] > 1;
		const most = grow.most;
		// The frame follows the hand; the faint one behind shows where the photo will land. The other photos make room at once.
		const snap = document.createElement( 'div' );
		snap.className = 'tsl-frame-snap';
		const ghost = document.createElement( 'div' );
		ghost.className = 'tsl-frame-ghost';
		const label = document.createElement( 'span' );
		ghost.append( label );
		document.body.append( snap, ghost );
		let now = [ sw, sh ];
		let sent = grow.size;
		let steps = 0;
		let delta = [ 0, 0 ];
		const clamp = ( v, n, top ) => Math.max( n, Math.min( top, v ) );
		const draw = () => {
			const [ x, y ] = delta;
			const w = sx ? clamp( r.width + x, unit[ 0 ], unit[ 0 ] * most[ 0 ] ) : r.width;
			const h = sy && tall ? clamp( r.height + y, unit[ 1 ], unit[ 1 ] * most[ 1 ] ) : r.height;
			now = [ sx ? Math.round( w / unit[ 0 ] ) : sw, sy && tall ? Math.round( h / unit[ 1 ] ) : sh ];
			// From the side of the photo that stays, where the photo is now.
			const li = box.querySelector( '[data-key="' + key + '"]' );
			const at = li ? li.getBoundingClientRect() : r;
			const place = ( el, pw, ph ) => Object.assign( el.style, { left: ( sx < 0 ? at.right - pw : at.left ) + 'px', top: ( sy < 0 ? at.bottom - ph : at.top ) + 'px', width: pw + 'px', height: ph + 'px' } );
			place( ghost, w, h );
			place( snap, now[ 0 ] * unit[ 0 ], tall ? now[ 1 ] * unit[ 1 ] : r.height );
			label.textContent = tall ? now[ 0 ] + ' × ' + now[ 1 ] : now[ 0 ] + ' ×';
			const value = sizeOf( now[ 0 ], now[ 1 ] );
			if ( value !== sent ) {
				sent = value;
				glide = true;
				send( { size: [ key, value ], joined: steps++ > 0 } ); // one step back undoes the whole drag
			}
		};
		redraw = draw;
		lines( true );
		draw();
		const moveIt = ( ev ) => {
			delta = [ sx * ( ev.clientX - e.clientX ), sy * ( ev.clientY - e.clientY ) ];
			draw();
		};
		const end = () => {
			window.removeEventListener( 'pointermove', moveIt );
			window.removeEventListener( 'pointerup', end );
			window.removeEventListener( 'pointercancel', end );
			redraw = null;
			lines( false );
			ghost.remove();
			snap.remove();
		};
		// On the page, not on the handle: the photo is drawn again while the hand moves.
		window.addEventListener( 'pointermove', moveIt );
		window.addEventListener( 'pointerup', end );
		window.addEventListener( 'pointercancel', end );
	} );

	/** A gallery as tall as the screen fits this preview, with its margin above and below: --tsl-screen says how tall that is. */
	function fitScreen() {
		const g = box.querySelector( '.tsl-gal' );
		if ( ! g ) {
			return;
		}
		const r = g.getBoundingClientRect();
		const top = r.top + window.scrollY;
		const below = Math.max( 0, box.getBoundingClientRect().bottom - r.bottom ); // the theme's margin under a block, and the preview's
		document.documentElement.style.setProperty( '--tsl-screen', Math.max( 240, Math.floor( window.innerHeight - top - below ) ) + 'px' );
	}
	window.addEventListener( 'resize', fitScreen );

	/* After a size or a move, the photos slide to their new places instead of jumping. */
	let glide = false;
	const calm = window.matchMedia( '(prefers-reduced-motion: reduce)' );
	const places = () => new Map( [ ...box.querySelectorAll( '.tsl-gal__item[data-key]' ) ].map( ( li ) => [ li.dataset.key, li.getBoundingClientRect() ] ) );
	function slide( before ) {
		places().forEach( ( after, key ) => {
			const was = before.get( key );
			const li = box.querySelector( '.tsl-gal__item[data-key="' + key + '"]' );
			if ( ! was || ! li || ! li.animate || ( was.left === after.left && was.top === after.top && was.width === after.width && was.height === after.height ) ) {
				return;
			}
			const k = [ was.width / ( after.width || 1 ), was.height / ( after.height || 1 ) ];
			li.animate( [
				{ transformOrigin: '0 0', transform: 'translate(' + ( was.left - after.left ) + 'px,' + ( was.top - after.top ) + 'px) scale(' + k[ 0 ] + ',' + k[ 1 ] + ')' },
				{ transformOrigin: '0 0', transform: 'none' },
			], { duration: 240, easing: 'cubic-bezier(0.2, 0.7, 0.2, 1)' } );
		} );
	}

	window.addEventListener( 'message', ( e ) => {
		const m = e.data || {};
		if ( e.source !== window.parent || m.taselo !== 'panel' ) {
			return;
		}
		if ( typeof m.html === 'string' ) {
			// The lightbox shown in the Lightbox tab opens again, on the same photo, with the new settings.
			const old = lightbox ? opened() : null;
			if ( old ) {
				at = where( old );
			}
			const y = window.scrollY;
			const lists = [ ...box.querySelectorAll( '.tsl-gal__list' ) ].map( ( ul ) => ul.scrollLeft );
			const open = box.querySelectorAll( '.tsl-gal__rest[open]' ).length;
			const before = glide && ! calm.matches ? places() : null;
			glide = false;
			box.innerHTML = '<tsl-gallery class="tsl tsl-block-gallery"><script type="application/json">{}<\/script><div class="tsl-body">' + m.html + '</div></tsl-gallery>';
			[ ...box.querySelectorAll( '.tsl-gal__rest' ) ].slice( 0, open ).forEach( ( rest ) => {
				rest.dataset.quiet = '1'; // the focus stays in the panel
				rest.open = true;
			} );
			window.scrollTo( 0, y );
			// What scrolls sideways goes on from where it was.
			requestAnimationFrame( () => box.querySelectorAll( '.tsl-gal__list' ).forEach( ( ul, i ) => lists[ i ] && ul.scrollTo( { left: lists[ i ], behavior: 'instant' } ) ) );
			mark();
			fitScreen();
			requestAnimationFrame( () => requestAnimationFrame( bring ) ); // once the layout is built
			if ( old ) {
				swap( old );
			}
			if ( before ) {
				slide( before );
			}
			if ( redraw ) {
				requestAnimationFrame( redraw );
			}
			if ( moving ) {
				settling = Date.now() + 260;
				spot();
			}
			if ( showing ) {
				setTimeout( () => showing && lines( true ), 260 );
			}
		}
		if ( m.part && asked.has( m.part.id ) ) {
			const [ resolve, reject ] = asked.get( m.part.id );
			asked.delete( m.part.id );
			m.part.r ? resolve( m.part.r ) : reject( new Error( 'part' ) );
			mark();
		}
		if ( 'edit' in m ) {
			edit = !! m.edit;
			document.body.classList.toggle( 'tsl-frame-edit', edit );
			mark();
		}
		if ( m.arrow ) {
			// Pressed in the panel, with the mouse pointer on the preview: the gallery under it, or else the preview scrolls.
			const done = window.TaseloGalleryKeys && window.TaseloGalleryKeys( m.arrow );
			if ( ! done && ( m.arrow === 'ArrowUp' || m.arrow === 'ArrowDown' ) ) {
				window.scrollBy( { top: m.arrow === 'ArrowUp' ? -60 : 60 } );
			}
		}
		if ( 'lightbox' in m ) {
			lightbox = !! m.lightbox;
			lightbox ? again( 6 ) : shut();
		}
		if ( 'pick' in m ) {
			picked = m.pick || '';
			grow = m.grow || null;
			mark();
			const on = picked && box.querySelector( '[data-key="' + picked + '"]' );
			bring();
			if ( on && m.scroll ) {
				on.scrollIntoView( { block: 'nearest', behavior: 'smooth' } );
			}
		}
	} );

	/**
	 * The chosen photo stays in sight, after each change too: what scrolls sideways (a carousel)
	 * goes to it, and a layout of an add-on shows it in its own way.
	 */
	function bring() {
		const on = edit && picked && [ ...box.querySelectorAll( '[data-key="' + picked + '"]' ) ].find( ( li ) => ! li.classList.contains( 'is-copy' ) );
		const gal = on && on.closest( '.tsl-gal' );
		if ( ! gal ) {
			return;
		}
		if ( gal.taseloShow ) {
			gal.taseloShow( on );
		} else if ( gal.taseloFront ) {
			gal.taseloFront.front( on );
		} else {
			const list = on.closest( '.tsl-gal__list' );
			const a = on.getBoundingClientRect();
			const b = list ? list.getBoundingClientRect() : null;
			if ( b && list.scrollWidth > list.clientWidth + 1 && ( a.left < b.left || a.right > b.right ) ) {
				list.scrollTo( { left: list.scrollLeft + a.left - b.left - ( b.width - a.width ) / 2, behavior: 'instant' } );
			}
		}
	}

	/* Choose and drag ------------------------------------------------------------- */
	// The photo goes with the hand; where it would land, the others make room at once and slide.
	let from = null; // { li, key, x, y, touch, float, last, steps }
	let moving = false;
	let settling = 0; // the photos are still sliding: what is under the hand is not where it will be
	const begin = () => {
		moving = true;
		const r = from.li.getBoundingClientRect();
		const img = from.li.querySelector( 'img' );
		const w = Math.min( 180, r.width * 0.6 );
		const float = document.createElement( 'div' );
		float.className = 'tsl-frame-float';
		Object.assign( float.style, { width: w + 'px', height: w * ( r.height / ( r.width || 1 ) ) + 'px' } );
		if ( img && ( img.currentSrc || img.src ) ) {
			float.style.backgroundImage = 'url("' + ( img.currentSrc || img.src ).replace( /"/g, '%22' ) + '")';
		}
		document.body.append( float );
		document.body.classList.add( 'is-dragging' );
		from.float = float;
		from.steps = 0;
		spot();
		lines( true );
	};
	/** Where the photo was: a dashed place, the same as the frame of the handles. */
	function spot() {
		box.querySelectorAll( '.is-moving' ).forEach( ( n ) => n.classList.remove( 'is-moving' ) );
		const li = from && moving ? box.querySelector( '.tsl-gal__item[data-key="' + from.key + '"]' ) : null;
		if ( li ) {
			li.classList.add( 'is-moving' );
		}
	}
	function follow( x, y ) {
		Object.assign( from.float.style, { left: x + 'px', top: y + 'px' } );
		const next = tile( document.elementFromPoint( x, y ) );
		if ( ! next || next.dataset.key === from.key ) {
			from.last = null; // back on its own place: it may go where it was before
			return;
		}
		// On the left half of a photo it goes before it, on the right half after it (the other way round in right-to-left pages).
		const r = next.getBoundingClientRect();
		const rtl = getComputedStyle( next ).direction === 'rtl';
		const after = ( x > r.left + r.width / 2 ) !== rtl;
		const aim = next.dataset.key + ( after ? '>' : '<' );
		if ( aim === from.last || Date.now() < settling ) {
			return;
		}
		from.last = aim;
		glide = true;
		send( { move: [ from.key, next.dataset.key, after ], joined: from.steps++ > 0 } ); // one step back undoes the whole drag
	}
	const end = () => {
		if ( from && from.float ) {
			from.float.remove();
		}
		document.body.classList.remove( 'is-dragging' );
		from = null;
		moving = false;
		spot();
		lines( false );
	};
	document.addEventListener( 'pointerdown', ( e ) => {
		const li = edit && e.button === 0 && e.pointerType === 'mouse' && ! e.target.closest( '.tsl-frame-grips' ) && tile( e.target );
		from = li && ! inUse( e.target, li ) && ! handMoved( li ) ? { li, key: li.dataset.key, x: e.clientX, y: e.clientY } : null;
	} );
	document.addEventListener( 'pointermove', ( e ) => {
		if ( ! from || from.touch ) {
			return;
		}
		if ( ! moving && Math.hypot( e.clientX - from.x, e.clientY - from.y ) > 8 ) {
			begin();
		}
		if ( moving ) {
			e.preventDefault();
			follow( e.clientX, e.clientY );
		}
	} );
	let dropped = false;
	document.addEventListener( 'pointerup', () => {
		if ( from && ! from.touch ) {
			dropped = moving;
			end();
		}
	} );
	// With a finger: hold, then drag.
	let hold = 0;
	document.addEventListener( 'touchstart', ( e ) => {
		const li = edit && e.touches.length === 1 && tile( e.target );
		clearTimeout( hold );
		if ( li && ! inUse( e.target, li ) && ! handMoved( li ) ) {
			const p = e.touches[ 0 ];
			hold = setTimeout( () => {
				from = { li, key: li.dataset.key, touch: true };
				begin();
				follow( p.clientX, p.clientY );
			}, 320 );
		}
	}, { passive: true } );
	document.addEventListener( 'touchmove', ( e ) => {
		if ( ! from || ! from.touch ) {
			clearTimeout( hold );
			return;
		}
		e.preventDefault();
		follow( e.touches[ 0 ].clientX, e.touches[ 0 ].clientY );
	}, { passive: false } );
	document.addEventListener( 'touchend', () => {
		clearTimeout( hold );
		if ( from && from.touch ) {
			dropped = true;
			end();
		}
	} );

	/* The cells of the gallery, seen while a photo is moved or sized: only where the photos sit on cells (Grid, Bento). */
	const sheet = document.createElement( 'div' );
	sheet.className = 'tsl-frame-lines';
	let showing = false;
	function lines( on ) {
		showing = on;
		const list = on ? box.querySelector( '.tsl-gal__list' ) : null;
		const items = list ? [ ...list.querySelectorAll( '.tsl-gal__item[data-key]:not([hidden])' ) ] : [];
		const L = list ? list.getBoundingClientRect() : null;
		const rects = items.map( ( li ) => li.getBoundingClientRect() ).filter( ( r ) => r.width && r.height );
		// The step between cells: the smallest distance, made exact over the whole gallery.
		const steps = ( v ) => {
			const u = [ ...new Set( v.map( Math.round ) ) ].sort( ( p, q ) => p - q );
			const step = u.slice( 1 ).reduce( ( m, x, i ) => Math.min( m, x - u[ i ] ), Infinity );
			const far = u[ u.length - 1 ];
			return Number.isFinite( step ) && step > 0 ? far / Math.max( 1, Math.round( far / step ) ) : Infinity;
		};
		if ( ! L || rects.length < 2 ) {
			sheet.remove();
			return;
		}
		const lefts = rects.map( ( r ) => r.left - L.left );
		const tops = rects.map( ( r ) => r.top - L.top );
		const w = Math.min( ...rects.map( ( r ) => r.width ) );
		const h = Math.min( ...rects.map( ( r ) => r.height ) );
		let px = steps( lefts );
		let py = steps( tops );
		px = Number.isFinite( px ) ? px : 0;
		py = Number.isFinite( py ) ? py : 0;
		const gap = px ? px - w : py ? py - h : 0;
		px = px || w + gap;
		py = py || h + gap;
		// Every photo on the same cells, or no lines: rows of different heights have no cells.
		const fits = ( v, step ) => v.every( ( x ) => Math.abs( x / step - Math.round( x / step ) ) * step < 2 );
		if ( gap < 0 || px < 20 || py < 20 || ! fits( lefts, px ) || ! fits( tops, py ) || Math.abs( py - h - gap ) > 2 ) {
			sheet.remove();
			return;
		}
		const rows = Math.ceil( ( L.height + gap ) / py ) + 1;
		Object.assign( sheet.style, { left: L.left - gap / 2 + 'px', top: L.top - gap / 2 + 'px', width: L.width + gap + 'px', height: rows * py + 'px', backgroundSize: px + 'px ' + py + 'px' } );
		document.body.append( sheet );
	}

	document.addEventListener( 'contextmenu', ( e ) => from && e.preventDefault() );
	document.addEventListener( 'dragstart', ( e ) => edit && e.preventDefault() );

	// A click chooses a photo; two quick clicks (or taps) on it open it in the lightbox, as a visitor sees it.
	let last = null; // { key, at } of the click before
	function visit( li ) {
		const a = li.querySelector( 'a.tsl-gal__link:not(.tsl-gal__link--out), a.tsl-gal__open' );
		if ( ! a ) {
			return; // a photo that leads to a page, or a gallery without the lightbox
		}
		const was = edit;
		edit = false;
		a.click();
		edit = was;
	}
	document.addEventListener(
		'click',
		( e ) => {
			if ( e.target.closest && e.target.closest( '.tsl-gal__pages a, .tsl-gal__zip' ) ) {
				e.preventDefault(); // the gallery changes part by itself; the ZIP is of the published one
			}
			if ( e.target.closest && e.target.closest( '.tsl-lightbox' ) ) {
				return; // the lightbox works as for a visitor
			}
			if ( ! edit ) {
				const a = e.target.closest && e.target.closest( 'a[href]' );
				if ( a && a.matches( '.tsl-gal__link--out, .tsl-gal__note a' ) ) {
					e.preventDefault(); // a link would leave the panel
				}
				return;
			}
			if ( e.target.closest( NAV ) ) {
				return;
			}
			const li = tile( e.target );
			if ( li && inUse( e.target, li ) ) {
				last = null;
				return;
			}
			const slid = downAt && Math.hypot( e.clientX - downAt[ 0 ], e.clientY - downAt[ 1 ] ) > 6;
			e.preventDefault();
			if ( li && li.closest( '.tsl-gal--hand' ) && li.parentElement.querySelector( ':scope > .is-center' ) && ! li.classList.contains( 'is-center' ) ) {
				// A card out of the middle (the Fan's) comes to the middle, as on the site; and its photo is chosen.
				// (A page of the book does not turn: it is chosen, and stays in sight; the arrows turn the pages.)
				if ( ! slid ) {
					send( { pick: li.dataset.key } );
				}
				return;
			}
			e.stopPropagation();
			if ( slid && li && handMoved( li ) ) {
				return;
			}
			if ( li && ! dropped ) {
				const twice = last && last.key === li.dataset.key && e.timeStamp - last.at < 450;
				last = twice ? null : { key: li.dataset.key, at: e.timeStamp };
				send( { pick: li.dataset.key } );
				if ( twice ) {
					visit( li );
				}
			}
			dropped = false;
		},
		true
	);
	// Undo and redo also when the preview has the focus.
	document.addEventListener( 'keydown', ( e ) => {
		// A field of the preview (a password, a search) keeps its own undo.
		const field = e.target.closest && e.target.closest( 'input, textarea, select, [contenteditable]' );
		if ( ( e.metaKey || e.ctrlKey ) && e.key.toLowerCase() === 'z' && ! field ) {
			e.preventDefault();
			send( { key: e.shiftKey ? 'redo' : 'undo' } );
		} else if ( ( e.key === 'Backspace' || e.key === 'Delete' ) && ! ( e.metaKey || e.ctrlKey || e.altKey ) && ! field ) {
			// The photo chosen in the preview leaves the gallery, as with the bin of its panel.
			e.preventDefault();
			send( { key: 'remove' } );
		}
	} );
	/** The same function as in tsl-editor.js: the folders are opened here, because their entries cannot be sent to the panel. */
	async function filesOf( data ) {
		const entries = [ ...data.items ].filter( ( x ) => x.kind === 'file' ).map( ( x ) => ( x.webkitGetAsEntry ? x.webkitGetAsEntry() : null ) );
		const files = [ ...data.files ];
		const lost = [];
		if ( ! entries.some( ( x ) => x && x.isDirectory ) ) {
			return { files, lost };
		}
		const out = [];
		const paths = [];
		const open = async ( entry, deep ) => {
			try {
				if ( entry.isFile ) {
					out.push( await new Promise( ( yes, no ) => entry.file( yes, no ) ) );
					paths.push( entry.fullPath ); // the folders: a File keeps them only on this side
				} else if ( deep < 5 ) {
					const reader = entry.createReader();
					for ( let list; ( list = await new Promise( ( yes, no ) => reader.readEntries( yes, no ) ) ).length; ) {
						for ( const x of list.filter( ( y ) => y.name[ 0 ] !== '.' ) ) {
							await open( x, deep + 1 );
						}
					}
				}
			} catch ( e ) {
				lost.push( entry.name );
			}
		};
		for ( const entry of entries ) {
			if ( entry ) {
				await open( entry, 0 );
			}
		}
		return { files: out, lost, paths };
	}
	// Files dropped on the preview go to the panel's own upload.
	[ 'dragover', 'drop' ].forEach( ( type ) =>
		document.addEventListener( type, ( e ) => {
			if ( e.dataTransfer && [ ...e.dataTransfer.types ].includes( 'Files' ) ) {
				e.preventDefault();
				if ( type === 'drop' && e.dataTransfer.files.length ) {
					filesOf( e.dataTransfer ).then( send );
				}
			}
		} )
	);

	send( { ready: true } );
	// How tall the gallery is: the panel shows no empty page under it. With the lightbox open, the whole screen.
	let saidTall = 0;
	let saidWide = '';
	/**
	 * From where to where the galleries are seen, across the page: "left,width", or empty when they take it all.
	 * A gallery with a background of its own is seen whole; one without, by its photos and its buttons.
	 */
	const across = ( main ) => {
		const all = window.innerWidth;
		let from = all;
		let to = 0;
		const add = ( el ) => {
			const r = el.getBoundingClientRect();
			if ( r.width && r.height ) {
				from = Math.min( from, Math.max( 0, r.left ) );
				to = Math.max( to, Math.min( all, r.right ) );
			}
		};
		const gals = [ ...main.querySelectorAll( '.tsl-gal' ) ].filter( ( g ) => ! g.parentElement.closest( '.tsl-gal' ) );
		if ( ! gals.length || [ ...main.children ].some( ( el ) => ! el.matches( '.tsl-gal, script, style, link' ) && ! el.querySelector( '.tsl-gal' ) && el.getBoundingClientRect().height ) ) {
			return ''; // something else on the page: all of it
		}
		for ( const g of gals ) {
			const bg = getComputedStyle( g ).backgroundColor;
			const own = bg && ! /^(transparent|rgba\(0, 0, 0, 0\))$/.test( bg );
			const views = own ? [] : g.querySelectorAll( '.tsl-gal__view, .tsl-space' ); // .tsl-space: a layout of Pro that draws itself, over its hidden photos
			if ( ! views.length ) {
				add( g );
				continue;
			}
			views.forEach( add );
			g.querySelectorAll( 'button, [role="tab"], input, select, a.tsl-btn' ).forEach( ( el ) => {
				if ( ! el.closest( 'dialog, .tsl-lightbox' ) ) {
					add( el );
				}
			} );
		}
		// Whole pixels inside the photos, never outside: no line of white page at their edges.
		const left = Math.ceil( from );
		const width = Math.floor( to ) - left;
		return to > from && width < all - 4 ? left + ',' + width : '';
	};
	setInterval( () => {
		const main = document.getElementById( 'tsl-frame' );
		const open = document.querySelector( 'dialog[open], .tsl-lightbox.is-open, .tsl-lightbox[open]' );
		const tall = open || ! main ? window.innerHeight : Math.ceil( main.getBoundingClientRect().height + window.scrollY + main.getBoundingClientRect().top );
		if ( ! open && tall <= window.innerHeight && window.scrollY ) {
			window.scrollTo( 0, 0 ); // all of it is seen: from its top
		}
		if ( tall !== saidTall ) {
			saidTall = tall;
			send( { tall } );
		}
		// A photo opened with two clicks: the panel follows the photo the lightbox shows (not in the Lightbox tab, which shows the lightbox itself).
		const shown = open && ! lightbox && open.matches( 'dialog.tsl-lightbox' ) ? box.querySelectorAll( 'a.tsl-gal__link:not(.tsl-gal__link--out), a.tsl-gal__open' ) : null;
		const seen = shown ? [ ...shown ].filter( ( a ) => ! a.closest( '.tsl-gal__item[hidden], .is-copy' ) )[ where( open ) ] : null;
		const key = seen && seen.closest( '.tsl-gal__item[data-key]' ) ? seen.closest( '.tsl-gal__item[data-key]' ).dataset.key : '';
		if ( key && key !== picked ) {
			picked = key;
			send( { seen: key } );
		}
		// How wide the photos are, and where: the panel shows no empty page beside them either.
		const wide = open || ! main ? '' : across( main );
		if ( wide !== saidWide ) {
			saidWide = wide;
			send( { wide: wide ? wide.split( ',' ).map( Number ) : [] } );
		}
	}, 300 );
} )();
