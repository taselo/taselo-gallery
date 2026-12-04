/**
 * The Curtains layout of Taselo Gallery: its own script, loaded only where a gallery shows it.
 */
( function () {
	'use strict';
	const G = window.TaseloGalleryLayouts;
	if ( ! G ) {
		return;
	}
	const { byTab } = G.kit;

	/* Curtains: in each row one photo is open, the others are strips. The mouse and the keyboard open
	one by going there, a finger by touching it; a second touch opens it in the lightbox. */
	G.layout( 'curtains', ( self, gal ) => {
		if ( gal.classList.contains( 'tsl-gal--covers' ) ) {
			return;
		}
		const most = Math.max( 2, Number( gal.dataset.strips ) || 7 );
		const opened = new WeakSet();
		const spread = ( row ) => {
			const n = row.length;
			const open = row.find( ( li ) => opened.has( li ) );
			const share = n < 2 ? 1 : { 2: 0.7, 3: 0.62, 4: 0.58 }[ n ] || 0.54;
			row.forEach( ( li ) => {
				li.classList.toggle( 'is-open', li === open );
				li.style.setProperty( '--n', n );
				li.style.setProperty( '--open', share );
				li.style.setProperty( '--share', li === open ? share : ( 1 - share ) / ( n - 1 ) );
			} );
		};
		const rows = new WeakMap();
		const build = () => {
			let at = 0;
			gal.querySelectorAll( '.tsl-gal__list' ).forEach( ( ul ) => {
				const items = [ ...ul.children ].filter( ( li ) => ! li.hidden );
				const count = Math.ceil( items.length / most );
				for ( let r = 0, from = 0; r < count; r++ ) {
					const to = Math.round( ( items.length * ( r + 1 ) ) / count );
					const row = items.slice( from, to );
					from = to;
					if ( ! row.some( ( li ) => opened.has( li ) ) ) {
						opened.add( row[ ( 1 + 2 * at ) % row.length ] );
					}
					++at;
					row.forEach( ( li ) => rows.set( li, row ) );
					spread( row );
				}
			} );
			gal.classList.add( 'is-drawn' );
		};
		const open = ( li ) => {
			const row = rows.get( li );
			if ( row && ! opened.has( li ) ) {
				row.forEach( ( x ) => opened.delete( x ) );
				opened.add( li );
				spread( row );
			}
		};
		const item = ( e ) => e.target.closest( '.tsl-gal__item' );
		let finger = false;
		let near = null; // the photo the mouse pointer was on last: its row answers the arrow keys
		let keyed = null; // where the pointer was when a key opened a photo: until it moves, it opens nothing
		let pointer = null;
		gal.addEventListener( 'pointermove', ( e ) => {
			if ( keyed && Math.hypot( e.clientX - keyed[ 0 ], e.clientY - keyed[ 1 ] ) > 3 ) {
				keyed = null;
				if ( e.pointerType === 'mouse' && item( e ) ) {
					open( item( e ) );
				}
			}
			pointer = [ e.clientX, e.clientY ];
		} );
		gal.addEventListener( 'pointerover', ( e ) => {
			if ( keyed ) {
				return; // the photos moved under a still pointer
			}
			near = item( e ) || near;
			return e.pointerType === 'mouse' && item( e ) && open( item( e ) );
		} );
		// The arrow keys open the photo beside, in the row with the focus or under the mouse pointer.
		gal.addEventListener( 'keydown', ( e ) => {
			if ( ( e.key !== 'ArrowLeft' && e.key !== 'ArrowRight' ) || e.target.closest( 'input, textarea, select' ) ) {
				return;
			}
			const here = document.activeElement && gal.contains( document.activeElement ) ? document.activeElement.closest( '.tsl-gal__item' ) : null;
			const row = rows.get( here || near ) || rows.get( gal.querySelector( '.tsl-gal__item:not([hidden])' ) );
			if ( ! row ) {
				return;
			}
			const ltr = getComputedStyle( row[ 0 ] ).direction !== 'rtl';
			const now = row.findIndex( ( li ) => opened.has( li ) );
			const next = row[ now + ( ( e.key === 'ArrowRight' ) === ltr ? 1 : -1 ) ];
			e.preventDefault();
			if ( next ) {
				keyed = pointer || [ -1, -1 ];
				open( next );
				near = next;
				const link = here && next.querySelector( 'a[href], button' );
				if ( link ) {
					link.focus( { preventScroll: true } );
				}
			}
		} );
		gal.addEventListener( 'pointerdown', ( e ) => ( finger = e.pointerType !== 'mouse' ), true );
		gal.addEventListener( 'focusin', ( e ) => byTab() && item( e ) && open( item( e ) ) );
		gal.addEventListener( 'click', ( e ) => {
			const li = item( e );
			if ( finger && e.detail && li && rows.has( li ) && ! opened.has( li ) ) {
				e.preventDefault();
				e.stopImmediatePropagation();
				open( li );
			}
		}, true );
		gal.addEventListener( 'tsl:filter', build );
		gal.taseloCurtains = build;
		build();
	} );
} )();
