/**
 * Taselo Hub: opens its windows, copies the technical summary, lights the cards under the mouse, plays or stops the moving logo, and moves the mosaic behind the cards.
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

	// The colours of the site, for every Taselo plugin: chosen here, once.
	const place = document.getElementById( 'tsl-colours' );
	if ( place && window.TaseloColours && T.colours ) {
		const words = T.colours.words;
		const t = ( text ) => words[ text ] || text;
		const save = document.createElement( 'button' );
		const say = document.createElement( 'span' );
		const foot = document.createElement( 'div' );
		let colours = null;
		let edits = 0;
		const draw = ( now ) => {
			colours = window.TaseloColours( now, t );
			place.replaceChildren( colours.node, foot );
			const edited = () => {
				edits++;
				save.disabled = false;
				say.textContent = '';
			};
			colours.node.addEventListener( 'input', edited );
			colours.node.addEventListener( 'click', ( e ) => e.target.closest( '.tsl-colours__back' ) && edited() );
		};
		save.type = 'button';
		save.className = 'tsl-hub__btn tsl-hub__btn--ink';
		save.textContent = t( 'Save the colours' );
		save.disabled = true;
		say.className = 'tsl-hub__say';
		say.setAttribute( 'role', 'status' );
		foot.className = 'tsl-hub__save';
		foot.append( save, say );
		save.addEventListener( 'click', async () => {
			const next = colours.read();
			if ( ! next ) {
				return;
			}
			const at = edits;
			save.disabled = true;
			try {
				const body = new URLSearchParams( { action: 'taselo_colours', nonce: T.colours.nonce, colours: JSON.stringify( next ) } );
				const r = await ( await fetch( T.colours.ajax, { method: 'POST', credentials: 'same-origin', body } ) ).json();
				if ( ! r.success ) {
					throw new Error();
				}
				if ( at === edits ) { // nothing was changed while it was sent
					draw( r.data );
					say.textContent = t( 'Saved' );
				}
			} catch ( e ) {
				save.disabled = false;
				say.textContent = t( 'It did not work. Try again.' );
			}
		} );
		window.addEventListener( 'beforeunload', ( e ) => {
			if ( ! save.disabled ) {
				e.preventDefault();
			}
		} );
		draw( T.colours.now );
		if ( location.hash === '#tsl-colours' ) { // drawn after the page: the browser did not find its place yet
			place.scrollIntoView( { block: 'center' } );
			place.querySelector( 'input' ).focus( { preventScroll: true } );
		}
	}

	// A soft light follows the mouse on a card (tsl-hub.css). Only with a mouse, and not with less motion.
	if ( window.matchMedia( '(hover: hover) and (pointer: fine)' ).matches && ! window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
		let last = null;
		let frame = 0;
		document.addEventListener( 'pointermove', ( e ) => {
			if ( 'mouse' !== e.pointerType ) {
				return;
			}
			last = e;
			frame = frame || window.requestAnimationFrame( () => {
				frame = 0;
				const piece = last.target.closest && last.target.closest( '.tsl-hub__piece' );
				if ( piece ) {
					const r = piece.getBoundingClientRect();
					piece.style.setProperty( '--tsl-mx', ( last.clientX - r.left ) + 'px' );
					piece.style.setProperty( '--tsl-my', ( last.clientY - r.top ) + 'px' );
				}
			} );
		}, { passive: true } );
	}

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

/* Behind the cards, the mosaic of the website, moving: some places are empty and a tile falls into each, in the colour
   of one of the plugins; the tiles near the mouse light up, and a click on the page sends a wave. Without this, or
   with less motion, the still tiles of tsl-hub.css stay. */
( function () {
	'use strict';

	const hub = document.querySelector( '.tsl-hub' );
	if ( ! hub || window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches || ! window.CanvasRenderingContext2D || ! CanvasRenderingContext2D.prototype.roundRect ) {
		return;
	}
	const canvas = document.createElement( 'canvas' );
	canvas.className = 'tsl-hub__mosaic';
	canvas.setAttribute( 'aria-hidden', 'true' );
	hub.prepend( canvas );
	hub.classList.add( 'has-mosaic' );
	const g = canvas.getContext( '2d' );
	const pitch = 64, side = 56;

	let W = 0, H = 0, cols = 0, ghost, edge, lits = [], light = false;
	let wait = 0.6, count = 0, before = 0, drawn = false, turnOf = 0;
	const full = new Map(), falls = [], waves = [];
	const hand = { x: -1e4, y: -1e4, gx: -1e4, gy: -1e4, on: 0, goal: 0 };

	const rnd = ( a, b ) => a + Math.random() * ( b - a );
	const clamp = ( v ) => Math.min( 1, Math.max( 0, v ) );
	// The same places are empty every time.
	const chance = ( a, b ) => { const x = Math.sin( a * 127.1 + b * 311.7 ) * 43758.5453; return x - Math.floor( x ); };
	const empty = ( c, r ) => chance( c + 3, r + 9 ) < 0.15;
	// Strongest under the bar, gone before the end of the screen.
	const fade = ( top ) => clamp( 1.05 - top / ( H * 0.88 ) );
	// Any colour of the page, as three numbers.
	const rgb = ( value ) => { canvas.style.color = value; const m = getComputedStyle( canvas ).color.match( /[\d.]+/g ); canvas.style.color = ''; return m ? m.slice( 0, 3 ).join( ',' ) : '128,128,128'; };

	function sprite( pad, paint ) {
		const c = document.createElement( 'canvas' );
		c.width = c.height = Math.ceil( ( side + pad * 2 ) * 2 );
		const x = c.getContext( '2d' );
		x.scale( 2, 2 );
		x.translate( pad, pad );
		x.beginPath();
		x.roundRect( 0.75, 0.75, side - 1.5, side - 1.5, 14 );
		paint( x );
		c.span = 1 + pad * 2 / side;
		return c;
	}

	// The tiles in the colours of the page as it is now: light or dark, and one lit tile for each plugin.
	function paints() {
		const ink = rgb( getComputedStyle( hub ).color );
		light = ink.split( ',' ).reduce( ( a, b ) => a + Number( b ), 0 ) < 380;
		const first = rgb( getComputedStyle( hub ).getPropertyValue( '--tsl-c' ) || '#3b82f6' );
		const all = [ ...hub.querySelectorAll( '.tsl-hub__piece' ) ].map( ( p ) => rgb( getComputedStyle( p ).getPropertyValue( '--tsl-c' ) ) );
		const colours = [ ...new Set( all.length ? all : [ first ] ) ];
		ghost = sprite( 2, ( x ) => { x.fillStyle = `rgba(${ ink },${ light ? 0.03 : 0.035 })`; x.fill(); x.strokeStyle = `rgba(${ ink },${ light ? 0.1 : 0.09 })`; x.stroke(); } );
		edge = sprite( 14, ( x ) => { x.shadowColor = `rgba(${ ink },${ light ? 0.35 : 0.8 })`; x.shadowBlur = 10; x.strokeStyle = `rgba(${ ink },${ light ? 0.45 : 0.6 })`; x.lineWidth = 1.5; x.stroke(); } );
		lits = colours.map( ( c ) => sprite( side * 0.8, ( x ) => {
			x.shadowColor = `rgba(${ c },${ light ? 0.55 : 0.9 })`; x.shadowBlur = side * 0.9;
			x.fillStyle = `rgb(${ c })`; x.fill(); x.shadowBlur = 0;
			const l = x.createLinearGradient( 0, 0, side, side );
			l.addColorStop( 0, 'rgba(255,255,255,.55)' ); l.addColorStop( 0.45, 'rgba(255,255,255,.06)' ); l.addColorStop( 1, 'rgba(0,0,0,.28)' );
			x.fillStyle = l; x.fill(); x.strokeStyle = 'rgba(255,255,255,.4)'; x.stroke();
		} ) );
		lits.forEach( ( s, i ) => { s.tint = colours[ i ]; } );
		drawn = false;
	}

	function size() {
		const w = canvas.clientWidth, h = canvas.clientHeight;
		if ( ! w || ( w === W && h === H ) ) {
			return;
		}
		W = w; H = h;
		const D = Math.min( window.devicePixelRatio || 1, 1.5 );
		canvas.width = W * D; canvas.height = H * D;
		g.setTransform( D, 0, 0, D, 0, 0 );
		cols = Math.ceil( W / pitch ) + 1;
		falls.length = waves.length = 0; full.clear(); drawn = false;
	}

	function tile( s, x, top, alpha, scale = 1, turn = 0 ) {
		if ( alpha < 0.005 ) {
			return;
		}
		const w = side * scale * s.span;
		g.globalAlpha = Math.min( 1, alpha );
		if ( ! turn ) {
			g.drawImage( s, x - w / 2, top - w / 2, w, w );
			return;
		}
		g.save(); g.translate( x, top ); g.rotate( turn ); g.drawImage( s, -w / 2, -w / 2, w, w ); g.restore();
	}

	function drop( last ) {
		for ( let i = 0; i < 40; i++ ) {
			const c = Math.floor( Math.random() * cols ), r = 1 + Math.floor( Math.random() * Math.max( 1, last - 2 ) ), k = c + '_' + r;
			if ( ! empty( c, r ) || full.has( k ) || falls.some( ( f ) => f.c === c ) || fade( ( r + 0.5 ) * pitch ) < 0.25 ) {
				continue;
			}
			falls.push( { c, r, k, y: -pitch * 2, v: rnd( 120, 200 ), turn: rnd( -2.6, 2.6 ), spin: rnd( -0.7, 0.7 ), s: lits[ turnOf++ % lits.length ] } );
			return;
		}
	}

	function draw( t, dt ) {
		const last = Math.ceil( H / pitch );
		wait -= dt;
		if ( wait < 0 && falls.length < 3 ) { wait = ++count < 4 ? 0.4 : rnd( 1.4, 3.2 ); drop( last ); }
		for ( let i = waves.length; i--; ) {
			if ( ( waves[ i ].t += dt ) > 1.7 ) {
				waves.splice( i, 1 );
			}
		}
		// Nothing moves: what is on screen is still right.
		const quiet = ! falls.length && ! waves.length && ! full.size && hand.on < 0.01;
		if ( quiet && drawn ) {
			return;
		}
		drawn = quiet;
		g.clearRect( 0, 0, W, H );
		for ( let r = 0; r <= last; r++ ) {
			for ( let c = 0; c < cols; c++ ) {
				const x = 12 + c * pitch + side / 2 - 4, top = 10 + ( r + 0.5 ) * pitch - 4, q = fade( top );
				if ( q <= 0 ) {
					continue;
				}
				if ( ! empty( c, r ) ) {
					let glow = 0;
					if ( hand.on > 0.01 ) { const d = Math.hypot( x - hand.x, top - hand.y ) / pitch; if ( d < 3.2 ) { glow += hand.on * Math.exp( -d * d * 0.55 ) * 0.9 / Math.max( q, 0.45 ); } }
					for ( const w of waves ) { const d = Math.hypot( c - w.c, r - w.r ) - w.t * 4.2; if ( d < 2 && d > -2 ) { glow += Math.exp( -d * d * 1.5 ) * Math.pow( 1 - w.t / 1.7, 1.6 ); } }
					tile( ghost, x, top, q ); tile( edge, x, top, q * glow * 0.6 );
					continue;
				}
				const at = full.get( c + '_' + r );
				if ( at ) {
					const age = t - at.t;
					tile( at.s, x, top, q * ( light ? 0.8 : 1 ) * ( age < 0.3 ? 1 : 0.42 + 0.58 * Math.exp( -( age - 0.3 ) * 1.3 ) ) * clamp( ( 11 - age ) / 4 ), 1 + 0.12 * Math.exp( -age * 7 ) );
				}
			}
		}
		for ( const [ k, at ] of full ) {
			if ( t - at.t > 11 ) {
				full.delete( k );
			}
		}
		for ( let i = falls.length; i--; ) {
			const f = falls[ i ], goal = 10 + ( f.r + 0.5 ) * pitch - 4, left = goal - f.y;
			f.v = Math.min( f.v + 340 * dt, 520 );
			f.y += Math.min( f.v, 90 + Math.max( 0, left ) * 3.2 ) * dt;
			const near = clamp( 1 - left / ( pitch * 2.2 ) ), x = 12 + f.c * pitch + side / 2 - 4, q = Math.max( 0.45, fade( goal ) ) * ( light ? 0.8 : 1 ), tail = 220 * ( 1 - near * 0.8 );
			f.turn += f.spin * dt * ( 1 - near );
			const l = g.createLinearGradient( 0, f.y - tail, 0, f.y );
			l.addColorStop( 0, `rgba(${ f.s.tint },0)` ); l.addColorStop( 1, `rgba(${ f.s.tint },.4)` );
			g.fillStyle = l;
			g.globalAlpha = q; g.fillRect( x - 1, f.y - tail, 2, tail );
			g.globalAlpha = q * 0.25; g.fillRect( x - side * 0.32, f.y - tail * 0.7, side * 0.64, tail * 0.7 );
			tile( f.s, x, f.y, q, 0.72 + 0.28 * near, f.turn * ( 1 - near ) * ( 1 - near ) );
			if ( left < 1.5 ) { falls.splice( i, 1 ); full.set( f.k, { t, s: f.s } ); waves.push( { c: f.c, r: f.r, t: 0 } ); }
		}
		g.globalAlpha = 1;
	}

	function frame( ms ) {
		const t = ms / 1000, dt = Math.min( 0.05, Math.max( 0, t - before ) );
		before = t;
		// The light follows the mouse softly, and comes and goes softly.
		const k = 1 - Math.exp( -dt * 14 );
		hand.x += ( hand.gx - hand.x ) * k; hand.y += ( hand.gy - hand.y ) * k;
		hand.on += ( hand.goal - hand.on ) * ( 1 - Math.exp( -dt * 6 ) );
		draw( t, dt );
		window.requestAnimationFrame( frame );
	}

	size();
	paints();
	window.addEventListener( 'resize', size );
	// Light, dark or as the computer: the tiles take the new colours.
	new MutationObserver( paints ).observe( document.body, { attributes: true, attributeFilter: [ 'class' ] } );
	window.matchMedia( '(prefers-color-scheme: dark)' ).addEventListener( 'change', paints );
	if ( window.matchMedia( '(hover: hover) and (pointer: fine)' ).matches ) {
		const place = ( e ) => { const b = canvas.getBoundingClientRect(); return [ e.clientX - b.left, e.clientY - b.top ]; };
		window.addEventListener( 'pointermove', ( e ) => {
			if ( 'mouse' !== e.pointerType ) {
				return;
			}
			const [ x, y ] = place( e );
			if ( 0 === hand.goal ) { hand.x = x; hand.y = y; }
			hand.gx = x; hand.gy = y; hand.goal = 1;
		}, { passive: true } );
		document.documentElement.addEventListener( 'pointerleave', () => { hand.goal = 0; } );
		window.addEventListener( 'blur', () => { hand.goal = 0; } );
		window.addEventListener( 'pointerdown', ( e ) => {
			if ( 'mouse' !== e.pointerType || e.button || ! e.target.closest || e.target.closest( '.tsl-hub__piece, dialog, a, button, #adminmenuwrap, #wpadminbar' ) ) {
				return;
			}
			const [ x, y ] = place( e );
			if ( waves.length < 4 ) {
				waves.push( { c: Math.round( ( x - 12 - side / 2 + 4 ) / pitch ), r: Math.round( ( y - 10 + 4 ) / pitch - 0.5 ), t: 0 } );
			}
		}, { passive: true } );
	}
	window.requestAnimationFrame( frame );
}() );
