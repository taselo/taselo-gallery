/**
 * The panel of taselo.gallery: a real preview on one side, few and clear choices on the other.
 *
 * - Every change is saved by itself and can be undone (Ctrl/Cmd + Z).
 * - The preview is the gallery rendered by the site, with the theme's fonts and colours, at the
 *   real width of a computer, tablet or phone. Photos can be chosen and dragged in it.
 * - The options come from the product (Plugin.php: all_options), declared once for block and panel.
 *
 * No build step, no dependencies beyond wp.apiFetch, wp.media and wp.a11y.
 *
 * Other scripts join in before this one: window.taseloGalleryPanel = [ ( kit ) => ( { … } ) ]. The kit is
 * what this file shares (see "For add-ons" at the end); what comes back is called by its name, as X.name.
 */

/**
 * Albums in the panel: the galleries an album shows, in order, with a name, a caption and a cover of their own
 * in it. It joins tsl-editor.js as the add-ons do (window.taseloGalleryPanel), before it starts.
 */
( function () {
	'use strict';

	( window.taseloGalleryPanel = window.taseloGalleryPanel || [] ).push( ( K ) => {
	const { D, S, api, t, speak, h, btn, iconBtn, change, go, ask, askTicks, menuOf, closeActions, toast, later, know, library, refresh, state, picture, panel } = K;
	let uid = 8000; // The ids of the panel itself begin at 1, those of Pro at 9000.

	/** The name, caption and cover of a gallery in one album. */
	function askEntry( g, e, done ) {
		const value = Object.assign( { name: '', caption: '', cover: 0 }, e );
		let thumb = thumbOf( value.cover ) || value.thumb || '';
		const field = ( label, key, max, hint ) => {
			const fid = 'tsl-s-e-' + ++uid;
			return h( 'div', { class: 'tsl-s-field' }, h( 'label', { class: 'tsl-s-label', for: fid, text: label } ), h( 'input', { type: 'text', class: 'tsl-s-input', id: fid, maxlength: max, placeholder: hint, value: value[ key ], oninput: ( ev ) => ( value[ key ] = ev.target.value ) } ) );
		};
		const cover = h( 'div', { class: 'tsl-s-before' } );
		const draw = () => cover.replaceChildren( ...[
			thumb ? h( 'img', { src: thumb, alt: '' } ) : '',
			btn( t( 'Choose' ), { onclick: () => {
				box.close(); // the library opens above the page, not above a window
				library( { title: t( 'Cover' ), multiple: false }, ( [ a ] ) => {
					know( a );
					askEntry( g, Object.assign( value, { cover: a.id, thumb: thumbOf( a.id ) } ), done );
				}, () => askEntry( g, value, done ) );
			} } ),
			value.cover ? btn( t( 'Remove' ), { onclick: () => {
				value.cover = 0;
				thumb = '';
				draw();
			} } ) : '',
		].filter( Boolean ) );
		draw();
		const box = ask( g.name, [
			h( 'p', { class: 'tsl-s-help', text: t( 'Only in this album: the gallery does not change.' ) } ),
			field( t( 'Name in this album' ), 'name', 60, g.name ), field( t( 'Caption' ), 'caption', 200, t( 'Optional' ) ),
			h( 'div', { class: 'tsl-s-field' }, h( 'span', { class: 'tsl-s-label', text: t( 'Cover' ) } ), cover ),
		], () => done( { name: value.name.trim(), caption: value.caption.trim(), cover: value.cover } ) );
	}
	/* Albums: the galleries they show, in order ------------------------------------------------ */
	const galleryOf = ( id ) => D.others.find( ( g ) => g.id === id );
	const entryOf = ( id ) => ( S.data.entries || {} )[ id ] || {};
	const entryName = ( g ) => entryOf( g.id ).name || g.name;
	const thumbOf = ( id ) => ( id && S.photos[ id ] ? S.photos[ id ].thumb : '' );
	const entryThumb = ( g ) => thumbOf( entryOf( g.id ).cover ) || g.thumb;
	const inside = () => S.data.albums.map( galleryOf ).filter( Boolean );
	function setEntry( id, patch, key ) {
		change( () => {
			const next = Object.assign( {}, S.data.entries );
			next[ id ] = Object.assign( { name: '', caption: '', cover: 0 }, next[ id ], patch );
			S.data.entries = next;
		}, 'entry' + id + key );
	}
	/** Puts one gallery in the place of another. */
	function moveEntry( id, target ) {
		const to = S.data.albums.indexOf( target );
		if ( id === target || to < 0 || ! S.data.albums.includes( id ) ) {
			return;
		}
		change( () => {
			const list = S.data.albums.filter( ( x ) => x !== id );
			list.splice( to, 0, id );
			S.data.albums = list;
		} );
		refresh( true );
		const all = inside();
		speak( t( '%1$s: %2$d of %3$d', entryName( galleryOf( id ) ), all.findIndex( ( g ) => g.id === id ) + 1, all.length ) );
	}
	function openEntry( id ) {
		const g = galleryOf( id );
		if ( g ) {
			askEntry( g, entryOf( id ), ( e ) => {
				setEntry( id, e, 'all' + Date.now() );
				refresh( true );
			} );
		}
	}
	/** Drags the rows of a list: with the mouse from anywhere, with a finger from the handle. */
	function dragRows( list, done ) {
		list.addEventListener( 'pointerdown', ( e ) => {
			const li = e.target.closest( 'li' );
			const grip = e.target.closest( '.tsl-s-grip' );
			if ( ! li || e.button !== 0 || ( ! grip && ( e.pointerType !== 'mouse' || e.target.closest( 'button, a, input, .tsl-s-entry' ) ) ) ) {
				return;
			}
			const rows = [ ...list.children ];
			const boxes = rows.map( ( r ) => r.getBoundingClientRect() );
			const from = rows.indexOf( li );
			const gap = rows.length > 1 ? boxes[ 1 ].top - boxes[ 0 ].bottom : 0;
			const start = panel.scrollTop;
			let to = from;
			let moving = false;
			const move = ( ev ) => {
				const by = ev.clientY - e.clientY + panel.scrollTop - start;
				if ( ev.pointerId !== e.pointerId || ( ! moving && Math.abs( by ) < 5 ) ) {
					return;
				}
				ev.preventDefault();
				moving = true;
				list.classList.add( 'is-sorting' );
				li.classList.add( 'is-held' );
				li.style.transform = 'translateY(' + by + 'px)';
				to = from;
				boxes.forEach( ( r, k ) => {
					const middle = r.top + r.height / 2;
					if ( k > from && boxes[ from ].bottom + by > middle ) {
						to = k;
					} else if ( k < from && to >= from && boxes[ from ].top + by < middle ) {
						to = k;
					}
				} );
				const room = boxes[ from ].height + gap;
				rows.forEach( ( r, k ) => k !== from && ( r.style.transform = k > from && k <= to ? 'translateY(' + -room + 'px)' : k < from && k >= to ? 'translateY(' + room + 'px)' : '' ) );
				const p = panel.getBoundingClientRect();
				panel.scrollTop += ev.clientY < p.top + 40 ? -10 : ev.clientY > p.bottom - 40 ? 10 : 0;
			};
			const end = ( keep ) => {
				document.removeEventListener( 'pointermove', move );
				document.removeEventListener( 'pointerup', up );
				document.removeEventListener( 'pointercancel', stop );
				document.removeEventListener( 'keydown', key, true );
				list.classList.remove( 'is-sorting' );
				li.classList.remove( 'is-held' );
				rows.forEach( ( r ) => ( r.style.transform = '' ) );
				if ( keep && moving && to !== from ) {
					done( rows[ from ].dataset.gallery, rows[ to ].dataset.gallery );
				}
			};
			const up = ( ev ) => ev.pointerId === e.pointerId && end( true );
			const stop = () => end( false );
			const key = ( ev ) => {
				if ( ev.key === 'Escape' ) {
					ev.preventDefault();
					ev.stopPropagation();
					end( false );
				}
			};
			document.addEventListener( 'pointermove', move, { passive: false } );
			document.addEventListener( 'pointerup', up );
			document.addEventListener( 'pointercancel', stop );
			document.addEventListener( 'keydown', key, true );
		} );
	}
	function takeOut( g ) {
		const before = S.data.albums;
		const kept = entryOf( g.id );
		change( () => ( S.data.albums = S.data.albums.filter( ( x ) => x !== g.id ) ) );
		refresh( true );
		toast( t( '%s is no longer in this album.', g.name ), () => {
			change( () => {
				S.data.albums = before;
				S.data.entries = Object.assign( {}, S.data.entries, { [ g.id ]: kept } );
			} );
			refresh( true );
		} );
	}
	function entryRow( g, i, all ) {
		const name = entryName( g );
		const li = h( 'li', { 'data-gallery': g.id } );
		const more = iconBtn( t( 'Actions for %s', name ), 'more', { class: 'tsl-s-icon tsl-s-icon--sm tsl-s-menu__more', 'aria-haspopup': 'menu', 'aria-expanded': 'false', 'data-tool': 'edit-' + g.id, onclick: () => ( K.acting && K.acting.button === more ? closeActions( true ) : menuOf( li, panel, more, name, [
			[ t( 'Open' ), 'open', () => go( g.id, D.collection ) ],
			[ t( 'Name and cover in this album' ), 'pencil', () => openEntry( g.id ) ],
			i > 0 && [ t( 'Move up' ), 'up', () => moveEntry( g.id, all[ i - 1 ].id ) ],
			i < all.length - 1 && [ t( 'Move down' ), 'down', () => moveEntry( g.id, all[ i + 1 ].id ) ],
			[ t( 'Take out of the album' ), 'close', () => takeOut( g ) ],
		] ) ) } );
		li.append( h( 'div', { class: 'tsl-s-albums__row' },
			all.length > 1 ? iconBtn( t( 'Move %s', name ), 'grip', { class: 'tsl-s-icon tsl-s-icon--sm tsl-s-grip', 'data-tool': 'grip-' + g.id, onkeydown: ( e ) => {
				const to = { ArrowUp: i - 1, ArrowLeft: i - 1, ArrowDown: i + 1, ArrowRight: i + 1, Home: 0, End: all.length - 1 }[ e.key ];
				if ( to !== undefined ) {
					e.preventDefault();
					if ( all[ to ] ) {
						moveEntry( g.id, all[ to ].id );
					}
				}
			} } ) : null,
			picture( entryThumb( g ) ), h( 'span', { class: 'tsl-s-albums__what' }, h( 'b', { text: name } ), h( 'small', { text: state( g ) } ) ), more
		) );
		return li;
	}
	const addEntries = () => askTicks( t( 'Add galleries' ), D.others.map( ( g ) => [ g.id, g.name, state( g ), g.thumb, S.data.albums.includes( g.id ) ] ), ( ids ) => {
		change( () => ( S.data.albums = S.data.albums.filter( ( id ) => ids.includes( id ) || ! galleryOf( id ) ).concat( ids.filter( ( id ) => ! S.data.albums.includes( id ) ) ) ) );
		refresh( true );
	}, t( 'Create a gallery first.' ) );
	/** A new gallery, already in this album. */
	async function newEntry() {
		if ( K.opening ) {
			return;
		}
		K.opening = true;
		try {
			const r = await api( { path: D.path + '/create', method: 'POST', data: { name: t( 'New gallery' ) } } );
			change( () => ( S.data.albums = S.data.albums.concat( r.id ) ) );
			later( { text: '%s is ready. You can change its name now.', name: r.name, made: r.id, from: '' } );
			await go( r.id, D.collection );
		} catch ( e ) {
			fail( e );
		}
		K.opening = false;
	}
	/** Photos of a gallery that had become an album: out of sight until now. */
	async function rescue() {
		try {
			const r = await api( { path: D.path + '/create', method: 'POST', data: { name: S.name, data: S.data } } );
			change( () => Object.assign( S.data, { items: [], hidden: [], categories: [], before: {}, links: {}, tagged: {}, sizes: {}, tones: {} } ) );
			K.update( r );
			toast( t( 'The photos are now in %s.', r.name ) );
		} catch ( e ) {
			fail( e );
		}
	}
	function albumBox() {
		const all = inside();
		const out = [];
		if ( S.data.items.length ) {
			out.push( h( 'div', { class: 'tsl-s-tip' }, h( 'p', { text: t( 'Photos kept in this album, which visitors cannot see: %d', S.data.items.length ) } ), btn( t( 'Move them to a new gallery' ), { onclick: rescue } ) ) );
		}
		if ( all.length ) {
			const list = h( 'ul', { class: 'tsl-s-albums' }, all.map( entryRow ) );
			dragRows( list, moveEntry );
			out.push( h( 'h3', { text: t( 'In this album' ) + ' (' + all.length + ')' } ), all.length > 1 ? h( 'p', { class: 'tsl-s-help', text: t( 'Drag to change the order, or use the arrow keys on the handle.' ) } ) : '', list );
		} else {
			out.push( h( 'p', { class: 'tsl-s-help', text: t( 'An album shows a cover for each gallery you choose.' ) } ) );
		}
		out.push( h( 'div', { class: 'tsl-s-mine' }, btn( t( 'Add galleries' ), { class: 'tsl-s-btn tsl-s-btn--main', 'data-tool': 'add', onclick: addEntries }, 'plus' ), btn( t( 'New gallery' ), { onclick: newEntry } ) ) );
		return out.filter( Boolean );
	}
	return {
		album: albumBox,
		askEntry,
		hollow: ( main ) => ( S.data.albums.length ? [
			h( 'h2', { text: t( 'The galleries of this album are still empty' ) } ), h( 'p', { text: t( 'Add photos to them and publish: their covers will appear here.' ) } ),
		] : [
			h( 'h2', { text: t( 'This album is empty' ) } ), h( 'p', { text: t( 'An album brings several galleries together: add them, or create a new one here.' ) } ),
			D.others.length ? main( t( 'Add galleries' ), () => addEntries(), 'plus' ) : main( t( 'New gallery' ), () => newEntry(), 'plus' ),
		] ),
		covers( m ) {
			if ( m.pick && m.pick[ 0 ] === 'a' && S.data.albums.includes( m.pick.slice( 1 ) ) ) {
				openEntry( m.pick.slice( 1 ) );
			}
			if ( m.move && m.move.every( ( k ) => k[ 0 ] === 'a' ) ) {
				moveEntry( m.move[ 0 ].slice( 1 ), m.move[ 1 ].slice( 1 ) );
			}
		},
	};
	} );
}() );

( function () {
	'use strict';

	const D = window.taseloEditor;
	const root = document.querySelector( '[data-tsl-editor]' );
	if ( ! D || ! root || ! window.wp || ! window.wp.apiFetch ) {
		return;
	}
	// The panel every Taselo plugin shares (shared/js/tsl-panel.js): helpers, messages, windows, menus, the frame.
	const env = { D, root, key: 'taseloGallery', watch: ( fn ) => watchers.push( fn ) };
	const P = window.TaseloPanel( env );
	// The review asked before in the options of a gallery (up to 1.2.3): answered there, it is not asked again in the list.
	try {
		if ( D.ask && D.ask.card && D.ask.card.step === 'review' && ( JSON.parse( localStorage.getItem( 'taseloGallerySteps-' + D.user ) || '{}' ) || {} ).review ) {
			P.askTell( D.ask, 'done' );
			D.ask.gone = true;
		}
	} catch ( e ) {}
	const { api, t, speak, speakSoon, clone, plain, wordsOf, hasWords, h, SVG, icon, btn, iconBtn, toasts, toast, fail, failText, notSaved, job, later, finder, ask, askText, askTicks, closeActions, menuOf } = P;
	const { page, wideBtn, backBtn, themeBtn, expand, drawExpanded, height, railBtn, showRail, folded, keepFolds, fold, openGroups, nameOnce, groupBox, askSettings } = P;
	// A list to tick shows the cover of each gallery, and is searched by the name of a gallery or an album.
	env.ticks = { picture: ( src ) => picture( src ), search: t( 'Search galleries' ), none: t( 'No gallery or album has this name.' ) };
	const X = {}; // what the add-ons bring

	/* Small helpers --------------------------------------------------------------- */
	let uid = 0;

	/* State ------------------------------------------------------------------------- */
	const awayLayout = D.data.layout; // what is shown while the add-on of its layout is off (D.away)
	const S = {
		name: D.name,
		data: D.data,
		photos: D.photos, // what is known about each image: thumb, alt, caption, important point
		coming: [], // photos being uploaded
		many: null, // Set of chosen photos, when choosing several
		shown: 120, // thumbnails drawn so far
		paint: '', // category whose photos are being chosen
		pick: '', // i7 = photo 7, vabc = video or audio abc
		tab: 'style',
		device: 'computer',
	};
	const META = [ 'alt', 'caption', 'text', 'fx', 'fy' ];
	/* The items of the gallery (Items.php): everything in it, in one list and its order. A key names an item
	   in the rest of the data: i + the id of a photo, t + that of a text, v + that of a file (a video or audio; an add-on may know other kinds). */
	const keyOf = ( item ) => ( item.kind === 'photo' ? 'i' : item.kind === 'text' ? 't' : 'v' ) + item.id;
	const itemKeys = () => S.data.items.map( keyOf );
	const itemOf = ( key ) => S.data.items.find( ( item ) => keyOf( item ) === key );
	const photoIds = () => S.data.items.filter( ( item ) => item.kind === 'photo' ).map( ( item ) => item.id );
	const fileItems = () => S.data.items.filter( ( item ) => item.kind !== 'photo' && item.kind !== 'text' );
	/** A gallery an add-on fills by itself: its items are not chosen by hand. */
	const fillsItself = () => !! ( X.fillsItself && X.fillsItself() );
	const fileOf = ( key ) => ( key && key[ 0 ] === 'v' ? itemOf( key ) : undefined );
	const textOf = ( key ) => ( key && key[ 0 ] === 't' ? itemOf( key ) : undefined );
	/** What a file is, by its address (the server says it again when it saves). */
	const fileKind = ( url ) => ( X.fileKind && X.fileKind( url ) ) || ( /\.(mp3|m4a|aac|ogg|oga|wav|flac|opus)(\?|#|$)/i.test( url ) ? 'audio' : 'video' );
	/** The items in the order of these keys; any other keeps its order after them. */
	function setOrder( keys ) {
		const by = new Map( S.data.items.map( ( item ) => [ keyOf( item ), item ] ) );
		const first = keys.map( ( k ) => by.get( k ) ).filter( Boolean );
		S.data.items = first.concat( S.data.items.filter( ( item ) => ! first.includes( item ) ) );
	}
	/** Without the items of these keys. */
	const dropItems = ( gone ) => ( S.data.items = S.data.items.filter( ( item ) => ! gone.has( keyOf( item ) ) ) );
	const drafts = new Map(); // photo → its texts or point that are not saved yet
	const draft = ( id, keys ) => drafts.set( id, new Set( [ ...( drafts.get( id ) || [] ), ...keys ] ) );
	const past = [];
	const future = [];
	let lastKey = '';
	let lastTime = 0;

	const touched = new Set(); // photos whose texts or point were changed here
	const snapshot = () => JSON.stringify( {
		name: S.name,
		data: S.data,
		meta: Object.fromEntries( [ ...touched ].map( ( id ) => [ id, META.map( ( k ) => ( S.photos[ id ] || {} )[ k ] ) ] ) ),
	} );
	let now = snapshot();

	/** Changes the state: everything else (undo, preview, saving) follows from here. joined: one step back with the change before. */
	function change( fn, key, joined ) {
		fn();
		const next = snapshot();
		if ( next === now ) {
			return;
		}
		const quick = joined || ( key && key === lastKey && Date.now() - lastTime < 900 );
		if ( ! quick ) {
			past.push( now );
			if ( past.length > 100 ) {
				past.shift();
			}
		}
		future.length = 0;
		lastKey = key || '';
		lastTime = Date.now();
		now = next;
		P.changed(); // a message that no longer fits leaves
		after();
	}
	const set = ( key, value ) => change( () => ( S.data[ key ] = value ), 'data.' + key );
	const setMeta = ( id, patch, key ) => {
		if ( ! touched.has( id ) ) {
			// Its state before the first change is part of every step back.
			touched.add( id );
			now = snapshot();
		}
		change( () => {
		Object.assign( S.photos[ id ], patch );
		draft( id, Object.keys( patch ) );
	}, 'meta.' + id + '.' + key );
	};
	/** The same text for several photos: one step back undoes it for all of them. */
	const setMetaMany = ( ids, patch ) => {
		const fresh = ids.filter( ( id ) => ! touched.has( id ) );
		if ( fresh.length ) {
			fresh.forEach( ( id ) => touched.add( id ) );
			now = snapshot();
		}
		change( () => ids.forEach( ( id ) => {
			Object.assign( S.photos[ id ], patch );
			draft( id, Object.keys( patch ) );
		} ) );
	};

	function travel( fromList, toList ) {
		if ( ! fromList.length ) {
			return;
		}
		toList.push( now );
		now = fromList.pop();
		lastKey = '';
		const s = JSON.parse( now );
		S.name = s.name;
		S.data = s.data;
		Object.entries( s.meta ).forEach( ( [ id, values ] ) => {
			const photo = S.photos[ id ];
			const changed = photo ? META.filter( ( k, i ) => photo[ k ] !== values[ i ] ) : [];
			if ( changed.length ) {
				META.forEach( ( k, i ) => ( photo[ k ] = values[ i ] ) );
				draft( Number( id ), changed );
			}
		} );
		if ( S.pick && ! itemKeys().includes( S.pick ) ) {
			S.pick = '';
		}
		after( true );
	}
	const undo = () => travel( past, future );
	const redo = () => travel( future, past );

	function after( all ) {
		refresh( all );
		preview();
		save();
	}

	/* Saving ----------------------------------------------------------------------------
	   Every change goes to the draft; "Publish" (or the option to publish by itself) puts it on the site. */
	let rev = D.rev;
	let hasDraft = D.draft;
	let wentLive = false; // the last save put the gallery on the site
	let auto = D.auto;
	let saveTimer = 0;
	let saving = null;
	let pending = false;
	// Only what changed is sent, so nothing else about a photo is ever touched.
	const metaFor = ( map ) => Object.fromEntries( [ ...map ].filter( ( [ id ] ) => S.photos[ id ] ).map( ( [ id, keys ] ) => {
		const list = new Set( keys );
		if ( list.has( 'fx' ) || list.has( 'fy' ) ) {
			list.add( 'fx' ).add( 'fy' );
		}
		return [ id, Object.fromEntries( [ ...list ].map( ( k ) => [ k, S.photos[ id ][ k ] ] ) ) ];
	} ) );

	// After a failure it tries again by itself: when the connection is back, and every now and then.
	let again = null;
	let againTimer = 0;
	let failures = 0;
	const retry = () => again && flush( again );
	// The gallery no longer exists: nothing more is saved, and what is on the screen stays.
	let deleted = false;
	const isDeleted = ( e ) => !! e && e.code === 'taselo_gone';
	function nowDeleted() {
		again = null;
		clearTimeout( saveTimer );
		clearTimeout( againTimer );
		if ( ! deleted ) {
			deleted = true;
			speak( t( 'This gallery has been deleted.' ), 'assertive' );
		}
		status( 'deleted' );
	}
	window.addEventListener( 'online', retry );

	function save( wait = 700 ) {
		pending = true;
		if ( deleted ) {
			return;
		}
		again = null;
		status( 'saving' );
		clearTimeout( againTimer );
		clearTimeout( saveTimer );
		saveTimer = setTimeout( flush, wait );
	}
	async function flush( how = {} ) {
		clearTimeout( saveTimer );
		clearTimeout( againTimer );
		while ( saving ) {
			await saving;
		}
		if ( deleted ) {
			return false;
		}
		if ( ! pending && ! how.publish && ! how.force ) {
			return true;
		}
		pending = false;
		const sent = new Map( drafts );
		drafts.clear();
		saving = api( { path: D.path + '/draft', method: 'POST', data: { collection: D.collection, rev, name: S.name, data: S.data, meta: metaFor( sent ), publish: !! how.publish, force: !! how.force } } )
			.then( ( r ) => {
				rev = r.rev;
				hasDraft = r.draft;
				wentLive = ! r.draft;
				if ( wentLive && S.data.watermark ) {
					markPhotos();
				}
				failures = 0;
				again = null;
				status( pending ? 'saving' : 'saved' );
				if ( ! note.hidden ) {
					preview( 0 );
				}
				return true;
			} )
			.catch( ( e ) => {
				pending = true;
				sent.forEach( ( keys, id ) => draft( id, keys ) );
				if ( isDeleted( e ) ) {
					nowDeleted();
					return false;
				}
				const conflict = !! e && e.code === 'taselo_changed';
				again = conflict ? null : how;
				if ( conflict || ! failures ) {
					speak( t( conflict ? 'Someone else has changed this gallery.' : 'Not saved' ), 'assertive' );
				}
				status( conflict ? 'conflict' : 'error' );
				if ( ! conflict ) {
					againTimer = setTimeout( retry, Math.min( 60000, 5000 * 2 ** failures++ ) );
				}
				return false;
			} )
			.finally( () => ( saving = null ) );
		return saving;
	}
	/**
	 * After Publish, the copies with the watermark of the photos of this gallery, a few seconds at a time:
	 * what the panel does not finish, WordPress makes later.
	 */
	let marking = null;
	function markPhotos( all ) {
		if ( marking || ! D.mark ) {
			return;
		}
		const work = job( t( 'Adding the watermark' ), { delay: 1200 } );
		marking = ( async () => {
			let last = -1;
			try {
				for ( let i = 0; i < 60; i++ ) {
					const r = await api( { path: D.path + '/watermark', method: 'POST', data: { collection: all ? '' : D.collection } } );
					work.say( t( 'Adding the watermark' ), t( '%1$d of %2$d photos', r.done - r.failed, r.total ), r.total ? r.done / r.total : null );
					if ( r.done >= r.total || r.done === last ) {
						if ( r.failed ) {
							toast( t( 'The server could not put the watermark on %d photos: they show without it.', r.failed ) );
						}
						break;
					}
					last = r.done;
				}
			} catch ( e ) {} // WordPress makes them later.
			work.end();
			marking = null;
		} )();
	}
	window.addEventListener( 'beforeunload', ( e ) => {
		if ( ! deleted && ( pending || saving ) ) {
			flush();
			e.preventDefault();
			e.returnValue = '';
		}
	} );

	/* Preview ------------------------------------------------------------------------- */
	const WIDTH = { computer: 1280, tablet: 820, phone: 390 };
	const frame = h( 'iframe', { class: 'tsl-s-frame', title: t( 'Preview' ) } );
	const url = new URL( D.frame, location.href );
	url.protocol = location.protocol;
	url.host = location.host;
	frame.src = url.href;
	const stage = h( 'div', { class: 'tsl-s-stage' }, h( 'div', { class: 'tsl-s-screen' }, frame ) );
	const note = h( 'p', { class: 'tsl-s-note', role: 'alert', hidden: true } );
	stage.append( note );
	let ready = false;
	let html = null;
	let previewTimer = 0;
	let request = 0;
	let lastViewing = null;
	let beforeLightbox = 'style'; // the tab to go back to when the lightbox of the preview is closed
	const post = ( message ) => ready && frame.contentWindow.postMessage( Object.assign( { taselo: 'panel' }, message ), location.origin );

	// What is slow says so.
	const busy = h( 'p', { class: 'tsl-s-busy', role: 'status' }, h( 'span', { class: 'tsl-s-spin', 'aria-hidden': 'true' } ), h( 'span', {} ) );
	stage.append( busy );
	// Nothing to preview yet: what to do, instead of a message for the site's pages.
	const hollow = h( 'div', { class: 'tsl-s-hollow', hidden: true } );
	stage.append( hollow );
	function emptiness() {
		hollow.hidden = html !== '';
		stage.classList.toggle( 'is-hollow', ! hollow.hidden );
		if ( hollow.hidden ) {
			return;
		}
		const album = S.data.kind === 'album';
		const main = ( label, onclick, ico ) => btn( label, { class: 'tsl-s-btn tsl-s-btn--main', onclick }, ico );
		// An empty gallery stays in Media, on its wall: here it has something, but nothing the site would show. Why, and the way back.
		const keys = S.data.items ? itemKeys() : [];
		// A gallery that fills itself and finds nothing: what it looks for (an add-on says it), not "add photos".
		const why = fillsItself() ? ( X.emptyFeed && X.emptyFeed() ) || t( 'It fills itself, and finds nothing to show yet.' )
			: keys.length && keys.every( isHidden ) ? t( 'Everything in it is hidden from the site.' )
			: keys.length && keys.every( textOf ) && D.noText.includes( layoutNow() ) ? t( 'This layout does not show texts: add photos, or choose another layout.' )
			: t( 'Add photos, videos or texts in Items to see it here.' );
		hollow.replaceChildren( ...( ! ( album && X.hollow ) ? [
			h( 'h2', { text: t( 'Nothing to show yet' ) } ), h( 'p', { text: why } ),
			main( t( 'Go to Items' ), () => setWall( true ), 'photos' ),
		] : X.hollow( main ) ) );
	}
	let busyTimer = 0;
	function waiting( on ) {
		clearTimeout( busyTimer );
		const draw = () => {
			stage.classList.toggle( 'is-busy', on );
			busy.lastChild.textContent = on && html === null ? t( 'Loading…' ) : '';
		};
		on ? ( busyTimer = setTimeout( draw, html === null ? 0 : 350 ) ) : draw();
	}

	let pause = 0; // longer while a photo's handle is dragged: one request for several quick steps
	// The arrow keys, with the mouse pointer on the preview and no field in use: they page the gallery there (up and down: a list of names, or the preview scrolls).
	document.addEventListener( 'keydown', ( e ) => {
		const field = document.activeElement && document.activeElement.closest ? document.activeElement.closest( 'input, textarea, select, [contenteditable], [role="slider"], [role="tab"], [role="option"], [role="menuitem"], [role="radio"]' ) : null;
		if ( /^Arrow(Left|Right|Up|Down)$/.test( e.key ) && ! field && ! e.altKey && ! e.ctrlKey && ! e.metaKey && ! e.shiftKey && frame.matches( ':hover' ) ) {
			e.preventDefault();
			post( { arrow: e.key } );
		}
	} );
	function preview( wait = pause || 110 ) {
		clearTimeout( previewTimer );
		previewTimer = setTimeout( async () => {
			const mine = ++request;
			waiting( true );
			try {
				const r = await api( { path: D.path + '/preview', method: 'POST', data: { collection: D.collection, data: S.data, meta: metaFor( drafts ) } } );
				if ( mine === request ) {
					html = r.html;
					waiting( false );
					note.hidden = true;
					emptiness();
					post( { html } );
					post( { pick: S.pick, grow: growth( S.pick ) } );
				}
			} catch ( e ) {
				if ( mine === request ) {
					note.textContent = t( 'The preview could not be loaded.' );
					note.hidden = false;
					waiting( false );
					preview( 15000 );
				}
			}
		}, wait );
	}
	window.addEventListener( 'message', ( e ) => {
		const m = e.data || {};
		if ( e.source !== frame.contentWindow || m.taselo !== 'frame' ) {
			return;
		}
		if ( m.ready ) {
			ready = true;
			post( { edit: true } );
			if ( html !== null ) {
				post( { html } );
			}
			// A new frame is told again whether the lightbox is open.
			lastViewing = S.tab === 'lightbox' && S.data.kind !== 'album' && valueOf( 'lightbox' ) !== false;
			post( { lightbox: lastViewing } );
		}
		if ( m.lightboxShut && S.tab === 'lightbox' ) {
			// Closed in the preview: back to the tab one came from, with the gallery in view.
			lastViewing = false;
			S.tab = beforeLightbox;
			S.peek = false;
			refresh( true );
			const tab = tabs.querySelector( '[aria-selected="true"]' );
			if ( tab ) {
				tab.focus( { preventScroll: true } );
			}
		}
		if ( S.data.kind === 'album' ) {
			// In an album the covers are chosen and moved, not the photos inside.
			if ( X.covers ) {
				X.covers( m );
			}
			delete m.pick;
			delete m.move;
		}
		if ( m.pick && S.paint && itemKeys().includes( m.pick ) ) {
			tag( m.pick, S.paint, ! tagsOf( m.pick ).includes( S.paint ) );
			refresh( true );
		} else if ( m.pick && itemKeys().includes( m.pick ) ) {
			S.peek = true; // chosen in the preview: the preview stays, its details come on the right
			choose( m.pick, true );
		}
		if ( m.seen && m.seen !== S.pick && S.tab === 'items' && itemKeys().includes( m.seen ) ) {
			// The lightbox opened from the preview moved to another photo: its details come on the right.
			choose( m.seen );
		}
		if ( m.tall && m.tall !== S.tall ) {
			S.tall = m.tall;
			fit();
		}
		if ( m.wide && String( m.wide ) !== String( S.wide || [] ) ) {
			S.wide = m.wide.length ? m.wide : null;
			fit();
		}
		if ( m.part ) {
			const { id, collection, from, tags, seed } = m.part;
			// A gallery inside an album is shown as published.
			( collection === D.collection
				? api( { path: D.path + '/preview', method: 'POST', data: { collection, data: S.data, meta: metaFor( drafts ), part: { from, tags, seed } } } )
				: api( { path: D.path + '/page?' + new URLSearchParams( { collection, from, tags: tags.join( ',' ), seed } ) } )
			).then( ( r ) => post( { part: { id, r } } ), () => post( { part: { id } } ) );
		}
		if ( m.move ) {
			pause = 280;
			move( m.move[ 0 ], m.move[ 1 ], !! m.joined, m.move[ 2 ] );
			pause = 0;
		}
		if ( m.size && growth( m.size[ 0 ] ) ) {
			pause = 280;
			setSize( m.size[ 0 ], m.size[ 1 ], !! m.joined );
			pause = 0;
			post( { pick: m.size[ 0 ], grow: growth( m.size[ 0 ] ) } );
		}
		if ( m.key === 'remove' ) {
			removeChosen();
		} else if ( m.key ) {
			( m.key === 'undo' ? undo : redo )();
		}
		if ( m.files ) {
			upload( m.files, m.lost, m.paths );
		}
	} );

	/** The frame keeps the real width of the device and is scaled to fit the space. */
	function fit() {
		if ( X.fit && X.fit( S.device ) ) {
			return; // a screen an add-on draws itself
		}
		const style = getComputedStyle( stage );
		const w = stage.clientWidth - parseFloat( style.paddingLeft ) * 2;
		const hgt = stage.clientHeight - parseFloat( style.paddingTop ) * 2;
		const width = S.device === 'computer' ? Math.max( WIDTH.computer, Math.floor( w ) ) : WIDTH[ S.device ];
		const side = Math.min( width, Math.floor( w ) ); // whole pixels, and the scale from them: the scaled frame covers the screen exactly, with no white line at the edge
		const scale = side / width;
		const screen = stage.firstChild;
		// As tall as the gallery, in the middle: no empty page under it. The frame keeps the whole height,
		// so a gallery as tall as the screen measures the screen, not itself.
		const shown = S.tall ? Math.min( hgt, Math.floor( S.tall * scale ) - 1 ) : hgt; // a pixel less: the scaled edge of the gallery blends with the page under it
		// As wide as the photos, too: a gallery narrower than the page has no empty page beside it.
		const [ left, across ] = S.wide && S.wide[ 1 ] < width ? S.wide : [ 0, width ];
		const narrow = across < width;
		// Narrowed to the photos: a pixel inside their scaled edge, so the white page never shows as a line beside them.
		const seen = narrow ? Math.max( 1, Math.floor( across * scale ) - 1 ) : side;
		screen.style.width = seen + 'px';
		screen.style.height = Math.round( shown ) + 'px';
		screen.style.marginTop = Math.max( 0, Math.round( ( hgt - shown ) / 2 ) ) + 'px';
		screen.style.marginInlineStart = Math.max( 0, Math.floor( ( w - seen ) / 2 ) ) + 'px'; // in the middle on a whole pixel: a sharp edge
		frame.style.width = width + 'px';
		frame.style.height = Math.ceil( hgt / scale ) + 'px'; // never shorter than the screen once scaled
		// The frame slides so the photos are in the screen; on a page written from right to left it starts at the right edge.
		const dx = ( getComputedStyle( screen ).direction === 'rtl' ? width - seen : 0 ) - ( narrow ? left * scale + 0.5 : 0 );
		frame.style.transform = scale < 1 || dx ? 'translateX(' + dx.toFixed( 2 ) + 'px) scale(' + scale + ')' : 'none';
	}
	new ResizeObserver( fit ).observe( stage );

	/* Header ---------------------------------------------------------------------------- */
	const statusText = h( 'span', { class: 'tsl-s-status' } );
	const publishBtn = btn( t( 'Publish' ), { class: 'tsl-s-btn tsl-s-btn--main', onclick: async () => {
		publishBtn.disabled = true;
		if ( await flush( { publish: true } ) ) {
			speak( t( 'Published' ) );
		}
	} } );
	function status( state ) {
		if ( deleted ) {
			publishBtn.disabled = true;
			if ( statusText.dataset.state !== 'deleted' ) {
				statusText.dataset.state = 'deleted';
				statusText.replaceChildren( t( 'This gallery has been deleted.' ) + ' ', btn( t( 'Back to the galleries' ), { class: 'tsl-s-link', onclick: () => go( '' ) } ) );
			}
			return;
		}
		publishBtn.disabled = state === 'saved' && ! hasDraft;
		publishBtn.hidden = auto && ! hasDraft && state !== 'error' && state !== 'conflict';
		if ( state === 'error' && statusText.dataset.state === 'error' ) {
			return; // Already said, and the button may have the focus.
		}
		// A new gallery, still empty: nothing of it is on the site yet, so it is not "Published".
		const unborn = state === 'saved' && ! hasDraft && ! D.live && isEmpty();
		statusText.dataset.state = unborn ? 'empty' : state === 'saved' && hasDraft ? 'draft' : state;
		if ( state === 'conflict' ) {
			statusText.replaceChildren( t( 'Someone else has changed this gallery.' ) + ' ',
				btn( t( 'Load their version' ), { class: 'tsl-s-link', onclick: () => {
					pending = false;
					location.reload();
				} } ),
				btn( t( 'Keep mine' ), { class: 'tsl-s-link', onclick: () => flush( { force: true } ) } ) );
		} else if ( state === 'error' ) {
			statusText.replaceChildren( t( 'Not saved' ) + ' ', btn( t( 'Try again' ), { class: 'tsl-s-link', onclick: () => {
				status( 'saving' );
				flush( again || {} );
			} } ) );
		} else {
			statusText.replaceChildren( t( state === 'saving' ? 'Saving…' : unborn ? 'Not published yet' : hasDraft ? 'Draft saved' : stepsReady && stepsOn && ! inAPage ? 'Ready, not in a page yet' : 'Published' ) );
		}
		if ( stepsReady ) {
			updateSteps();
		}
	}
	let stepsReady = false; // the first steps (further down) are there
	const nameInput = h( 'input', { class: 'tsl-s-name', type: 'text', maxlength: 60, 'aria-label': t( 'Name of this gallery' ),
		oninput: ( e ) => change( () => ( S.name = e.target.value ), 'name' ),
		onkeydown: ( e ) => e.key === 'Enter' && e.target.blur(),
		onblur: ( e ) => {
			// A gallery always has a name.
			if ( ! S.name.trim() ) {
				change( () => ( S.name = D.name ) );
			}
			e.target.value = S.name;
		},
	} );

	/* Galleries: the list, its actions and the trash ---------------------------------------- */
	let galleries = D.galleries;
	let trashed = D.trash;
	const HOME = !! D.home;
	const params = new URLSearchParams( location.search );
	/** Opens a gallery, or the page of the galleries: album = the album it is seen in. */
	const addressOf = ( id, album ) => location.pathname + '?page=taselo-gallery' + ( id ? '&collection=' + encodeURIComponent( id ) : '' ) + ( album ? '&album=' + encodeURIComponent( album ) : '' );
	const go = async ( id, album ) => {
		if ( deleted || ! ( pending || saving ) || await flush() || deleted ) {
			job( t( 'Loading…' ), { delay: 300 } );
			location.href = addressOf( id, album );
		} else {
			notSaved(); // nothing is left behind unsaved
		}
	};

	/** What a gallery holds, only the kinds it has: in words ("6 photos, 1 video"), and as small icons with numbers. */
	const HOLDS = [ [ 'photos', 'picture' ], [ 'videos', 'video' ], [ 'audio', 'audio' ], [ 'texts', 'text' ] ];
	/** The plural form of the site's language (Editor::counts): known for 0 to 199, then it repeats every hundred. */
	const counted = ( k, n ) => {
		const c = D.counts[ k ];
		return c.forms[ +c.pick[ n < 200 ? n : 100 + ( n % 100 ) ] ].replace( '%d', n );
	};
	const kindsOf = ( g ) => {
		const p = g.parts || { photos: g.count };
		return HOLDS.filter( ( [ k ] ) => p[ k ] ).map( ( [ k, ico ] ) => ( { n: p[ k ], ico, words: counted( k, p[ k ] ) } ) );
	};
	const holds = ( g ) => kindsOf( g ).map( ( k ) => k.words ).join( ', ' ) || t( 'Empty' );
	const holdsIcons = ( g ) => {
		const all = kindsOf( g );
		return all.length ? h( 'span', { class: 'tsl-s-holds', role: 'img', 'aria-label': holds( g ), title: holds( g ) }, all.map( ( k ) => h( 'span', { 'aria-hidden': 'true' }, icon( k.ico ), String( k.n ) ) ) ) : t( 'Empty' );
	};
	const about = ( g ) => ( g.kind === 'album' ? t( 'Galleries: %d', g.count ) : holds( g ) );

	async function duplicate( g ) {
		if ( ( pending || saving ) && ! await flush() ) {
			if ( ! deleted ) {
				notSaved();
			}
			return;
		}
		await open( '/copy', { id: g.id }, '' );
	}
	/**
	 * A new gallery: with an add-on, one window asks what it shows (X.start); then the media library opens
	 * and the gallery is made with the photos chosen. Closing either makes nothing. The choice travels
	 * with the "ready" message and is applied once the gallery is open (X.started).
	 */
	function addGallery() {
		const others = X.start ? X.start() : [];
		const name = 'tsl-s-start-' + ++uid;
		const card = ( value, label, more, on ) => h( 'label', { class: 'tsl-s-choice' }, h( 'input', { type: 'radio', name, value, checked: on } ), h( 'span', {}, h( 'b', { text: label } ), h( 'small', { text: more } ) ) );
		const what = others.length ? h( 'fieldset', { class: 'tsl-s-field tsl-s-set' }, h( 'legend', { class: 'tsl-s-label', text: t( 'What will it show?' ) } ),
			card( '', t( 'Photos, videos and audio' ), t( 'Upload them, or choose them from your photos.' ), true ),
			others.map( ( o ) => card( o.key, o.label, o.note, false ) )
		) : null;
		if ( ! what ) {
			photosFirst( {} );
			return;
		}
		ask( t( 'New gallery' ), [ what ], () => {
			const key = what.querySelector( 'input:checked' ).value;
			const start = { pick: key };
			key ? open( '/create', { name: t( 'New gallery' ) }, '', start ) : photosFirst( start );
		}, t( 'Continue' ) );
		what.querySelector( 'input' ).focus();
	}
	/** The media library: a gallery is made only when photos are chosen. */
	/** A new gallery of one's own photos opens empty, on See all: files dropped or chosen there go straight in. */
	function photosFirst( start ) {
		open( '/create', { name: t( 'New gallery' ) }, '', Object.assign( {}, start, { wall: true } ) );
	}
	async function addAlbum( ids ) {
		await open( '/create', { kind: 'album', name: t( 'New album' ), albums: Array.isArray( ids ) ? ids : [] }, '' );
	}
	/** A new gallery opens with its name ready to change. */
	let opening = false;
	async function open( path, data, from, start ) {
		if ( opening ) {
			return; // A double click makes one gallery, not two.
		}
		opening = true;
		const wait = job( t( 'Loading…' ), { delay: 300 } );
		try {
			const r = await api( { path: D.path + path, method: 'POST', data } );
			later( { text: '%s is ready. You can change its name now.', name: r.name, made: r.id, from, start } );
			go( r.id );
		} catch ( e ) {
			fail( e );
		}
		wait.end();
		opening = false;
	}
	async function toTrash( g, sure ) {
		const pages = g.pages || [];
		if ( pages.length && ! sure ) {
			// A gallery that pages show: they would show nothing. Say which ones first.
			ask( t( 'Move %s to the trash?', g.name ), [
				h( 'p', { text: t( 'These pages show it. After this they show nothing in its place, until you bring it back from the trash.' ) } ),
				h( 'ul', { class: 'tsl-s-ticks' }, pages.map( ( x ) => h( 'li', {}, h( 'a', { href: x.edit, target: '_blank', rel: 'noopener', text: x.title } ) ) ) ),
			], () => toTrash( g, true ), t( 'Move to the trash' ) );
			return;
		}
		try {
			const r = await api( { path: D.path + '/trash', method: 'POST', data: { id: g.id, action: 'move' } } );
			update( r );
			toast( t( '%s is in the trash. Blocks that show it now show nothing.', g.name ), () => bringBack( { id: r.key, name: g.name }, true ) );
		} catch ( e ) {
			fail( e );
		}
	}
	const others = () => ( { others: galleries.filter( ( g ) => g.id !== D.collection && g.kind !== 'album' && ! g.blank ) } );
	Object.assign( D, others() );
	function update( r ) {
		galleries = r.galleries || galleries;
		trashed = r.trash || trashed;
		Object.assign( D, others() );
		HOME ? drawHome() : refresh( true );
	}
	async function bringBack( g, stay ) {
		try {
			const r = await api( { path: D.path + '/trash', method: 'POST', data: { id: g.id, action: 'restore' } } );
			if ( stay ) {
				update( r );
				toast( t( '%s is back.', g.name ) );
			} else {
				later( { text: '%s is back.', name: g.name } );
				go( r.id );
			}
		} catch ( e ) {
			fail( e );
		}
	}
	/** Several together: move to the trash, bring back, delete for good. */
	async function several( action, ids ) {
		try {
			const r = await api( { path: D.path + '/trash', method: 'POST', data: { ids, action } } );
			trashed = r.trash;
			update( r );
			return r;
		} catch ( e ) {
			fail( e );
			return null;
		}
	}
	/* From other plugins --------------------------------------------------------------- */
	const importing = ( data ) => api( { path: D.path + '/import', method: 'POST', data } );
	async function askImport() {
		const wait = job( t( 'Loading…' ), { delay: 300 } );
		let sources;
		try {
			( { sources } = await importing( {} ) );
		} catch ( e ) {
			toast( ( e && e.message ) || t( 'It did not work. Try again.' ) );
			return;
		} finally {
			wait.end();
		}
		sources = sources.filter( ( s ) => s.galleries.length );
		if ( ! sources.length ) {
			return;
		}
		let all = sources.find( ( s ) => D.import.some( ( i ) => i.key === s.key ) ) || sources[ 0 ];
		let on;
		const able = () => all.galleries.filter( ( g ) => ! g.other );
		const every = h( 'input', { type: 'checkbox', onchange: () => {
			able().forEach( ( g ) => ( every.checked ? on.add( g.id ) : on.delete( g.id ) ) );
			draw();
		} } );
		const list = h( 'ul', { class: 'tsl-s-ticks' } );
		const count = h( 'span', { class: 'tsl-s-help', 'aria-live': 'polite' } );
		const intro = h( 'p', { class: 'tsl-s-help' } );
		const not = h( 'p', { class: 'tsl-s-help' } );
		const state2 = () => {
			every.checked = on.size > 0 && on.size === able().length;
			every.indeterminate = on.size > 0 && on.size < able().length;
			count.textContent = t( '%d selected', on.size );
		};
		const draw = () => {
			list.replaceChildren( ...all.galleries.map( ( g ) => h( 'li', {}, h( 'label', {}, h( 'input', { type: 'checkbox', checked: on.has( g.id ), disabled: !! g.other, onchange: ( e ) => {
				e.target.checked ? on.add( g.id ) : on.delete( g.id );
				state2();
			} } ), h( 'span', {}, h( 'b', { text: g.name } ), h( 'small', { text: g.other || [ t( 'Photos: %d', g.count ), g.hidden ? t( 'Hidden photos: %d', g.hidden ) : '', g.private ? t( 'Private' ) : '', g.here ? t( 'Already here' ) : g.begun ? t( 'To be finished' ) : '' ].filter( Boolean ).join( ' · ' ) } ) ) ) ) ) );
			state2();
		};
		const show = () => {
			on = new Set( able().filter( ( g ) => ! g.here && ! g.private ).map( ( g ) => g.id ) );
			intro.textContent = all.words.intro;
			not.textContent = all.words.not;
			draw();
		};
		show();
		const id = 'tsl-s-from';
		ask( sources.length > 1 ? t( 'Import from another plugin' ) : t( 'Import from %s', all.name ), [
			sources.length > 1 ? h( 'div', { class: 'tsl-s-field' }, h( 'label', { for: id, text: t( 'Import from' ) } ), h( 'select', { class: 'tsl-s-input', id, onchange: ( e ) => {
				all = sources.find( ( s ) => s.key === e.target.value );
				show();
			} }, sources.map( ( s ) => h( 'option', { value: s.key, text: s.name, selected: s === all } ) ) ) ) : null,
			intro,
			h( 'div', { class: 'tsl-s-ticks__all' }, h( 'label', {}, every, h( 'b', { text: t( 'Select all' ) } ) ), count ),
			list,
			not,
		].filter( Boolean ), () => on.size && bring( all, all.galleries.filter( ( g ) => on.has( g.id ) ) ), t( 'Import' ) );
	}
	async function bring( all, chosen ) {
		const total = chosen.reduce( ( n, g ) => n + g.count, 0 );
		const made = { galleries: 0, photos: 0, albums: 0, videos: 0 };
		const missing = [];
		const kept = [];
		const left = [];
		let stopped = false;
		let seen = 0;
		// A server that has a bad moment gets another chance.
		const again = async ( data, tries = 3 ) => {
			try {
				return await importing( { ...data, from: all.key } );
			} catch ( e ) {
				if ( tries < 2 ) {
					throw e;
				}
				await new Promise( ( r ) => setTimeout( r, 1500 ) );
				return again( data, tries - 1 );
			}
		};
		const card = job( t( 'Import from %s', all.name ), { stop: () => ( stopped = true ) } );
		covering++; // leaving the page asks first
		let why = '';
		try {
			for ( const g of chosen ) {
				let after = 0;
				let end = false;
				while ( ! end && ! stopped ) {
					card.say( t( 'Importing %s…', g.name ), t( 'Photos: %1$d of %2$d', seen, total ), total ? seen / total : null );
					const r = await again( { action: 'photos', id: g.id, after } );
					( { after, end } = r );
					seen += r.done;
					missing.push( ...r.missing );
					kept.push( ...r.kept );
				}
				const r = await again( { action: 'gallery', id: g.id, whole: end, after } );
				made.photos += r.photos;
				made.videos += r.videos || 0;
				left.push( ...r.left.map( ( text ) => [ g.name, text ] ) );
				made.galleries += r.id ? 1 : 0;
				if ( stopped ) {
					break;
				}
			}
			for ( const a of stopped ? [] : all.albums.filter( ( x ) => x.items.some( ( id ) => chosen.some( ( g ) => g.id === id ) || all.galleries.some( ( g ) => g.id === id && g.begun ) ) ) ) {
				made.albums += ( await again( { action: 'album', id: a.id } ) ).id ? 1 : 0;
			}
		} catch ( e ) {
			stopped = true;
			why = ( e && e.message ) || '';
		}
		covering--;
		card.end();
		try {
			galleries = ( await api( { path: D.path + '/organise', method: 'POST', data: {} } ) ).galleries;
			const { sources } = await importing( {} );
			all = sources.find( ( s ) => s.key === all.key ) || all;
			D.import = sources.filter( ( s ) => s.galleries.some( ( g ) => ! g.here && ! g.other ) );
		} catch ( e ) {}
		HOME && drawHome();
		const hidden = chosen.reduce( ( n, g ) => n + g.hidden, 0 );
		const lines = ( list ) => h( 'ul', {}, list.map( ( [ name, text ] ) => h( 'li', { text: name + ': ' + text } ) ) );
		ask( t( stopped ? 'Import stopped' : 'Import finished' ), [
			why ? h( 'p', { class: 'tsl-s-trouble', text: why } ) : null,
			h( 'p', { text: t( 'Galleries: %1$d. Photos: %2$d. Albums: %3$d.', made.galleries, made.photos, made.albums ) } ),
			made.videos ? h( 'p', { text: t( 'Videos and audio: %d', made.videos ) } ) : null,
			missing.length ? h( 'div', { class: 'tsl-s-trouble' }, h( 'b', { text: t( 'Photos not imported: %d', missing.length ) } ), lines( missing ) ) : null,
			left.length ? h( 'div', { class: 'tsl-s-trouble' }, h( 'b', { text: t( 'Not imported' ) } ), lines( left ) ) : null,
			kept.length ? h( 'div', { class: 'tsl-s-trouble' }, h( 'b', { text: t( 'Texts that stay out: %d', kept.length ) } ), h( 'p', { text: t( 'A photo has one caption and one description, those of the media library. The ones it already had stay.' ) } ), lines( kept ) ) : null,
			hidden && ! stopped ? h( 'p', { class: 'tsl-s-help', text: t( 'Hidden photos, kept hidden: %d', hidden ) } ) : null,
			h( 'p', {
				class: 'tsl-s-help',
				text: stopped
					? t( 'What has arrived stays. Start the import again to go on from there.' )
					: all.words.done || t(
						all.active
							? 'Look at the galleries first. Then you can turn %1$s off: %2$s will show these galleries. Do not delete its photos until you have checked your pages.'
							: '%1$s is off: %2$s show these galleries now. Do not delete its photos until you have checked your pages.',
						all.name,
						all.words.off
					),
			} ),
		].filter( Boolean ) );
	}
	/* From one site to another ----------------------------------------------------------- */
	const transfer = ( data ) => api( { path: D.path + '/transfer', method: 'POST', data } );
	const notOurs = () => t( 'This is not a file of Taselo Gallery. Export it again from the other site.' );
	/** A file with the galleries chosen and the addresses of their photos, saved by the browser. */
	async function exportFile( ids ) {
		const wait = job( t( 'Loading…' ), { delay: 300 } );
		try {
			const file = await api( { path: D.path + '/export?ids=' + encodeURIComponent( ids.join( ',' ) ) } );
			const a = h( 'a', { href: URL.createObjectURL( new Blob( [ JSON.stringify( file ) ], { type: 'application/json' } ) ), download: 'taselo-galleries-' + new Date().toISOString().slice( 0, 10 ) + '.json', hidden: true } );
			document.body.append( a );
			a.click();
			a.remove();
			setTimeout( () => URL.revokeObjectURL( a.href ), 10000 );
			picked = null;
			drawHome();
			toast( t( 'Exported: %d. On the other site, choose Import galleries from a file on the page of the galleries.', file.galleries.length ) );
		} catch ( e ) {
			toast( ( e && e.message ) || t( 'It did not work. Try again.' ) );
		} finally {
			wait.end();
		}
	}
	/** A file made on another site: what it holds, then the galleries here. */
	function importFile() {
		const input = h( 'input', { type: 'file', accept: '.json,application/json', hidden: true, onchange: async () => {
			const chosen = input.files[ 0 ];
			input.remove();
			if ( ! chosen ) {
				return;
			}
			let file;
			try {
				file = JSON.parse( await chosen.text() );
			} catch ( e ) {
				toast( notOurs() );
				return;
			}
			const wait = job( t( 'Loading…' ), { delay: 300 } );
			let r;
			try {
				r = await transfer( { action: 'start', file } );
			} catch ( e ) {
				toast( ( e && e.message ) || notOurs() );
				return;
			} finally {
				wait.end();
			}
			const albums = r.galleries.filter( ( g ) => g.kind === 'album' ).length;
			ask( t( 'Import galleries from a file' ), [
				h( 'p', { text: t( 'Galleries: %1$d. Photos: %2$d. Albums: %3$d.', r.galleries.length - albums, r.photos, albums ) } ),
				h( 'ul', { class: 'tsl-s-help' }, r.galleries.map( ( g ) => h( 'li', { text: g.name } ) ) ),
				h( 'p', { class: 'tsl-s-help', text: t( 'The photos are copied here: the other site must be online. Photos already here are not copied again.' ) } ),
			], () => bringFile( r ), t( 'Import' ) );
		} } );
		document.body.append( input );
		input.click();
	}
	async function bringFile( r ) {
		let stopped = false;
		let why = '';
		let seen = 0;
		let made = { galleries: 0, albums: 0, missing: [] };
		const again = async ( data, tries = 3 ) => {
			try {
				return await transfer( data );
			} catch ( e ) {
				if ( tries < 2 ) {
					throw e;
				}
				await new Promise( ( w ) => setTimeout( w, 1500 ) );
				return again( data, tries - 1 );
			}
		};
		const card = job( t( 'Import galleries from a file' ), { stop: () => ( stopped = true ) } );
		covering++; // leaving the page asks first
		try {
			let left = r.photos;
			let part = 0; // how much of a large file is here
			while ( left && ! stopped ) {
				card.say( t( 'Copying the photos…' ), t( 'Photos: %1$d of %2$d', seen, r.photos ) + ( part ? ' (' + Math.floor( part * 100 ) + '%)' : '' ), r.photos ? ( seen + part ) / r.photos : null );
				const x = await again( { action: 'photos' } );
				seen += x.done;
				left = x.left;
				part = x.part || 0;
				if ( ! x.done && ! part ) {
					break;
				}
			}
			if ( ! stopped ) {
				card.say( t( 'Making the galleries…' ), '', null );
				made = await again( { action: 'galleries' } );
			}
		} catch ( e ) {
			stopped = true;
			why = ( e && e.message ) || '';
		}
		covering--;
		card.end();
		if ( ! HOME && ! stopped ) {
			// From an empty gallery, which may be the first of them now: to the page of the galleries, which says how it went.
			try {
				sessionStorage.setItem( BROUGHT, JSON.stringify( { made, seen } ) );
			} catch ( e ) {}
			location.assign( addressOf( '', '' ) );
			return;
		}
		try {
			galleries = ( await api( { path: D.path + '/organise', method: 'POST', data: {} } ) ).galleries;
		} catch ( e ) {}
		HOME && drawHome();
		broughtFile( made, seen, stopped, why );
	}
	const BROUGHT = 'taseloGalleryBrought';
	function broughtFile( made, seen, stopped = false, why = '' ) {
		ask( t( stopped ? 'Import stopped' : 'Import finished' ), [
			why ? h( 'p', { class: 'tsl-s-trouble', text: why } ) : null,
			stopped ? null : h( 'p', { text: t( 'Galleries: %1$d. Photos: %2$d. Albums: %3$d.', made.galleries, Math.max( 0, seen - made.missing.length ), made.albums ) } ),
			made.missing.length ? h( 'div', { class: 'tsl-s-trouble' }, h( 'b', { text: t( 'Photos not imported: %d', made.missing.length ) } ), h( 'ul', {}, made.missing.map( ( [ name, text ] ) => h( 'li', { text: name + ': ' + text } ) ) ) ) : null,
			h( 'p', { class: 'tsl-s-help', text: stopped ? t( 'The photos that have arrived stay here. Import the file again to go on: none is copied twice.' ) : t( 'The galleries are published. Put them in your pages with the block or the shortcode.' ) } ),
		].filter( Boolean ) );
	}

	/*
	 * Watermark: one mark for the site, a text or a logo. The panel draws it as a PNG, and the server lays it on
	 * copies of the photos (Watermark.php); the preview here uses the same places and sizes.
	 */
	const MARK_PLACES = [ [ 'tl', 'Top left' ], [ 'tc', 'Top' ], [ 'tr', 'Top right' ], [ 'ml', 'Left' ], [ 'mc', 'Middle' ], [ 'mr', 'Right' ], [ 'bl', 'Bottom left' ], [ 'bc', 'Bottom' ], [ 'br', 'Bottom right' ] ];
	/** Where the mark goes on a picture w × h: as spots() in Watermark.php. */
	function markSpots( w, h2, mw, mh, place ) {
		if ( place === 'all' ) {
			const out = [];
			const step = [ Math.round( mw * 1.5 ), Math.round( mh * 2.6 ) + 8 ];
			for ( let row = 0, y = Math.round( step[ 1 ] / 3 ); y < h2; y += step[ 1 ], row++ ) {
				for ( let x = row % 2 ? Math.round( -step[ 0 ] / 2 ) : 0; x < w; x += step[ 0 ] ) {
					out.push( [ x, y ] );
				}
			}
			return out;
		}
		const gap = Math.round( Math.min( w, h2 ) * 0.03 );
		const x = { l: gap, c: Math.round( ( w - mw ) / 2 ) }[ place[ 1 ] ] ?? w - mw - gap;
		const y = { t: gap, m: Math.round( ( h2 - mh ) / 2 ) }[ place[ 0 ] ] ?? h2 - mh - gap;
		return [ [ Math.max( 0, x ), Math.max( 0, y ) ] ];
	}
	/** The mark as a picture: the text or the logo, with its opacity, turned a little when it covers the photo. */
	function drawMark( m, logo ) {
		const flat = document.createElement( 'canvas' );
		const c = flat.getContext( '2d' );
		if ( m.kind === 'image' ) {
			if ( ! logo || ! logo.naturalWidth ) {
				return null;
			}
			const k = Math.min( 1, 1200 / logo.naturalWidth );
			flat.width = Math.round( logo.naturalWidth * k );
			flat.height = Math.round( logo.naturalHeight * k );
			c.globalAlpha = m.opacity / 100;
			c.drawImage( logo, 0, 0, flat.width, flat.height );
		} else {
			const text = ( m.text || '' ).trim();
			if ( ! text ) {
				return null;
			}
			const font = '600 96px system-ui, -apple-system, "Segoe UI", Roboto, sans-serif';
			c.font = font;
			const pad = 24;
			flat.width = Math.ceil( c.measureText( text ).width ) + pad * 2;
			flat.height = 96 + pad * 2;
			c.font = font;
			c.textBaseline = 'middle';
			c.globalAlpha = m.opacity / 100;
			// A thin edge and a shadow of the other colour: readable on light photos and on dark ones.
			const dark = lum( m.color || '#ffffff' ) < 0.4;
			const other = dark ? '255,255,255' : '0,0,0';
			c.lineJoin = 'round';
			c.lineWidth = 5;
			c.strokeStyle = 'rgba(' + other + ',.35)';
			c.shadowColor = 'rgba(' + other + ',.7)';
			c.shadowBlur = 12;
			c.strokeText( text, pad, flat.height / 2 );
			c.shadowBlur = 4;
			c.fillStyle = m.color || '#ffffff';
			c.fillText( text, pad, flat.height / 2 );
		}
		if ( m.place !== 'all' ) {
			return flat;
		}
		const turn = -Math.PI / 6;
		const out = document.createElement( 'canvas' );
		out.width = Math.ceil( Math.abs( flat.width * Math.cos( turn ) ) + Math.abs( flat.height * Math.sin( turn ) ) );
		out.height = Math.ceil( Math.abs( flat.width * Math.sin( turn ) ) + Math.abs( flat.height * Math.cos( turn ) ) );
		const o = out.getContext( '2d' );
		o.translate( out.width / 2, out.height / 2 );
		o.rotate( turn );
		o.drawImage( flat, -flat.width / 2, -flat.height / 2 );
		return out;
	}
	function lum( hex ) {
		const n = parseInt( hex.replace( '#', '' ), 16 );
		return ( 0.2126 * ( ( n >> 16 ) & 255 ) + 0.7152 * ( ( n >> 8 ) & 255 ) + 0.0722 * ( n & 255 ) ) / 255;
	}
	function markBox( now ) {
		const m = Object.assign( { on: false, kind: 'text', text: '', image: 0, color: '#ffffff', place: 'br', size: 40, opacity: 85 }, now );
		let logo = null;
		const id = 'tsl-s-mark-' + ++uid;
		const on = h( 'input', { type: 'checkbox', class: 'tsl-switch', role: 'switch', id, checked: m.on, 'aria-describedby': id + 'h' } );
		const preview = h( 'canvas', { class: 'tsl-s-mark__preview', width: 480, height: 300, role: 'img', 'aria-label': t( 'How the watermark looks on a photo' ) } );
		const draw = () => {
			const c = preview.getContext( '2d' );
			const g = c.createLinearGradient( 0, 0, preview.width, preview.height );
			g.addColorStop( 0, '#e2725b' );
			g.addColorStop( 0.5, '#c9a96e' );
			g.addColorStop( 1, '#5b8c6e' );
			c.fillStyle = g;
			c.fillRect( 0, 0, preview.width, preview.height );
			const mark = drawMark( m, logo );
			if ( ! mark ) {
				return;
			}
			const mw = Math.max( 16, Math.round( preview.width * m.size / 100 ) );
			const mh = Math.max( 4, Math.round( mw * mark.height / mark.width ) );
			markSpots( preview.width, preview.height, mw, mh, m.place ).forEach( ( [ x, y ] ) => c.drawImage( mark, x, y, mw, mh ) );
		};
		const loadLogo = ( url ) => {
			if ( ! url ) {
				logo = null;
				draw();
				return;
			}
			const img = new Image();
			img.crossOrigin = 'anonymous';
			img.onload = () => {
				logo = img;
				draw();
			};
			img.src = url;
		};
		const set = ( k, v ) => {
			m[ k ] = v;
			show();
			draw();
		};
		const kinds = h( 'div', { class: 'tsl-s-seg tsl-s-seg--fill', role: 'group', 'aria-label': t( 'Watermark' ) }, [ [ 'text', t( 'Text' ) ], [ 'image', t( 'Logo' ) ] ].map( ( [ v, text ] ) => h( 'button', { type: 'button', 'data-v': v, text, onclick: () => set( 'kind', v ) } ) ) );
		const textId = id + '-text';
		const text = h( 'input', { type: 'text', class: 'tsl-s-input', id: textId, maxlength: 80, value: m.text, oninput: ( e ) => set( 'text', e.target.value ) } );
		const textBox = h( 'div', { class: 'tsl-s-field' }, h( 'label', { class: 'tsl-s-label', for: textId, text: t( 'Text of the mark' ) } ), text );
		const colorId = id + '-color';
		const colorBox = h( 'div', { class: 'tsl-s-field' }, h( 'label', { class: 'tsl-s-label', for: colorId, text: t( 'Colour' ) } ),
			h( 'input', { type: 'color', class: 'tsl-s-everylightbox__color', id: colorId, value: m.color, oninput: ( e ) => set( 'color', e.target.value ) } ) );
		const logoName = h( 'span', { class: 'tsl-s-help', text: m.image ? decodeURIComponent( String( now.image_url || '' ).split( '/' ).pop() ) : t( 'No logo yet' ) } );
		const logoBox = h( 'div', { class: 'tsl-s-field' }, h( 'span', { class: 'tsl-s-label', text: t( 'Logo' ) } ),
			h( 'div', { class: 'tsl-s-row' }, btn( t( 'Choose a logo' ), { onclick: () => library( { title: t( 'Choose a logo' ), multiple: false }, ( list ) => {
				const a = list[ 0 ];
				if ( a ) {
					m.image = a.id;
					logoName.textContent = a.filename || a.title || '';
					loadLogo( ( a.sizes && a.sizes.full || a ).url ); // the whole file: the mark is drawn up to 1200 pixels
				}
			} ) } ), logoName ),
			h( 'p', { class: 'tsl-s-help', text: t( 'A PNG with a transparent background looks best.' ) } ) );
		const placeName = 'tsl-s-mark-place-' + uid;
		const placeBox = h( 'fieldset', { class: 'tsl-s-field tsl-s-mark__places', onchange: ( e ) => set( 'place', e.target.value ) },
			h( 'legend', { class: 'tsl-s-label', text: t( 'Where' ) } ),
			h( 'p', { class: 'tsl-s-help', text: t( 'A tile cut to a shape can hide a corner: the middle and All over always show.' ) } ),
			h( 'div', { class: 'tsl-s-mark__grid' }, MARK_PLACES.map( ( [ v, label ] ) => h( 'label', { class: 'tsl-s-mark__spot', title: t( label ) },
				h( 'input', { type: 'radio', name: placeName, value: v, checked: m.place === v, 'aria-label': t( label ) } ), h( 'span', { 'aria-hidden': 'true' } ) ) ) ),
			h( 'label', { class: 'tsl-s-choice' }, h( 'input', { type: 'radio', name: placeName, value: 'all', checked: m.place === 'all' } ), h( 'span', {}, h( 'b', { text: t( 'All over the photo' ) } ), h( 'small', { text: t( 'Harder to cut away.' ) } ) ) )
		);
		const range = ( key, label, min, max ) => {
			const rid = id + '-' + key;
			const num = h( 'input', { type: 'number', class: 'tsl-s-input tsl-s-number', min, max, step: 1, value: m[ key ], 'aria-label': t( label ), oninput: ( e ) => {
				const v = Math.max( min, Math.min( max, Number( e.target.value ) || min ) );
				slide.value = v;
				set( key, v );
			} } );
			const slide = h( 'input', { type: 'range', id: rid, min, max, step: 1, value: m[ key ], oninput: ( e ) => {
				num.value = e.target.value;
				set( key, Number( e.target.value ) );
			} } );
			return h( 'div', { class: 'tsl-s-field' }, h( 'label', { class: 'tsl-s-label', for: rid, text: t( label ) } ), h( 'div', { class: 'tsl-s-row' }, slide, num, h( 'span', { class: 'tsl-s-help', text: '%' } ) ) );
		};
		const body = h( 'div', { class: 'tsl-s-mark' }, kinds, textBox, colorBox, logoBox, preview, placeBox, range( 'size', 'Size of the mark', 5, 60 ), range( 'opacity', 'Opacity', 10, 100 ) );
		function show() {
			body.hidden = ! on.checked;
			kinds.querySelectorAll( 'button' ).forEach( ( b ) => b.setAttribute( 'aria-pressed', String( b.dataset.v === m.kind ) ) );
			textBox.hidden = colorBox.hidden = m.kind !== 'text';
			logoBox.hidden = m.kind !== 'image';
		}
		on.addEventListener( 'change', () => {
			show();
			draw();
		} );
		show();
		loadLogo( now.image_url || '' );
		draw();
		return {
			node: h( 'div', { class: 'tsl-s-field tsl-s-set' },
				h( 'div', { class: 'tsl-s-set__head' }, h( 'label', { class: 'tsl-s-label', for: id, text: t( 'Use a watermark' ) } ), on ),
				h( 'p', { class: 'tsl-s-help', id: id + 'h', text: t( 'Turn it on in each gallery: Lightbox, Protection. The files in your media library do not change.' ) } ),
				body
			),
			state: () => [ on.checked, m ],
			/** Opened from a gallery's Set the watermark: on, ready to set. */
			start() {
				if ( ! on.checked ) {
					on.checked = true;
					show();
					draw();
				}
			},
			read() {
				const out = Object.assign( {}, m, { on: on.checked } );
				delete out.image_url;
				delete out.sign;
				if ( ! on.checked ) {
					return out;
				}
				const mark = drawMark( m, logo );
				if ( ! mark ) {
					throw { code: 'taselo_mark', message: m.kind === 'image' ? t( 'Choose a logo for the watermark.' ) : t( 'Write the text of the watermark.' ) };
				}
				try {
					out.png = mark.toDataURL( 'image/png' );
				} catch ( e ) {
					throw { code: 'taselo_mark', message: t( 'This logo cannot be read here. Upload it to your media library and choose it again.' ) };
				}
				return out;
			},
		};
	}

	/** The settings of the whole site, for administrators: two choices, saved together. */
	function openSettings( focus ) {
		const now = D.settings;
		const sid = 'tsl-s-set-' + ++uid;
		const every = h( 'input', { type: 'checkbox', class: 'tsl-switch', role: 'switch', id: sid, checked: now.everywhere, 'aria-describedby': sid + 'h' } );
		// The lightbox of the photos of the site: the options of a gallery's lightbox, its own values.
		const vals = Object.assign( {}, now.lightbox );
		const vfield = ( c ) => {
			const fid = 'tsl-s-ev-' + c.key;
			let input;
			if ( c.type === 'toggle' ) {
				input = h( 'input', { type: 'checkbox', class: 'tsl-switch', role: 'switch', id: fid, checked: !! vals[ c.key ], onchange: ( e ) => {
					vals[ c.key ] = e.target.checked;
					showV();
				} } );
				return h( 'div', { class: 'tsl-s-field tsl-s-field--switch', 'data-v': c.key }, h( 'label', { class: 'tsl-s-label', for: fid, text: c.label } ), input, c.help ? h( 'p', { class: 'tsl-s-help', text: c.help } ) : null );
			}
			if ( c.type === 'color' ) {
				const pick = h( 'input', { type: 'color', class: 'tsl-s-everylightbox__color', id: fid, value: vals[ c.key ] || '#000000', oninput: ( e ) => {
					vals[ c.key ] = e.target.value;
					auto.hidden = false;
				} } );
				const auto = btn( t( 'Automatic' ), { class: 'tsl-s-link', hidden: ! vals[ c.key ], onclick: () => {
					vals[ c.key ] = '';
					auto.hidden = true;
				} } );
				return h( 'div', { class: 'tsl-s-field', 'data-v': c.key }, h( 'label', { class: 'tsl-s-label', for: fid, text: c.label } ), h( 'div', { class: 'tsl-s-row' }, pick, auto ) );
			}
			input = c.type === 'range'
				? h( 'input', { type: 'number', class: 'tsl-s-input tsl-s-number', id: fid, min: c.min, max: c.max, step: 1, value: vals[ c.key ], oninput: ( e ) => ( vals[ c.key ] = Math.max( c.min, Math.min( c.max, Number( e.target.value ) || c.min ) ) ) } )
				: h( 'select', { class: 'tsl-s-input', id: fid, onchange: ( e ) => ( vals[ c.key ] = e.target.value ) }, c.choices.map( ( o ) => h( 'option', { value: o.value, text: o.label, selected: String( vals[ c.key ] ) === String( o.value ) } ) ) );
			return h( 'div', { class: 'tsl-s-field', 'data-v': c.key }, h( 'label', { class: 'tsl-s-label', for: fid, text: c.label } ), input );
		};
		const lightboxBox = h( 'div', { class: 'tsl-s-everylightbox' },
			h( 'p', { class: 'tsl-s-label', text: t( 'Lightbox of these photos' ) } ),
			h( 'p', { class: 'tsl-s-help', text: t( 'Only for the photos of posts and pages: each gallery keeps its own Lightbox.' ) } ),
			D.options.filter( ( c ) => /^lightbox_/.test( c.key ) && c.key !== 'lightbox_data' && c.key in vals ).map( vfield )
		);
		const showV = () => {
			lightboxBox.hidden = ! every.checked;
			lightboxBox.querySelectorAll( '[data-v]' ).forEach( ( f ) => {
				const k = f.dataset.v;
				f.hidden = ( k === 'lightbox_seconds' && ! vals.lightbox_slideshow ) || ( /^lightbox_net_/.test( k ) && ! vals.lightbox_share );
			} );
		};
		every.addEventListener( 'change', showV );
		showV();
		const sname = 'tsl-s-side-' + uid;
		const sideChoice = ( value, label, more ) => h( 'label', { class: 'tsl-s-choice' }, h( 'input', { type: 'radio', name: sname, value, checked: ( now.side || 2560 ) === value } ), h( 'span', {}, h( 'b', { text: label } ), h( 'small', { text: more } ) ) );
		const sides = h( 'fieldset', { class: 'tsl-s-field tsl-s-set' },
			h( 'legend', { class: 'tsl-s-label', text: t( 'Photos too big for your server' ) } ),
			h( 'p', { class: 'tsl-s-help', text: t( 'When the server cannot open a photo, your browser makes a lighter copy. The original stays.' ) } ),
			sideChoice( 2560, t( 'Lighter copy: 2560 pixels' ), t( 'As WordPress does with large photos. Fast pages.' ) ),
			sideChoice( 3840, t( 'Sharper copy: 3840 pixels' ), t( 'For big screens. Pages load more.' ) )
		);
		const mark = markBox( now.watermark || {} );
		// An add-on's own settings of the site.
		const more = X.siteSettings ? X.siteSettings( now ) : null;
		const side = () => Number( sides.querySelector( 'input:checked' ).value );
		const markWas = now.watermark || {};
		const titles = new Map();
		const lightbox = h( 'div', { class: 'tsl-s-field tsl-s-set' },
			h( 'div', { class: 'tsl-s-set__head' }, h( 'label', { class: 'tsl-s-label', for: sid, text: t( 'Lightbox for every image of the site' ) } ), every ),
			h( 'p', { class: 'tsl-s-help', id: sid + 'h', text: t( 'A click on a photo of a post or page opens it in the lightbox. Your posts do not change.' ) } ),
			lightboxBox
		);
		titles.set( lightbox, t( 'Lightbox' ) );
		titles.set( mark.node, t( 'Watermark' ) );
		titles.set( sides, t( 'Large photos' ) );
		askSettings( {
			now,
			first: [ lightbox, mark.node, more ? more.node : null, sides ],
			read: () => Object.assign( { everywhere: every.checked, lightbox: vals, side: side(), watermark: mark.read() }, more ? more.read() : {} ),
			state: () => [ every.checked, vals, side(), mark.state(), more ? more.read() : 0 ],
			// Many parts: each in its own group, so the window opens on a short list of names.
			group: ( part ) => {
				const title = titles.get( part ) || part.querySelector( '.tsl-s-label' ).textContent;
				const box = groupBox( title, [ part ], false, 'set:' + title );
				box.open = box.open || ( focus === 'watermark' && part === mark.node );
				return box;
			},
			who: { title: t( 'Who can make galleries' ), authors: t( 'Authors can see and change every gallery.' ) },
			leave: {
				title: t( 'If Taselo Gallery is deleted' ),
				keep: t( 'Keep the galleries' ),
				gone: t( 'For good, with their styles, drafts and trash.' ),
				warn: t( 'Deleting the plugin will also delete all the galleries (now %d), with their styles, drafts and trash, for good. The photos of your media library stay.', now.galleries ),
			},
			save: async ( next ) => {
				D.settings = await api( { path: D.path + '/settings', method: 'POST', data: next } );
				takeYours( D.settings.yours );
				D.mark = !! ( D.settings.watermark && D.settings.watermark.on );
				if ( D.mark && D.settings.watermark.sign !== markWas.sign ) {
					markPhotos( true );
				}
				watchers.forEach( ( fn ) => fn() ); // the Watermark switch of the gallery on screen says what is set now
			},
			// The mark is ready, but no gallery shows it yet: said while it is fresh.
			saved: () => ( D.mark && ! markWas.on && focus !== 'watermark' ? t( 'Saved. Now turn the watermark on in a gallery: Lightbox, Protection.' ) : t( 'Saved' ) ),
		} );
		if ( focus === 'watermark' ) {
			mark.start();
			mark.node.scrollIntoView( { block: 'start' } );
			mark.node.querySelector( 'input' ).focus( { preventScroll: true } );
		}
	}
	/** The trash; lost: the one the address asked for, already chosen. */
	function askTrash( lost ) {
		const on = new Set( [].concat( lost || [] ) );
		const count = h( 'span', { class: 'tsl-s-help', 'aria-live': 'polite' } );
		const list = h( 'ul', { class: 'tsl-s-ticks' } );
		const every = h( 'input', { type: 'checkbox', onchange: () => {
			trashed.forEach( ( g ) => ( every.checked ? on.add( g.id ) : on.delete( g.id ) ) );
			draw();
		} } );
		const act = ( text, cls, fn ) => btn( text, { class: 'tsl-s-btn ' + cls, onclick: async () => {
			const ids = [ ...on ];
			if ( ! ids.length ) {
				toast( t( 'Select something first.' ) );
			} else if ( await fn( ids ) ) {
				on.clear();
				trashed.length ? draw() : box.close();
			}
		} } );
		const state2 = () => {
			every.checked = on.size > 0 && on.size === trashed.length;
			every.indeterminate = on.size > 0 && on.size < trashed.length;
			count.textContent = t( '%d selected', on.size );
		};
		const draw = () => {
			list.replaceChildren( ...trashed.map( ( g ) => h( 'li', {}, h( 'label', {}, h( 'input', { type: 'checkbox', checked: on.has( g.id ), onchange: ( e ) => {
				e.target.checked ? on.add( g.id ) : on.delete( g.id );
				state2();
			} } ), h( 'span', {}, h( 'b', { text: g.name } ), h( 'small', { text: [ about( g ), g.label ].join( ' · ' ) } ) ) ) ) ) );
			state2();
		};
		draw();
		const box = ask( t( 'Trash' ), [
			h( 'div', { class: 'tsl-s-ticks__all' }, h( 'label', {}, every, h( 'b', { text: t( 'Select all' ) } ) ), count ), list,
		] );
		box.querySelector( '.tsl-s-ask__foot' ).prepend(
			act( t( 'Delete for good' ), 'tsl-s-danger', async ( ids ) => ( await window.TaseloAsk( { text: t( 'Delete for good? This cannot be undone. Galleries and albums: %d', ids.length ), yes: t( 'Delete for good' ), no: t( 'Cancel' ), danger: true } ) ) && several( 'delete', ids ) ),
			act( t( 'Bring back' ), '', async ( ids ) => {
				// The last deleted first: each one goes back to its place.
				const r = await several( 'restore', trashed.map( ( g ) => g.id ).filter( ( id ) => ids.includes( id ) ) );
				if ( r ) {
					toast( t( 'Brought back: %d', ids.length ) );
				}
				return r;
			} )
		);
	}
	function earlier() {
		const m = P.earlier();
		if ( ! m ) {
			return;
		}
		const text = t( m.text, m.name );
		if ( m.made === D.collection && m.start ) {
			if ( m.start.pick && X.started ) {
				X.started( m.start.pick );
			}
			if ( m.start.wall && ! m.start.pick ) {
				setWall( true );
			}
			if ( m.start.add ) {
				fromMedia( m.start.add );
			}
		}
		if ( m.made === D.collection ) {
			const end = toast( text, async () => {
				try {
					const r = await api( { path: D.path + '/trash', method: 'POST', data: { id: D.collection, action: 'move' } } );
					await api( { path: D.path + '/trash', method: 'POST', data: { id: r.key, action: 'delete' } } );
					go( m.from );
				} catch ( e ) {
					fail( e );
				}
			} );
			// Once it has been changed, it is not thrown away with a click.
			P.leaveOnChange( end );
			nameInput.focus();
			nameInput.select();
		} else {
			toast( text, m.back && ( () => bringBack( { id: m.back, name: m.name }, HOME ) ) );
		}
	}
	const undoBtn = iconBtn( t( 'Undo' ), 'undo', { onclick: undo } );
	const redoBtn = iconBtn( t( 'Redo' ), 'redo', { onclick: redo } );
	const devices = h( 'div', { class: 'tsl-s-seg tsl-s-devices', role: 'group', 'aria-label': t( 'Preview size' ) }, [ [ 'computer', 'Computer' ], [ 'tablet', 'Tablet' ], [ 'phone', 'Phone' ] ].map( ( [ key, label ] ) =>
		h( 'button', { type: 'button', 'data-device': key, onclick: () => device( key ) }, icon( key ), h( 'span', { text: t( label ) } ) )
	) );
	function device( key ) {
		if ( S.wall ) {
			setWall( false );
		}
		const was = S.device;
		S.device = key;
		devices.querySelectorAll( 'button' ).forEach( ( b ) => b.setAttribute( 'aria-pressed', String( b.dataset.device === key ) ) );
		if ( X.device ) {
			X.device( key ); // an add-on with a screen of its own
		}
		fit();
		if ( was !== key ) {
			watchers.forEach( ( w ) => w() ); // options that are there for one screen only (show_if: _device)
		}
	}
	P.railAsLeft();
	/** Where this is: the galleries, then the album it is seen in. */
	function crumbs( album ) {
		const folder = album && album !== D.collection ? galleries.find( ( g ) => g.id === album && g.kind === 'album' ) : S.data.kind === 'album' ? { id: D.collection, name: t( 'Album' ) } : null;
		const step2 = ( text, id ) => h( 'a', { class: 'tsl-s-crumb', href: addressOf( '', id ), onclick: ( e ) => {
			if ( ! ( e.metaKey || e.ctrlKey || e.shiftKey ) ) {
				e.preventDefault();
				go( '', id );
			}
		} }, id ? null : icon( 'photos' ), h( 'span', { text } ) );
		return h( 'nav', { class: 'tsl-s-crumbs', 'aria-label': t( 'You are here' ) }, step2( t( 'Galleries' ), '' ), icon( 'right' ), folder ? [ step2( folder.name, folder.id ), icon( 'right' ) ] : null );
	}
	const header = h( 'div', { class: 'tsl-s-bar' }, backBtn, h( 'div', { class: 'tsl-s-title' }, crumbs( params.get( 'album' ) ), nameInput ), h( 'div', { class: 'tsl-s-actions' }, statusText, undoBtn, redoBtn, devices, railBtn, wideBtn, publishBtn ) );
	drawExpanded();

	/* Controls ---------------------------------------------------------------------------- */
	const options = Object.fromEntries( D.options.map( ( c ) => [ c.key, c ] ) );
	/* What the gallery's layout is (its layout.php: recipe and is): how it is placed, and its words. */
	/* A layout with styles (layout.php: style) is laid out as the one chosen in it: its name, for what depends on it. */
	const styledIn = ( data ) => {
		const { style } = ( D.kinds || {} )[ data.layout ] || {};
		const of = style && ( ( D.kinds || {} )[ data[ style ] ] || {} ).of;
		return of && of === data.layout ? data[ style ] : data.layout;
	};
	const layoutNow = () => styledIn( S.data );
	const kind = () => ( D.kinds || {} )[ layoutNow() ] || { place: 'rows', is: [] };
	const layoutIs = ( word ) => kind().is.includes( word );
	const freeShape = () => kind().place === 'columns' || ( kind().place === 'grid' && S.data.ratio === 'original' ); // each photo keeps its own shape
	const valueOf = ( key ) => S.data[ key ];
	// What the rules of the options (Options: show_if) need to know about this gallery.
	const facts = {
		_kind: () => S.data.kind || 'photos',
		_device: () => S.device || 'computer',
		_videos: () => fileItems().length,
		_categories: () => S.data.categories.length,
		_many: () => photoIds().length + fileItems().length > 200,
		_tones: () => ( ( all ) => Object.keys( S.data.tones || {} ).filter( ( k ) => all.has( k ) ).length )( new Set( itemKeys() ) ),
	};
	const shows = ( rule ) => {
		if ( ! rule ) {
			return true;
		}
		if ( rule[ 0 ] === 'all' || rule[ 0 ] === 'any' ) {
			return rule[ 0 ] === 'all' ? rule[ 1 ].every( shows ) : rule[ 1 ].some( shows );
		}
		const value = facts[ rule[ 0 ] ] ? facts[ rule[ 0 ] ]() : valueOf( rule[ 0 ] );
		const now = String( value === undefined || value === null ? '' : value );
		return rule[ 1 ][ 0 ].charAt( 0 ) === '!' ? ! rule[ 1 ].includes( '!' + now ) : rule[ 1 ].includes( now );
	};
	/** "Order and amount": what each option does now. Other options keep their own help. */
	function helpOf( c ) {
		const { limit, paging } = S.data;
		const own = X.help ? X.help( c ) : null;
		if ( typeof own === 'string' ) {
			return own;
		}
		const numbers = paging === 'numbers';
		if ( c.key === 'limit' && limit ) {
			return t( numbers ? 'Photos on each page.' : 'The first photos, and how many each click adds.' );
		}
		if ( c.key === 'limit' && facts._many() ) {
			return t( numbers ? 'With 0, each page has 60 photos.' : 'With 0, the photos are loaded 60 at a time.' );
		}
		return c.help;
	}
	let watchers = []; // what to update when the state changes, for the tab on screen

	/** Changing an option for the phone shows the phone. */
	const deviceOf = ( key ) => ( /_mobile$/.test( key ) ? 'phone' : /_tablet$/.test( key ) ? 'tablet' : key === 'columns' ? 'computer' : '' );
	function put( c, value ) {
		const d = deviceOf( c.key );
		if ( d && d !== S.device ) {
			device( d );
		}
		change( () => {
			S.data[ c.key ] = value;
			decided( [ c.key ] );
		}, 'data.' + c.key );
	}
	/** Chosen here: what was kept in its place is left behind. */
	function decided( keys ) {
	}

	function contrast( a, b ) {
		const lum = ( hex ) => {
			const n = hex.replace( '#', '' ).replace( /^(.)(.)(.)$/, '$1$1$2$2$3$3' );
			const [ r, g, bl ] = [ 0, 2, 4 ].map( ( i ) => {
				const v = parseInt( n.slice( i, i + 2 ), 16 ) / 255;
				return v <= 0.03928 ? v / 12.92 : ( ( v + 0.055 ) / 1.055 ) ** 2.4;
			} );
			return 0.2126 * r + 0.7152 * g + 0.0722 * bl;
		};
		const [ x, y ] = [ lum( a ), lum( b ) ].sort( ( p, q ) => q - p );
		return ( x + 0.05 ) / ( y + 0.05 );
	}

	function control( c ) {
		const id = 'tsl-s-' + c.key + '-' + ++uid;
		const label = ( tag = 'label' ) => h( tag, tag === 'label' ? { class: 'tsl-s-label', for: id, text: c.label } : { class: 'tsl-s-label', id: id + '-l', text: c.label } );
		const help = c.help || ( X.help && X.help( c ) !== null ) ? h( 'p', { class: 'tsl-s-help', text: c.help } ) : null;
		let node;
		let update = () => {};
		/** A layout that cannot show a hover effect: every effect is there, greyed, with the reason. */
		const noHover = () => c.key === 'hover' && ( D.noHover || [] ).includes( layoutNow() );
		/** Effects that do not suit this layout (a frame cut by a shape, a tilt that bends a page): greyed, with the reason. */
		const usual = ( c.choices && c.choices[ 0 ] && c.choices[ 0 ].value ) || 'none'; // what the page shows in its place
		const offHere = ( value ) => value !== usual && ( noHover() || ( ( ( D.off || {} )[ c.key ] || {} )[ layoutNow() ] || [] ).includes( value ) );
		const layoutNote = D.off && D.off[ c.key ] || c.key === 'hover' ? h( 'p', { class: 'tsl-s-help', hidden: true } ) : null;
		const sift = ( box ) => {
			[ ...box.children ].forEach( ( one ) => {
				const value = one.dataset.v === undefined ? one.value : one.dataset.v;
				one.disabled = offHere( value );
				one.title = one.disabled ? t( 'Not in this layout' ) : '';
			} );
			if ( layoutNote ) {
				const off = offHere( String( valueOf( c.key ) ) );
				layoutNote.hidden = ! noHover() && ! off;
				layoutNote.textContent = noHover()
					? t( 'This layout has no tiles, so no effect shows. Your choice is kept for the others.' )
					: ! off
						? ''
						: 'hover' === c.key || 'enter' === c.key
							? t( 'This effect does not suit this layout, so it shows none here. Your choice is kept for the other layouts.' )
							: t( 'This choice does not suit this layout: the page shows the first one. Yours is kept for the others.' );
			}
		};

		// An option an add-on draws itself (ui of its own): it gives the node, and what to do when the state changes.
		const own = X.control ? X.control( c, { id, label, help, put: ( value ) => put( c, value ) } ) : null;
		if ( own ) {
			node = own.node;
			update = own.update || update;
		} else if ( c.ui === 'styles' ) {
			// The styles of a layout, drawn as the layouts are in their list.
			const group = h( 'div', { class: 'tsl-s-layouts', role: 'group', 'aria-labelledby': id + '-l' }, c.choices.map( ( o ) => h( 'button', { type: 'button', 'data-v': o.value, onclick: () => putStyle( c, o.value ) }, drawing( o.value, '', 'currentColor', 3 ), h( 'span', { text: o.label } ) ) ) );
			node = h( 'div', { class: 'tsl-s-field' }, label( 'span' ), group, help );
			update = () => group.querySelectorAll( 'button' ).forEach( ( b ) => b.setAttribute( 'aria-pressed', String( b.dataset.v === String( valueOf( c.key ) ) ) ) );
		} else if ( c.ui === 'photo_filters' || c.ui === 'chips' ) {
			const first = S.photos[ photoIds()[ 0 ] ];
			const group = h( 'div', { class: c.ui === 'chips' ? 'tsl-s-chipgrid' : 'tsl-s-fx', role: 'group', 'aria-labelledby': id + '-l' }, c.choices.map( ( o ) => h( 'button', { type: 'button', 'data-v': o.value, onclick: () => put( c, o.value ) },
				c.ui === 'photo_filters' ? h( 'span', { class: 'tsl-s-fx__photo tsl-s-fx--' + o.value }, first ? h( 'img', { src: first.thumb, alt: '', loading: 'lazy' } ) : null ) : null,
				h( 'span', { text: o.label } )
			) ) );
			node = h( 'div', { class: 'tsl-s-field' }, h( 'span', { class: 'tsl-s-label' + ( c.ui === 'photo_filters' ? ' screen-reader-text' : '' ), id: id + '-l', text: c.label } ), group, help );
			update = () => {
				const now = String( valueOf( c.key ) );
				group.querySelectorAll( 'button' ).forEach( ( b ) => b.setAttribute( 'aria-pressed', String( b.dataset.v === ( offHere( now ) ? usual : now ) ) ) );
				sift( group );
				if ( X.paint ) {
					X.paint( group );
				}
			};
		} else if ( c.type === 'range' ) {
			const slider = h( 'input', { type: 'range', id, min: c.min, max: c.max, step: c.step, oninput: ( e ) => put( c, Number( e.target.value ) ) } );
			const number = h( 'input', { type: 'number', class: 'tsl-s-number', 'aria-label': c.label, min: c.min, max: c.max, step: c.step, onchange: ( e ) => put( c, Math.max( c.min, Math.min( c.max, Number( e.target.value ) || 0 ) ) ) } );
			const auto = c.nullable ? btn( t( 'Automatic' ), { class: 'tsl-s-link', onclick: () => put( c, null ) } ) : null;
			const side = h( 'span', { class: 'tsl-s-value' }, auto, number, c.unit ? h( 'span', { 'aria-hidden': 'true', text: c.unit } ) : null );
			node = h( 'div', { class: 'tsl-s-field' }, h( 'div', { class: 'tsl-s-row' }, label(), side ), slider, help );
			update = () => {
				const v = valueOf( c.key );
				// Automatic shows what the screen gets: the space of the tablet or the computer, the row made smaller.
				const set = ( k ) => S.data[ k ] !== null && S.data[ k ] !== undefined;
				const fallback = { gap_mobile: set( 'gap_tablet' ) ? S.data.gap_tablet : S.data.gap, gap_tablet: S.data.gap, row_height_mobile: Math.round( S.data.row_height * 0.068 ) * 10, row_height_tablet: Math.round( S.data.row_height * 0.085 ) * 10 }[ c.key ] ?? c.min;
				const shown = v === null || v === undefined ? fallback : v;
				slider.value = shown;
				if ( document.activeElement !== number ) {
					number.value = shown;
				}
				slider.style.setProperty( '--at', ( ( shown - c.min ) / ( c.max - c.min ) ) * 100 + '%' );
				if ( auto ) {
					auto.setAttribute( 'aria-pressed', String( v === null || v === undefined ) );
				}
			};
		} else if ( c.type === 'toggle' ) {
			const box = h( 'input', { type: 'checkbox', role: 'switch', class: 'tsl-switch', id, onchange: ( e ) => put( c, e.target.checked ) } );
			node = h( 'div', { class: 'tsl-s-field tsl-s-field--switch' }, label(), box, help );
			update = () => ( box.checked = !! valueOf( c.key ) );
			if ( c.key === 'watermark' ) {
				// The mark is one for the site: say whether it is set, and open Settings from here.
				const say = h( 'p', { class: 'tsl-s-help' } );
				const go = D.settings ? btn( '', { class: 'tsl-s-link', onclick: () => openSettings( 'watermark' ) } ) : null;
				node.append( h( 'div', { class: 'tsl-s-row tsl-s-mark-state' }, say, go ) );
				const plain = update;
				update = () => {
					plain();
					say.textContent = D.mark ? t( 'Set for the site.' ) : ( D.settings ? t( 'Not set yet.' ) : t( 'Not set yet: an administrator sets it in Settings.' ) );
					say.classList.toggle( 'tsl-s-warn', ! D.mark && !! valueOf( c.key ) );
					if ( go ) {
						go.textContent = D.mark ? t( 'Change the watermark' ) : t( 'Set the watermark' );
					}
				};
			}
		} else if ( c.type === 'color' ) {
			const pick = h( 'input', { type: 'color', id, oninput: ( e ) => put( c, e.target.value ) } );
			const hex = h( 'input', { type: 'text', class: 'tsl-s-hex', 'aria-label': c.label, maxlength: 7, placeholder: t( 'Automatic' ), onchange: ( e ) => {
				const v = e.target.value.trim().replace( /^([0-9a-f]{3}|[0-9a-f]{6})$/i, '#$1' );
				if ( v === '' || /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.test( v ) ) {
					put( c, v.replace( /^#(.)(.)(.)$/, '#$1$1$2$2$3$3' ).toLowerCase() );
				}
				update();
			} } );
			const clear = iconBtn( t( 'Automatic' ), 'close', { class: 'tsl-s-icon tsl-s-icon--sm', onclick: () => {
				put( c, '' );
				pick.focus();
			} } );
			const warn = c.key === 'ink' ? h( 'p', { class: 'tsl-s-warn', role: 'status' } ) : null;
			node = h( 'div', { class: 'tsl-s-field' }, h( 'div', { class: 'tsl-s-row' }, label(), h( 'span', { class: 'tsl-s-color' }, h( 'span', { class: 'tsl-s-swatch' }, pick ), hex, clear ) ), warn, help );
			update = () => {
				const v = valueOf( c.key ) || '';
				pick.value = v || '#ffffff';
				pick.parentNode.classList.toggle( 'is-auto', ! v );
				hex.value = v;
				clear.classList.toggle( 'is-off', ! v );
				if ( warn ) {
					const bg = S.data.bg;
					warn.textContent = v && bg && contrast( v, bg ) < 4.5 ? t( 'This text may be hard to read on this background.' ) : '';
				}
			};
		} else if ( c.ui === 'sides' ) {
			// Four sides in pixels, for the screen shown in the preview: "computer / tablet / phone".
			const NAMES = [ t( 'Top' ), t( 'Right' ), t( 'Bottom' ), t( 'Left' ) ];
			const SCREEN = { computer: 0, tablet: 1, phone: 2 };
			const at = () => SCREEN[ S.device ] || 0;
			const parts = () => String( valueOf( c.key ) || '' ).split( '/' ).map( ( p ) => p.trim().split( /[\s,]+/ ).filter( Boolean ).map( Number ) );
			const own = ( list, i ) => ( list[ i ] && list[ i ].length ? list[ i ] : null );
			// What a screen shows: its own sides, else those of the larger screen before it.
			const shown = ( list, i ) => {
				for ( let k = i; k >= 0; k-- ) {
					if ( own( list, k ) ) {
						const n = own( list, k );
						return [ 0, 1, 2, 3 ].map( ( j ) => n[ Math.min( j, n.length - 1 ) ] || 0 );
					}
				}
				return [ 0, 0, 0, 0 ];
			};
			let linked = null;
			const boxes = NAMES.map( ( name, j ) => h( 'input', { type: 'number', class: 'tsl-s-number', id: j ? null : id, min: -200, max: 400, step: 1, 'aria-label': c.label + ': ' + name, oninput: ( e ) => {
				const list = parts();
				const i = at();
				const now = shown( list, i );
				const v = Math.max( -200, Math.min( 400, Math.round( Number( e.target.value ) || 0 ) ) );
				const next = isLinked() ? [ v, v, v, v ] : now.map( ( x, k ) => ( k === j ? v : x ) );
				while ( list.length <= i ) {
					list.push( [] );
				}
				list[ i ] = next;
				if ( isLinked() ) {
					boxes.forEach( ( b, k ) => k !== j && ( b.value = v ) );
				}
				put( c, list.map( ( n ) => n.join( ' ' ) ).join( ' / ' ).replace( /( \/ )+$/, '' ) );
			} } ) );
			const isLinked = () => ( linked === null ? new Set( shown( parts(), at() ) ).size === 1 : linked );
			const chain = iconBtn( t( 'The four sides together' ), 'link', { class: 'tsl-s-icon tsl-s-sides__link', onclick: () => {
				linked = ! isLinked();
				chain.setAttribute( 'aria-pressed', String( linked ) );
			} } );
			const screen = h( 'span', { class: 'tsl-s-sides__screen' } );
			node = h( 'div', { class: 'tsl-s-field tsl-s-sides' },
				h( 'div', { class: 'tsl-s-row tsl-s-sides__top' }, label(), screen ), // the label is said, not shown: the list above says it
				h( 'div', { class: 'tsl-s-sides__row' }, ...boxes.map( ( b, j ) => h( 'span', { class: 'tsl-s-sides__one' }, b, h( 'span', { class: 'tsl-s-sides__name', 'aria-hidden': 'true', text: NAMES[ j ] } ) ) ), chain ),
				help );
			update = () => {
				const list = parts();
				const i = at();
				const n = shown( list, i );
				boxes.forEach( ( b, j ) => {
					if ( document.activeElement !== b ) {
						b.value = own( list, i ) ? n[ j ] : '';
					}
					b.placeholder = String( n[ j ] );
				} );
				chain.setAttribute( 'aria-pressed', String( isLinked() ) );
				const d = [ 'computer', 'tablet', 'phone' ][ i ];
				screen.replaceChildren( icon( d ), h( 'span', { text: t( { computer: 'Computer', tablet: 'Tablet', phone: 'Phone' }[ d ] ) } ) );
				screen.title = i && ! own( list, i ) ? t( 'As on the larger screen: write a number to change it here.' ) : '';
			};
		} else if ( c.type === 'text' ) {
			const input = h( 'input', { type: 'text', class: 'tsl-s-input', id, maxlength: 200, placeholder: c.placeholder || null, oninput: ( e ) => put( c, e.target.value ) } );
			node = h( 'div', { class: 'tsl-s-field' }, label(), input, help );
			update = () => document.activeElement !== input && ( input.value = valueOf( c.key ) || '' );
		} else if ( c.type === 'segmented' ) {
			const group = h( 'div', { class: 'tsl-s-seg tsl-s-seg--fill', role: 'group', 'aria-labelledby': id + '-l' }, c.choices.map( ( o ) => h( 'button', { type: 'button', 'data-v': o.value, text: o.label, onclick: () => put( c, o.value ) } ) ) );
			node = h( 'div', { class: 'tsl-s-field' }, label( 'span' ), group, help );
			update = () => {
				group.querySelectorAll( 'button' ).forEach( ( b ) => b.setAttribute( 'aria-pressed', String( b.dataset.v === String( valueOf( c.key ) ) ) ) );
				sift( group );
			};
		} else {
			const select = h( 'select', { class: 'tsl-s-input', id, onchange: ( e ) => put( c, e.target.value ) }, c.choices.map( ( o ) => h( 'option', { value: o.value, text: o.label } ) ) );
			node = h( 'div', { class: 'tsl-s-field' }, label(), select, help );
			update = () => {
				select.value = String( valueOf( c.key ) );
				sift( select );
			};
		}
		if ( layoutNote ) {
			node.append( layoutNote );
		}
		node.dataset.control = c.key;
		// Changed from how the style starts: a dot, and one click back.
		const first = c.ui === 'layouts' ? null : node.querySelector( '.tsl-s-label' );
		let was = null;
		if ( first ) {
			const back = iconBtn( t( 'Back to how it was: %s', c.label ), 'undo', { class: 'tsl-s-icon tsl-s-icon--sm tsl-s-was__back', title: t( 'Back to how it was' ), onclick: () => put( c, clone( startOf( c ) ) ) } );
			was = h( 'span', { class: 'tsl-s-was', hidden: true }, h( 'span', { class: 'tsl-s-was__dot', title: t( 'Changed' ) } ), h( 'span', { class: 'screen-reader-text', text: t( 'Changed' ) } ), back );
			const wrap = h( 'span', { class: 'tsl-s-labelwrap' } );
			first.replaceWith( wrap );
			wrap.append( first, was );
		}
		// An option that is there but cannot be used now (still_if): grey, with the reason, and kept as it is.
		const stillNote = c.still_if ? h( 'p', { class: 'tsl-s-help tsl-s-still', text: c.still_help || '', hidden: true } ) : null;
		if ( stillNote ) {
			node.append( stillNote );
		}
		// The first option of a group of its layout's own: the name of the group over it, hidden with it.
		if ( c.part ) {
			node.prepend( h( 'p', { class: 'tsl-s-group-name', role: 'heading', 'aria-level': '4', text: c.part } ) );
			node.classList.add( 'has-group-name' );
		}
		watchers.push( () => {
			node.hidden = ! shows( c.show_if );
			// Words of its own in some layouts: the pages of a Book, the slides of a Presentation.
			if ( c.label_by ) {
				const lab = node.querySelector( '.tsl-s-label' );
				if ( lab && lab.firstChild && lab.firstChild.nodeType === 3 ) {
					lab.dataset.usual = lab.dataset.usual || lab.firstChild.nodeValue; // its words as shown elsewhere
					const text = c.label_by[ layoutNow() ] || lab.dataset.usual;
					if ( lab.firstChild.nodeValue !== text ) {
						lab.firstChild.nodeValue = text;
					}
				}
			}
			if ( stillNote ) {
				const still = shows( c.still_if );
				node.classList.toggle( 'is-still', still );
				node.querySelectorAll( 'input, select, button, textarea' ).forEach( ( el ) => ( el.disabled = still ) );
				stillNote.hidden = ! still || ! stillNote.textContent;
			}
			if ( was ) {
				was.hidden = ! isChanged( c );
			}
			if ( help ) {
				help.textContent = helpOf( c );
				help.hidden = ! help.textContent;
			}
			update();
		} );
		return node;
	}

	/** Where each option is: what is not the lightbox, categories or order is in the style. */
	const inLightbox = ( c ) => c.key === 'lightbox' || c.key === 'protect' || c.key === 'watermark' || c.key === 'download_all' || /^lightbox_/.test( c.key ); // how videos play in the gallery is in Design (Video and audio); Protect the photos and the Watermark are for the page too, in Protection
	const inCategories = ( c ) => /^filter(s|_(look|match|align|all|count))$/.test( c.key ) || c.key === 'search'; // what visitors use to find photos
	const inOrder = ( c ) => [ 'order', 'limit', 'paging', ...( X.orderKeys || [] ), 'more_label', 'cover_only' ].includes( c.key );
	// Which groups of settings are open: the panel remembers them, in this browser, for every gallery.
	/** A short part of the panel of one item (a video, a text) that opens and closes; the panel remembers which are open. */
	function partOf( title, ...nodes ) {
		const inner = nodes.flat().filter( Boolean );
		if ( ! inner.length ) {
			return null;
		}
		const box = h( 'details', { class: 'tsl-s-group tsl-s-mediapart', open: !! openGroups[ 'media:' + title ] }, h( 'summary', {}, h( 'span', { text: title } ), icon( 'down' ) ), h( 'div', { class: 'tsl-s-group__in' }, ...nameOnce( title, inner ) ) );
		box.addEventListener( 'toggle', () => ( openGroups[ 'media:' + title ] = box.open ) );
		return box;
	}
	function group( title, list, open ) {
		const box = h( 'details', { class: 'tsl-s-group', open }, h( 'summary', {}, h( 'span', { text: title } ), icon( 'down' ) ), h( 'div', { class: 'tsl-s-group__in' }, nameOnce( title, list.map( control ) ) ) );
		box.addEventListener( 'toggle', () => ( openGroups[ title ] = box.open ) );
		// A group of which nothing works here (made for layouts with buttons) is not there at all:
		// nothing to grey, nothing to read. It comes back with the screen or the layout it is made for.
		if ( list.length && list.every( ( c ) => c.show_if ) ) {
			watchers.push( () => ( box.hidden = ! list.some( ( c ) => shows( c.show_if ) ) ) );
		}
		return box;
	}

	/* Drawings ------------------------------------------------------------------------------- */
	// Everything stays inside 96 × 60: x, y, width, height, turn, strength.
	// The small drawings of the layouts come from each layout.php (art); grid is the one for a layout without one.
	const SHAPES = {
		grid: [ [ 6, 6, 26, 22 ], [ 35, 6, 26, 22 ], [ 64, 6, 26, 22 ], [ 6, 32, 26, 22 ], [ 35, 32, 26, 22 ], [ 64, 32, 26, 22 ] ],
		tall: [ [ 6, 6, 25, 48 ], [ 35.5, 6, 25, 48 ], [ 65, 6, 25, 48 ] ],
	};
	const SPIN = {}; // the whole drawing, turned
	Object.entries( D.kinds || {} ).forEach( ( [ k, v ] ) => {
		if ( v.art && v.art.length ) {
			SHAPES[ k ] = v.art;
		}
		if ( v.spin ) {
			SPIN[ k ] = v.spin;
		}
	} );
	let arts = 0;
	/**
	 * A layout drawn small. With photos, each place shows one of them, cut to its shape, so the layout
	 * reads as the gallery will look; lines thinner than a place (a rope, a progress line) stay lines.
	 */
	function drawing( layout, bg, tile, radius, photos ) {
		const box = document.createElement( 'span' );
		box.className = 'tsl-s-art' + ( photos && photos.length ? ' has-photos' : '' );
		box.style.background = bg || '';
		const id = 'tsl-art-' + ++arts;
		const place = ( r, extra ) => ( r.tag ? '<' + r.tag + extra + '/>' : '<rect x="' + r[ 0 ] + '" y="' + r[ 1 ] + '" width="' + r[ 2 ] + '" height="' + r[ 3 ] + '" rx="' + radius + '"' + ( r[ 4 ] ? ' transform="rotate(' + r[ 4 ] + ' ' + ( r[ 0 ] + r[ 2 ] / 2 ) + ' ' + ( r[ 1 ] + r[ 3 ] / 2 ) + ')"' : '' ) + extra + '/>' );
		const thin = ( r ) => ! r.tag && ( r[ 2 ] < 4 || r[ 3 ] < 4 );
		const fill = ( r ) => ' fill="' + tile + '"' + ( r[ 5 ] ? ' fill-opacity="' + r[ 5 ] + '"' : '' );
		const list = SHAPES[ layout ] || SHAPES.grid;
		const safe = ( url ) => String( url ).replace( /&/g, '&amp;' ).replace( /"/g, '&quot;' ).replace( /</g, '&lt;' );
		let n = 0;
		const inner = photos && photos.length
			? '<defs>' + list.map( ( r, i ) => ( thin( r ) ? '' : '<clipPath id="' + id + '-' + i + '">' + place( r, '' ) + '</clipPath>' ) ).join( '' ) + '</defs>' +
				list.map( ( r, i ) => ( thin( r ) ? place( r, fill( r ) ) : '<image href="' + safe( photos[ n++ % photos.length ] ) + '" x="0" y="0" width="96" height="60" preserveAspectRatio="xMidYMid slice" clip-path="url(#' + id + '-' + i + ')"' + ( r[ 5 ] ? ' opacity="' + r[ 5 ] + '"' : '' ) + '/>' ) ).join( '' )
			: list.map( ( r ) => place( r, fill( r ) ) ).join( '' );
		box.innerHTML = '<svg viewBox="0 0 96 60" aria-hidden="true" focusable="false">' + ( SPIN[ layout ] ? '<g transform="rotate(' + SPIN[ layout ] + ' 48 30) translate(48 30) scale(0.9) translate(-48 -30)">' : '<g>' ) + inner + '</g></svg>';
		return box;
	}

	/* Layouts and their options ---------------------------------------------------------------- */
	const pickKeys = ( from, keys ) => Object.fromEntries( keys.filter( ( k ) => from[ k ] !== undefined ).map( ( k ) => [ k, clone( from[ k ] ) ] ) );
	const alike = ( a, b ) => JSON.stringify( a ?? null ) === JSON.stringify( b ?? null );
	/** The options of a layout before anyone touches them. */
	const fresh = () => Object.assign( {}, D.layoutDefaults );
	/** How a setting starts; Changed when it is no longer so. */
	const startOf = ( c ) => ( D.layoutKeys.includes( c.key ) ? fresh()[ c.key ] : ( D.defaults || {} )[ c.key ] );
	const isChanged = ( c ) => ! inUse() && ! alike( valueOf( c.key ), startOf( c ) );
	/** Another layout: this one keeps its options, that one finds its own again. */
	function toLayout( layout ) {
		if ( layout === S.data.layout ) {
			return;
		}
		const kept = Object.assign( {}, S.data.layouts, { [ S.data.layout ]: pickKeys( S.data, D.layoutKeys ) } );
		const own = Object.assign( fresh(), kept[ layout ] );
		delete kept[ layout ];
		Object.assign( S.data, own, { layout, layouts: kept } );
		decided( [ 'layout' ] );
	}

	/* Quick styles: looks made of settings that exist, one click away (layout.php: looks) ------------ */
	/** The colours of the site, after a change in Settings: the quick style keeps its place, with the new colours. */
	function takeYours( yours ) {
		if ( D.yours && yours ) {
			D.yours.values = yours.values;
		} else {
			D.yours = yours || null;
		}
	}
	/** The quick styles of this layout, with the colours of the site (Settings) after Simple. */
	const looksNow = () => {
		const own = kind().looks || [];
		if ( ! D.yours || ! own.length ) {
			return own;
		}
		const at = own[ 0 ].key === 'simple' ? 1 : 0;
		return own.slice( 0, at ).concat( D.yours, own.slice( at ) );
	};
	/** What a quick style sets back first: everything any style of this layout touches, so one never keeps a piece of another. */
	const SHAPE_KEYS = [ 'columns', 'columns_tablet', 'columns_mobile', 'autoplay', 'btn_bg', 'btn_ink' ]; // set by Slideshow and by Your colours, left alone by the other styles
	function lookKeys() {
		const keys = new Set( looksNow().flatMap( ( l ) => Object.keys( l.values ) ).filter( ( k ) => ! SHAPE_KEYS.includes( k ) ) );
		if ( keys.has( 'gap' ) ) {
			keys.add( 'gap_tablet' ).add( 'gap_mobile' );
		}
		return [ ...keys ];
	}
	const startValue = ( k ) => clone( ( D.layoutKeys.includes( k ) ? fresh() : D.defaults || {} )[ k ] ?? null );
	const lookIs = ( l ) => lookKeys().every( ( k ) => alike( k in l.values ? l.values[ k ] : startValue( k ), S.data[ k ] ) )
		&& SHAPE_KEYS.every( ( k ) => ! ( k in l.values ) || alike( l.values[ k ], S.data[ k ] ) );
	function putLook( l ) {
		// The buttons of Your colours leave with it; those coloured by hand stay.
		const yours = D.yours && D.yours.values;
		if ( yours && l.key !== 'yours' && alike( yours.btn_bg, S.data.btn_bg ) && alike( yours.btn_ink, S.data.btn_ink ) ) {
			[ 'btn_bg', 'btn_ink' ].forEach( ( k ) => ( S.data[ k ] = startValue( k ) ) );
		}
		lookKeys().forEach( ( k ) => ( S.data[ k ] = startValue( k ) ) );
		Object.assign( S.data, clone( l.values ) );
	}
	/** The quick style one started from, kept for each gallery in this browser: "Dark · changed" after a reload too. */
	const LOOKS_FROM = 'taseloGalleryLookFrom';
	function keepLook( key ) {
		S.look = key;
		try {
			const all = JSON.parse( localStorage.getItem( LOOKS_FROM ) || '{}' ) || {};
			if ( key ) {
				all[ D.collection ] = key;
			} else {
				delete all[ D.collection ];
			}
			localStorage.setItem( LOOKS_FROM, JSON.stringify( all ) );
		} catch ( e ) {}
	}
	try {
		S.look = ( JSON.parse( localStorage.getItem( LOOKS_FROM ) || '{}' ) || {} )[ D.collection ] || '';
	} catch ( e ) {
		S.look = '';
	}
	function useLook( l ) {
		S.style = '';
		keepLook( l.key );
		change( () => putLook( l ) );
		watchers.forEach( ( fn ) => fn() ); // a twin changes nothing in the options: the mark moves all the same
		speak( l.label );
	}
	/** Another layout keeps the quick style the gallery has, when it offers it: Dark stays Dark, with this layout's space. */
	function toLayoutLooking( layout ) {
		const was = lookNow();
		toLayout( layout );
		const same = was && was.key !== 'simple' && looksNow().find( ( l ) => l.key === was.key );
		if ( same ) {
			putLook( same );
			keepLook( same.key );
		}
	}
	const toneOf = ( v ) => ( { bw: '#8a8a8a', sepia: '#9c8363', warm: '#c58459', cool: '#7f98ae', vivid: '#fbbf24' } )[ v.photo_filter ] || '#8b94a3'; // a photo: darker than every light background, so it never melts into it
	/** Its small drawing: the layout's own, with the style's background, space, corners, border, shadow and captions. */
	function lookArt( layout, v, art ) {
		const box = document.createElement( 'span' );
		box.className = 'tsl-s-art tsl-s-look__art';
		const list = art || SHAPES[ layout ] || SHAPES.grid; // a style may have a drawing of its own (Slideshow: one photo)
		if ( list.some( ( r ) => r.tag ) ) {
			return drawing( layout, v.bg || '', toneOf( v ), Math.round( ( v.radius || 0 ) / 4 ) );
		}
		const grow = ( ( 'gap' in v ? v.gap : 12 ) - 12 ) / 8; // 4 px of space are 1 of the drawing, on each side half
		const tile = toneOf( v );
		const ink = v.ink || ( v.bg ? '#555' : '#71717a' );
		const rx = ( v.radius || 0 ) / 4;
		const edge = ( v.border || 0 ) / 4;
		const words = v.captions;
		const [ sa, sb ] = String( v.ratio || '' ).split( '/' ).map( Number );
		const shape = sa > 0 && sb > 0 ? sa / sb : 0;
		const out = list.map( ( r ) => {
			const [ x0, y0, w0, h0, turn, op ] = r;
			const thin = w0 < 6 || h0 < 6;
			let x = x0 + ( thin ? 0 : grow );
			const y = y0 + ( thin ? 0 : grow );
			let w = Math.max( 2, w0 - ( thin ? 0 : 2 * grow ) );
			let hh = Math.max( 2, h0 - ( thin ? 0 : 2 * grow ) - ( words === 'below' && ! thin ? 4 : 0 ) );
			if ( shape && ! thin ) { // the shape of the photos (Editorial 4:5, Cinema 16:9), in the middle of its place
				if ( w / hh > shape ) {
					x += ( w - hh * shape ) / 2;
					w = hh * shape;
				} else {
					hh = w / shape;
				}
			}
			const t = turn ? ' transform="rotate(' + turn + ' ' + ( x + w / 2 ) + ' ' + ( y + hh / 2 ) + ')"' : '';
			const o = op ? ' opacity="' + op + '"' : '';
			let g = '';
			if ( v.shadow && ! thin ) {
				g += '<rect x="' + ( x - edge + 0.8 ) + '" y="' + ( y - edge + 1.4 ) + '" width="' + ( w + 2 * edge ) + '" height="' + ( hh + 2 * edge ) + '" rx="' + rx + '" fill="#000" fill-opacity="0.18"/>';
			}
			if ( edge && ! thin ) {
				g += '<rect x="' + ( x - edge ) + '" y="' + ( y - edge ) + '" width="' + ( w + 2 * edge ) + '" height="' + ( hh + 2 * edge ) + '" rx="' + rx + '" fill="' + ( v.border_color || '#fff' ) + '"/>';
			}
			g += '<rect x="' + x + '" y="' + y + '" width="' + w + '" height="' + hh + '" rx="' + rx + '" fill="' + tile + '"/>';
			if ( ! thin && words === 'below' ) {
				const lw = w * 0.6;
				g += '<rect x="' + ( v.caption_align === 'center' ? x + ( w - lw ) / 2 : x ) + '" y="' + ( y + hh + edge + 1.6 ) + '" width="' + lw + '" height="1.4" rx="0.7" fill="' + ink + '"/>';
			} else if ( ! thin && ( words === 'overlay' || words === 'always' ) && h0 > 12 ) {
				g += '<rect x="' + ( x + 2 ) + '" y="' + ( y + hh - 4 ) + '" width="' + w * 0.5 + '" height="1.4" rx="0.7" fill="#fff"/>';
			}
			return '<g' + t + o + '>' + g + '</g>';
		} ).join( '' );
		box.style.background = v.bg || '';
		box.innerHTML = '<svg viewBox="0 0 96 60" aria-hidden="true" focusable="false">' + ( SPIN[ layout ] ? '<g transform="rotate(' + SPIN[ layout ] + ' 48 30)">' + out + '</g>' : out ) + '</svg>';
		return box;
	}
	/**
	 * The quick style in use, never two: one just like the gallery. When more than one fits (Simple does not look at the
	 * buttons, which Your colours sets), it is the one chosen here, or else the one that says more.
	 */
	const lookNow = () => {
		const fit = looksNow().filter( lookIs );
		return fit.find( ( l ) => l.key === S.look ) || fit.find( ( l ) => SHAPE_KEYS.some( ( k ) => k in l.values ) ) || fit[ 0 ] || null;
	};
	/** The one chosen here and changed since. */
	const lookChanged = () => ( ! lookNow() && S.look && ! S.style && ! inUse() && looksNow().find( ( l ) => l.key === S.look ) ) || null;
	/** What the closed Styles section says: the style in use, and whether it was changed. */
	function styleNow() {
		if ( inUse() ) {
			return inUse().name;
		}
		const l = lookNow();
		if ( l ) {
			return l.key === 'simple' ? '' : l.label;
		}
		const was = lookChanged();
		return was ? t( '%s · changed', was.label ) : '';
	}
	const FIRST_LOOKS = 6; // two rows; the others open with a button, and the panel remembers it
	function looksBox() {
		const looks = looksNow();
		if ( ! looks.length ) {
			return null;
		}
		const id = 'tsl-s-looks-' + ++uid;
		const many = looks.length > FIRST_LOOKS + 1;
		const buttons = looks.map( ( l, i ) => {
			const b = h( 'button', { type: 'button', class: 'tsl-s-look', 'data-look': l.key, title: l.title || null, onclick: () => useLook( l ) }, lookArt( layoutNow(), l.values, l.art ), h( 'span', { text: l.label } ) );
			watchers.push( () => {
				const on = lookNow() === l;
				const changed = ( lookChanged() || {} ).key === l.key;
				b.setAttribute( 'aria-pressed', String( on ) );
				b.classList.toggle( 'is-changed', changed ); // where one started from: a dashed border
				// The one in use is always in view, also among the others while they are closed.
				b.hidden = many && ! folded.allLooks && i >= FIRST_LOOKS && ! on && ! changed;
			} );
			return b;
		} );
		const list = h( 'div', { class: 'tsl-s-looks', role: 'group', 'aria-labelledby': id }, buttons );
		const more = many ? btn( '', { class: 'tsl-s-link tsl-s-looks__more', 'aria-expanded': 'false', onclick: () => {
			folded.allLooks = ! folded.allLooks;
			keepFolds();
			watchers.forEach( ( fn ) => fn() );
			if ( folded.allLooks ) {
				( buttons[ FIRST_LOOKS ] || more ).focus();
			}
		} } ) : null;
		if ( more ) {
			watchers.push( () => {
				more.textContent = folded.allLooks ? t( 'Fewer styles' ) : t( 'All %d styles', looks.length );
				more.setAttribute( 'aria-expanded', String( !! folded.allLooks ) );
			} );
		}
		return h( 'div', { class: 'tsl-s-field tsl-s-looks-box' }, h( 'span', { class: 'tsl-s-label', id, text: t( 'Quick styles' ) } ), list, more, h( 'p', { class: 'tsl-s-help', text: t( 'One click sets the whole look; change anything after.' ) } ) );
	}

	/* My styles: the design of a gallery saved with a name, to use it in others ------------------------ */
	S.styles = D.styles || [];
	S.style = ''; // the style in use, when one was chosen here
	const styleValues = () => pickKeys( S.data, D.styleKeys );
	const same = ( s ) => D.styleKeys.every( ( k ) => alike( s.values[ k ], S.data[ k ] ) );
	/** The one in use: the one chosen here, or one that is just like this gallery. */
	const inUse = () => S.styles.find( ( s ) => s.id === S.style ) || S.styles.find( same );
	let storing = Promise.resolve();
	let stores = 0;
	function storeStyles( styles, focus ) {
		const before = S.styles;
		const mine = ++stores;
		S.styles = styles;
		refresh( true );
		if ( focus ) {
			focus();
		}
		storing = storing.then( async () => {
			try {
				const saved = await api( { path: D.path + '/styles', method: 'POST', data: { styles } } );
				if ( mine === stores ) {
					S.styles = saved;
				}
			} catch ( e ) {
				if ( mine === stores ) {
					S.styles = before;
					refresh( true );
				}
				fail( e );
			}
		} );
	}
	function freeName( name, but ) {
		const taken = new Set( S.styles.filter( ( s ) => s.id !== but ).map( ( s ) => plain( s.name ) ) );
		const base = name.replace( / \d+$/, '' ).slice( 0, 36 );
		let free = name;
		for ( let i = 2; taken.has( plain( free ) ); i++ ) {
			free = base + ' ' + i;
		}
		return free;
	}
	const styleRow = ( id ) => rail.querySelector( '.tsl-s-styles [data-style="' + id + '"]' );
	const focusStyle = ( id ) => () => {
		const row = styleRow( id );
		if ( row ) {
			row.querySelector( 'button' ).focus( { preventScroll: true } );
			row.scrollIntoView( { block: 'nearest' } );
		}
	};
	function applyStyle( s ) {
		S.style = s.id;
		keepLook( '' ); // one's own style now: no quick style to start from
		change( () => {
			toLayout( s.values.layout || S.data.layout );
			Object.assign( S.data, clone( s.values ) );
		} );
		refresh( true );
		focusStyle( s.id )();
		speak( s.name );
	}
	function newStyle() {
		const from = lookChanged() || lookNow();
		const s = { id: 's' + Date.now().toString( 36 ), name: freeName( from && from.key !== 'simple' ? from.label : t( 'My style' ) ), values: styleValues() };
		S.style = s.id;
		styleQuery = '';
		storeStyles( S.styles.concat( s ), () => renameStyle( s.id ) );
	}
	function renameStyle( id ) {
		const s = S.styles.find( ( x ) => x.id === id );
		const li = styleRow( id );
		if ( ! s || ! li ) {
			return;
		}
		const input = h( 'input', { type: 'text', class: 'tsl-s-input', maxlength: 40, value: s.name, 'aria-label': t( 'Name of the style' ) } );
		let done = false;
		const end = ( keep, focus ) => {
			if ( done ) {
				return;
			}
			done = true;
			const name = input.value.trim();
			const back = focus ? focusStyle( id ) : null;
			if ( keep && name && name !== s.name ) {
				storeStyles( S.styles.map( ( x ) => ( x.id === id ? Object.assign( {}, x, { name: freeName( name, id ) } ) : x ) ), back );
			} else {
				refresh( true );
				if ( back ) {
					back();
				}
			}
		};
		input.addEventListener( 'keydown', ( e ) => {
			if ( e.key === 'Enter' || e.key === 'Escape' ) {
				e.preventDefault();
				e.stopPropagation();
				end( e.key === 'Enter', true );
			}
		} );
		input.addEventListener( 'blur', () => setTimeout( () => end( true ) ) );
		li.replaceChildren( styleCover( s ), input );
		li.classList.add( 'is-renamed' );
		li.scrollIntoView( { block: 'nearest' } );
		input.focus( { preventScroll: true } );
		input.select();
	}
	/** Back to how the styles were, from the message. */
	function styleMessage( text, before, id ) {
		toast( text, () => storeStyles( before, focusStyle( id ) ) );
	}
	function updateStyle( s ) {
		const before = S.styles;
		S.style = s.id;
		storeStyles( S.styles.map( ( x ) => ( x.id === s.id ? Object.assign( {}, x, { values: styleValues() } ) : x ) ), focusStyle( s.id ) );
		styleMessage( t( '%s has been updated.', s.name ), before, s.id );
	}
	function copyStyle( s ) {
		const copy = { id: 's' + Date.now().toString( 36 ), name: freeName( s.name ), values: clone( s.values ) };
		const at = S.styles.findIndex( ( x ) => x.id === s.id );
		storeStyles( [ ...S.styles.slice( 0, at + 1 ), copy, ...S.styles.slice( at + 1 ) ], () => renameStyle( copy.id ) );
	}
	async function deleteStyle( s ) {
		if ( ! await window.TaseloAsk( { title: t( 'Delete %s?', s.name ), text: t( 'Your galleries do not change.' ), yes: t( 'Delete' ), no: t( 'Cancel' ), danger: true } ) ) {
			return;
		}
		const before = S.styles;
		const at = S.styles.findIndex( ( x ) => x.id === s.id );
		const rest = S.styles.filter( ( x ) => x.id !== s.id );
		const next = rest[ Math.min( at, rest.length - 1 ) ];
		storeStyles( rest, next ? focusStyle( next.id ) : () => rail.querySelector( '.tsl-s-styles__new' ).focus( { preventScroll: true } ) );
		styleMessage( t( '%s has been deleted. Your galleries do not change.', s.name ), before, s.id );
	}
	let styleQuery = '';
	function styleCover( s ) {
		const layout = styledIn( Object.assign( { layout: 'grid' }, s.values ) );
		return h( 'span', { class: 'tsl-s-menu__cover tsl-s-styles__cover' }, drawing( layout, s.values.bg || '#f4f4f5', '#a1a1aa', Math.min( 8, Math.round( ( Number( s.values.radius ) || 0 ) / 3 ) ) ) );
	}
	function stylesBox() {
		const mineId = 'tsl-s-mine-' + ++uid;
		const list = h( 'ul', { class: 'tsl-s-styles__list', onscroll: () => P.acting && Math.abs( list.scrollTop - P.acting.at ) > 2 && closeActions( true ) } );
		const box = h( 'div', { class: 'tsl-s-styles' } );
		const rowOf = ( s ) => {
			const layout = ( options.layout.choices.find( ( o ) => o.value === s.values.layout ) || { label: '' } ).label;
			const state = h( 'small', { text: layout } );
			const tick = icon( 'check' );
			const use = h( 'button', { type: 'button', class: 'tsl-s-styles__use', title: s.name, onclick: () => applyStyle( s ) }, styleCover( s ), h( 'span', { class: 'tsl-s-menu__what' }, h( 'b', { text: s.name } ), state ), tick );
			const more = iconBtn( t( 'Actions for %s', s.name ), 'more', { class: 'tsl-s-icon tsl-s-icon--sm tsl-s-menu__more', 'aria-haspopup': 'menu', 'aria-expanded': 'false', onclick: () => ( P.acting && P.acting.button === more ? closeActions( true ) : menuOf( box, list, more, s.name, [
				[ t( 'Rename' ), 'pencil', () => renameStyle( s.id ) ],
				! same( s ) && [ t( 'Update with this design' ), 'refresh', () => updateStyle( s ) ],
				[ t( 'Duplicate' ), 'copy', () => copyStyle( s ) ],
				[ t( 'Delete' ), 'trash', () => deleteStyle( s ), 'is-danger' ],
			] ) ) } );
			const li = h( 'li', { class: 'tsl-s-menu__row', 'data-style': s.id }, use, more );
			watchers.push( () => {
				const here = inUse() === s;
				li.classList.toggle( 'is-here', here );
				use.setAttribute( 'aria-pressed', String( here ) );
				tick.style.display = here ? '' : 'none';
				state.textContent = [ layout, here && ! same( s ) ? t( 'Changed' ) : '' ].filter( Boolean ).join( ' · ' );
			} );
			return li;
		};
		const draw = () => {
			const words = plain( styleQuery.trim() );
			const found = S.styles.filter( ( s ) => ! words || plain( s.name ).includes( words ) );
			list.replaceChildren( ...( found.length ? found.map( rowOf ) : [ h( 'li', { class: 'tsl-s-menu__none', text: t( 'No style has this name.' ) } ) ] ) );
		};
		if ( S.styles.length > 7 ) {
			box.append( h( 'label', { class: 'tsl-s-menu__search' }, icon( 'search' ), h( 'input', { type: 'search', class: 'tsl-s-input', placeholder: t( 'Search styles' ), 'aria-label': t( 'Search styles' ), value: styleQuery, oninput: ( e ) => {
				styleQuery = e.target.value;
				closeActions();
				draw();
				watchers.forEach( ( fn ) => fn() );
			} } ) ) );
		} else {
			styleQuery = '';
		}
		if ( S.styles.length ) {
			draw();
			box.append( list );
		} else {
			box.append( h( 'p', { class: 'tsl-s-help', text: t( 'Save the design of this gallery as a style, to use it in others.' ) } ) );
		}
		const update = btn( '', { class: 'tsl-s-btn', onclick: () => updateStyle( inUse() ) }, 'refresh' );
		const label = update.appendChild( h( 'span', {} ) );
		watchers.push( () => {
			const s = inUse();
			update.hidden = ! s || same( s );
			label.textContent = s ? t( 'Update %s', s.name ) : '';
		} );
		box.append( h( 'div', { class: 'tsl-s-styles__foot' }, update, btn( t( 'Save as a style' ), { class: 'tsl-s-btn tsl-s-styles__new', onclick: newStyle }, 'plus' ) ) );
		box.setAttribute( 'aria-labelledby', mineId );
		return h( 'div', { class: 'tsl-s-field tsl-s-mystyles' }, h( 'span', { class: 'tsl-s-label', id: mineId, text: t( 'My styles' ) } ), box );
	}

	/** CSS of this gallery only, for those who may write it. */
	function cssBox() {
		const id = 'tsl-s-css-' + ++uid;
		const warn = h( 'p', { class: 'tsl-s-warn', role: 'status' } );
		const area = h( 'textarea', { class: 'tsl-s-input tsl-s-css', id, 'aria-describedby': id + '-h', rows: 9, maxlength: 20000, spellcheck: 'false', autocapitalize: 'off', autocomplete: 'off', dir: 'ltr', placeholder: '.tsl-gal__fig {\n  border-radius: 0;\n}', oninput: ( e ) => set( 'own_css', e.target.value ) } );
		watchers.push( () => {
			if ( document.activeElement !== area ) {
				area.value = S.data.own_css || '';
			}
			const bare = ( S.data.own_css || '' ).replace( /\/\*[\s\S]*?\*\//g, '' ).replace( /"[^"\n]*"|'[^'\n]*'/g, '' );
			const says = bare.split( '{' ).length !== bare.split( '}' ).length ? t( 'Open and closed curly brackets are not the same number.' ) : '';
			if ( warn.textContent !== says ) {
				warn.textContent = says;
			}
		} );
		const box = h( 'details', { class: 'tsl-s-group', 'data-find': 'own_css', open: openGroups.own_css || false }, h( 'summary', {}, h( 'span', { text: t( 'Own CSS' ) } ), icon( 'down' ) ), h( 'div', { class: 'tsl-s-group__in' },
			h( 'div', { class: 'tsl-s-field' }, h( 'label', { class: 'tsl-s-label', for: id, text: t( 'CSS' ) } ), area, h( 'p', { class: 'tsl-s-help', id: id + '-h', text: t( 'For who knows CSS. It changes this gallery only.' ) } ), warn,
				h( 'p', { class: 'tsl-s-help', text: t( 'Some names: .tsl-gal__fig a photo, .tsl-gal__cap a caption, .tsl-gal__heading the title.' ) } ) )
		) );
		box.addEventListener( 'toggle', () => ( openGroups.own_css = box.open ) );
		return box;
	}

	/**
	 * Options with a value for each screen show one value: the one of the screen chosen at the top
	 * (Computer, Tablet, Phone), with the screen it is for next to its name.
	 */
	const SCREENS = {
		columns: { label: 'Columns', computer: 'columns', tablet: 'columns_tablet', phone: 'columns_mobile' },
		row_height: { label: 'Row height', computer: 'row_height', tablet: 'row_height_tablet', phone: 'row_height_mobile' },
		gap: { label: 'Space between the items', computer: 'gap', tablet: 'gap_tablet', phone: 'gap_mobile' },
	};
	const screenOf = () => ( S.device === 'tablet' || S.device === 'phone' ? S.device : 'computer' );
	/** "Height": the whole screen, or set it; its pixels live inside it, shown when it is set. Parent => its pixels. */
	const HEIGHTS = { blind_screen: [ 'blind_height' ], book_screen: [ 'book_height' ] }; // an add-on adds those of its layouts, as it adds to SCREENS
	/** Another style of the same layout: the quick style in use stays, when this one has it too. The focus stays on the choice. */
	function putStyle( c, value ) {
		const was = lookNow();
		change( () => {
			S.data[ c.key ] = value;
			const same = was && was.key !== 'simple' && looksNow().find( ( l ) => l.key === was.key );
			if ( same ) {
				putLook( same );
			}
			decided( [ c.key ] );
		} );
		requestAnimationFrame( () => {
			const b = document.querySelector( '[data-control="' + c.key + '"] [data-v="' + value + '"]' );
			if ( b ) {
				b.focus( { preventScroll: true } );
			}
		} );
	}
	function ownControls() {
		const list = D.options.filter( ( c ) => D.layoutKeys.includes( c.key ) );
		const keys = new Set( list.map( ( c ) => c.key ) );
		const inFamily = new Set();
		Object.values( SCREENS ).forEach( ( f ) => [ f.tablet, f.phone ].forEach( ( k ) => k !== f.computer && inFamily.add( k ) ) );
		const inside = new Set( Object.values( HEIGHTS ).flat().flatMap( ( k ) => ( SCREENS[ k ] ? [ k, SCREENS[ k ].phone ] : [ k ] ) ) );
		// One control, or one for each screen when the option has a value for each.
		const nodesOf = ( c ) => {
			const f = SCREENS[ c.key ];
			if ( ! f ) {
				return [ control( c ) ];
			}
			const nodes = [ ...new Set( [ f.computer, f.tablet, f.phone ] ) ].filter( ( k ) => keys.has( k ) ).map( ( k ) => {
				const node = control( list.find( ( x ) => x.key === k ) );
				const label = node.querySelector( '.tsl-s-label' );
				const on = [ 'computer', 'tablet', 'phone' ].filter( ( d ) => f[ d ] === k );
				if ( label ) {
					label.textContent = t( f.label );
					label.append( h( 'span', { class: 'tsl-s-screenchip' }, icon( on[ on.length - 1 ] ), h( 'span', { text: on.map( ( d ) => t( { computer: 'Computer', tablet: 'Tablet', phone: 'Phone' }[ d ] ) ).join( ' · ' ) } ) ) );
				}
				node.dataset.screens = on.join( ' ' );
				return node;
			} );
			watchers.push( () => nodes.forEach( ( n ) => n.classList.toggle( 'is-other-screen', ! n.dataset.screens.split( ' ' ).includes( screenOf() ) ) ) );
			return nodes;
		};
		return list.filter( ( c ) => ! inFamily.has( c.key ) && ! inside.has( c.key ) ).map( ( c ) => {
			const parts = HEIGHTS[ c.key ];
			if ( ! parts ) {
				return nodesOf( c );
			}
			// One Height: its choice, and under it, in the same place, the pixels when it is set.
			const node = control( c );
			const sub = h( 'div', { class: 'tsl-s-sub' }, parts.filter( ( k ) => keys.has( k ) ).flatMap( ( k ) => {
				const nodes = nodesOf( list.find( ( x ) => x.key === k ) );
				const label = ! SCREENS[ k ] && nodes[ 0 ].querySelector( '.tsl-s-label' );
				if ( label ) {
					label.textContent = t( 'In pixels' ); // under Height, it says what it is
				}
				return nodes;
			} ) );
			node.append( sub );
			watchers.push( () => ( sub.hidden = 'set' !== S.data[ c.key ] ) );
			return [ node ];
		} ).flat();
	}
	function styleTab() {
		// The layouts in families, so a long list reads at a glance (each layout's layout.php: family, order).
		const FAMILIES = ( D.families || [] ).filter( ( f ) => f[ 0 ] !== 'More' );
		const named = FAMILIES.flatMap( ( f ) => f[ 1 ] );
		const photos = []; // plain drawings: the gallery's photos made them noisy
		// Chosen: the list closes on the new layout, and the button to change it has the focus again.
		/* All the layouts in one list. An add-on may add others chosen for a screen of their own:
		   with that screen at the top they are the ones to choose, and the others are greyed. */
		const sets = ( X.layoutSets ? X.layoutSets() : [] ).filter( ( x ) => options[ x.key ] );
		const setNow = () => ( sets.find( ( x ) => x.device === S.device ) || { key: 'layout' } ).key;
		const valueNow = () => ( 'layout' === setNow() ? S.data.layout : ( X.layoutValue ? X.layoutValue( setNow() ) : S.data[ setNow() ] ) || options[ setNow() ].choices[ 0 ].value );
		const layoutBtn = ( o ) => h( 'button', { type: 'button', 'data-v': o.value, 'data-k': o.key || 'layout', onclick: () => {
			if ( 'layout' === ( o.key || 'layout' ) ) {
				change( () => toLayoutLooking( o.value ) );
				howTo.chosen();
			} else {
				set( o.key, o.value );
			}
			showLayouts( false );
			// The panel may be drawn again for the options of the new layout: the focus goes to its button.
			requestAnimationFrame( () => ( document.querySelector( '.tsl-s-layout-now .tsl-s-btn' ) || changeBtn ).focus( { preventScroll: true } ) );
		} }, drawing( o.value, '', 'currentColor', 3, photos ), h( 'span', { text: o.label } ) );
		const families = FAMILIES.concat( [ [ 'More', options.layout.choices.map( ( o ) => o.value ).filter( ( v ) => ! named.includes( v ) ) ] ] )
			.map( ( [ name, keys ] ) => [ name, keys.map( ( k ) => options.layout.choices.find( ( o ) => o.value === k ) ).filter( Boolean ) ] )
			.filter( ( f ) => f[ 1 ].length )
			.concat( sets.map( ( x ) => [ x.family, options[ x.key ].choices.map( ( o ) => Object.assign( { key: x.key }, o ) ) ] ) );
		const layouts = h( 'div', { class: 'tsl-s-families', role: 'group', 'aria-label': options.layout.label }, families.map( ( [ name, list ] ) => h( 'div', { class: 'tsl-s-family' },
			families.length > 1 ? h( 'p', { class: 'tsl-s-family__name', text: t( name ) } ) : null,
			h( 'div', { class: 'tsl-s-layouts' }, list.map( layoutBtn ) )
		) ) );
		// An add-on may say a layout does not suit the gallery now: greyed, with why.
		const blockedNote = h( 'p', { class: 'tsl-s-help tsl-s-layouts-note', hidden: true } );
		layouts.prepend( blockedNote );
		watchers.push( () => {
			let why = '';
			const key = setNow();
			const value = valueNow();
			let other = false;
			layouts.querySelectorAll( 'button' ).forEach( ( b ) => {
				const mine = b.dataset.k === key;
				b.setAttribute( 'aria-pressed', String( mine && b.dataset.v === value ) );
				const no = mine && b.dataset.v !== value && X.layoutBlocked ? X.layoutBlocked( b.dataset.v ) : '';
				b.disabled = ! mine || !! no; // a layout of another screen, or one an add-on keeps away
				other = other || ! mine;
				why = why || no;
			} );
			why = why || ( other ? t( 'Greyed layouts are for another screen: choose that screen at the top to use them.' ) : '' );
			blockedNote.hidden = ! why;
			blockedNote.textContent = why;
		} );
		/* The layout in use, drawn with the gallery's photos: the 24 others open under it only when wanted. */
		const familyOf = ( v, k ) => ( families.find( ( f ) => f[ 1 ].some( ( o ) => o.value === v && ( o.key || 'layout' ) === ( k || 'layout' ) ) ) || [ '' ] )[ 0 ];
		const nowArt = h( 'span', { class: 'tsl-s-layout-now__art' } );
		const nowName = h( 'span', { class: 'tsl-s-layout-now__name' } );
		const nowFamily = h( 'span', { class: 'tsl-s-layout-now__family' } );
		// Short on the button, so the name of the layout is never cut; whole for who listens.
		const changeBtn = btn( t( 'Change' ), { class: 'tsl-s-btn', 'aria-label': t( 'Change layout' ), 'aria-expanded': 'false', onclick: () => showLayouts( layouts.hidden ) } );
		const nowBox = h( 'div', { class: 'tsl-s-layout-now' }, nowArt, h( 'span', { class: 'tsl-s-layout-now__words' }, nowName, nowFamily ), changeBtn );
		function showLayouts( open ) {
			layouts.hidden = ! open;
			changeBtn.setAttribute( 'aria-expanded', String( open ) );
			changeBtn.textContent = open ? t( 'Close' ) : t( 'Change' );
			changeBtn.setAttribute( 'aria-label', open ? t( 'Close' ) : t( 'Change layout' ) );
			if ( open ) {
				( layouts.querySelector( '[aria-pressed="true"]' ) || layouts.querySelector( 'button:not(:disabled)' ) ).focus();
			}
		}
		layouts.hidden = true;
		layouts.addEventListener( 'keydown', ( e ) => {
			if ( 'Escape' === e.key ) {
				e.stopPropagation();
				showLayouts( false );
				changeBtn.focus();
			}
		} );
		let drawn = '';
		const away = h( 'p', { class: 'tsl-s-help', hidden: true, text: t( 'The layout of this gallery belongs to an add-on that is off. It is kept, and comes back with the add-on.' ) } );
		watchers.push( () => {
			const o = options[ setNow() ].choices.find( ( x ) => x.value === valueNow() ) || { label: '', value: '' };
			const art = 'layout' === setNow() ? layoutNow() : o.value; // in the style chosen
			if ( drawn !== art ) {
				drawn = art;
				nowArt.replaceChildren( drawing( art, '', 'currentColor', 3, photos ) );
			}
			D.away = D.away && S.data.layout === awayLayout; // another one chosen: that is the layout now
			away.hidden = ! D.away;
			nowName.textContent = o.label;
			nowFamily.textContent = t( familyOf( o.value, setNow() ) );
			howTo.update();
		} );

		// What this layout keeps for itself, right under it.
		const reset = btn( t( 'Default values' ), { class: 'tsl-s-link', onclick: () => {
			change( () => Object.assign( S.data, fresh() ) );
			speak( t( 'Default values' ) );
		} } );
		watchers.push( () => {
			const start = fresh();
			reset.hidden = D.layoutKeys.every( ( k ) => JSON.stringify( start[ k ] ?? null ) === JSON.stringify( S.data[ k ] ?? null ) );
		} );
		// The options of the layout fold away too; the panel remembers it.
		const own = h( 'details', { class: 'tsl-s-own', open: ! folded.options },
			h( 'summary', {}, h( 'span', { class: 'tsl-s-fold__title', text: t( 'Options: %s', ( options.layout.choices.find( ( o ) => o.value === S.data.layout ) || { label: '' } ).label ) } ), icon( 'down' ) ),
			h( 'div', { class: 'tsl-s-own__in' },
				ownControls(),
				h( 'div', { class: 'tsl-s-own__foot' }, h( 'p', { class: 'tsl-s-help', text: t( 'Every layout remembers its own options.' ) } ), reset )
			)
		);
		own.addEventListener( 'toggle', () => {
			folded.options = ! own.open;
			keepFolds();
		} );

		const panels = [];
		D.options.forEach( ( c ) => {
			if ( D.layoutKeys.includes( c.key ) || c.ui === 'layouts' || inLightbox( c ) || inCategories( c ) || inOrder( c ) ) {
				return;
			}
			let p = panels.find( ( x ) => x.title === c.panel );
			if ( ! p ) {
				panels.push( p = { title: c.panel, list: [] } );
			}
			p.list.push( c );
		} );
		return [
			// The layout first, small; its options; then My styles, closed until opened (it remembers).
			fold( 'layout', options.layout.label, () => '', nowBox, away, layouts, howTo.node ),
			// Styles right after: a ready one, changed, saved as one's own; the way goes down the same section.
			fold( 'styles', t( 'Styles' ), styleNow, looksBox(), stylesBox() ),
			own,
			h( 'div', { class: 'tsl-s-groups' }, panels.map( ( p ) => group( p.title, p.list, openGroups[ p.title ] || false ) ), D.canCss ? cssBox() : null ),
		];
	}

	/* Photos -------------------------------------------------------------------------------------- */
	const idOf = ( key ) => ( key[ 0 ] === 'i' ? Number( key.slice( 1 ) ) : 0 );
	const isAudio = ( url ) => /\.(mp3|m4a|aac|ogg|oga|wav|flac|opus)(\?|#|$)/i.test( url );
	const isRemote = ( url ) => /(youtube\.com|youtu\.be|vimeo\.com|dailymotion\.com|dai\.ly|tiktok\.com)\//i.test( url );
	function nameOf( key ) {
		const m = fileOf( key );
		if ( m ) {
			return ( isAudio( m.url ) ? t( 'Audio' ) : t( 'Video' ) ) + ( m.caption ? ': ' + m.caption : '' );
		}
		const x = textOf( key );
		if ( x ) {
			return t( 'Text' ) + ( x.title || x.text ? ': ' + ( x.title || x.text ).slice( 0, 60 ) : '' );
		}
		return ( S.photos[ idOf( key ) ] || {} ).alt || t( 'No description' );
	}
	/** How a photo can grow by its corner in the preview: columns and rows, or nothing in this layout. */
	/** Captions below that really have words to show: then the photos keep one size (as Plugin::has_words decides). */
	function wordsBelow() {
		if ( S.data.captions !== 'below' ) {
			return false;
		}
		if ( fillsItself() ) {
			return true; // what comes by itself comes with its name
		}
		const source = S.data.caption_source || 'caption';
		return itemKeys().some( ( k ) => {
			const words = k[ 0 ] === 'i' ? ( S.photos[ idOf( k ) ] || {} )[ source ] : ( fileOf( k ) || {} ).caption;
			return !! String( words || '' ).trim();
		} );
	}
	function growth( key ) {
		if ( ! key || ! 'ivt'.includes( key[ 0 ] ) || ! layoutIs( 'sized' ) || wordsBelow() || S.data.cover_only ) {
			return null;
		}
		const loose = freeShape();
		return { size: ( S.data.sizes || {} )[ key ] || '', most: loose ? [ 2, 1 ] : [ Math.min( 3, Number( S.data.columns ) || 3 ), 3 ] };
	}
	function setSize( key, value, joined ) {
		change( () => {
			const all = Object.assign( {}, S.data.sizes );
			delete all[ key ];
			if ( value ) {
				all[ key ] = value;
			}
			S.data.sizes = all;
		}, 'size' + key, joined );
		refresh( true );
	}
	function choose( key, open ) {
		S.pick = key;
		if ( open ) {
			S.tab = 'items';
			showRail( true );
		}
		refresh( true );
		post( { pick: key, grow: growth( key ) } );
		const box = rail.querySelector( '.tsl-s-photo' );
		if ( open && box ) {
			box.scrollIntoView( { block: 'nearest' } );
		}
	}
	/** Puts one photo or video in the place of another. */
	/** Moves a photo to the place of another; with after (true or false), just after or before it. */
	function move( key, target, joined, after ) {
		change( () => {
			const list = itemKeys();
			const a = list.indexOf( key );
			const b = list.indexOf( target );
			if ( a >= 0 && b >= 0 && key !== target ) {
				list.splice( a, 1 );
				list.splice( typeof after === 'boolean' ? list.indexOf( target ) + ( after ? 1 : 0 ) : b, 0, key );
			}
			setOrder( list );
			S.data.order = 'manual';
		}, 'move', joined );
	}
	/* Hidden photos: in the gallery, not on the site */
	const isHidden = ( key ) => ( S.data.hidden || [] ).includes( key );
	function setHidden( list, hide ) {
		const keys = whole( list );
		change( () => {
			const now = new Set( S.data.hidden || [] );
			keys.forEach( ( k ) => ( hide ? now.add( k ) : now.delete( k ) ) );
			S.data.hidden = itemKeys().filter( ( k ) => now.has( k ) );
		} );
		refresh( true );
		speak( hide ? t( 'Hidden from the site. It stays in the gallery.' ) : t( 'Shown on the site again.' ) );
	}
	/* Several photos at once */
	function removeMany() {
		const gone = new Set( whole( S.many ) );
		change( () => {
			dropItems( gone );
			gone.forEach( ( k ) => delete S.data.tagged[ k ] );
		} );
		S.many = null;
		refresh( true );
		speak( t( 'Photo removed. You can undo it.' ) );
	}
	function moveMany( toEnd ) {
		const many = new Set( whole( S.many ) );
		const picked = itemKeys().filter( ( k ) => many.has( k ) );
		const others = itemKeys().filter( ( k ) => ! many.has( k ) );
		change( () => {
			setOrder( toEnd ? others.concat( picked ) : picked.concat( others ) );
			S.data.order = 'manual';
		} );
		refresh( true );
	}
	function manyBar( ids ) {
		const none = ! S.many.size;
		const all = S.many.size === ids.length;
		const photos = [ ...S.many ].some( idOf );
		const pick = ( label, choices, onchange ) => h( 'select', { class: 'tsl-s-input tsl-s-pick', 'aria-label': label, onchange }, choices );
		return h( 'div', { class: 'tsl-s-paint tsl-s-manybar' },
			h( 'div', { class: 'tsl-s-manybar__top' },
				h( 'p', { role: 'status', text: none ? t( 'Choose one or more photos' ) : t( '%d selected', S.many.size ) } ),
				btn( t( all ? 'Select none' : 'Select all' ), { class: 'tsl-s-link', onclick: () => {
					S.many = new Set( all ? [] : ids );
					refresh( true );
				} } ),
				btn( t( 'Done' ), { class: 'tsl-s-btn tsl-s-btn--main', onclick: () => {
					S.many = null;
					S.writing = false;
					refresh( true );
				} } )
			),
			// What can be done appears when there is something to do it with.
			none ? null : h( 'div', { class: 'tsl-s-manybar__do' },
				photos && ! S.writing ? btn( t( 'Write the texts' ), { class: 'tsl-s-btn is-wide', onclick: () => {
					S.writing = true;
					refresh( true );
					const first = rail.querySelector( '.tsl-s-write textarea' );
					if ( first ) {
						first.focus();
					}
				} }, 'text' ) : null,
				btn( t( 'To the start' ), { title: t( 'Move to the beginning' ), onclick: () => moveMany( false ) }, 'up' ),
				btn( t( 'To the end' ), { title: t( 'Move to the end' ), onclick: () => moveMany( true ) }, 'down' ),
				S.data.categories.length ? pick( t( 'Add to a category' ), [ h( 'option', { value: '', text: t( 'Categories' ) } ), ...S.data.categories.map( ( c ) => h( 'option', { value: c.id, text: c.name } ) ) ], ( e ) => {
					const id = e.target.value;
					change( () => whole( S.many ).forEach( ( k ) => ! tagsOf( k ).includes( id ) && ( S.data.tagged[ k ] = tagsOf( k ).concat( id ) ) ) );
					e.target.value = '';
					speak( t( 'Saved' ) );
				} ) : null,
				photos ? pick( t( 'Photo colour' ), [ h( 'option', { value: '-', text: t( 'Photo colour' ) } ), ...toneOptions() ], ( e ) => {
					setTones( whole( S.many ), e.target.value );
					e.target.value = '-';
					speak( t( 'Saved' ) );
				} ) : null,
				whole( S.many ).every( isHidden )
					? btn( t( 'Show on the site' ), { onclick: () => setHidden( [ ...S.many ], false ) }, 'eye' )
					: btn( t( 'Hide from the site' ), { title: t( 'They stay in the gallery: only visitors do not see them.' ), onclick: () => setHidden( [ ...S.many ], true ) }, 'eye' ),
				btn( t( 'Remove from the gallery' ), { class: 'tsl-s-btn is-wide is-danger', title: t( 'Removed photos stay in your media library.' ), onclick: removeMany }, 'trash' )
			)
		);
	}


	/* Categories */
	const tagsOf = ( key ) => S.data.tagged[ key ] || [];
	function tag( key, id, on ) {
		change( () => whole( [ key ] ).forEach( ( k ) => {
			const list = tagsOf( k ).filter( ( x ) => x !== id ).concat( on ? [ id ] : [] );
			if ( list.length ) {
				S.data.tagged[ k ] = list;
			} else {
				delete S.data.tagged[ k ];
			}
		} ) );
	}
	/** The words of the groups on the wall: categories, in every layout (in Stories each is a story, in Exhibition a room). */
	const groupWords = () => ( { one: t( 'Category' ), many: t( 'Categories' ), new: t( 'New category' ), none: t( 'Without a category' ) } );
	/** The wall shown as groups: a band for each one, the items dragged from one to another. */
	const groupsOn = () => {
		if ( S.wallGroups === undefined ) {
			try {
				S.wallGroups = localStorage.getItem( 'taseloGalleryBands' ) === '1';
			} catch ( e ) {
				S.wallGroups = false;
			}
		}
		return S.wallGroups;
	};
	const setGroups = ( on ) => {
		S.wallGroups = on;
		try {
			localStorage.setItem( 'taseloGalleryBands', on ? '1' : '0' );
		} catch ( e ) {}
	};
	/**
	 * Items carried to a group: into it, out of the one they came from (with Alt they stay there too).
	 * To '-' they leave every group; to '+' a new group starts with them, its name ready to be written.
	 */
	function groupMove( keys, from, to, copy ) {
		let id = to;
		let made = '';
		change( () => {
			if ( to === '+' ) {
				id = made = 'c' + Date.now().toString( 36 );
				S.data.categories.push( { id, name: groupWords().one + ' ' + ( S.data.categories.length + 1 ) } );
			}
			keys.forEach( ( k ) => {
				let list = tagsOf( k );
				if ( id === '-' ) {
					list = [];
				} else {
					list = ( copy || from === '-' ? list : list.filter( ( x ) => x !== from ) ).filter( ( x ) => x !== id ).concat( id );
				}
				if ( list.length ) {
					S.data.tagged[ k ] = list;
				} else {
					delete S.data.tagged[ k ];
				}
			} );
		} );
		wallSign = '';
		refresh( true );
		if ( keys.length ) {
			speak( t( 'Moved' ) );
		}
		if ( made ) {
			requestAnimationFrame( () => {
				const name = wall.querySelector( '[data-tool="band-' + made + '"]' );
				if ( name ) {
					name.scrollIntoView( { block: 'nearest' } );
					name.focus( { preventScroll: true } );
					name.select();
				}
			} );
		}
	}
	/** A group goes; its items stay in the gallery. */
	function removeCategory( id ) {
		change( () => {
			S.data.categories = S.data.categories.filter( ( c ) => c.id !== id );
			Object.keys( S.data.tagged ).forEach( ( key ) => {
				S.data.tagged[ key ] = S.data.tagged[ key ].filter( ( x ) => x !== id );
				if ( ! S.data.tagged[ key ].length ) {
					delete S.data.tagged[ key ];
				}
			} );
		} );
		S.paint = S.paint === id ? '' : S.paint;
		S.wallShow = S.wallShow === id ? 'all' : S.wallShow;
		refresh( true );
	}
	function tagChips( key ) {
		const W = groupWords();
		// A new group from here: the wall shows the groups, and this item is in the new one.
		const fresh = btn( W.new, { class: 'tsl-s-cats__new', onclick: () => {
			setGroups( true );
			if ( ! S.wall ) {
				setWall( true );
			}
			groupMove( [ key ], '', '+' );
		} }, 'plus' );
		// One row each, ticked when this item is in it, with how many items it has: clear without colour, and long lists scroll.
		const rows = S.data.categories.map( ( c ) => {
			const box = h( 'input', { type: 'checkbox', 'aria-label': c.name, onchange: ( e ) => tag( key, c.id, e.target.checked ) } );
			const many = h( 'span', { class: 'tsl-s-cats__n', 'aria-hidden': 'true' } );
			watchers.push( () => {
				box.checked = tagsOf( key ).includes( c.id );
				const keys = itemKeys();
				many.textContent = String( keys.filter( ( k ) => tagsOf( k ).includes( c.id ) ).length );
			} );
			return [ plain( c.name ), h( 'li', {}, h( 'label', {}, box, h( 'span', { class: 'tsl-s-cats__name', text: c.name } ), many ) ) ];
		} );
		const list = h( 'ul', { class: 'tsl-s-cats', role: 'group', 'aria-label': W.many }, rows.map( ( r ) => r[ 1 ] ) );
		const find = rows.length > 10 ? finder( t( 'Find a category' ), ( text ) => {
			const words = wordsOf( text );
			rows.forEach( ( [ name, li ] ) => ( li.hidden = ! hasWords( name, words ) ) );
		} ) : null;
		return h( 'div', { class: 'tsl-s-field' }, h( 'span', { class: 'tsl-s-label', text: W.many } ), find, rows.length ? list : null, fresh );
	}
	function categoriesBox() {
		const list = S.data.categories;
		const shift = ( i, by ) => {
			change( () => list.splice( i + by, 0, list.splice( i, 1 )[ 0 ] ) );
			refresh( true );
		};
		const form = h( 'form', { class: 'tsl-s-row', onsubmit: ( e ) => {
			e.preventDefault();
			const name = form.elements.name.value.trim();
			if ( name ) {
				const id = 'c' + Date.now().toString( 36 );
				change( () => S.data.categories.push( { id, name } ) );
				S.paint = id;
				refresh( true );
				const done = rail.querySelector( '.tsl-s-paint .tsl-s-btn' );
				if ( done ) {
					done.focus();
				}
			}
		} },
			h( 'input', { class: 'tsl-s-input', name: 'name', type: 'text', maxlength: 40, required: true, 'aria-label': t( 'New category' ), placeholder: t( 'New category' ) } ),
			h( 'button', { type: 'submit', class: 'tsl-s-btn', text: t( 'Add' ) } )
		);
		return [
			h( 'p', { class: 'tsl-s-help', text: t( 'Visitors use them to see only some photos.' ) } ),
			list.map( ( c, i ) => h( 'div', { class: 'tsl-s-cat' },
				h( 'input', { class: 'tsl-s-input', type: 'text', maxlength: 40, value: c.name, 'aria-label': t( 'Name of the category' ), oninput: ( e ) => e.target.value.trim() && change( () => ( S.data.categories[ i ].name = e.target.value ), 'cat' + c.id ) } ),
				iconBtn( t( 'Choose the photos of: %s', c.name ), 'photos', { 'aria-pressed': String( S.paint === c.id ), onclick: () => {
					S.paint = S.paint === c.id ? '' : c.id;
					S.pick = '';
					refresh( true );
					panel.scrollTop = 0;
				} } ),
				iconBtn( t( 'Move up' ) + ': ' + c.name, 'left', { disabled: i === 0, onclick: () => shift( i, -1 ) } ),
				iconBtn( t( 'Move down' ) + ': ' + c.name, 'right', { disabled: i === list.length - 1, onclick: () => shift( i, 1 ) } ),
				iconBtn( t( 'Remove' ) + ': ' + c.name, 'trash', { onclick: () => removeCategory( c.id ) } )
			) ),
			form,
			D.options.filter( inCategories ).sort( ( a, b ) => ( a.key === 'search' ) - ( b.key === 'search' ) ).map( control ), // the search box after the filters
		].flat( 2 );
	}

	const step = ( key, by ) => {
		const map = foldMap();
		const own = stackOf( key );
		// Inside a stack, among its own; else from one tile of the wall to the next.
		const inside = own && ! ( S.wall && map.has( key ) );
		const seq = inside ? own.keys : tops( itemKeys(), map );
		const target = seq[ seq.indexOf( key ) + by ];
		if ( target && ! map.size ) {
			move( key, target );
		} else if ( target ) {
			placeKeys( inside ? [ key ] : whole( [ key ] ), by < 0 ? target : '', by > 0 ? ( inside ? target : whole( [ target ] ).pop() ) : '' );
		}
	};
	function remove( key ) {
		const i = itemKeys().indexOf( key );
		const gone = whole( [ key ] );
		change( () => {
			dropItems( new Set( gone ) );
			gone.forEach( ( k ) => delete S.data.tagged[ k ] );
			S.pick = itemKeys()[ Math.min( i, S.data.items.length - 1 ) ] || '';
		} );
		refresh( true );
		speak( t( key[ 0 ] === 't' ? 'Text removed. You can undo it.' : 'Photo removed. You can undo it.' ) );
	}
	function know( a ) {
		const size = ( ...names ) => names.map( ( n ) => a.sizes && a.sizes[ n ] && a.sizes[ n ].url ).find( Boolean ) || a.url;
		if ( ! S.photos[ a.id ] ) {
			const f = a.taseloFocus || [ 50, 50 ];
			S.photos[ a.id ] = { id: a.id, thumb: size( 'thumbnail', 'medium' ), medium: size( 'medium_large', 'medium', 'large' ), title: a.title || '', alt: a.alt || '', caption: a.caption || '', text: a.description || '', fx: f[ 0 ], fy: f[ 1 ], w: a.width || 0, h: a.height || 0, bytes: a.filesizeInBytes || 0, reduced: a.taseloReduced || '', light: a.taseloLight !== false };
			if ( X.known ) {
				X.known( S.photos[ a.id ], a );
			}
		}
		return a.id;
	}
	function library( args, done, none ) {
		const win = window.wp.media( Object.assign( { library: { type: 'image' } }, args ) );
		let chosen = false;
		win.on( 'select', () => {
			chosen = true;
			done( win.state().get( 'selection' ).toJSON() );
		} );
		win.on( 'close', () => none && setTimeout( () => chosen || none() ) );
		win.open();
	}
	/**
	 * Photos chosen in the media library that WordPress could not read (no smaller copies, often too big
	 * for the memory of the server) are made into a lighter copy here (Settings), as dropped photos are, and the
	 * copy goes in the gallery. The original stays in the library as it is.
	 */
	async function usable( list ) {
		const broken = list.filter( ( a ) => a.type === 'image' && /^image\/(jpeg|png|webp)$/.test( a.mime ) && ! ( a.sizes && ( a.sizes.medium || a.sizes.thumbnail ) ) );
		if ( ! broken.length || ! D.canUpload ) {
			return list;
		}
		const wait = job( t( 'Preparing %1$d of %2$d', 1, broken.length ), {} );
		const out = [ ...list ];
		let done = 0;
		for ( const a of broken ) {
			try {
				const blob = await ( await fetch( a.url, { credentials: 'same-origin' } ) ).blob();
				const copy = await smaller( new File( [ blob ], a.filename || 'photo.jpg', { type: a.mime } ) );
				if ( copy ) {
					const m = await send( copy, () => {}, {}, { taselo_reduced: a.filename || '' } );
					const fresh = window.wp.media.attachment( m.id );
					await fresh.fetch();
					out[ out.indexOf( a ) ] = fresh.toJSON();
					reduced.push( a.filename || a.title );
				}
			} catch ( e ) {} // Then the photo goes in as it is.
			done++;
			if ( done < broken.length ) {
				wait.say( t( 'Preparing %1$d of %2$d', done + 1, broken.length ) );
			}
		}
		wait.end();
		if ( reduced.length ) {
			toast( t( 'Too large for this site, so a smaller copy was added: %s', reduced.join( ', ' ) ) );
			reduced = [];
		}
		return out;
	}
	/* Files of phones become files that every browser shows: here, before they travel. */
	let converting = null;
	const converter = () => converting = converting || new Promise( ( resolve, reject ) => {
		const script = h( 'script', { src: D.convertScript } );
		script.addEventListener( 'load', () => resolve( window.TaseloConvert ) );
		script.addEventListener( 'error', () => {
			converting = null;
			reject( new Error( 'script' ) );
		} );
		document.head.append( script );
	} );
	async function forAll( file, kind ) {
		try {
			return await ( await converter() )[ kind ]( file, kind === 'heic' ? 4096 : 1440 );
		} catch ( e ) {
			return null;
		}
	}
	function insert( ids ) {
		if ( X.handBack ) {
			X.handBack();
		}
		S.stack = ''; // what arrives goes beside the stacks, not in the open one
		change( () => ids.forEach( ( id ) => {
			if ( ! photoIds().includes( id ) ) {
				const at = placeBefore ? itemKeys().indexOf( placeBefore ) : -1;
				// Dropped on the wall: before that photo. Else at the end.
				S.data.items.splice( at >= 0 ? at : S.data.items.length, 0, { kind: 'photo', id } );
				if ( X.inserted ) {
					X.inserted( id );
				}
			}
		} ) );
		uploading ? calmly() : refresh( true );
	}
	/** Sends one file. say( sent ): from 0 to 1 while it travels, then 1 while WordPress prepares it. */
	function send( file, say, stopper, extra = {} ) {
		return new Promise( ( resolve, reject ) => {
			const to = new URL( D.media, location.href );
			to.protocol = location.protocol;
			to.host = location.host;
			Object.entries( Object.assign( {}, D.mediaArgs, extra ) ).forEach( ( [ k, v ] ) => to.searchParams.set( k, v ) );
			const form = new FormData();
			form.append( 'file', file, file.name );
			const xhr = new XMLHttpRequest();
			stopper.stop = () => xhr.abort();
			xhr.open( 'POST', to.href );
			xhr.setRequestHeader( 'X-WP-Nonce', ( api.nonceMiddleware || {} ).nonce || '' );
			xhr.setRequestHeader( 'Accept', 'application/json, */*;q=0.1' );
			xhr.upload.onprogress = ( e ) => e.lengthComputable && say( e.loaded / e.total );
			xhr.upload.onload = () => say( 1 );
			xhr.onabort = () => reject( { code: 'stopped' } );
			xhr.onerror = () => reject( { message: t( 'The connection was interrupted.' ) } );
			xhr.onload = () => {
				let r = {};
				try {
					r = JSON.parse( xhr.responseText );
				} catch ( e ) {}
				const id = xhr.getResponseHeader( 'x-wp-upload-attachment-id' );
				if ( xhr.status >= 200 && xhr.status < 300 && r.id ) {
					resolve( r );
				} else if ( r.code === 'rest_cookie_invalid_nonce' ) {
					// The session has been renewed: WordPress' own call takes care of it.
					const again2 = new FormData();
					again2.append( 'file', file, file.name );
					api( { path: '/wp/v2/media?' + new URLSearchParams( Object.assign( {}, D.mediaArgs, extra ) ), method: 'POST', body: again2 } ).then( resolve, reject );
				} else if ( id && xhr.status >= 500 ) {
					// The file has arrived, but the server ran out of time or memory: it goes on from there.
					const finish = ( tries ) => api( { path: '/wp/v2/media/' + id + '/post-process?' + new URLSearchParams( D.mediaArgs ), method: 'POST', data: { action: 'create-image-subsizes' } } ).then( resolve, ( e ) => ( tries > 1 ? finish( tries - 1 ) : reject( e ) ) );
					finish( 5 );
				} else {
					reject( xhr.status === 413 ? { code: 'big' } : Object.assign( { status: xhr.status }, r ) );
				}
			};
			xhr.send( form );
		} );
	}
	/**
	 * Lighter photos (Lighter.php): a photo chosen in the media library gets lighter sizes when it enters a gallery,
	 * as those uploaded here do, so every photo of a gallery is light whatever its source. A few at a time, quietly,
	 * one group after the other; the original stays as it is. One that could not be made lighter is tried again
	 * the next time it enters a gallery.
	 */
	let lightening = Promise.resolve();
	function lighten( ids ) {
		const heavy = ids.filter( ( id ) => S.photos[ id ] && S.photos[ id ].light === false );
		if ( ! heavy.length || ! D.canUpload ) {
			return;
		}
		lightening = lightening.then( async () => {
			const wait = job( t( 'Making the photos lighter…' ), { delay: 800 } );
			let n = 0;
			try {
				while ( n < heavy.length ) {
					const part = heavy.slice( n, n + 8 );
					const r = await api( { path: '/taselo/v1/gallery/lighten', method: 'POST', data: { ids: part } } );
					( r.done || part ).forEach( ( id ) => S.photos[ id ] && ( S.photos[ id ].light = true ) );
					n += part.length;
					wait.say( t( 'Making the photos lighter…' ), t( 'Photos: %1$d of %2$d', n, heavy.length ), n / heavy.length );
				}
			} catch ( e ) {} // They stay as they are.
			wait.end();
		} );
	}
	/**
	 * Your photos: those uploaded here (uploads/taselo/gallery/) and those already in a gallery, to use them again.
	 * Of all galleries or one, searched by title, caption, alt text or category; several chosen at once go in this
	 * gallery in the order they were chosen. Nothing is moved or copied (Yours.php).
	 */
	function yours() {
		const chosen = [];
		const known = {};
		let page = 1;
		let asked = 0;
		const grid = h( 'ul', { class: 'tsl-s-yours__grid', 'aria-label': t( 'Your photos' ) } );
		const status = h( 'p', { class: 'tsl-s-help tsl-s-yours__none', role: 'status' } );
		const more = btn( t( 'Show more' ), { class: 'tsl-s-btn tsl-s-yours__more', hidden: true, onclick: () => load( false ) } );
		const which = h( 'select', { class: 'tsl-s-input', 'aria-label': t( 'All galleries' ), onchange: () => load( true ) }, h( 'option', { value: '', text: t( 'All galleries' ) } ) );
		let typing = 0;
		const find = h( 'input', { type: 'search', class: 'tsl-s-input', placeholder: t( 'Search title, caption, alt text or category' ), 'aria-label': t( 'Search title, caption, alt text or category' ), onkeydown: ( e ) => e.key === 'Enter' && e.preventDefault(), oninput: () => {
			clearTimeout( typing );
			typing = setTimeout( () => load( true ), 250 );
		} } );
		const box = ask( t( 'Your photos' ), h( 'div', { class: 'tsl-s-yours' }, h( 'div', { class: 'tsl-s-yours__bar' }, which, h( 'label', { class: 'tsl-s-wall__find' }, icon( 'search' ), find ) ), grid, status, more ), () => {
			if ( ! chosen.length ) {
				return;
			}
			chosen.forEach( ( id ) => {
				if ( ! S.photos[ id ] ) {
					const { in: inside, ...photo } = known[ id ]; // eslint-disable-line no-unused-vars
					S.photos[ id ] = photo;
				}
			} );
			const before = S.data.items.length;
			S.tab = 'items';
			insert( [ ...chosen ] );
			lighten( [ ...chosen ] );
			toast( t( 'Files added: %d', S.data.items.length - before ) );
		}, t( 'Add' ) );
		box.classList.add( 'is-wide', 'is-yours' );
		const add = box.querySelector( '.tsl-s-ask__foot .tsl-s-btn--main' );
		const foot = box.querySelector( '.tsl-s-ask__foot' );
		foot.prepend( btn( t( 'Other media library photos' ), { class: 'tsl-s-btn tsl-s-btn--quiet tsl-s-yours__library', onclick: () => {
			box.close();
			fromLibrary();
		} }, 'photos' ) );
		const count = () => {
			add.disabled = ! chosen.length;
			add.textContent = chosen.length === 1 ? t( 'Add 1 photo' ) : chosen.length ? t( 'Add %d photos', chosen.length ) : t( 'Add' );
		};
		const tile = ( p ) => {
			const inside = photoIds().includes( p.id );
			const name = p.title || p.caption || p.alt || '';
			const b = h( 'button', { type: 'button', class: 'tsl-s-yours__tile', 'aria-pressed': chosen.includes( p.id ) ? 'true' : 'false', disabled: inside, title: [ name, p.in && p.in.length ? t( 'In: %s', p.in.join( ', ' ) ) : '' ].filter( Boolean ).join( '\n' ), onclick: () => {
				const at = chosen.indexOf( p.id );
				at >= 0 ? chosen.splice( at, 1 ) : chosen.push( p.id );
				b.setAttribute( 'aria-pressed', at >= 0 ? 'false' : 'true' );
				count();
			} },
			h( 'img', { src: p.thumb || p.medium, alt: name, loading: 'lazy', decoding: 'async' } ),
			h( 'span', { class: 'tsl-s-yours__tick', 'aria-hidden': 'true' }, icon( 'check' ) ),
			inside ? h( 'span', { class: 'tsl-s-yours__in', text: t( 'In this gallery' ) } ) : null );
			return h( 'li', {}, b );
		};
		async function load( fresh ) {
			page = fresh ? 1 : page + 1;
			const mine = ++asked;
			more.disabled = true;
			grid.setAttribute( 'aria-busy', 'true' );
			try {
				const r = await api( { path: '/taselo/v1/gallery/yours?' + new URLSearchParams( { gallery: which.value, search: find.value.trim(), page } ) } );
				if ( mine !== asked ) {
					return;
				}
				if ( which.options.length === 1 ) {
					( r.galleries || [] ).forEach( ( g ) => which.append( h( 'option', { value: g.id, text: g.name } ) ) );
				}
				r.photos.forEach( ( p ) => known[ p.id ] = p );
				const tiles = r.photos.map( tile );
				fresh ? grid.replaceChildren( ...tiles ) : grid.append( ...tiles );
				more.hidden = ! r.more;
				status.textContent = r.total ? '' : find.value.trim() || which.value ? t( 'No photo matches.' ) : t( 'No photos yet. Those you upload here, and those in your galleries, will be here.' );
				status.hidden = ! status.textContent;
			} catch ( e ) {
				status.textContent = failText( e );
				status.hidden = false;
			}
			more.disabled = false;
			grid.removeAttribute( 'aria-busy' );
		}
		count();
		load( true );
		find.focus();
	}
	const megabytes = ( n ) => ( n / 1048576 ).toLocaleString( document.documentElement.lang || undefined, { maximumFractionDigits: 1 } ) + ' MB';
	const copySide = () => ( D.settings && D.settings.side ) || D.side || 2560;
	/** Width and height from the first bytes of a JPEG or PNG, without opening the whole photo. */
	async function measure( blob ) {
		try {
			const b = new DataView( await blob.slice( 0, 262144 ).arrayBuffer() );
			if ( b.getUint32( 0 ) === 0x89504e47 ) {
				return { w: b.getUint32( 16 ), h: b.getUint32( 20 ) };
			}
			if ( b.getUint16( 0 ) !== 0xffd8 ) {
				return null;
			}
			let at = 2;
			while ( at + 9 < b.byteLength ) {
				if ( b.getUint8( at ) !== 0xff ) {
					at++;
					continue;
				}
				const marker = b.getUint8( at + 1 );
				if ( marker >= 0xc0 && marker <= 0xcf && ! [ 0xc4, 0xc8, 0xcc ].includes( marker ) ) {
					return { h: b.getUint16( at + 5 ), w: b.getUint16( at + 7 ) };
				}
				at += 2 + b.getUint16( at + 2 );
			}
		} catch ( e ) {}
		return null;
	}
	/** A copy of a photo that this site can take: never larger than WordPress shows it anyway. */
	const isHeic = ( file ) => /^image\/hei[cf]/.test( file.type ) || /\.hei[cf]$/i.test( file.name );
	async function smaller( file ) {
		if ( ! /^image\/(jpeg|png|webp|avif)$/.test( file.type ) && ! isHeic( file ) ) {
			return null;
		}
		try {
			// Opened already small when the size is known: a photo of 16000 pixels a side would take hundreds of MB.
			const size = await measure( file );
			const k = size ? Math.min( 1, copySide() / Math.max( size.w, size.h ) ) : 1;
			const open = size && k < 1 ? createImageBitmap( file, { resizeWidth: Math.max( 1, Math.round( size.w * k ) ), resizeHeight: Math.max( 1, Math.round( size.h * k ) ), resizeQuality: 'high' } ) : createImageBitmap( file );
			const photo = await open.catch( async () => {
				// Some browsers show a HEIC photo, but only as an image of the page.
				const img = new Image();
				const url = URL.createObjectURL( file );
				img.src = url;
				await img.decode().finally( () => URL.revokeObjectURL( url ) );
				return img;
			} );
			const scale = Math.min( 1, copySide() / Math.max( photo.width, photo.height ) );
			const canvas = h( 'canvas', { width: Math.round( photo.width * scale ), height: Math.round( photo.height * scale ) } );
			canvas.getContext( '2d' ).drawImage( photo, 0, 0, canvas.width, canvas.height );
			if ( photo.close ) {
				photo.close();
			}
			const as = ( type ) => new Promise( ( done ) => canvas.toBlob( done, type, 0.9 ) );
			let type = file.type === 'image/png' ? 'image/png' : 'image/jpeg';
			let blob = await as( type );
			if ( blob && type === 'image/png' && D.maxSize && blob.size > D.maxSize ) {
				blob = await as( type = 'image/jpeg' );
			}
			if ( ! blob || ( blob.size >= file.size && ! isHeic( file ) ) || ( D.maxSize && blob.size > D.maxSize ) ) {
				return null;
			}
			return new File( [ blob ], file.name.replace( /\.\w+$/, '' ) + ( type === 'image/png' ? '.png' : '.jpg' ), { type } );
		} catch ( e ) {
			return null;
		}
	}
	const wasStopped = ( e ) => !! e && e.code === 'stopped';
	/** Sends a file; a photo this site cannot take goes as a smaller copy. */
	async function deliver( one, tell, stopper ) {
		const big = D.maxSize && one.file.size > D.maxSize;
		const tooBig = () => t( 'It is %1$s, and this site takes files up to %2$s.', megabytes( one.file.size ), megabytes( D.maxSize ) );
		const heic = isHeic( one.file );
		let why = null;
		let useless = 0; // a HEIC photo that this site took but could not turn into JPEG
		if ( ! big ) {
			try {
				const m = await send( one.file, tell, stopper );
				if ( ! heic || ! /\.hei[cf]$/i.test( m.source_url ) ) {
					return m;
				}
				useless = m.id;
			} catch ( e ) {
				// Wrong type or no permission: a smaller copy would not help.
				if ( wasStopped( e ) || ! /^image\//.test( one.file.type ) || ! ( heic || e.code === 'big' || e.status >= 500 || ! e.status && e.code === 'invalid_json' || /size|process|large|dimension/i.test( e.code + e.message ) ) ) {
					throw e.code === 'big' ? { message: tooBig() } : e;
				}
				why = e;
			}
		}
		tell( 1 );
		const copy = /^image\//.test( one.file.type ) ? await smaller( one.file ) : null;
		if ( useless ) { // Most browsers could not show it: it does not stay in the library.
			await api( { path: '/wp/v2/media/' + useless + '?force=true', method: 'DELETE' } ).catch( () => {} );
		}
		if ( ! stopper.on ) {
			throw { code: 'stopped' };
		}
		if ( ! copy && heic && ! big ) {
			throw { message: t( 'This HEIC photo could not be turned into JPEG, neither here nor by the site, and most browsers cannot show it. Open this panel in another browser, or export the photo as JPEG.' ) };
		}
		if ( ! copy ) {
			throw big || ! why || why.code === 'big' ? { message: tooBig() } : { message: why.message && why.code !== 'internal_server_error' ? why.message : t( 'This site could not prepare it: it may have too many pixels.' ) };
		}
		const m = await send( copy, tell, stopper, heic ? {} : { taselo_reduced: one.file.name } );
		if ( ! heic ) {
			reduced.push( one.file.name );
		}
		return m;
	}
	let reduced = [];
	let uploading = null;
	const queue = [];
	window.addEventListener( 'beforeunload', ( e ) => {
		if ( uploading || covering ) {
			e.preventDefault();
			e.returnValue = '';
		}
	} );
	const trouble = h( 'div', { class: 'tsl-s-trouble', role: 'alert', hidden: true } );
	const TYPES = { jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', webp: 'image/webp', avif: 'image/avif', gif: 'image/gif', heic: 'image/heic', heif: 'image/heif', mov: 'video/quicktime', mp4: 'video/mp4', m4v: 'video/mp4', webm: 'video/webm', ogv: 'video/ogg', mp3: 'audio/mpeg', m4a: 'audio/mp4', aac: 'audio/aac', wav: 'audio/wav', ogg: 'audio/ogg', oga: 'audio/ogg', flac: 'audio/flac' };
	/** Files that come out of a folder may not say what they are: their name does. */
	function typed( file ) {
		const type = TYPES[ ( file.name.match( /\.(\w+)$/ ) || [ '', '' ] )[ 1 ].toLowerCase() ];
		const out = /^(image|video|audio)\//.test( file.type ) || ! type ? file : new File( [ file ], file.name, { type, lastModified: file.lastModified } );
		out.taseloPath = file.taseloPath || file.webkitRelativePath || ''; // the folders it was in
		return out;
	}
	const isZip = ( f ) => /\.(zip|tar|tgz|tar\.gz)$/i.test( f.name ) || /^application\/(x-)?(zip|tar|gtar)$/.test( f.type );
	const onlyMedia = () => t( 'Only photos, videos and audio can go in a gallery.' );
	/**
	 * The files inside a .zip, read here in the browser, a part at a time: what computers make (stored or
	 * compressed, zip64 too). Folders inside become the path of each file; other files are named, not added.
	 */
	async function unzip( zip ) {
		const view = async ( from, to ) => new DataView( await zip.slice( from, to ).arrayBuffer() );
		const tail = await view( Math.max( 0, zip.size - 65557 ), zip.size );
		let end = -1;
		for ( let i = tail.byteLength - 22; i >= 0 && end < 0; i-- ) {
			end = tail.getUint32( i, true ) === 0x06054b50 ? i : -1;
		}
		if ( end < 0 ) {
			throw new Error( 'zip' );
		}
		let count = tail.getUint16( end + 10, true );
		let size = tail.getUint32( end + 12, true );
		let at = tail.getUint32( end + 16, true );
		if ( ( at === 0xffffffff || count === 0xffff ) && end >= 20 && tail.getUint32( end - 20, true ) === 0x07064b50 ) {
			const z = Number( tail.getBigUint64( end - 12, true ) );
			const big = await view( z, z + 56 );
			count = Number( big.getBigUint64( 32, true ) );
			size = Number( big.getBigUint64( 40, true ) );
			at = Number( big.getBigUint64( 48, true ) );
		}
		const dir = await view( at, at + size );
		const words = new TextDecoder();
		const files = [];
		const others = [];
		for ( let p = 0, n = 0; n < count && p + 46 <= dir.byteLength && dir.getUint32( p, true ) === 0x02014b50; n++ ) {
			const flags = dir.getUint16( p + 8, true );
			const method = dir.getUint16( p + 10, true );
			const nameLen = dir.getUint16( p + 28, true );
			const extraLen = dir.getUint16( p + 30, true );
			let packed = dir.getUint32( p + 20, true );
			let local = dir.getUint32( p + 42, true );
			const path = words.decode( new Uint8Array( dir.buffer, dir.byteOffset + p + 46, nameLen ) );
			for ( let e = p + 46 + nameLen; e + 4 <= p + 46 + nameLen + extraLen; e += 4 + dir.getUint16( e + 2, true ) ) {
				if ( dir.getUint16( e, true ) === 1 ) { // zip64: the sizes that did not fit
					let q = e + 4 + ( dir.getUint32( p + 24, true ) === 0xffffffff ? 8 : 0 );
					if ( packed === 0xffffffff ) {
						packed = Number( dir.getBigUint64( q, true ) );
						q += 8;
					}
					if ( local === 0xffffffff ) {
						local = Number( dir.getBigUint64( q, true ) );
					}
				}
			}
			p += 46 + nameLen + extraLen + dir.getUint16( p + 32, true );
			const type = kept( path, others, ( flags & 1 ) || ( method !== 0 && method !== 8 ) );
			if ( ! type ) {
				continue;
			}
			const name = path.split( '/' ).pop();
			const head = await view( local, local + 30 );
			const from = local + 30 + head.getUint16( 26, true ) + head.getUint16( 28, true );
			let blob = zip.slice( from, from + packed );
			if ( method === 8 ) {
				blob = await new Response( blob.stream().pipeThrough( new DecompressionStream( 'deflate-raw' ) ) ).blob();
			}
			const file = new File( [ blob ], name, { type, lastModified: zip.lastModified } );
			file.taseloPath = path;
			files.push( file );
		}
		return { files, others };
	}
	/**
	 * The files inside a .tar, or a .tgz (.tar.gz, as Google Takeout makes them), read in order as they come
	 * out of the browser's own gzip. Long names (GNU and pax) are understood; other files are named, not added.
	 */
	async function untar( archive ) {
		let stream = archive.stream();
		if ( /\.(tgz|gz)$/i.test( archive.name ) ) {
			stream = stream.pipeThrough( new DecompressionStream( 'gzip' ) );
		}
		const source = stream.getReader();
		let buf = new Uint8Array( 0 );
		const read = async ( n ) => { // exactly n bytes, fewer only at the end
			const parts = [ buf ];
			let have = buf.length;
			while ( have < n ) {
				const x = await source.read();
				if ( x.done ) {
					break;
				}
				parts.push( x.value );
				have += x.value.length;
			}
			if ( parts.length > 1 ) {
				buf = new Uint8Array( have );
				parts.reduce( ( at, part ) => ( buf.set( part, at ), at + part.length ), 0 );
			}
			const out = buf.subarray( 0, n );
			buf = buf.subarray( out.length );
			return out;
		};
		const words = new TextDecoder();
		const text = ( b, from, len ) => {
			const part = b.subarray( from, from + len );
			const end = part.indexOf( 0 );
			return words.decode( end < 0 ? part : part.subarray( 0, end ) );
		};
		const num = ( b, from, len ) => ( b[ from ] & 0x80 ? b.subarray( from + 1, from + len ).reduce( ( v, x ) => v * 256 + x, 0 ) : parseInt( text( b, from, len ).trim() || '0', 8 ) );
		const files = [];
		const others = [];
		let long = '';
		for ( let first = true; ; first = false ) {
			const head = await read( 512 );
			if ( head.length < 512 || head.every( ( x ) => ! x ) ) {
				break;
			}
			// The sum of its bytes, with its own place counted as spaces: what is not a tar stops here.
			if ( head.reduce( ( v, x, i ) => v + ( i >= 148 && i < 156 ? 32 : x ), 0 ) !== num( head, 148, 8 ) ) {
				if ( first ) {
					throw new Error( 'tar' );
				}
				break;
			}
			const size = num( head, 124, 12 );
			const flag = head[ 156 ];
			const body = await read( Math.ceil( size / 512 ) * 512 );
			if ( flag === 76 || flag === 120 ) { // L: the long name of the next one; x: its pax words
				const said = text( body, 0, size );
				long = flag === 76 ? said : ( said.match( /\d+ path=([^\n]*)\n/ ) || [ '', long ] )[ 1 ];
				continue;
			}
			const prefix = text( head, 257, 5 ) === 'ustar' ? text( head, 345, 155 ) : '';
			const path = long || ( prefix ? prefix + '/' : '' ) + text( head, 0, 100 );
			long = '';
			if ( flag !== 0 && flag !== 48 && flag !== 55 ) {
				continue; // folders, links and the like
			}
			const type = kept( path, others );
			if ( type ) {
				const file = new File( [ body.subarray( 0, size ) ], path.split( '/' ).pop(), { type, lastModified: archive.lastModified } );
				file.taseloPath = path;
				files.push( file );
			}
		}
		return { files, others };
	}
	/** A file inside an archive: its type when it can go in the gallery; the others are named, what computers add for themselves is not. */
	function kept( path, others, locked ) {
		const name = path.split( '/' ).pop();
		if ( ! name || name[ 0 ] === '.' || /(^|\/)__MACOSX\//.test( path ) ) {
			return '';
		}
		const type = TYPES[ ( name.match( /\.(\w+)$/ ) || [ '', '' ] )[ 1 ].toLowerCase() ];
		if ( ! type || locked ) {
			others.push( { file: { name }, why: type ? t( 'It is locked with a password, or packed in a way this cannot open.' ) : onlyMedia(), no: true } );
			return '';
		}
		return type;
	}
	async function unzipAll( zips ) {
		const files = [];
		const others = [];
		const wait = job( t( 'Opening %s…', zips[ 0 ].name ), { delay: 300 } );
		for ( const zip of zips ) {
			wait.say( t( 'Opening %s…', zip.name ) );
			try {
				const r = await ( /\.zip$/i.test( zip.name ) || /zip$/.test( zip.type ) ? unzip( zip ) : untar( zip ) );
				files.push( ...r.files );
				others.push( ...r.others );
			} catch ( e ) {
				others.push( { file: zip, why: t( 'This file could not be opened.' ), no: true } );
			}
		}
		wait.end();
		return { files, others };
	}
	/**
	 * Files that come from folders, in two folders or more: one question, and with a yes each folder becomes
	 * a category (or is the one of the same name) and each photo goes in the one of its folder.
	 */
	function folderCategories( list ) {
		const dirs = list.map( ( f ) => ( f.taseloPath || '' ).split( '/' ).filter( Boolean ).slice( 0, -1 ) );
		const inside = dirs.filter( ( d ) => d.length );
		let common = inside.length ? inside[ 0 ].length : 0;
		inside.forEach( ( d ) => {
			let i = 0;
			while ( i < common && i < d.length && d[ i ] === inside[ 0 ][ i ] ) {
				i++;
			}
			common = i;
		} );
		const names = dirs.map( ( d ) => ( d.length > common ? d[ d.length - 1 ].slice( 0, 60 ) : '' ) );
		const distinct = [ ...new Map( names.filter( Boolean ).map( ( n ) => [ n.toLowerCase(), n ] ) ).values() ];
		if ( distinct.length < 2 ) {
			return Promise.resolve( null );
		}
		return new Promise( ( done ) => {
			let yes = false;
			const shown = distinct.length > 4 ? t( '%1$s and %2$d more', distinct.slice( 0, 3 ).join( ', ' ), distinct.length - 3 ) : distinct.join( ', ' );
			const box = ask( t( 'Use the folders as categories?' ), [
				h( 'p', { text: t( 'These photos are in %1$d folders: %2$s.', distinct.length, shown ) } ),
				h( 'p', { class: 'tsl-s-help', text: t( 'Each folder becomes a category with its photos in it, so visitors can choose what to see.' ) } ),
			], () => ( yes = true ), t( 'Use the folders' ) );
			const no = box.querySelector( '.tsl-s-ask__foot button:not([type="submit"])' );
			if ( no ) {
				no.textContent = t( 'No, just add them' );
			}
			box.addEventListener( 'close', () => {
				if ( ! yes ) {
					done( null );
					return;
				}
				const have = new Map( S.data.categories.map( ( c ) => [ c.name.toLowerCase(), c.id ] ) );
				const base = 'c' + Date.now().toString( 36 );
				change( () => distinct.forEach( ( name, i ) => {
					if ( ! have.has( name.toLowerCase() ) ) {
						S.data.categories.push( { id: base + i, name } );
						have.set( name.toLowerCase(), base + i );
					}
				} ) );
				done( new Map( list.map( ( f, i ) => [ f, names[ i ] ? have.get( names[ i ].toLowerCase() ) : '' ] ) ) );
			} );
		} );
	}
	const isClip = ( f ) => /^video\//.test( f.type );
	async function upload( files, lost = [], paths ) {
		if ( paths ) {
			[ ...files ].forEach( ( f, i ) => paths[ i ] && ( f.taseloPath = paths[ i ] ) ); // dropped on the preview
		}
		// The notes that an iPhone sends with an edited photo are not photos.
		let given = [ ...files ].filter( ( f ) => ! /\.aae$/i.test( f.name ) ).map( typed );
		if ( ! D.canUpload || ! ( given.length || lost.length ) ) {
			placeBefore = '';
			return;
		}
		if ( S.data.kind === 'album' ) {
			toast( t( 'Photos go in a gallery. Open one of this album, or create a new one.' ) );
			return;
		}
		if ( X.handBack ) {
			X.handBack(); // a gallery that fills itself takes no photos: they would be lost
		}
		trouble.hidden = true;
		const zips = given.filter( isZip );
		const opened = zips.length ? await unzipAll( zips ) : { files: [], others: [] };
		given = given.filter( ( f ) => ! zips.includes( f ) ).concat( opened.files.map( typed ) );
		// An add-on may take some files for itself (a PDF, that becomes photos): the others go on.
		if ( X.apart ) {
			given = X.apart( given );
			if ( ! given.length && ! opened.others.length && ! lost.length ) {
				placeBefore = '';
				return;
			}
		}
		// An add-on may take other files too.
		const list = given.filter( ( f ) => /^(image|video|audio)\//.test( f.type ) || !! ( X.takes && X.takes( f ) ) );
		const others2 = given.filter( ( f ) => ! list.includes( f ) ).map( ( f ) => ( { file: f, why: /\.(7z|rar|gz|bz2|xz)$/i.test( f.name ) ? t( 'Make it a .zip file first: this kind of archive cannot be opened here.' ) : onlyMedia(), no: true } ) ).concat( opened.others, lost.map( ( name ) => ( { file: { name }, why: '', no: true } ) ) );
		const groups = list.length > 1 ? await folderCategories( list ) : null;
		S.tab = 'items';
		showRail( true );
		// The photos are seen at once, before they arrive.
		list.forEach( ( file, i ) => {
			const one = { file, src: i < 30 && /^image\//.test( file.type ) ? URL.createObjectURL( file ) : '', cat: groups ? groups.get( file ) : '' };
			S.coming.push( one );
			if ( isClip( file ) && X.frameOfFile ) {
				one.frame = X.frameOfFile( file );
				one.frame.then( ( f ) => {
					if ( f && S.coming.includes( one ) ) {
						one.src = URL.createObjectURL( f.blob );
						calmly();
					}
				} );
			}
		} );
		queue.push( ...S.coming.slice( -list.length || S.coming.length ) );
		const count = list.length;
		refresh( true );
		const grid = panel.querySelector( '.tsl-s-thumb.is-coming' );
		if ( grid ) {
			grid.scrollIntoView( { block: 'nearest' } );
		}
		if ( uploading ) {
			uploading.total += count;
			uploading.failed.push( ...others2 );
		} else if ( count ) {
			run( count, others2 );
		} else {
			placeBefore = ''; // nothing to upload: the next photos go at the end again
			troubles( others2 );
		}
	}
	/** The panel is drawn again, but not under the hands of who is writing. */
	function calmly() {
		const field = document.activeElement;
		if ( panel.contains( field ) && field.matches( 'input:not([type="range"]), textarea, select' ) ) {
			field.addEventListener( 'blur', () => setTimeout( () => refresh( true ) ), { once: true } );
		} else {
			refresh( true );
		}
	}
	async function run( total, failed ) {
		const stopper = { on: true, stop() {} };
		const up = uploading = { total, done: 0, added: 0, failed };
		const cardOf = job( t( 'Uploading %1$d of %2$d', 1, total ), { stop: () => {
			stopper.on = false;
			stopper.stop();
		} } );
		while ( queue.length && stopper.on ) {
			const one = queue.shift();
			const n = up.done + 1;
			const tell = ( sent ) => {
				cardOf.say( t( 'Uploading %1$d of %2$d', n, up.total ), sent < 1 ? one.file.name + ' · ' + Math.round( sent * 100 ) + '%' + ( one.file.size > 2097152 ? ' · ' + megabytes( one.file.size * sent ) + ' / ' + megabytes( one.file.size ) : '' ) : t( 'Preparing %s…', one.file.name ), sent < 1 || up.total > 1 ? ( up.done + sent * 0.8 ) / up.total : null );
				const thumb = panel.querySelector( '.tsl-s-thumb.is-coming' );
				if ( thumb ) {
					thumb.classList.add( 'is-now' );
					thumb.style.setProperty( '--sent', Math.round( sent * 100 ) + '%' );
				}
			};
			tell( 0 );
			try {
				const heic = isHeic( one.file );
				if ( heic ) {
					tell( 1 );
				}
				const made = heic ? await forAll( one.file, 'heic' ) : null;
				if ( ! stopper.on ) {
					throw { code: 'stopped' };
				}
				// An add-on may make a file ready first.
				const ready = ! made && X.ready ? await X.ready( one.file, tell ) : null;
				if ( ! stopper.on ) {
					throw { code: 'stopped' };
				}
				const m = await deliver( made || ready ? Object.assign( {}, one, { file: made || ready } ) : one, tell, stopper );
				gone( one );
				let key = 'i' + m.id;
				if ( /^(video|audio)\//.test( m.mime_type || one.file.type ) ) {
					addMedia( { url: m.source_url, caption: '', w: ( m.media_details || {} ).width || 0, h: ( m.media_details || {} ).height || 0 }, true, one.frame );
					key = itemKeys()[ S.data.items.length - 1 ];
				} else if ( X.arrived && X.arrived( m, one ) ) {
					key = itemKeys()[ S.data.items.length - 1 ]; // something of an add-on: it is in its place already
				} else {
					const says = X.says ? await X.says( one.file ) : {};
					const md = m.media_details || {};
					insert( [ know( { ...says, id: m.id, url: m.source_url, alt: m.alt_text, title: ( m.title || {} ).raw || '', width: md.width, height: md.height, filesizeInBytes: md.filesize, taseloReduced: m.taselo_reduced || '', sizes: Object.fromEntries( Object.entries( ( m.media_details || {} ).sizes || {} ).map( ( [ k, v ] ) => [ k, { url: v.source_url } ] ) ) } ) ] );
				}
				if ( one.cat && key && S.data.categories.some( ( c ) => c.id === one.cat ) && ! tagsOf( key ).includes( one.cat ) ) {
					change( () => ( S.data.tagged[ key ] = tagsOf( key ).concat( one.cat ) ), '', true ); // part of the same step
				}
				up.added++;
			} catch ( e ) {
				gone( one );
				if ( stopper.on && ! wasStopped( e ) ) { // After "Cancel" nothing is a failure.
					up.failed.push( { file: one.file, why: ( e && e.message ) || '' } );
				}
				calmly();
			}
			up.done++;
		}
		queue.splice( 0 ).forEach( gone );
		uploading = null;
		placeBefore = '';
		cardOf.end();
		calmly();
		// One message, with everything in it: the next would take its place.
		const news = [
			up.added ? t( 'Files added: %d', up.added ) : '',
			reduced.length ? t( 'Too large for this site, so a smaller copy was added: %s', reduced.join( ', ' ) ) : '',
		].filter( Boolean );
		reduced = [];
		if ( news.length ) {
			toast( news.join( '. ' ) );
		}
		troubles( up.failed );
	}
	function gone( one ) {
		S.coming = S.coming.filter( ( x ) => x !== one );
		if ( one.src ) {
			URL.revokeObjectURL( one.src );
		}
	}
	/** What did not arrive, why, and a way to try again. */
	function troubles( failed ) {
		trouble.hidden = ! failed.length;
		const again2 = failed.filter( ( f ) => ! f.no ).map( ( f ) => f.file );
		trouble.replaceChildren( h( 'ul', {}, failed.map( ( f ) => h( 'li', {}, h( 'b', { text: t( '%s could not be uploaded.', f.file.name ) } ), f.why ? ' ' + f.why : '' ) ) ),
			h( 'div', { class: 'tsl-s-mine' }, again2.length ? btn( t( 'Try again' ), { onclick: () => upload( again2 ) } ) : null, btn( t( 'Close' ), { onclick: () => ( trouble.hidden = true ) } ) ) );
		if ( failed.length ) {
			trouble.scrollIntoView( { block: 'nearest' } );
		}
	}
	const comingThumbs = () => S.coming.map( ( one ) => h( 'span', { class: 'tsl-s-thumb is-coming', role: 'img', 'aria-label': t( 'Uploading %s', one.file.name ) }, one.src ? h( 'img', { src: one.src, alt: '' } ) : null, h( 'span', { class: 'tsl-s-spin' } ) ) );

	const tools = ( key, i ) => h( 'div', { class: 'tsl-s-photo__tools' },
		h( 'span', { class: 'tsl-s-photo__move', role: 'group', 'aria-label': t( 'Move' ) }, h( 'span', { 'aria-hidden': 'true', text: t( 'Move' ) } ),
			iconBtn( t( 'Move back one place' ), 'left', { disabled: i === 0, onclick: () => step( key, -1 ), 'data-tool': 'earlier' } ),
			iconBtn( t( 'Move forward one place' ), 'right', { disabled: i === S.data.items.length - 1, onclick: () => step( key, 1 ), 'data-tool': 'later' } )
		),
		iconBtn( t( 'Remove from the gallery' ), 'trash', { onclick: () => remove( key ), title: t( 'Remove from the gallery (Backspace)' ), 'aria-keyshortcuts': 'Backspace Delete' } )
	);

	/* Videos and audio */
	async function fetchCover( key, url ) {
		const wait = job( t( 'Getting the cover of the video…' ), { delay: 200 } );
		try {
			const r = await api( { path: D.path + '/cover', method: 'POST', data: { url } } );
			change( () => {
				const m = fileOf( key );
				if ( ! m ) {
					return;
				}
				if ( r.photo ) {
					S.photos[ r.photo.id ] = r.photo;
					m.poster = m.poster || r.photo.id;
				}
				m.caption = m.caption || r.title;
				if ( r.w && r.h && ! /\/shorts\/|tiktok\.com/.test( url ) ) {
					m.w = r.w;
					m.h = r.h;
				}
			} );
			refresh( true );
		} catch ( e ) {
			toast( t( 'The cover could not be found. You can choose one yourself.' ) );
		}
		wait.end();
	}

	let covering = 0; // what must end before the page is left
	const isFile = ( m ) => !! m && ! isRemote( m.url ) && ! isAudio( m.url );
	/** The site's own files, asked at the address the panel is open at. */
	function near( url ) {
		try {
			const u = new URL( url, location.href );
			if ( u.host === new URL( D.media, location.href ).host ) {
				u.protocol = location.protocol;
				u.host = location.host;
			}
			u.hash = '';
			return u.href;
		} catch ( e ) {
			return url;
		}
	}
	function addMedia( media, quiet, frame ) {
		if ( X.handBack ) {
			X.handBack();
		}
		const id = 'm' + Date.now().toString( 36 ) + Math.random().toString( 36 ).slice( 2, 5 );
		change( () => {
			S.data.items.push( Object.assign( { kind: fileKind( media.url || '' ), id, url: '', poster: 0, caption: '', w: 0, h: 0 }, media ) );
			S.pick = quiet ? S.pick : 'v' + id;
		} );
		quiet ? calmly() : refresh( true );
		if ( ! quiet ) {
			post( { pick: S.pick, scroll: true, grow: growth( S.pick ) } );
		}
		if ( isRemote( media.url ) && D.canUpload ) {
			fetchCover( 'v' + id, media.url );
		} else if ( X.added ) {
			X.added( 'v' + id, media, frame );
		}
	}
	/* The size of one photo in the layout: only where it does something. */
	function sizeBox( key ) {
		const id = 'tsl-s-z-' + ++uid;
		const free = freeShape;
		const pick = h( 'select', { class: 'tsl-s-input', id, onchange: ( e ) => {
			const value = e.target.value;
			change( () => {
				const all = Object.assign( {}, S.data.sizes );
				delete all[ key ];
				if ( value ) {
					all[ key ] = value;
				}
				S.data.sizes = all;
			} );
		} } );
		const draw = () => {
			const now = ( S.data.sizes || {} )[ key ] || '';
			const list = [ [ '', 'As the others' ], [ 'wide', 'Wide' ], [ 'tall', 'Tall' ], [ 'big', 'Large' ], [ '3x1', '3 wide' ], [ '1x3', '3 high' ], [ '3x2', '3 wide, 2 high' ], [ '2x3', '2 wide, 3 high' ], [ '3x3', '3 wide, 3 high' ] ].filter( ( [ v ] ) => ! free() || v === '' || v === 'wide' || v === now );
			pick.replaceChildren( ...list.map( ( [ value, text ] ) => h( 'option', { value, text: t( text ) } ) ) );
			pick.value = now;
		};
		const help = h( 'p', { class: 'tsl-s-help' } );
		const label = h( 'label', { class: 'tsl-s-label', for: id, text: t( 'Size in the layout' ) } );
		const box = h( 'div', { class: 'tsl-s-field' }, label, pick, help );
		// Where a photo cannot be larger, the panel says why and what to choose instead.
		const sync = () => {
			const sized = layoutIs( 'sized' );
			const can = sized && ! wordsBelow();
			box.hidden = !! S.data.cover_only;
			pick.hidden = ! can;
						help.textContent = ! sized
				? t( 'This layout sizes every photo itself. To make one larger, choose Grid, Bento or Masonry.' )
				: ! can
					? t( 'With Captions set to Below, every photo has the same size. Choose another place to make one larger.' )
					: free()
						? t( 'Or drag a side of the photo in the preview. Only the width changes, up to 2 columns.' )
						: t( 'Or drag a corner or a side of the photo in the preview, up to 3 columns and 3 rows.' );
			if ( can && document.activeElement !== pick ) {
				draw();
			}
		};
		draw();
		sync();
		watchers.push( sync );
		return box;
	}

	/* The filter of single photos: it wins over the one of the gallery. */
	const toneOptions = () => [ { value: '', label: t( 'As the gallery' ) } ].concat( options.photo_filter.choices ).map( ( o ) => h( 'option', { value: o.value, text: o.label } ) );
	function setTones( keys, value ) {
		change( () => {
			const all = Object.assign( {}, S.data.tones );
			keys.filter( idOf ).forEach( ( key ) => {
				delete all[ key ];
				if ( value ) {
					all[ key ] = value;
				}
			} );
			S.data.tones = all;
		} );
	}
	function toneBox( key ) {
		const id = 'tsl-s-t-' + ++uid;
		const pick = h( 'select', { class: 'tsl-s-input', id, onchange: ( e ) => setTones( [ key ], e.target.value ) }, toneOptions() );
		watchers.push( () => ( pick.value = ( S.data.tones || {} )[ key ] || '' ) );
		return h( 'div', { class: 'tsl-s-field' }, h( 'label', { class: 'tsl-s-label', for: id, text: t( 'Photo colour' ) } ), pick, h( 'p', { class: 'tsl-s-help', text: t( 'The file does not change.' ) } ) );
	}

	/* Texts between the photos */
	function addText() {
		const id = 'x' + Date.now().toString( 36 ) + Math.random().toString( 36 ).slice( 2, 5 );
		const at = itemKeys().indexOf( S.pick );
		change( () => {
			S.data.items.splice( at < 0 ? S.data.items.length : at + 1, 0, { kind: 'text', id, title: '', text: '', button: '', link: '', new: false, bg: '', ink: '', align: 'start' } );
			S.pick = 't' + id;
			S.adding = false;
		} );
		S.shown = Math.max( S.shown, at < 0 ? S.data.items.length : 0 );
		refresh( true );
		post( { pick: S.pick, grow: growth( S.pick ) } );
		const first = rail.querySelector( '.tsl-s-photo input[type="text"]' );
		if ( first ) {
			first.focus();
		}
	}
	function textBox( key ) {
		const x = textOf( key );
		const i = itemKeys().indexOf( key );
		const put2 = ( name, value ) => change( () => ( S.data.items = S.data.items.map( ( one ) => ( keyOf( one ) === key ? Object.assign( {}, one, { [ name ]: value } ) : one ) ) ), key + name );
		const now2 = () => textOf( key ) || x;
		const field = ( label, name, props, long, help ) => {
			const fid = 'tsl-s-x-' + ++uid;
			const input = h( long ? 'textarea' : 'input', Object.assign( long ? { rows: 4 } : { type: 'text' }, { class: 'tsl-s-input', id: fid, oninput: ( e ) => put2( name, name === 'link' ? e.target.value.trim() : e.target.value ) }, props ) );
			watchers.push( () => document.activeElement !== input && ( input.value = now2()[ name ] || '' ) );
			return h( 'div', { class: 'tsl-s-field' }, h( 'label', { class: 'tsl-s-label', for: fid, text: label } ), input, help || null );
		};
		const colour = ( label, name ) => {
			const fid = 'tsl-s-x-' + ++uid;
			const pick = h( 'input', { type: 'color', id: fid, oninput: ( e ) => put2( name, e.target.value ) } );
			const hex = h( 'input', { type: 'text', class: 'tsl-s-hex', 'aria-label': label, maxlength: 7, placeholder: t( 'Automatic' ), onchange: ( e ) => {
				const v = e.target.value.trim().replace( /^([0-9a-f]{3}|[0-9a-f]{6})$/i, '#$1' );
				if ( v === '' || /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.test( v ) ) {
					put2( name, v.replace( /^#(.)(.)(.)$/, '#$1$1$2$2$3$3' ).toLowerCase() );
				}
				sync();
			} } );
			const clear = iconBtn( t( 'Automatic' ), 'close', { class: 'tsl-s-icon tsl-s-icon--sm', onclick: () => {
				put2( name, '' );
				pick.focus();
			} } );
			const sync = () => {
				const v = now2()[ name ] || '';
				pick.value = v || '#ffffff';
				pick.parentNode.classList.toggle( 'is-auto', ! v );
				hex.value = v;
				clear.classList.toggle( 'is-off', ! v );
			};
			const node = h( 'div', { class: 'tsl-s-field' }, h( 'div', { class: 'tsl-s-row' }, h( 'label', { class: 'tsl-s-label', for: fid, text: label } ), h( 'span', { class: 'tsl-s-color' }, h( 'span', { class: 'tsl-s-swatch' }, pick ), hex, clear ) ) );
			watchers.push( sync );
			return node;
		};
		watchers.push( () => {
			// The tile on the wall (and any other copy of it) shows the words and colours as they are typed.
			const v = now2();
			document.querySelectorAll( '.tsl-s-thumb[data-id="' + key + '"] .tsl-s-letters' ).forEach( ( letters ) => {
				letters.textContent = ( v.title || v.text ).replace( /\*+|\[([^\]]*)\]\([^)]*\)/g, '$1' ).trim().slice( 0, 24 );
				letters.style.background = v.bg || '';
				letters.style.color = v.bg ? v.ink || ( contrast( v.bg, '#111111' ) < 4.5 ? '#ffffff' : '#111111' ) : '';
			} );
		} );
		// What keeps it off the page, or hard to read.
		const away = h( 'p', { class: 'tsl-s-warn', role: 'status' } );
		const pale = h( 'p', { class: 'tsl-s-warn', role: 'status' } );
		watchers.push( () => {
			const v = now2();
			const says = ! v.title.trim() && ! v.text.trim() ? t( 'Write a title or a text: until then it is not shown.' ) : S.data.cover_only ? t( 'With only one cover, texts are not shown.' ) : D.noText.includes( layoutNow() ) ? t( 'The layout in use does not show texts.' ) : '';
			const bg = v.bg || ( layoutIs( 'white_texts' ) ? '#ffffff' : S.data.bg );
			const hard = ! v.image && v.ink && bg && contrast( v.ink, bg ) < 4.5 ? t( 'This text may be hard to read on this background.' ) : '';
			[ [ away, says ], [ pale, hard ] ].forEach( ( [ node, words ] ) => node.textContent !== words && ( node.textContent = words ) );
		} );
		// Bold, italic and a link: marks around the chosen words (**, *, [ ](address)), which the page turns into the real thing.
		const body = field( t( 'Text' ), 'text', { maxlength: 600 }, true, h( 'p', { class: 'tsl-s-help', text: t( 'The tile grows with its text. A long text goes from side to side.' ) } ) );
		const area = body.querySelector( 'textarea' );
		const mark = ( before, after, link ) => {
			const a = area.selectionStart;
			const b = area.selectionEnd;
			const mid = area.value.slice( a, b ) || t( 'words' );
			area.value = area.value.slice( 0, a ) + before + mid + after + area.value.slice( b );
			put2( 'text', area.value );
			area.focus();
			const from = link ? a + before.length + mid.length + 2 : a + before.length;
			area.setSelectionRange( from, link ? from + 8 : from + mid.length ); // a link: its address is chosen, ready to be typed
		};
		const marks = h( 'div', { class: 'tsl-s-marks', role: 'toolbar', 'aria-label': t( 'Text' ) },
			iconBtn( t( 'Bold' ), 'bold', { onmousedown: ( e ) => e.preventDefault(), onclick: () => mark( '**', '**' ) } ),
			iconBtn( t( 'Italic' ), 'italic', { onmousedown: ( e ) => e.preventDefault(), onclick: () => mark( '*', '*' ) } ),
			iconBtn( t( 'Link' ), 'link', { onmousedown: ( e ) => e.preventDefault(), onclick: () => mark( '[', '](https://)', true ) } )
		);
		area.before( marks );
		// One choice of a few, as a row of buttons.
		const choice = ( label, name, choices, start ) => {
			const lid = 'tsl-s-x-' + ++uid;
			const row = h( 'div', { class: 'tsl-s-seg tsl-s-seg--fill', role: 'group', 'aria-labelledby': lid }, choices.map( ( [ v, text ] ) => h( 'button', { type: 'button', 'data-v': v, text: t( text ), onclick: () => put2( name, v ) } ) ) );
			watchers.push( () => row.querySelectorAll( 'button' ).forEach( ( b ) => b.setAttribute( 'aria-pressed', String( b.dataset.v === ( now2()[ name ] || start ) ) ) ) );
			return h( 'div', { class: 'tsl-s-field' }, h( 'span', { class: 'tsl-s-label', id: lid, text: label } ), row );
		};
		// Where the words sit: nine points, as on the tile.
		const aid = 'tsl-s-x-' + ++uid;
		const PLACES = [ [ 'top', 'Top' ], [ 'middle', 'Middle' ], [ 'bottom', 'Bottom' ] ].flatMap( ( [ v, vn ] ) => [ [ 'start', 'left' ], [ 'center', 'centre' ], [ 'end', 'right' ] ].map( ( [ a, an ] ) => [ v, a, 'middle' === v && 'center' === a ? t( 'Centre' ) : t( vn + ' ' + an ) ] ) );
		const putAt = ( v, a ) => change(
			() => ( S.data.items = S.data.items.map( ( one ) => ( keyOf( one ) === key ? Object.assign( {}, one, { valign: v, align: a } ) : one ) ) ),
			key + 'place'
		);
		const align = h(
			'div',
			{ class: 'tsl-s-nine', role: 'group', 'aria-labelledby': aid },
			PLACES.map( ( [ v, a, label ] ) => h(
				'button',
				{ type: 'button', 'data-v': v, 'data-a': a, 'aria-label': label, title: label, onclick: () => putAt( v, a ) },
				h( 'span' )
			) )
		);
		watchers.push( () => align.querySelectorAll( 'button' ).forEach( ( b ) => b.setAttribute( 'aria-pressed', String( b.dataset.v === ( now2().valign || 'middle' ) && b.dataset.a === ( now2().align || 'start' ) ) ) ) );
		// The look of the button.
		const look = choice( t( 'Style of the button' ), 'btn', [ [ 'outline', 'Outline' ], [ 'solid', 'Filled' ] ], 'outline' );
		const fill = colour( t( 'Colour of the button' ), 'btn_bg' );
		watchers.push( () => {
			look.hidden = ! now2().button || ! now2().link;
			fill.hidden = look.hidden || now2().btn !== 'solid';
		} );
		// A photo behind the words, under a veil that keeps them readable.
		const pic = h( 'div', { class: 'tsl-s-before' } );
		const vid = 'tsl-s-x-' + ++uid;
		const veil = h( 'input', { type: 'range', id: vid, min: 0, max: 90, step: 5, oninput: ( e ) => put2( 'veil', Number( e.target.value ) ) } );
		const veilBox = h( 'div', { class: 'tsl-s-field' }, h( 'label', { class: 'tsl-s-label', for: vid, text: t( 'Darken the photo' ) } ), veil );
		watchers.push( () => {
			const v = now2();
			const photo = v.image && S.photos[ v.image ];
			if ( pic.dataset.on !== String( v.image || 0 ) ) {
				pic.dataset.on = String( v.image || 0 );
				// replaceChildren() writes "null" for what is missing: only what is there.
				pic.replaceChildren( ...[
					photo ? h( 'img', { src: photo.thumb, alt: '' } ) : null,
					btn( photo ? t( 'Replace' ) : t( 'Choose' ), { onclick: () => library( { title: t( 'Photo behind the text' ), multiple: false }, ( [ one ] ) => put2( 'image', know( one ) ) ) } ),
					photo ? btn( t( 'Remove' ), { onclick: () => put2( 'image', 0 ) } ) : null,
				].filter( Boolean ) );
			}
			veilBox.hidden = ! v.image;
			if ( document.activeElement !== veil ) {
				veil.value = String( v.veil ?? 40 );
			}
		} );
		const nid = 'tsl-s-x-' + ++uid;
		const fresh2 = h( 'input', { type: 'checkbox', class: 'tsl-switch', role: 'switch', id: nid, onchange: ( e ) => put2( 'new', e.target.checked ) } );
		const inNew = h( 'div', { class: 'tsl-s-field tsl-s-field--switch' }, h( 'label', { class: 'tsl-s-label', for: nid, text: t( 'Open in a new tab' ) } ), fresh2 );
		watchers.push( () => {
			fresh2.checked = !! now2().new;
			inNew.hidden = ! now2().link;
		} );
		return h( 'section', { class: 'tsl-s-photo', 'aria-label': nameOf( key ) }, tools( key, i ),
			h( 'h3', { text: t( 'Text tile' ) } ), away,
			// Its words first; the rest in short parts that open and close, as for a video.
			field( t( 'Title' ), 'title', { maxlength: 80 } ),
			body,
			tagChips( key ),
			h( 'div', { class: 'tsl-s-mediaparts' },
				partOf( t( 'Link and button' ),
					field( t( 'Link' ), 'link', { type: 'url', placeholder: 'https://' } ),
					field( t( 'Button' ), 'button', { maxlength: 40, placeholder: t( 'Optional' ) }, false, h( 'p', { class: 'tsl-s-help', text: t( 'Without a button, the link is on the title.' ) } ) ),
					look, fill,
					inNew
				),
				partOf( t( 'Look' ),
					choice( t( 'Size of the title' ), 'size', [ [ 's', 'Small' ], [ 'm', 'Medium' ], [ 'l', 'Large' ] ], 'm' ),
					choice( t( 'Font of the title' ), 'font', [ [ 'text', 'Of the text' ], [ 'head', 'Of the headings' ] ], 'text' ),
					...wordsPlace( choice, h( 'div', { class: 'tsl-s-field' }, h( 'span', { class: 'tsl-s-label', id: aid, text: t( 'Position of the text' ) } ), align ), 'middle' ),
					colour( t( 'Background' ), 'bg' ),
					h( 'div', { class: 'tsl-s-field' }, h( 'span', { class: 'tsl-s-label', text: t( 'Photo behind the text' ) } ), pic ),
					veilBox,
					colour( t( 'Colour of the text' ), 'ink' ), pale
				),
				partOf( t( 'Size in the layout' ),
					sizeBox( key ),
					h( 'p', { class: 'tsl-s-help', text: t( 'A text stays after the same number of photos. With a filter, it shows only in its own category.' ) } )
				)
			)
		);
	}

	/**
	 * Where the words sit, as the layout allows: nine points; in a shape only top, middle or bottom (they are
	 * centred on it); in a diamond, its lower left or right side. choice() is the panel's own, for this text.
	 */
	function wordsPlace( choice, nine, start ) {
		const rows = choice( t( 'Position of the text' ), 'valign', [ [ 'top', 'Top' ], [ 'middle', 'Middle' ], [ 'bottom', 'Bottom' ] ], start );
		const side = choice( t( 'Side of the text' ), 'side', [ [ 'left', 'Left side' ], [ 'right', 'Right side' ] ], 'left' );
		watchers.push( () => {
			const shaped = ( D.shaped || [] ).includes( layoutNow() );
			const sided = ( D.sided || [] ).includes( layoutNow() );
			nine.hidden = shaped;
			rows.hidden = ! shaped || sided;
			side.hidden = ! sided;
		} );
		return [ nine, rows, side ];
	}

	/** Words over the cover of a video or audio: a title and a text, as on a text between the photos. Closed until used. */
	function wordsBox( key ) {
		const now3 = () => ( fileOf( key ) || {} ).words || {};
		const put3 = ( patch, name ) => change( () => Object.assign( fileOf( key ), { words: Object.assign( {}, now3(), patch ) } ), key + 'words' + name );
		const input = ( label, name, long, props ) => {
			const fid = 'tsl-s-v-' + ++uid;
			const el = h( long ? 'textarea' : 'input', Object.assign( long ? { rows: 3 } : { type: 'text' }, { class: 'tsl-s-input', id: fid, oninput: ( e ) => put3( { [ name ]: e.target.value }, name ) }, props ) );
			watchers.push( () => document.activeElement !== el && ( el.value = now3()[ name ] || '' ) );
			return [ h( 'div', { class: 'tsl-s-field' }, h( 'label', { class: 'tsl-s-label', for: fid, text: label } ), el ), el ];
		};
		const [ title ] = input( t( 'Title' ), 'title', false, { maxlength: 80 } );
		const [ body, area ] = input( t( 'Text' ), 'text', true, { maxlength: 300 } );
		const mark = ( before, after, link ) => {
			const a = area.selectionStart;
			const b = area.selectionEnd;
			const mid = area.value.slice( a, b ) || t( 'words' );
			area.value = area.value.slice( 0, a ) + before + mid + after + area.value.slice( b );
			put3( { text: area.value }, 'text' );
			area.focus();
			const from = link ? a + before.length + mid.length + 2 : a + before.length;
			area.setSelectionRange( from, link ? from + 8 : from + mid.length );
		};
		area.before( h( 'div', { class: 'tsl-s-marks', role: 'toolbar', 'aria-label': t( 'Text' ) },
			iconBtn( t( 'Bold' ), 'bold', { onmousedown: ( e ) => e.preventDefault(), onclick: () => mark( '**', '**' ) } ),
			iconBtn( t( 'Italic' ), 'italic', { onmousedown: ( e ) => e.preventDefault(), onclick: () => mark( '*', '*' ) } ),
			iconBtn( t( 'Link' ), 'link', { onmousedown: ( e ) => e.preventDefault(), onclick: () => mark( '[', '](https://)', true ) } )
		) );
		const choice = ( label, name, choices, start ) => {
			const lid = 'tsl-s-v-' + ++uid;
			const row = h( 'div', { class: 'tsl-s-seg tsl-s-seg--fill', role: 'group', 'aria-labelledby': lid }, choices.map( ( [ v, text ] ) => h( 'button', { type: 'button', 'data-v': v, text: t( text ), onclick: () => put3( { [ name ]: v }, name ) } ) ) );
			watchers.push( () => row.querySelectorAll( 'button' ).forEach( ( b ) => b.setAttribute( 'aria-pressed', String( b.dataset.v === ( now3()[ name ] || start ) ) ) ) );
			return h( 'div', { class: 'tsl-s-field' }, h( 'span', { class: 'tsl-s-label', id: lid, text: label } ), row );
		};
		const aid = 'tsl-s-v-' + ++uid;
		const nine = h( 'div', { class: 'tsl-s-nine', role: 'group', 'aria-labelledby': aid }, [ [ 'top', 'Top' ], [ 'middle', 'Middle' ], [ 'bottom', 'Bottom' ] ].flatMap( ( [ v, vn ] ) => [ [ 'start', 'left' ], [ 'center', 'centre' ], [ 'end', 'right' ] ].map( ( [ a, an ] ) => {
			const label = 'middle' === v && 'center' === a ? t( 'Centre' ) : t( vn + ' ' + an );
			return h( 'button', { type: 'button', 'data-v': v, 'data-a': a, 'aria-label': label, title: label, onclick: () => put3( { valign: v, align: a }, 'place' ) }, h( 'span' ) );
		} ) ) );
		watchers.push( () => nine.querySelectorAll( 'button' ).forEach( ( b ) => b.setAttribute( 'aria-pressed', String( b.dataset.v === ( now3().valign || 'bottom' ) && b.dataset.a === ( now3().align || 'start' ) ) ) ) );
		const cid = 'tsl-s-v-' + ++uid;
		const pick = h( 'input', { type: 'color', id: cid, oninput: ( e ) => put3( { ink: e.target.value }, 'ink' ) } );
		const clear = iconBtn( t( 'Automatic' ), 'close', { class: 'tsl-s-icon tsl-s-icon--sm', onclick: () => put3( { ink: '' }, 'ink' ) } );
		watchers.push( () => {
			pick.value = now3().ink || '#ffffff';
			pick.parentNode.classList.toggle( 'is-auto', ! now3().ink );
			clear.classList.toggle( 'is-off', ! now3().ink );
		} );
		const vid = 'tsl-s-v-' + ++uid;
		const veil = h( 'input', { type: 'range', id: vid, min: 0, max: 90, step: 5, oninput: ( e ) => put3( { veil: Number( e.target.value ) }, 'veil' ) } );
		watchers.push( () => document.activeElement !== veil && ( veil.value = String( now3().veil ?? 35 ) ) );
		const more = h( 'div', { class: 'tsl-s-words-more' },
			choice( t( 'Size of the title' ), 'size', [ [ 's', 'Small' ], [ 'm', 'Medium' ], [ 'l', 'Large' ] ], 'm' ),
			choice( t( 'Font of the title' ), 'font', [ [ 'text', 'Of the text' ], [ 'head', 'Of the headings' ] ], 'text' ),
			...wordsPlace( choice, h( 'div', { class: 'tsl-s-field' }, h( 'span', { class: 'tsl-s-label', id: aid, text: t( 'Position of the text' ) } ), nine ), 'bottom' ),
			h( 'div', { class: 'tsl-s-field' }, h( 'div', { class: 'tsl-s-row' }, h( 'label', { class: 'tsl-s-label', for: cid, text: t( 'Colour of the text' ) } ), h( 'span', { class: 'tsl-s-color' }, h( 'span', { class: 'tsl-s-swatch' }, pick ), clear ) ) ),
			h( 'div', { class: 'tsl-s-field' }, h( 'label', { class: 'tsl-s-label', for: vid, text: t( 'Darken the cover' ) } ), veil )
		);
		// The look is there once there are words to give it to.
		watchers.push( () => ( more.hidden = ! ( now3().title || now3().text ) ) );
		return h( 'details', { class: 'tsl-s-group tsl-s-mediapart tsl-s-words', open: !! ( now3().title || now3().text ) },
			h( 'summary', {}, h( 'span', { text: t( 'Words on the tile' ) } ), icon( 'down' ) ),
			h( 'p', { class: 'tsl-s-help', text: t( 'Over the cover, such as what the video shows or a message. They make way while it plays.' ) } ),
			title, body, more
		);
	}

	/**
	 * A file of the site plays in its panel, to hear or see it while it is chosen: one round button, its name,
	 * a line to move along it and the time. A video shows itself above, and a click on it plays or pauses too.
	 * YouTube and Vimeo play in the preview.
	 */
	function hear( m ) {
		if ( ! m.url || isRemote( m.url ) ) {
			return null;
		}
		const audio = isAudio( m.url );
		const media = h( audio ? 'audio' : 'video', { class: 'tsl-s-hear__media', src: m.url, preload: 'metadata', playsInline: true } );
		if ( ! audio && m.poster && S.photos[ m.poster ] ) {
			media.poster = S.photos[ m.poster ].thumb;
		}
		const clock = ( sec ) => ( isFinite( sec ) ? Math.floor( sec / 60 ) + ':' + String( Math.floor( sec % 60 ) ).padStart( 2, '0' ) : '0:00' );
		const name = m.caption || decodeURIComponent( m.url.split( /[?#]/ )[ 0 ].split( '/' ).pop() || '' );
		const play = iconBtn( t( 'Play' ), 'play', { class: 'tsl-s-icon tsl-s-hear__play', onclick: () => ( media.paused ? media.play().catch( () => {} ) : media.pause() ) } );
		const line = h( 'input', { type: 'range', class: 'tsl-s-hear__line', min: 0, max: 1000, step: 1, value: 0, 'aria-label': t( 'Position' ), oninput: ( e ) => media.duration && ( media.currentTime = ( e.target.value / 1000 ) * media.duration ) } );
		const time = h( 'span', { class: 'tsl-s-hear__time', text: '0:00' } );
		const show = () => {
			const on = ! media.paused;
			play.replaceChildren( icon( on ? 'pause' : 'play' ) );
			play.setAttribute( 'aria-label', on ? t( 'Pause' ) : t( 'Play' ) );
			play.title = play.getAttribute( 'aria-label' );
			box.classList.toggle( 'is-playing', on );
		};
		const tick = () => {
			if ( document.activeElement !== line ) {
				line.value = media.duration ? Math.round( ( media.currentTime / media.duration ) * 1000 ) : 0;
			}
			line.style.setProperty( '--done', ( line.value / 10 ) + '%' );
			time.textContent = clock( media.currentTime ) + ' / ' + clock( media.duration );
		};
		[ 'play', 'pause', 'ended' ].forEach( ( type ) => media.addEventListener( type, show ) );
		[ 'timeupdate', 'loadedmetadata', 'seeked' ].forEach( ( type ) => media.addEventListener( type, tick ) );
		line.addEventListener( 'input', tick );
		if ( ! audio ) {
			media.addEventListener( 'click', () => play.click() );
		}
		const box = h( 'div', { class: 'tsl-s-hear' + ( audio ? ' is-audio' : '' ) },
			audio ? h( 'span', { class: 'tsl-s-hear__media-hold', hidden: true }, media ) : media,
			h( 'div', { class: 'tsl-s-hear__bar' }, play, h( 'div', { class: 'tsl-s-hear__mid' }, h( 'span', { class: 'tsl-s-hear__name', text: name, title: name } ), line ), time )
		);
		return box;
	}

	function mediaBox( key ) {
		const m = fileOf( key );
		const i = itemKeys().indexOf( key );
		const set2 = ( patch, name ) => change( () => Object.assign( fileOf( key ), patch ), key + name );
		const field = ( label, name, props, help ) => {
			const fid = 'tsl-s-v-' + ++uid;
			const input = h( 'input', Object.assign( { type: 'text', class: 'tsl-s-input', id: fid, value: m[ name ], oninput: ( e ) => set2( { [ name ]: e.target.value.trim ? e.target.value : '' }, name ) }, props ) );
			return h( 'div', { class: 'tsl-s-field' }, h( 'label', { class: 'tsl-s-label', for: fid, text: label } ), input, help ? h( 'p', { class: 'tsl-s-help', text: help } ) : null );
		};
		// What an add-on adds: a title and a view of its own, what kind of file it is, and other parts ([ title, ...what is in it ]).
		const parts = ( X.mediaMore && X.mediaMore( key, m, field ) ) || {};
		const list = ( x ) => ( Array.isArray( x ) ? x : [ x ] ).filter( Boolean );
		/* The rest in short parts that open and close; the panel remembers which are open. */
		const part = ( title, ...nodes ) => {
			const inner = nodes.flatMap( list );
			if ( ! inner.length ) {
				return null;
			}
			const box = h( 'details', { class: 'tsl-s-group tsl-s-mediapart', open: !! openGroups[ 'media:' + title ] }, h( 'summary', {}, h( 'span', { text: title } ), icon( 'down' ) ), h( 'div', { class: 'tsl-s-group__in' }, ...nameOnce( title, inner ) ) );
			box.addEventListener( 'toggle', () => ( openGroups[ 'media:' + title ] = box.open ) );
			return box;
		};
		const cover = h( 'div', { class: 'tsl-s-field' }, h( 'span', { class: 'tsl-s-label', text: t( 'Cover' ) } ), h( 'div', { class: 'tsl-s-before' },
				m.poster && S.photos[ m.poster ] ? h( 'img', { src: S.photos[ m.poster ].thumb, alt: '' } ) : null,
				btn( t( 'Choose' ), { onclick: () => library( { title: t( 'Cover' ), multiple: false }, ( [ a ] ) => {
					set2( { poster: know( a ) }, 'poster' );
					refresh( true );
				} ) } ),
				m.poster ? btn( t( 'Remove' ), { onclick: () => {
					set2( { poster: 0 }, 'poster' );
					refresh( true );
				} } ) : null
			), X.moment ? X.moment( key, m ) : null );
		return h( 'section', { class: 'tsl-s-photo', 'aria-label': nameOf( key ) }, tools( key, i ),
			h( 'h3', { text: parts.title || ( isAudio( m.url ) ? t( 'Audio' ) : t( 'Video' ) ) } ),
			field( t( 'Address' ), 'url', { inputmode: 'url' } ),
			parts.view !== undefined ? parts.view : hear( m ), // an add-on may show it its own way
			field( t( 'Caption' ), 'caption', { maxlength: 200, placeholder: t( 'Optional' ) } ),
			tagChips( key ),
			...list( parts.kind ),
			h( 'div', { class: 'tsl-s-mediaparts' },
				wordsBox( key ),
				part( t( 'Cover' ), cover ),
				...( parts.parts || [] ).map( ( [ title, ...nodes ] ) => part( title, ...nodes ) ),
				part( t( 'Size in the layout' ), sizeBox( key ) )
			)
		);
	}

	/**
	 * Another file in the place of a photo: the same place, texts, link, category, size, colour and
	 * every setting kept under its name; the old file stays in the media library.
	 */
	function replacePhoto( key ) {
		const old = idOf( key );
		library( { title: t( 'Replace the photo' ), button: { text: t( 'Replace' ) }, multiple: false }, async ( list ) => {
			const [ a ] = await usable( list );
			if ( ! a || a.id === old ) {
				return;
			}
			if ( photoIds().includes( a.id ) ) {
				toast( t( 'This photo is in the gallery already.' ) );
				return;
			}
			know( a );
			const from = S.photos[ old ] || {};
			const to = S.photos[ a.id ];
			const fresh = 'i' + a.id;
			const swap = ( v ) => ( v === key ? fresh : v === old ? a.id : v );
			const swapName = ( k ) => ( k === key ? fresh : String( a.id ) );
			change( () => {
				// Every list and every map of the gallery that names the old photo names the new one.
				Object.keys( S.data ).forEach( ( name ) => {
					const v = S.data[ name ];
					if ( Array.isArray( v ) ) {
						S.data[ name ] = v.map( swap );
					} else if ( v && typeof v === 'object' ) {
						[ key, String( old ) ].forEach( ( k ) => {
							if ( Object.prototype.hasOwnProperty.call( v, k ) ) {
								const out = {};
								Object.keys( v ).forEach( ( kk ) => ( out[ kk === k ? swapName( k ) : kk ] = v[ kk ] ) );
								S.data[ name ] = out;
							}
						} );
					}
				} );
				// Its words go with it, where the new file has none of its own.
				const words = {};
				[ 'alt', 'caption', 'title', 'text' ].forEach( ( w ) => from[ w ] && ! to[ w ] && ( words[ w ] = from[ w ] ) );
				[ 'fx', 'fy' ].forEach( ( w ) => from[ w ] !== undefined && ( words[ w ] = from[ w ] ) );
				Object.assign( to, words );
				draft( a.id, Object.keys( words ) );
				S.pick = fresh;
			} );
			refresh( true );
			post( { pick: fresh, grow: growth( fresh ) } );
			speak( t( 'Photo replaced. You can undo it.' ) );
		} );
	}
	/** On the site, or hidden: the photo stays in the gallery either way. */
	function shownSwitch( key ) {
		const sid = 'tsl-s-show-' + ++uid;
		const box = h( 'input', { type: 'checkbox', class: 'tsl-switch', role: 'switch', id: sid, checked: ! isHidden( key ), 'aria-describedby': sid + 'h', onchange: ( e ) => setHidden( [ key ], ! e.target.checked ) } );
		watchers.push( () => ( box.checked = ! isHidden( key ) ) );
		return h( 'div', { class: 'tsl-s-field' },
			h( 'div', { class: 'tsl-s-field tsl-s-field--switch' }, h( 'label', { class: 'tsl-s-label', for: sid, text: t( 'Shown on the site' ) } ), box ),
			h( 'p', { class: 'tsl-s-help', id: sid + 'h', text: t( 'Off: visitors do not see it, and it stays here with its texts.' ) } )
		);
	}
	/** How big the photo is, and whether it is a lighter copy made by the browser. */
	function sizeFacts( p ) {
		const size = [ p.w && p.h ? p.w + ' × ' + p.h : '', p.bytes ? ( p.bytes < 1048576 ? Math.max( 1, Math.round( p.bytes / 1024 ) ) + ' KB' : megabytes( p.bytes ) ) : '' ].filter( Boolean ).join( ' · ' );
		if ( ! size && ! p.reduced ) {
			return null;
		}
		return h( 'p', { class: 'tsl-s-facts' },
			size ? h( 'span', { text: size } ) : null,
			p.reduced ? h( 'span', { class: 'tsl-s-facts__copy', title: t( 'Made by your browser: the original, %s, was too big for the server and stays in your media library.', p.reduced ), text: t( 'Lighter copy' ) } ) : null,
			p.reduced ? h( 'span', { class: 'screen-reader-text', text: t( 'Made by your browser: the original, %s, was too big for the server and stays in your media library.', p.reduced ) } ) : null
		);
	}
	function photoBox( key ) {
		const id = idOf( key );
		const p = S.photos[ id ];
		const i = itemKeys().indexOf( key );
		const field = ( label, key, hint ) => {
			p[ key ] = p[ key ] || '';
			const fid = 'tsl-s-m-' + ++uid;
			const input = h( 'textarea', { class: 'tsl-s-input', id: fid, rows: 2, maxlength: key === 'alt' ? 250 : key === 'text' ? 2000 : 300, placeholder: hint, oninput: ( e ) => setMeta( id, { [ key ]: e.target.value }, key ) } );
			input.value = p[ key ];
			watchers.push( () => document.activeElement !== input && ( input.value = p[ key ] ) );
			return h( 'div', { class: 'tsl-s-field' }, h( 'label', { class: 'tsl-s-label', for: fid, text: label } ), input );
		};

		// Important point
		const dot = h( 'span', { class: 'tsl-focus__dot', 'aria-hidden': 'true' } );
		// The places it snaps to: the middle, the sides and the corners, with a guide line on the axis that snapped.
		const PLACES = [ 0, 50, 100 ];
		const marks = PLACES.flatMap( ( y ) => PLACES.map( ( x ) => h( 'span', { class: 'tsl-focus__place', style: 'left:' + x + '%;top:' + y + '%', 'aria-hidden': 'true' } ) ) );
		const guides = [ h( 'span', { class: 'tsl-focus__guide tsl-focus__guide--x', 'aria-hidden': 'true' } ), h( 'span', { class: 'tsl-focus__guide tsl-focus__guide--y', 'aria-hidden': 'true' } ) ];
		const photo = h( 'span', { class: 'tsl-focus__photo' }, h( 'img', { src: p.medium, alt: '', draggable: 'false' } ), ...marks, ...guides, dot );
		const axis = ( key, label ) => h( 'label', { class: 'tsl-focus__axis' }, h( 'span', { text: t( label ) } ), h( 'input', { type: 'range', min: 0, max: 100, value: p[ key ], 'data-axis': key, oninput: ( e ) => setMeta( id, { [ key ]: Number( e.target.value ) }, 'focus' ) } ) );
		const focus = h( 'div', { class: 'tsl-focus', role: 'group', 'aria-label': t( 'Important point' ) }, photo, axis( 'fx', 'Left to right' ), axis( 'fy', 'Top to bottom' ) );
		const at = ( e ) => {
			const r = photo.getBoundingClientRect();
			const pc = ( v ) => Math.max( 0, Math.min( 100, Math.round( v * 100 ) ) );
			// Near the middle, a side or a corner it snaps there (14 pixels); with Alt it stays where it is put.
			const snap = ( px, size ) => {
				const near = e.altKey ? null : PLACES.find( ( v ) => Math.abs( px - ( v / 100 ) * size ) <= 14 );
				return near === undefined || near === null ? [ pc( px / size ), false ] : [ near, true ];
			};
			const [ fx, sx ] = snap( e.clientX - r.left, r.width );
			const [ fy, sy ] = snap( e.clientY - r.top, r.height );
			focus.classList.toggle( 'is-snap-x', sx );
			focus.classList.toggle( 'is-snap-y', sy );
			setMeta( id, { fx, fy }, 'focus' );
		};
		const done = () => focus.classList.remove( 'is-snap-x', 'is-snap-y', 'is-placing' );
		photo.addEventListener( 'pointerdown', ( e ) => {
			if ( e.button === 0 ) {
				e.preventDefault();
				photo.setPointerCapture( e.pointerId );
				focus.classList.add( 'is-placing' );
				at( e );
			}
		} );
		photo.addEventListener( 'pointermove', ( e ) => photo.hasPointerCapture( e.pointerId ) && at( e ) );
		photo.addEventListener( 'pointerup', done );
		photo.addEventListener( 'pointercancel', done );
		watchers.push( () => {
			focus.style.setProperty( '--x', p.fx + '%' );
			focus.style.setProperty( '--y', p.fy + '%' );
			focus.querySelectorAll( 'input' ).forEach( ( x ) => ( x.value = p[ x.dataset.axis ] ) );
		} );

		// Link
		const link = S.data.links[ id ] || { url: '', new: false };
		const lid = 'tsl-s-l-' + ++uid;
		const setLink = ( patch ) => change( () => {
			const next = Object.assign( { url: '', new: false }, S.data.links[ id ], patch );
			if ( next.url ) {
				S.data.links[ id ] = next;
			} else {
				delete S.data.links[ id ];
			}
		}, 'link.' + id );
		const linkNew = h( 'input', { type: 'checkbox', class: 'tsl-switch', role: 'switch', id: lid + 'n', checked: link.new, onchange: ( e ) => setLink( { new: e.target.checked } ) } );
		const linkRow = h( 'div', { class: 'tsl-s-field tsl-s-field--switch' }, h( 'label', { class: 'tsl-s-label', for: lid + 'n', text: t( 'Open in a new tab' ) } ), linkNew );
		watchers.push( () => ( linkRow.hidden = ! S.data.links[ id ] ) );

		const more = X.photo ? X.photo( key, p, focus, field ) : { texts: [], boxes: [], links: [], label: '' };

		// From one photo to the next without going back to the list.
		const seq = itemKeys();
		const goTo = ( by ) => {
			const next = seq[ i + by ];
			if ( next ) {
				choose( next );
				const again = rail.querySelector( '[data-tool="' + ( by < 0 ? 'prev-photo' : 'next-photo' ) + '"]:not(:disabled)' );
				( again || rail.querySelector( '.tsl-s-photo__nav' ) || {} ).focus?.( { preventScroll: true } );
			}
		};
		const nav = h( 'div', { class: 'tsl-s-photo__nav' },
			iconBtn( t( 'Previous item' ), 'left', { disabled: i === 0, 'data-tool': 'prev-photo', onclick: () => goTo( -1 ) } ),
			h( 'span', { class: 'tsl-s-photo__count', role: 'status', text: t( 'Item %1$d of %2$d', i + 1, seq.length ) } ),
			iconBtn( t( 'Next item' ), 'right', { disabled: i === seq.length - 1, 'data-tool': 'next-photo', onclick: () => goTo( 1 ) } )
		);
		// What is done most comes first: the texts, then the link. What is done now and then waits under More.
		const moreBox = h( 'details', { class: 'tsl-s-group tsl-s-photo__more', open: !! openGroups.photoMore }, h( 'summary', {}, h( 'span', { text: t( 'More for this item' ) } ), icon( 'down' ) ), h( 'div', { class: 'tsl-s-group__in' },
			h( 'div', { class: 'tsl-s-field' }, h( 'span', { class: 'tsl-s-label', text: t( 'Important point' ) } ), focus, h( 'p', { class: 'tsl-s-help', text: t( 'Click the face or the dish: that part is never cut off. Hold Alt to place it freely.' ) } ) ),
			sizeBox( key ),
			toneBox( key ),
			shownSwitch( key ),
			sizeFacts( p ),
			h( 'div', { class: 'tsl-s-photo__swap' }, btn( t( 'Replace' ), { 'data-tool': 'replace', title: t( 'Another file in its place, with the same texts and settings.' ), onclick: () => replacePhoto( key ) }, 'refresh' ) )
		) );
		moreBox.addEventListener( 'toggle', () => ( openGroups.photoMore = moreBox.open ) );
		return h( 'section', { class: 'tsl-s-photo', 'aria-label': t( 'Photo %1$d: %2$s', i + 1, p.alt || p.title ) },
			h( 'div', { class: 'tsl-s-photo__head' }, nav, tools( key, i ) ),
			field( t( 'Description (alt text)' ), 'alt', t( 'What does the image show?' ) ),
			field( t( 'Caption' ), 'caption', t( 'Optional' ) ),
			more.texts,
			more.noLink ? null : h( 'details', { class: 'tsl-s-group', open: !! ( S.data.links[ id ] || more.open || openGroups.photoLink ) }, h( 'summary', {}, h( 'span', { text: t( 'Link' ) + ( more.label || '' ) } ), icon( 'down' ) ), h( 'div', { class: 'tsl-s-group__in' },
				h( 'div', { class: 'tsl-s-field' }, h( 'label', { class: 'tsl-s-label', for: lid, text: t( 'Web address' ) } ), h( 'input', { type: 'url', class: 'tsl-s-input', id: lid, value: link.url, placeholder: 'https://', oninput: ( e ) => setLink( { url: e.target.value.trim() } ) } ), h( 'p', { class: 'tsl-s-help', text: t( 'Opens this page instead of the photo.' ) } ) ),
				linkRow,
				more.links
			) ),
			tagChips( key ),
			more.boxes,
			moreBox
		);
	}

	/** The texts of several photos, one under the other, written in one go. */
	function writeBox( keys ) {
		const ids = keys.map( idOf ).filter( ( id ) => id && S.photos[ id ] );
		if ( ! ids.length ) {
			return h( 'p', { class: 'tsl-s-help', text: t( 'Choose one or more photos' ) } );
		}
		const field = ( id, key, label, hint ) => {
			const p = S.photos[ id ];
			const fid = 'tsl-s-m-' + ++uid;
			const input = h( 'textarea', { class: 'tsl-s-input', id: fid, rows: 2, maxlength: key === 'alt' ? 250 : 300, placeholder: hint, oninput: ( e ) => setMeta( id, { [ key ]: e.target.value }, key ) } );
			input.value = p[ key ] || '';
			watchers.push( () => document.activeElement !== input && ( input.value = p[ key ] || '' ) );
			return h( 'div', { class: 'tsl-s-field' }, h( 'label', { class: 'tsl-s-label', for: fid, text: label } ), input );
		};
		const sid = 'tsl-s-same-' + ++uid;
		const same = h( 'input', { type: 'text', class: 'tsl-s-input', id: sid, maxlength: 300, placeholder: t( 'Optional' ) } );
		return h( 'section', { class: 'tsl-s-photo tsl-s-write', 'aria-label': t( 'Write the texts' ) },
			h( 'div', { class: 'tsl-s-field' },
				h( 'label', { class: 'tsl-s-label', for: sid, text: t( 'One caption for all of them' ) } ),
				h( 'div', { class: 'tsl-s-write__same' }, same, btn( t( 'Give it to all' ), { onclick: () => {
					const v = same.value.trim();
					if ( v ) {
						setMetaMany( ids, { caption: v } );
						speak( t( 'Saved' ) );
					} else {
						same.focus();
					}
				} } ) ) ),
			ids.map( ( id ) => {
				const p = S.photos[ id ];
				const i = itemKeys().indexOf( 'i' + id );
				return h( 'div', { class: 'tsl-s-write__one', role: 'group', 'aria-label': t( 'Photo %1$d: %2$s', i + 1, p.alt || p.title ) },
					p.thumb ? h( 'img', { src: p.thumb, alt: '', loading: 'lazy', draggable: 'false' } ) : h( 'span', { class: 'tsl-s-noimg' }, icon( 'photos' ) ),
					h( 'div', { class: 'tsl-s-write__fields' },
						field( id, 'alt', t( 'Description (alt text)' ), t( 'What does the image show?' ) ),
						field( id, 'caption', t( 'Caption' ), t( 'Optional' ) ) ) );
			} )
		);
	}

	const state = ( g ) => ( g.links ? [ holds( g ), g.links ].join( ' · ' ) : g.count ? holds( g ) + ( g.live ? '' : ' · ' + t( 'Not published yet' ) ) : t( 'Empty' ) );
	/** The same on a card of the list: icons with numbers, then whether it is published. */
	const stateCard = ( g ) => ( g.links ? [ holdsIcons( g ), ' · ' + g.links ] : g.count ? [ holdsIcons( g ), g.live ? '' : ' · ' + t( 'Not published yet' ) ] : [ t( 'Empty' ) ] );
	const picture = ( src ) => ( src ? h( 'img', { loading: 'lazy', src, alt: '', draggable: 'false' } ) : h( 'span', { class: 'tsl-s-noimg' }, icon( 'photos' ) ) );


	/* See all: the photos in the large space, in place of the preview ---------------------------------- */
	S.wall = false;
	S.peek = false; // in Media, the preview for a moment instead of the photos
	S.wallFind = '';
	S.wallShow = 'missing' === params.get( 'show' ) ? 'missing' : 'all'; // all, missing, hidden, or the id of a category (Taselo Hub: Add descriptions)
	if ( 'missing' === S.wallShow ) {
		S.tab = 'items';
	}
	const WALL = 'taseloGalleryWall';
	const WALLS = { l: 220, m: 150, s: 104 };
	let wallSign = '';
	let placeBefore = ''; // files dropped on the wall go before this photo
	const wall = h( 'div', { class: 'tsl-s-wall', hidden: true } );
	stage.append( wall );
	// The chosen item lets go with a click on the empty space of the wall, or with Esc (outside a field or a menu).
	const letGo = () => S.pick && ! S.many && ! wall.hidden && ( choose( '' ), true );
	wall.addEventListener( 'click', ( e ) => {
		if ( ! e.target.closest( '.tsl-s-wall__bar, .tsl-s-wall__grid > *, button, a, input, select, textarea, label, [contenteditable]' ) ) {
			letGo();
		}
	} );
	document.addEventListener( 'keydown', ( e ) => {
		if ( e.key !== 'Escape' || e.defaultPrevented || e.isComposing || e.target.closest( 'input, select, textarea, [contenteditable], dialog, [role=menu]' ) || document.querySelector( 'dialog[open]' ) || [ ...document.querySelectorAll( '.tsl-editor [role=menu], .tsl-s-menu__actions' ) ].some( ( m ) => m.getClientRects().length ) ) {
			return;
		}
		if ( letGo() ) {
			e.preventDefault();
		} else if ( S.wall && ! S.many && openStack() ) {
			e.preventDefault();
			setStack( '' );
		}
	} );
	// In Media, the preview for a moment: one button back to the photos.
	const peekBack = h( 'button', { type: 'button', class: 'tsl-s-btn tsl-s-btn--main tsl-s-peekback', hidden: true, onclick: () => setWall( true ) }, icon( 'photos' ), t( 'Back to the items' ) );
	stage.append( peekBack );
	const calm = window.matchMedia( '(prefers-reduced-motion: reduce)' );
	const wallSize = () => {
		let size = '';
		try {
			size = localStorage.getItem( WALL ) || '';
		} catch ( e ) {}
		return WALLS[ size ] ? size : 'm';
	};
	/* Stacks: items that go together, as the pages of a PDF of an add-on (X.stacks). On the wall each is one tile,
	   known by its first item; what is done to the tile is done to all. It opens, and the wall shows only its items. */
	let folds = new Map(); // item → its stack, as the wall was last drawn
	const stacks = () => ( X.stacks ? X.stacks() : [] );
	const stackOf = ( key ) => stacks().find( ( s ) => s.keys.includes( key ) );
	const openStack = () => ( S.stack && stacks().find( ( s ) => s.id === S.stack ) ) || null;
	function foldMap() {
		const open = openStack();
		return new Map( stacks().filter( ( s ) => ! open || s.id !== open.id ).flatMap( ( s ) => s.keys.map( ( k ) => [ k, s ] ) ) );
	}
	const tops = ( keys, map ) => [ ...new Set( keys.map( ( k ) => ( map.has( k ) ? map.get( k ).keys[ 0 ] : k ) ) ) ];
	/** The items of these tiles. In the preview an item is only itself. */
	function whole( keys ) {
		const map = S.wall ? foldMap() : new Map();
		return [ ...new Set( [ ...keys ].flatMap( ( k ) => ( map.has( k ) ? map.get( k ).keys : [ k ] ) ) ) ];
	}
	const tileOf = ( key ) => wall.querySelector( '.tsl-s-wall__grid [data-id="' + key + '"]' );
	let closedAt = 0; // how far the wall was scrolled before a stack was opened
	/** Opens a stack, or closes the open one: its items come out of its tile, and go back in it. */
	function setStack( id ) {
		const was = openStack();
		const to = stacks().find( ( s ) => s.id === id );
		if ( ! S.wall || ( ! was && ! to ) || ( was && to && was.id === to.id ) ) {
			return;
		}
		const cover = to && tileOf( to.keys[ 0 ] );
		const start = cover ? cover.getBoundingClientRect() : null;
		const ghosts = [];
		if ( was && ! to && ! calm.matches ) {
			const space = wall.getBoundingClientRect();
			[ ...wall.querySelectorAll( '.tsl-s-wall__grid .tsl-s-thumb' ) ].map( ( el ) => [ el, el.getBoundingClientRect() ] ).filter( ( [ , r ] ) => r.bottom > space.top && r.top < space.bottom ).slice( 0, 30 ).forEach( ( [ el, r ] ) => {
				const ghost = el.cloneNode( true );
				ghost.className = 'tsl-s-thumb is-inside tsl-s-wall__ghost is-back';
				ghost.removeAttribute( 'data-id' );
				ghost.setAttribute( 'aria-hidden', 'true' );
				ghost.tabIndex = -1;
				Object.assign( ghost.style, { width: r.width + 'px', height: r.height + 'px', left: r.left + 'px', top: r.top + 'px' } );
				ghosts.push( [ ghost, r ] );
			} );
		}
		if ( to && ! was ) {
			closedAt = wall.scrollTop;
		}
		S.stack = to ? to.id : '';
		S.pick = '';
		S.many = null;
		S.writing = false;
		S.paint = '';
		S.wallFind = '';
		S.wallShow = 'all';
		wallSign = '';
		refresh( true );
		wall.scrollTop = to ? 0 : closedAt;
		const tile = to ? wall.querySelector( '.tsl-s-wall__grid .tsl-s-thumb' ) : tileOf( was.keys[ 0 ] );
		if ( tile ) {
			tile.focus( { preventScroll: true } );
		}
		speak( to ? to.name : t( 'Back to the items' ) );
		if ( calm.matches ) {
			return;
		}
		const easing = 'cubic-bezier(0.2, 0.7, 0.2, 1)';
		if ( start ) {
			wall.querySelectorAll( '.tsl-s-wall__grid .tsl-s-thumb' ).forEach( ( el, i ) => {
				const r = el.getBoundingClientRect();
				if ( r.width && r.top < window.innerHeight ) {
					el.animate( [ { transform: 'translate(' + ( start.left + start.width / 2 - r.left - r.width / 2 ) + 'px,' + ( start.top + start.height / 2 - r.top - r.height / 2 ) + 'px) scale(0.6)', opacity: 0 }, { opacity: 1, offset: 0.5 }, { transform: 'none', opacity: 1 } ], { duration: 380, delay: Math.min( i, 14 ) * 14, easing, fill: 'backwards' } );
				}
			} );
		} else if ( ghosts.length && tile ) {
			const end = tile.getBoundingClientRect();
			const grid = wall.querySelector( '.tsl-s-wall__grid, .tsl-s-wall__bands' );
			grid.animate( [ { opacity: 0 }, { opacity: 1 } ], { duration: 280, easing: 'ease-out' } );
			ghosts.reverse().forEach( ( [ ghost, r ] ) => {
				document.body.append( ghost );
				const gone = () => ghost.remove();
				ghost.animate( [ { transform: 'none', opacity: 1 }, { opacity: 1, offset: 0.5 }, { transform: 'translate(' + ( end.left + end.width / 2 - r.left - r.width / 2 ) + 'px,' + ( end.top + end.height / 2 - r.top - r.height / 2 ) + 'px) scale(0.6)', opacity: 0 } ], { duration: 320, easing, fill: 'forwards' } ).finished.then( gone, gone );
			} );
		}
	}
	const noDescription = ( key ) => !! idOf( key ) && ! ( S.photos[ idOf( key ) ] || {} ).alt;
	/** What the wall shows now: the photos that pass the filter and the search. */
	function wallKeys() {
		const words = plain( S.wallFind.trim() );
		const open = openStack();
		folds = foldMap();
		return tops( ( open ? open.keys : itemKeys() ).filter( ( key ) => {
			if ( S.wallShow === 'missing' && ! noDescription( key ) ) {
				return false;
			}
			if ( S.wallShow === 'hidden' && ! isHidden( key ) ) {
				return false;
			}
			if ( ! [ 'all', 'missing', 'hidden' ].includes( S.wallShow ) && ! tagsOf( key ).includes( S.wallShow ) ) {
				return false;
			}
			if ( ! words ) {
				return true;
			}
			const p = S.photos[ idOf( key ) ] || {};
			const m = fileOf( key ) || {};
			const x = textOf( key ) || {};
			return plain( [ nameOf( key ), ( folds.get( key ) || {} ).name, p.title, p.alt, p.caption, m.caption, m.url, x.title, x.text ].filter( Boolean ).join( ' ' ) ).includes( words );
		} ), folds );
	}
	/** The Media tab shows the photos in the large space: a gallery of one's own, not an album or one that fills itself. */
	const wallOn = () => ! HOME && S.tab === 'items' && ! S.peek && S.data.kind !== 'album' && ! fillsItself();
	/** The photos in the large space (on), or the preview for a moment (off). */
	function setWall( on ) {
		if ( on ) {
			S.tab = 'items';
			showRail( true );
		}
		S.peek = ! on;
		wallSign = '';
		refresh( true );
		if ( on ) {
			const first = wall.querySelector( '.tsl-s-thumb[aria-pressed="true"]' ) || wall.querySelector( '.tsl-s-thumb' ) || wall.querySelector( 'button' );
			if ( first ) {
				first.focus( { preventScroll: true } );
			}
		} else {
			fit();
		}
	}
	/** A tile is pressed when it is chosen: one, several, or those of the category being chosen. */
	const wallPressed = ( key ) => ( S.many ? S.many.has( key ) : S.paint ? tagsOf( key ).includes( S.paint ) : S.pick === key || ( !! folds.get( key ) && folds.get( key ) === folds.get( S.pick ) ) );
	/** One tile of the wall. */
	function wallTile( key, i ) {
		const stack = folds.get( key );
		if ( stack ) {
			return h( 'button', {
				type: 'button', class: 'tsl-s-thumb is-stack' + ( stack.keys.every( isHidden ) ? ' is-hidden' : '' ), 'data-id': key, 'data-i': i, draggable: 'false',
				'aria-pressed': String( wallPressed( key ) ), 'aria-label': stack.label, title: stack.keys.every( isHidden ) ? t( 'Hidden from the site' ) : null,
			}, ...stack.tile() );
		}
		const m = fileOf( key );
		const x = textOf( key );
		const p = x ? { thumb: '' } : m ? { thumb: m.poster ? ( S.photos[ m.poster ] || {} ).thumb || '' : ( X.still && X.still( m.url ) ) || '' } : S.photos[ idOf( key ) ] || { thumb: '' };
		// An uploaded video without a cover shows its first frame, as the player beside it does: no file is made.
		const frame = m && ! p.thumb && isFile( m ) && m.url;
		const noimg = () => h( 'span', { class: 'tsl-s-noimg' }, icon( m ? ( isAudio( m.url ) ? 'audio' : 'video' ) : 'photos' ) );
		const on = wallPressed( key );
		const open = openStack();
		const page = open ? open.keys.indexOf( key ) + 1 : 0; // in an open stack: whole, with its number
		return h( 'button', {
			type: 'button', class: 'tsl-s-thumb' + ( m ? ' is-media' : '' ) + ( x ? ' is-text' : '' ) + ( page ? ' is-inside' : '' ) + ( isHidden( key ) ? ' is-hidden' : '' ), 'data-id': key, 'data-i': i, draggable: 'false',
			'aria-pressed': String( on ), 'aria-label': x ? i + 1 + '. ' + nameOf( key ) : t( 'Photo %1$d: %2$s', i + 1, nameOf( key ) ), title: isHidden( key ) ? t( 'Hidden from the site' ) : null,
		}, x ? h( 'span', { class: 'tsl-s-letters', 'aria-hidden': 'true', style: x.bg ? 'background:' + x.bg + ';color:' + ( x.ink || ( contrast( x.bg, '#111111' ) < 4.5 ? '#ffffff' : '#111111' ) ) : '', text: ( x.title || x.text ).trim().slice( 0, 24 ) } )
			: p.thumb ? h( 'img', { src: ( page && p.medium ) || p.thumb, alt: '', loading: 'lazy', draggable: 'false' } )
			: frame ? h( 'video', { src: frame.split( '#' )[ 0 ] + '#t=0.1', preload: 'metadata', muted: true, playsinline: true, tabindex: '-1', 'aria-hidden': 'true', draggable: 'false', onerror: ( e ) => e.target.replaceWith( noimg() ) } )
			: noimg(),
		// With a cover, a video or audio looks like a photo: a small sign in its corner says what it is.
		m && ( p.thumb || frame ) ? h( 'span', { class: 'tsl-s-kind', 'aria-hidden': 'true' }, icon( isAudio( m.url ) ? 'audio' : 'play' ) ) : null,
		// What an add-on knows of it.
		...( X.badge ? X.badge( key ) : [] ),
		// Its name: always on a video or audio (Audio, Video, YouTube look alike), under the mouse on a photo.
		page ? h( 'span', { class: 'tsl-s-pageno', 'aria-hidden': 'true', text: page } ) : x ? null : tileName( m, p ) );
	}
	/** The name of a tile of the wall: the caption, else the file's name; for YouTube and the like, the site. */
	function tileName( m, p ) {
		const site = m && ( m.url.match( /(youtube|youtu\.be|vimeo|dailymotion|dai\.ly|tiktok)/i ) || [] )[ 1 ];
		const file = ( ( m ? m.url : p.file || '' ).split( /[?#]/ )[ 0 ].split( '/' ).pop() || '' );
		const words = m ? m.caption || ( site ? { youtube: 'YouTube', 'youtu.be': 'YouTube', vimeo: 'Vimeo', dailymotion: 'Dailymotion', 'dai.ly': 'Dailymotion', tiktok: 'TikTok' }[ site.toLowerCase() ] : decodeURIComponent( file ) ) : p.title || p.caption || '';
		return words ? h( 'span', { class: 'tsl-s-tilename' + ( m ? ' is-shown' : '' ), 'aria-hidden': 'true', text: words } ) : null;
	}
	/** The media library: photos, and with an add-on videos and audio too, in the order chosen. */
	function fromLibrary() {
		library( { title: t( 'Choose the photos' ), multiple: 'add', library: { type: [ 'image', 'video', 'audio' ] } }, take );
	}
	/** What was chosen in the media library goes in, in that order: what is in already is not added twice. */
	async function take( list ) {
		const photos = list.filter( ( a ) => a.type === 'image' );
		if ( photos.length ) {
			const ids = ( await usable( photos ) ).map( know );
			insert( ids );
			lighten( ids );
		}
		const media = list.filter( ( a ) => ( a.type === 'video' || a.type === 'audio' ) && ! fileItems().some( ( v ) => v.url === a.url ) );
		media.forEach( ( a ) => addMedia( { url: a.url, caption: a.caption || a.title || '', w: a.width || 0, h: a.height || 0 }, true ) );
		return photos.length + media.length;
	}
	/** Files chosen in Media of WordPress, with "Add to Taselo Gallery" (ids): they go in this gallery. */
	async function fromMedia( text ) {
		const ids = [ ...new Set( String( text ).split( ',' ).map( Number ).filter( ( n ) => n > 0 ) ) ].slice( 0, 500 );
		if ( ! window.wp.media && document.readyState !== 'complete' ) {
			await new Promise( ( done ) => window.addEventListener( 'load', done, { once: true } ) ); // the media library comes after the panel
		}
		if ( ! ids.length || S.data.kind === 'album' || ! window.wp.media ) {
			return;
		}
		const wait = job( t( 'Loading…' ), { delay: 300 } );
		try {
			const found = window.wp.media.query( { post__in: ids, posts_per_page: ids.length, orderby: 'post__in', order: 'ASC' } );
			await found.more();
			const list = found.toJSON().sort( ( a, b ) => ids.indexOf( a.id ) - ids.indexOf( b.id ) );
			const before = S.data.items.length;
			await take( list );
			const added = S.data.items.length - before;
			S.tab = 'items';
			refresh( true );
			toast( added ? t( 'Files added: %d', added ) : t( 'These files are in this gallery already.' ) );
		} catch ( e ) {
			fail( e );
		}
		wait.end();
	}
	/** The menu of Add: under its button, at its start, wherever the photos are scrolled. */
	function placeMenu( button ) {
		const box = wall.querySelector( '.tsl-s-menu__actions' );
		if ( ! box ) {
			return;
		}
		const b = button.getBoundingClientRect();
		const p = wall.getBoundingClientRect();
		box.style.insetInline = 'auto';
		box.style.left = b.left - p.left + 'px';
		box.style.top = b.bottom - p.top + wall.scrollTop + 6 + 'px';
	}
	/** A YouTube or Vimeo link (with an add-on, the address of a file too). */
	function askLink() {
		const field = h( 'input', { type: 'url', inputmode: 'url', class: 'tsl-s-input', required: true, placeholder: 'https://youtube.com/watch?v=…', 'aria-label': t( 'Video link' ) } );
		ask( t( 'Video link' ), [ h( 'div', { class: 'tsl-s-field' }, field, h( 'p', { class: 'tsl-s-help', text: t( 'YouTube, Vimeo, Dailymotion or TikTok. The cover comes from there once, and stays on your site.' ) } ) ) ], () => {
			const url = field.value.trim();
			// A video of those sites, a video or audio file, or what an add-on takes.
			if ( url && ! isRemote( url ) && ! /\.(mp4|m4v|webm|mov|ogv|mp3|m4a|aac|ogg|oga|wav|flac|opus)(\?|#|$)/i.test( url ) && ! ( X.takesLink && X.takesLink( url ) ) ) {
				toast( t( 'Write the link of a YouTube, Vimeo, Dailymotion or TikTok video, or of a video or audio file.' ) );
			} else if ( url ) {
				addMedia( { url: /^https?:/i.test( url ) || url[ 0 ] === '/' ? url : 'https://' + url } );
			}
		}, t( 'Add' ) );
		field.focus();
	}
	/** The wall is drawn again only when what it shows has changed; otherwise only what is chosen. */
	function drawWall() {
		const was = S.wall;
		S.wall = wallOn();
		if ( was && ! S.wall ) {
			requestAnimationFrame( fit );
		}
		stage.classList.toggle( 'is-wall', S.wall );
		peekBack.hidden = ! ( S.peek && S.tab === 'items' );
		// On a narrow screen the wall takes the whole space, and the details of a photo come up over it.
		root.classList.toggle( 'is-wall', S.wall );
		root.classList.toggle( 'has-sheet', S.wall && !! ( S.pick || ( S.many && S.writing ) ) );
		wall.hidden = ! S.wall;
		if ( ! S.wall ) {
			return;
		}
		const keys = wallKeys();
		const open = openStack();
		const sign = [ keys.join(), S.stack, open ? open.keys.join() : '', stacks().map( ( s ) => s.id + s.name + s.keys.length ).join(), S.wallShow, S.paint, fileItems().map( ( v ) => v.poster ).join(), Object.keys( S.photos ).length, S.data.categories.map( ( c ) => c.id + c.name ).join(), ( S.data.hidden || [] ).join(), S.many ? 'many' + S.many.size + ( S.writing ? 'w' : '' ) : '', itemKeys().filter( noDescription ).length, S.coming.length, X.badges ? X.badges() : '', groupsOn() ? 'g' + JSON.stringify( S.data.tagged ) : '' ].join( '|' );
		if ( sign === wallSign ) {
			wall.querySelectorAll( '.tsl-s-thumb:not(.is-coming)' ).forEach( ( b ) => b.setAttribute( 'aria-pressed', String( wallPressed( b.dataset.id ) ) ) );
			return;
		}
		wallSign = sign;
		const focused = wall.contains( document.activeElement ) ? ( document.activeElement.dataset.id || document.activeElement.dataset.tool || '' ) : '';
		const at = wall.scrollTop;
		const all = S.data.items.length;
		const missing = itemKeys().filter( noDescription ).length;
		const hidden = ( S.data.hidden || [] ).length;
		const chip = ( value, label ) => h( 'button', { type: 'button', class: 'tsl-s-chip', 'data-tool': 'show-' + value, 'aria-pressed': String( S.wallShow === value ), onclick: () => {
			S.wallShow = S.wallShow === value && value !== 'all' ? 'all' : value;
			drawWall();
		} }, label );
		const find = h( 'input', { type: 'search', class: 'tsl-s-input', 'data-tool': 'wall-find', placeholder: t( 'Search the photos' ), 'aria-label': t( 'Search the photos' ), value: S.wallFind, oninput: ( e ) => {
			S.wallFind = e.target.value;
			clearTimeout( find.timer );
			find.timer = setTimeout( drawWall, 150 );
		} } );
		const size = wallSize();
		const sizes = h( 'div', { class: 'tsl-s-seg tsl-s-sizes', role: 'group', 'aria-label': t( 'Size of the items' ) }, [ [ 'l', 2, t( 'Large' ) ], [ 'm', 3, t( 'Medium' ) ], [ 's', 4, t( 'Small' ) ] ].map( ( [ key, n, words ] ) => h( 'button', { type: 'button', 'data-size': key, title: words, 'aria-label': words, 'aria-pressed': String( key === size ), onclick: () => {
			try {
				localStorage.setItem( WALL, key );
			} catch ( e ) {}
			grid.style.setProperty( '--w', WALLS[ key ] + 'px' );
			sizes.querySelectorAll( 'button' ).forEach( ( b ) => b.setAttribute( 'aria-pressed', String( b.dataset.size === key ) ) );
		} }, squaresIcon( n ) ) ) );
		const order = itemKeys();
		const grouped = groupsOn() && ! open;
		const W = groupWords();
		const cats = S.data.categories;
		if ( grouped && cats.some( ( c ) => c.id === S.wallShow ) ) {
			S.wallShow = 'all';
		}
		let grid;
		if ( grouped ) {
			// A band for each group, then a place for a new one, then the items in none.
			const inBand = ( id ) => keys.filter( ( k ) => ( id === '-' ? ! tagsOf( k ).some( ( x ) => cats.some( ( c ) => c.id === x ) ) : tagsOf( k ).includes( id ) ) );
			const bandGrid = ( ks, more ) => h( 'div', { class: 'tsl-s-wall__grid tsl-s-band__grid' }, ks.map( ( key ) => wallTile( key, order.indexOf( key ) ) ), ks.length || ( more && more.length ) ? null : h( 'p', { class: 'tsl-s-band__empty', text: t( 'Drag items here.' ) } ), ...( more || [] ) );
			const shift = ( i, by ) => {
				change( () => cats.splice( i + by, 0, cats.splice( i, 1 )[ 0 ] ) );
				refresh( true );
			};
			const loose = inBand( '-' );
			grid = h( 'div', { class: 'tsl-s-wall__bands', role: 'group', 'aria-label': W.many, style: '--w:' + WALLS[ size ] + 'px' },
				cats.map( ( c, i ) => {
					const ks = inBand( c.id );
					return h( 'section', { class: 'tsl-s-band', 'data-band': c.id },
						h( 'div', { class: 'tsl-s-band__head' },
							h( 'input', { class: 'tsl-s-input tsl-s-band__name', type: 'text', maxlength: 40, value: c.name, 'data-tool': 'band-' + c.id, 'aria-label': t( 'Name' ) + ': ' + c.name, onkeydown: ( e ) => e.key === 'Enter' && e.target.blur(), onchange: ( e ) => {
								const name = e.target.value.trim();
								if ( name ) {
									change( () => ( c.name = name ) );
									refresh( true );
								} else {
									e.target.value = c.name;
								}
							} } ),
							h( 'span', { class: 'tsl-s-band__count', text: String( ks.length ) } ),
							iconBtn( t( 'Move up' ) + ': ' + c.name, 'up', { disabled: i === 0, onclick: () => shift( i, -1 ) } ),
							iconBtn( t( 'Move down' ) + ': ' + c.name, 'down', { disabled: i === cats.length - 1, onclick: () => shift( i, 1 ) } ),
							iconBtn( t( 'Remove' ) + ': ' + c.name, 'trash', { title: t( 'Its items stay in the gallery.' ), onclick: () => removeCategory( c.id ) } )
						),
						bandGrid( ks )
					);
				} ),
				h( 'button', { type: 'button', class: 'tsl-s-band tsl-s-band--new', 'data-band': '+', 'data-tool': 'band-new', onclick: () => groupMove( [], '', '+' ) }, icon( 'plus' ), h( 'b', { text: W.new } ), h( 'span', { text: t( 'Drag items here to start a new one, or click.' ) } ) ),
				h( 'section', { class: 'tsl-s-band tsl-s-band--none', 'data-band': '-' },
					h( 'div', { class: 'tsl-s-band__head' }, h( 'b', { class: 'tsl-s-band__title', text: W.none } ), h( 'span', { class: 'tsl-s-band__count', text: String( loose.length ) } ) ),
					bandGrid( loose, comingThumbs() )
				)
			);
		} else {
			grid = h( 'div', { class: 'tsl-s-wall__grid', role: 'group', 'aria-label': t( 'Photos' ), style: '--w:' + WALLS[ size ] + 'px' }, keys.map( ( key ) => wallTile( key, order.indexOf( key ) ) ) );
			grid.append( ...comingThumbs() );
		}
		const chosen = ( e ) => {
			const list = [ ...e.target.files ];
			e.target.value = '';
			if ( list.length ) {
				upload( list );
			}
		};
		const files = h( 'input', { type: 'file', multiple: true, hidden: true, accept: 'image/*,video/*,audio/*' + ( X.accept || '' ) + ',.zip,.tar,.tgz,.gz,application/zip,application/x-tar,application/gzip', onchange: chosen } );
		const folderIn = h( 'input', { type: 'file', multiple: true, hidden: true, onchange: chosen } );
		folderIn.webkitdirectory = true;
		const fromComputer = () => files.click();
		const fromFolder = () => folderIn.click();
		// One button to add, with where it comes from.
		const addBtn = btn( h( 'span', { text: t( 'Add' ) } ), { class: 'tsl-s-btn tsl-s-btn--main tsl-s-wall__add', 'data-tool': 'wall-add', 'aria-haspopup': 'menu', 'aria-expanded': 'false', onclick: () => ( P.acting && P.acting.button === addBtn ? closeActions( true ) : menuOf( wall, wall, addBtn, t( 'Add' ), [
			( D.hasPhotos || ! isEmpty() ) && [ t( 'Your photos' ), 'photos', yours ], // the photos of this gallery are among them
			D.canUpload && [ t( 'Upload from your computer' ), 'plus', fromComputer ],
			D.canUpload && 'webkitdirectory' in folderIn && [ t( 'Upload a folder' ), 'folder', fromFolder ],
			[ t( 'From the media library' ), 'folder', fromLibrary ],
			...( X.adds ? X.adds() : [] ),
			[ t( 'Video link' ), 'video', askLink ],
			[ t( 'A text' ), 'text', addText ],
		] ) || placeMenu( addBtn ) ) }, 'plus' );
		addBtn.append( icon( 'down' ) );
		const tiles = open ? open.keys.length : tops( itemKeys(), folds ).length;
		const count = keys.length === tiles ? t( 'Items: %d', tiles ) : t( '%1$d of %2$d', keys.length, tiles );
		const writeAll = S.wallShow === 'missing' && missing > 1 && ! S.many ? btn( t( 'Write them all' ), { class: 'tsl-s-btn tsl-s-wall__write', onclick: () => {
			S.many = new Set( itemKeys().filter( noDescription ) );
			S.writing = true;
			S.pick = '';
			refresh( true );
		} }, 'text' ) : null;
		const bar = h( 'div', { class: 'tsl-s-wall__bar' },
			h( 'div', { class: 'tsl-s-wall__row' },
				open ? btn( h( 'span', { text: t( 'Back to the items' ) } ), { class: 'tsl-s-btn tsl-s-wall__out', 'data-tool': 'wall-out', onclick: () => setStack( '' ) }, 'left' ) : addBtn,
				open ? h( 'b', { class: 'tsl-s-wall__stack', text: open.name } ) : h( 'label', { class: 'tsl-s-wall__find' }, icon( 'search' ), find ),
				h( 'span', { class: 'tsl-s-wall__tools' },
					sizes,
					S.many || ! all || open ? null : btn( [ h( 'span', { text: W.many } ), cats.length ? h( 'b', { class: 'tsl-s-wall__groupsn', text: String( cats.length ) } ) : null ], { class: 'tsl-s-btn tsl-s-wall__groups', 'data-tool': 'wall-groups', 'aria-pressed': String( grouped ), title: t( 'Drag the items where they go; with Alt held they stay where they were too.' ), onclick: () => {
						setGroups( ! grouped );
						wallSign = '';
						drawWall();
					} }, 'folder' ),
					S.many ? null : btn( t( 'Select' ), { class: 'tsl-s-btn tsl-s-btn--quiet', 'data-tool': 'wall-select', onclick: () => {
						S.many = new Set();
						S.writing = false;
						S.pick = '';
						S.paint = '';
						refresh( true );
					} } ),
					btn( h( 'span', { text: t( 'Preview' ) } ), { class: 'tsl-s-btn tsl-s-btn--quiet tsl-s-wall__peek', title: t( 'See the gallery as on the site' ), 'data-tool': 'wall-peek', onclick: () => setWall( false ) }, 'eye' )
				)
			),
			open ? null : h( 'div', { class: 'tsl-s-wall__row tsl-s-wall__row--second' },
				h( 'b', { class: 'tsl-s-wall__count', text: count } ),
				h( 'div', { class: 'tsl-s-wall__chips', role: 'group', 'aria-label': t( 'Show' ) },
					missing || hidden || ( S.data.categories.length && ! grouped ) ? chip( 'all', t( 'All' ) ) : null,
					missing ? chip( 'missing', t( 'Without description: %d', missing ) ) : null,
					hidden ? chip( 'hidden', t( 'Hidden: %d', hidden ) ) : null,
					grouped ? null : S.data.categories.map( ( c ) => chip( c.id, c.name ) )
				),
				grouped ? h( 'span', { class: 'tsl-s-help tsl-s-wall__hint', text: t( 'Drag the items where they go; with Alt held they stay where they were too.' ) } ) : null,
				writeAll
			)
		);
		const empty = keys.length || S.coming.length ? null : all ? h( 'p', { class: 'tsl-s-wall__none', text: t( 'No photo matches.' ) } ) : h( 'div', { class: 'tsl-s-wall__start' },
			h( 'span', { class: 'tsl-s-wall__icon' }, icon( 'photos' ) ),
			h( 'h3', { text: t( 'Add photos, videos and audio' ) } ),
			h( 'p', { text: D.canUpload ? t( 'Drop them here, or choose where they come from.' ) : t( 'Choose them from the media library.' ) } ),
			h( 'div', { class: 'tsl-s-wall__startbtns' },
				D.canUpload ? btn( t( 'Upload from your computer' ), { class: 'tsl-s-btn tsl-s-btn--main', 'data-tool': 'wall-upload', onclick: fromComputer }, 'plus' ) : null,
				// On a new site Your photos would open empty: the media library is the other way in.
				D.hasPhotos ? btn( t( 'Your photos' ), { 'data-tool': 'wall-yours', onclick: yours }, 'photos' ) : btn( t( 'From the media library' ), { 'data-tool': 'wall-library', onclick: fromLibrary }, 'photos' )
			),
			h( 'div', { class: 'tsl-s-wall__more' },
				D.canUpload && 'webkitdirectory' in folderIn ? btn( t( 'Upload a folder' ), { class: 'tsl-s-link', 'data-tool': 'wall-folder', onclick: fromFolder }, 'folder' ) : null,
				D.hasPhotos ? btn( t( 'From the media library' ), { class: 'tsl-s-link', 'data-tool': 'wall-library', onclick: fromLibrary }, 'photos' ) : null,
				...( X.adds ? X.adds() : [] ).map( ( [ label, icon2, act ] ) => btn( label, { class: 'tsl-s-link', onclick: act }, icon2 ) ),
				btn( t( 'Video link' ), { class: 'tsl-s-link', onclick: askLink }, 'video' ),
				btn( t( 'A text' ), { class: 'tsl-s-link', onclick: addText }, 'text' ),
				// A new site: its galleries may come from another one.
				D.canUpload && ! galleries.some( ( g ) => ! g.blank && g.id !== D.collection ) ? btn( t( 'Galleries from another site' ), { class: 'tsl-s-link', onclick: importFile }, 'import' ) : null
			)
		);
		wall.replaceChildren( all || S.coming.length ? bar : '', empty && ! all ? '' : grid, empty || '', files, folderIn, S.many ? manyBar( keys ) : '' );
		wallHands( grid, keys );
		wall.scrollTop = at;
		if ( focused ) {
			const again = wall.querySelector( '[data-id="' + focused + '"], [data-tool="' + focused + '"]' );
			if ( again ) {
				again.focus( { preventScroll: true } );
			}
		}
	}
	const squaresIcon = ( n ) => {
		const art = document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
		art.setAttribute( 'viewBox', '0 0 16 16' );
		art.setAttribute( 'aria-hidden', 'true' );
		const size = 16 / n;
		let all = '';
		for ( let y = 0; y < n; y++ ) {
			for ( let x = 0; x < n; x++ ) {
				all += '<rect x="' + ( x * size + 0.6 ) + '" y="' + ( y * size + 0.6 ) + '" width="' + ( size - 1.2 ) + '" height="' + ( size - 1.2 ) + '" rx="' + ( n > 2 ? 0.6 : 1 ) + '"/>';
			}
		}
		art.innerHTML = all;
		return art;
	};
	/** Where the photos of a list go once one or more were carried to a new place. */
	function placeKeys( group, before, after ) {
		change( () => {
			const rest = itemKeys().filter( ( k ) => ! group.includes( k ) );
			const past2 = after && after !== before ? whole( [ after ] ).pop() : ''; // after a stack: after its last
			let at = before ? rest.indexOf( before ) : -1;
			if ( at < 0 ) {
				at = past2 ? rest.indexOf( past2 ) + 1 : after ? rest.indexOf( after ) + 1 : rest.length;
			}
			rest.splice( at, 0, ...group );
			setOrder( rest );
			S.data.order = 'manual';
		}, 'move' );
	}
	/** The hands on the wall: a click chooses, a drag carries (the others make room), a rectangle chooses many. */
	function wallHands( grid, keys ) {
		const bands = grid.classList.contains( 'tsl-s-wall__bands' ); // the groups: a drag puts items in another group
		const tiles = () => [ ...grid.querySelectorAll( '.tsl-s-thumb:not(.is-coming)' ) ];
		const columns = () => getComputedStyle( grid ).gridTemplateColumns.split( ' ' ).length;
		let carried = false;
		const pickOne = ( key, e ) => {
			const i = keys.indexOf( key );
			if ( S.paint && ! S.many ) {
				tag( key, S.paint, ! tagsOf( key ).includes( S.paint ) );
				drawWall();
				return;
			}
			if ( S.many || e.shiftKey || e.metaKey || e.ctrlKey ) {
				const from = S.last === undefined || keys.indexOf( S.last ) < 0 ? i : keys.indexOf( S.last );
				if ( ! S.many ) {
					S.many = new Set( S.pick ? [ S.pick ] : [] );
					S.writing = false;
				}
				if ( e.shiftKey ) {
					keys.slice( Math.min( from, i ), Math.max( from, i ) + 1 ).forEach( ( k ) => S.many.add( k ) );
				} else if ( ! S.many.delete( key ) ) {
					S.many.add( key );
				}
				S.last = key;
				S.pick = '';
				refresh( true );
			} else {
				S.last = key;
				choose( S.pick === key ? '' : key );
			}
			const again = wall.querySelector( '[data-id="' + key + '"]' );
			if ( again ) {
				again.focus( { preventScroll: true } );
			}
		};
		grid.addEventListener( 'click', ( e ) => {
			const b = e.target.closest( '.tsl-s-thumb:not(.is-coming)' );
			if ( ! b || carried ) {
				carried = false;
				return;
			}
			// Two clicks on a stack open it.
			if ( e.detail > 1 && folds.get( b.dataset.id ) && ! S.many && ! S.paint ) {
				setStack( folds.get( b.dataset.id ).id );
				return;
			}
			pickOne( b.dataset.id, e );
		} );
		grid.addEventListener( 'keydown', ( e ) => {
			const b = e.target.closest( '.tsl-s-thumb:not(.is-coming)' );
			if ( ! b ) {
				return;
			}
			const key = b.dataset.id;
			const rtl = document.dir === 'rtl' ? -1 : 1;
			const by = { ArrowLeft: -rtl, ArrowRight: rtl, ArrowUp: -columns(), ArrowDown: columns() }[ e.key ];
			if ( by ) {
				e.preventDefault();
				if ( e.altKey && S.wallShow === 'all' && ! S.wallFind && ! bands ) {
					step( key, Math.sign( by ) );
					refresh( true );
					const again = wall.querySelector( '[data-id="' + key + '"]' );
					if ( again ) {
						again.focus();
					}
					return;
				}
				const list = tiles();
				const next = list[ list.indexOf( b ) + by ];
				if ( next ) {
					next.focus();
					next.scrollIntoView( { block: 'nearest' } );
				}
			} else if ( e.key === ' ' ) {
				e.preventDefault();
				pickOne( key, { metaKey: true } );
			} else if ( e.key === 'Enter' ) {
				e.preventDefault();
				if ( folds.get( key ) ) {
					setStack( folds.get( key ).id );
					return;
				}
				choose( key, true );
				const field = rail.querySelector( '.tsl-s-photo textarea, .tsl-s-photo input' );
				if ( field ) {
					field.focus();
				}
			} else if ( e.key === 'Escape' && S.many ) {
				e.preventDefault();
				S.many = null;
				refresh( true );
			} else if ( e.key === 'Delete' || e.key === 'Backspace' ) {
				e.preventDefault();
				S.many && S.many.size ? removeMany() : remove( key );
			}
		} );

		/* Carrying photos: they follow the hand, the others slide to make room. */
		let press = null;
		let hold = 0;
		const slide = ( change2 ) => {
			const list = tiles();
			const before = new Map( list.map( ( el ) => [ el, el.getBoundingClientRect() ] ) );
			change2();
			if ( calm.matches ) {
				return;
			}
			list.forEach( ( el ) => {
				const a = before.get( el );
				const b = el.getBoundingClientRect();
				if ( a && ( a.left !== b.left || a.top !== b.top ) && ! el.classList.contains( 'is-place' ) ) {
					el.animate( [ { transform: 'translate(' + ( a.left - b.left ) + 'px,' + ( a.top - b.top ) + 'px)' }, { transform: 'none' } ], { duration: 200, easing: 'cubic-bezier(0.2, 0.7, 0.2, 1)' } );
				}
			} );
		};
		const begin = () => {
			const key = press.el.dataset.id;
			const group = S.many && S.many.has( key ) ? itemKeys().filter( ( k ) => S.many.has( k ) && keys.includes( k ) ) : [ key ];
			const box = press.el.getBoundingClientRect();
			const ghost = press.el.cloneNode( true );
			ghost.className = 'tsl-s-thumb tsl-s-wall__ghost' + ( press.el.classList.contains( 'is-stack' ) ? ' is-stack' : press.el.classList.contains( 'is-inside' ) ? ' is-inside' : '' );
			ghost.removeAttribute( 'data-id' );
			Object.assign( ghost.style, { width: box.width + 'px', height: box.height + 'px', left: box.left + 'px', top: box.top + 'px' } );
			if ( group.length > 1 ) {
				ghost.append( h( 'span', { class: 'tsl-s-wall__many', text: String( group.length ) } ) );
			}
			document.body.append( ghost );
			if ( bands ) {
				group.forEach( ( k ) => wall.querySelectorAll( '[data-id="' + k + '"]' ).forEach( ( el ) => el.classList.add( 'is-lifted' ) ) );
				Object.assign( press, { on: true, group, ghost, dx: press.x - box.left, dy: press.y - box.top, start: -1, from: press.el.closest( '.tsl-s-band' ).dataset.band, over: null } );
				document.body.classList.add( 'tsl-s-carrying' );
				return;
			}
			slide( () => {
				group.forEach( ( k ) => k !== key && wall.querySelector( '[data-id="' + k + '"]' ).classList.add( 'is-carried' ) );
				press.el.classList.add( 'is-place' );
			} );
			Object.assign( press, { on: true, group, ghost, dx: press.x - box.left, dy: press.y - box.top, start: tiles().indexOf( press.el ) } );
			document.body.classList.add( 'tsl-s-carrying' );
		};
		const follow = ( x, y ) => {
			press.ghost.style.left = x - press.dx + 'px';
			press.ghost.style.top = y - press.dy + 'px';
			press.lastX = x;
			press.lastY = y;
			const under = document.elementFromPoint( x, y );
			const band = bands && under ? under.closest( '.tsl-s-band' ) : null;
			if ( bands && band !== press.over ) {
				if ( press.over ) {
					press.over.classList.remove( 'is-over' );
				}
				press.over = band;
				if ( band && band.dataset.band !== press.from ) {
					band.classList.add( 'is-over' );
				}
			}
			const over = ! bands && under && under.closest( '.tsl-s-wall__grid .tsl-s-thumb:not(.is-place):not(.is-carried):not(.is-coming)' );
			if ( over ) {
				const r = over.getBoundingClientRect();
				const after = ( x - r.left ) / r.width > 0.5 === ( document.dir !== 'rtl' );
				const target = after ? over.nextSibling : over;
				if ( target !== press.el && target !== press.el.nextSibling ) {
					slide( () => grid.insertBefore( press.el, target ) );
				}
			}
			// Near the top or the bottom of the space, it scrolls.
			const edge = wall.getBoundingClientRect();
			const by = y < edge.top + 60 ? -1 : y > edge.bottom - 60 ? 1 : 0;
			cancelAnimationFrame( press.scroll );
			if ( by ) {
				const go = () => {
					wall.scrollTop += by * 14;
					press.scroll = requestAnimationFrame( go );
				};
				press.scroll = requestAnimationFrame( go );
			}
		};
		const finish = ( keep, copy ) => {
			clearTimeout( hold );
			if ( ! press ) {
				return;
			}
			const p = press;
			press = null;
			if ( ! p.on ) {
				return;
			}
			cancelAnimationFrame( p.scroll );
			document.body.classList.remove( 'tsl-s-carrying' );
			carried = true;
			setTimeout( () => ( carried = false ), 50 );
			const end = p.el.getBoundingClientRect();
			const ghost = p.ghost;
			const gone = () => ghost.remove();
			if ( calm.matches ) {
				gone();
			} else {
				ghost.animate( [ { left: ghost.style.left, top: ghost.style.top }, { left: end.left + 'px', top: end.top + 'px' } ], { duration: 160, easing: 'ease-out' } ).finished.then( gone, gone );
			}
			if ( bands ) {
				wall.querySelectorAll( '.is-lifted, .is-over' ).forEach( ( el ) => el.classList.remove( 'is-lifted', 'is-over' ) );
				if ( keep && p.over && p.over.dataset.band !== p.from ) {
					groupMove( whole( p.group ), p.from, p.over.dataset.band, copy );
					return;
				}
				wallSign = '';
				refresh( true );
				return;
			}
			const list = tiles();
			const moved = keep && list.indexOf( p.el ) !== p.start;
			if ( moved ) {
				const next = list.slice( list.indexOf( p.el ) + 1 ).find( ( el ) => ! el.classList.contains( 'is-carried' ) );
				const prev = list.slice( 0, list.indexOf( p.el ) ).reverse().find( ( el ) => ! el.classList.contains( 'is-carried' ) );
				placeKeys( whole( p.group ), next ? next.dataset.id : '', prev ? prev.dataset.id : '' );
				speak( t( 'Moved' ) );
			}
			wallSign = '';
			refresh( true );
		};
		grid.addEventListener( 'pointerdown', ( e ) => {
			const b = e.target.closest( '.tsl-s-thumb:not(.is-coming)' );
			if ( ! b || e.button !== 0 || S.paint || e.shiftKey || e.metaKey || e.ctrlKey ) {
				return;
			}
			press = { el: b, x: e.clientX, y: e.clientY, id: e.pointerId, touch: e.pointerType === 'touch', on: false };
			if ( press.touch ) {
				// With a finger: hold it, then drag. A quick move scrolls the page instead.
				hold = setTimeout( () => {
					if ( press && ! press.on ) {
						begin();
						if ( navigator.vibrate ) {
							navigator.vibrate( 10 );
						}
					}
				}, 350 );
			}
		} );
		const onMove = ( e ) => {
			if ( ! press || e.pointerId !== press.id ) {
				return;
			}
			if ( ! press.on ) {
				if ( Math.hypot( e.clientX - press.x, e.clientY - press.y ) < 6 ) {
					return;
				}
				if ( press.touch ) {
					finish( false );
					return;
				}
				begin();
			}
			e.preventDefault();
			follow( e.clientX, e.clientY );
		};
		const onUp = ( e ) => press && e.pointerId === press.id && finish( e.type === 'pointerup', e.altKey );
		grid.addEventListener( 'touchmove', ( e ) => press && press.on && e.preventDefault(), { passive: false } );
		window.addEventListener( 'pointermove', onMove );
		window.addEventListener( 'pointerup', onUp );
		window.addEventListener( 'pointercancel', onUp );
		const forget = new MutationObserver( () => {
			if ( ! grid.isConnected ) {
				window.removeEventListener( 'pointermove', onMove );
				window.removeEventListener( 'pointerup', onUp );
				window.removeEventListener( 'pointercancel', onUp );
				forget.disconnect();
			}
		} );
		forget.observe( wall, { childList: true } );

		/* A rectangle drawn with the mouse chooses the photos it touches. */
		wall.onpointerdown = ( e ) => {
			if ( e.button !== 0 || e.pointerType === 'touch' || e.target.closest( '.tsl-s-thumb, .tsl-s-wall__bar, .tsl-s-manybar, button, input, select' ) ) {
				return;
			}
			const origin = wall.getBoundingClientRect();
			const start = { x: e.clientX - origin.left, y: e.clientY - origin.top + wall.scrollTop };
			const base = ( e.shiftKey || e.metaKey || e.ctrlKey ) && S.many ? new Set( S.many ) : new Set();
			const rect = h( 'div', { class: 'tsl-s-lasso', hidden: true } );
			wall.append( rect );
			let hits = new Set();
			let moved = false;
			// Places in the content of the wall, so scrolling while drawing changes nothing.
			const boxes = tiles().map( ( el ) => {
				const r = el.getBoundingClientRect();
				return { el, l: r.left - origin.left, t: r.top - origin.top + wall.scrollTop, r: r.right - origin.left, b: r.bottom - origin.top + wall.scrollTop };
			} );
			let lastMove = null;
			const onScroll = () => lastMove && draw( lastMove );
			const draw = ( ev ) => {
				lastMove = { clientX: ev.clientX, clientY: ev.clientY };
				const x = ev.clientX - origin.left;
				const y = ev.clientY - origin.top + wall.scrollTop;
				if ( ! moved && Math.hypot( x - start.x, y - start.y ) < 4 ) {
					return;
				}
				moved = true;
				const l = Math.min( x, start.x );
				const tp = Math.min( y, start.y );
				const r = Math.max( x, start.x );
				const b = Math.max( y, start.y );
				rect.hidden = false;
				Object.assign( rect.style, { left: l + 'px', top: tp + 'px', width: r - l + 'px', height: b - tp + 'px' } );
				hits = new Set( boxes.filter( ( o ) => o.l < r && o.r > l && o.t < b && o.b > tp ).map( ( o ) => o.el.dataset.id ) );
				boxes.forEach( ( o ) => o.el.setAttribute( 'aria-pressed', String( base.has( o.el.dataset.id ) || hits.has( o.el.dataset.id ) ) ) );
			};
			const done = () => {
				window.removeEventListener( 'pointermove', draw );
				window.removeEventListener( 'pointerup', done );
				wall.removeEventListener( 'scroll', onScroll );
				rect.remove();
				if ( moved ) {
					S.many = new Set( [ ...base, ...hits ] );
					S.writing = false;
					S.pick = '';
					refresh( true );
				}
			};
			window.addEventListener( 'pointermove', draw );
			window.addEventListener( 'pointerup', done );
			wall.addEventListener( 'scroll', onScroll, { passive: true } );
		};

		/* Files from the computer land where they are dropped. */
		grid.ondragover = ( e ) => {
			if ( ! isFiles( e ) ) {
				return;
			}
			const over = e.target.closest( '.tsl-s-thumb:not(.is-coming)' );
			grid.querySelectorAll( '.is-drop' ).forEach( ( el ) => el !== over && el.classList.remove( 'is-drop' ) );
			if ( over ) {
				over.classList.add( 'is-drop' );
			}
		};
		grid.ondrop = ( e ) => {
			const over = e.target.closest( '.tsl-s-thumb:not(.is-coming)' );
			placeBefore = isFiles( e ) && over && ! openStack() ? over.dataset.id : '';
			grid.querySelectorAll( '.is-drop' ).forEach( ( el ) => el.classList.remove( 'is-drop' ) );
		};
	}

	function itemsTab() {
		if ( S.data.kind === 'album' && X.album ) {
			return X.album();
		}
		// An add-on can fill the gallery by itself: then its choices take the place of the photos.
		const source = X.source ? X.source() : null;
		if ( source && source.instead ) {
			return [ source.head, source.instead ].flat().filter( Boolean );
		}
		const ids = itemKeys();
		const stack = S.wall && ! S.many ? ( S.pick ? foldMap().get( S.pick ) : openStack() ) : null;
		// See all on a narrow screen: what comes up over the photos says what it is, and closes.
		const sheetHead = S.wall && ( S.pick || ( S.many && S.writing ) ) ? h( 'div', { class: 'tsl-s-sheethead' },
			h( 'b', { text: S.pick ? ( stack ? stack.name : nameOf( S.pick ) ) : t( 'Write the texts' ) } ),
			btn( t( 'Done' ), { class: 'tsl-s-btn tsl-s-btn--main', onclick: () => {
				if ( S.pick ) {
					choose( '' );
				} else {
					S.writing = false;
					refresh( true );
				}
			} } )
		) : null;
		// The photos are in the large space; here: what is being chosen, the details of one, or the settings of all.
		const out = sheetHead ? [ sheetHead ] : [];
		const painting = ! S.many && S.data.categories.find( ( c ) => c.id === S.paint );
		if ( painting ) {
			out.push( h( 'div', { class: 'tsl-s-paint' }, h( 'p', { text: t( 'Choose the photos of: %s', painting.name ) } ), btn( t( 'Done' ), { class: 'tsl-s-btn tsl-s-btn--main', onclick: () => {
				S.paint = '';
				refresh( true );
			} } ) ) );
		}
		out.push( trouble );
		const details = S.many && S.writing ? writeBox( itemKeys().filter( ( k ) => whole( S.many ).includes( k ) ) ) : stack ? stack.box( ! S.pick ) : S.pick && textOf( S.pick ) ? textBox( S.pick ) : S.pick && fileOf( S.pick ) ? mediaBox( S.pick ) : S.pick && S.photos[ idOf( S.pick ) ] ? photoBox( S.pick ) : null;
		if ( details ) {
			out.push( details );
			return source && source.head ? [ source.head ].concat( out ) : out;
		}
		out.push( h( 'p', { class: 'tsl-s-help tsl-s-photoshint', text: ids.length ? t( 'Choose an item to see its details here.' ) : t( 'Your photos go in the large space.' ) } ) );
		const groups = h( 'div', { class: 'tsl-s-groups' } );
		if ( ids.length ) {
			const cats = h( 'details', { class: 'tsl-s-group', 'data-find': 'categories', open: openGroups.categories || !! S.paint }, h( 'summary', {}, h( 'span', { text: t( options.search ? 'Categories and search' : 'Categories' ) + ( S.data.categories.length ? ' (' + S.data.categories.length + ')' : '' ) } ), icon( 'down' ) ), h( 'div', { class: 'tsl-s-group__in' }, categoriesBox() ) );
			cats.addEventListener( 'toggle', () => ( openGroups.categories = cats.open ) );
			groups.append( cats );
			const order = [ 'order', 'limit', 'paging', ...( X.orderKeys || [] ), 'more_label', 'cover_only' ].map( ( k ) => options[ k ] ).filter( Boolean );
			groups.append( group( order[ 0 ].panel, order, openGroups[ order[ 0 ].panel ] || false ) );
		}
		out.push( groups );
		return source && source.head ? [ source.head ].concat( out ) : out;
	}

	/* Lightbox, Use it ------------------------------------------------------------------------- */
	/** The lightbox in short groups: what it shows, the link to each photo, how it moves, videos. */
	function lightboxTab() {
		const all = D.options.filter( inLightbox );
		const nets = all.filter( ( c ) => /^lightbox_net_/.test( c.key ) );
		const placed = new Set( [ 'lightbox' ] );
		const pick = ( keys ) => keys.map( ( k ) => all.find( ( c ) => c.key === k ) ).filter( ( c ) => c && ! placed.has( c.key ) && placed.add( c.key ) );
		const seen = [ 'lightbox_thumbs', 'lightbox_zoom', 'lightbox_full', 'lightbox_captions', 'lightbox_data', 'lightbox_ambient', 'lightbox_download', ...( X.lightboxKeys || [] ) ];
		const moves = [ 'lightbox_open', 'lightbox_change', 'lightbox_slideshow', 'lightbox_seconds' ];
		const videos = all.filter( ( c ) => /^video_/.test( c.key ) ).map( ( c ) => c.key );
		nets.forEach( ( c ) => placed.add( c.key ) );
		// The services of the share menu: one row of buttons, each on or off.
		const share = nets.length ? h( 'div', { class: 'tsl-s-field tsl-s-nets', 'data-control': 'lightbox_nets' },
			h( 'p', { class: 'tsl-s-label', text: t( 'Share menu' ) } ),
			h( 'div', { class: 'tsl-s-nets__list', role: 'group', 'aria-label': t( 'Share menu' ) }, nets.map( ( c ) => {
				const name = c.label.replace( /^.*:\s*/, '' );
				const b = h( 'button', { type: 'button', class: 'tsl-s-chip', 'aria-pressed': String( !! S.data[ c.key ] ), onclick: () => {
					set( c.key, ! S.data[ c.key ] );
					b.setAttribute( 'aria-pressed', String( !! S.data[ c.key ] ) );
				} }, name );
				return b;
			} ) ),
			h( 'p', { class: 'tsl-s-help', text: nets[ 0 ].help || '' } )
		) : null;
		if ( share ) {
			watchers.push( () => ( share.hidden = ! S.data.lightbox_share || ! S.data.lightbox ) );
		}
		const section = ( title, list, more ) => {
			const box = h( 'section', { class: 'tsl-s-section' }, h( 'h3', { class: 'tsl-s-section__title', text: title } ), nameOnce( title, list.map( control ) ), more || null );
			watchers.push( () => ( box.hidden = ! list.some( ( c ) => ! c.show_if || shows( c.show_if ) ) ) );
			return box;
		};
		const a = pick( seen );
		const b = pick( [ 'lightbox_share' ] );
		const c = pick( moves );
		const d = pick( videos );
		const zip = pick( [ 'download_all' ] );
		const e = pick( [ 'protect', 'watermark' ] ); // for the page too: its own group, seen with the lightbox off
		const rest = all.filter( ( x ) => ! placed.has( x.key ) );
		return [ h( 'div', { class: 'tsl-s-plain' },
			all.filter( ( x ) => x.key === 'lightbox' ).map( control ),
			section( t( 'What it shows' ), a.concat( rest ) ),
			section( t( 'Sharing' ), b, share ),
			section( t( 'How it moves' ), c ),
			d.length ? section( t( 'Videos' ), d ) : null,
			zip.length ? section( t( 'Download' ), zip ) : null,
			e.length ? section( t( 'Protection' ), e ) : null
		) ];
	}

	/** A whole state from the server: a version brought back, or the published one. */
	function takeOver( r, draftNow ) {
		pending = false;
		again = null;
		failures = 0;
		drafts.clear();
		rev = r.rev;
		hasDraft = draftNow;
		S.data = r.data;
		Object.assign( S.photos, r.photos );
		past.length = future.length = 0;
		touched.clear();
		now = snapshot();
		S.pick = '';
		S.many = null;
		status( 'saved' );
		refresh( true );
		preview( 0 );
	}
	async function settle() {
		clearTimeout( saveTimer );
		while ( saving ) {
			await saving;
		}
		clearTimeout( againTimer );
	}
	/** It did not work: what was still to be saved goes on. */
	function notTaken( e ) {
		if ( isDeleted( e ) ) {
			nowDeleted();
			return;
		}
		if ( pending ) {
			save( 0 );
		}
		fail( e );
	}

	function useTab() {
		const code = h( 'input', { type: 'text', class: 'tsl-s-input tsl-s-code', readonly: true, value: D.shortcode, 'aria-label': t( 'Shortcode' ), onfocus: ( e ) => e.target.select() } );
		const copy = btn( t( 'Copy' ), { onclick: async () => {
			try {
				await navigator.clipboard.writeText( D.shortcode );
			} catch ( e ) {
				code.select();
				document.execCommand( 'copy' );
			}
			copy.textContent = t( 'Copied' );
			speak( t( 'Copied' ) );
			setTimeout( () => ( copy.textContent = t( 'Copy' ) ), 1600 );
		} } );
		const create = btn( t( 'Create a page with this gallery' ), { class: 'tsl-s-btn tsl-s-btn--main', onclick: async () => {
			// The name it was born with would be the title of the page: visitors read it, so it is asked.
			if ( [ 'Main', D.firstName, t( 'New gallery' ) ].includes( S.name ) ) {
				const title = h( 'input', { type: 'text', class: 'tsl-s-input', maxlength: 60, 'aria-label': t( 'Title of the page' ) } );
				ask( t( 'Title of the page' ), [ title, h( 'p', { class: 'tsl-s-help', text: t( 'Visitors read it at the top. You can change it later.' ) } ) ], () => {
					if ( title.value.trim() ) {
						change( () => ( S.name = title.value.trim() ), 'name' );
						refresh();
						create.click();
					}
				}, t( 'Create the page' ) );
				title.focus();
				return;
			}
			create.disabled = true;
			// A gallery never published goes out with its page, or the page would be empty; one that is already on the site keeps what it shows there.
			if ( await flush( D.live ? {} : { publish: true } ) ) {
				try {
					const page = await api( { path: '/wp/v2/pages', method: 'POST', data: { title: S.name, status: 'draft', content: D.pageBlock } } );
					location.href = D.editUrl + page.id;
					return;
				} catch ( e ) {
					fail( e );
				}
			} else if ( ! deleted ) {
				// The save failed, so no page is made: it says so, or the button would seem to do nothing. A deleted gallery already says it.
				notSaved();
			}
			create.disabled = false;
		} } );
		const autoId = 'tsl-s-auto';
		const autoBox = h( 'input', { type: 'checkbox', role: 'switch', class: 'tsl-switch', id: autoId, checked: auto, onchange: async ( e ) => {
			const on = e.target.checked;
			try {
				await api( { path: D.path + '/auto', method: 'POST', data: { collection: D.collection, auto: on } } );
				auto = on;
				status( 'saved' );
				if ( on && hasDraft ) {
					flush( { publish: true } );
				}
			} catch ( err ) {
				e.target.checked = auto;
				if ( isDeleted( err ) ) {
					nowDeleted();
					return;
				}
				fail( err );
			}
		} } );
		const back = btn( t( 'Back to the published version' ), { onclick: async () => {
			if ( ! await window.TaseloAsk( { title: t( 'Back to the published version?' ), text: t( 'The changes since the last Publish will be lost.' ), yes: t( 'Back to the published version' ), no: t( 'Cancel' ), danger: true } ) ) {
				return;
			}
			await settle();
			try {
				takeOver( await api( { path: D.path + '/discard', method: 'POST', data: { collection: D.collection } } ), false );
			} catch ( e ) {
				notTaken( e );
			}
		} } );
		watchers.push( () => ( back.hidden = ! hasDraft || ! D.live ) );
		// Who sees it: everyone, or who knows its password. Plain to read, as WordPress shows the password of a page.
		const passId = 'tsl-s-pass';
		const pass = h( 'input', { type: 'text', class: 'tsl-s-input', id: passId, 'aria-label': t( 'Password' ), 'aria-describedby': passId + '-h', maxlength: 100, autocomplete: 'off', spellcheck: 'false', oninput: ( e ) => set( 'password', e.target.value ) } );
		watchers.push( () => {
			if ( document.activeElement !== pass ) {
				pass.value = S.data.password || '';
			}
		} );
		const lock = h( 'div', { class: 'tsl-s-plain tsl-s-lock', 'data-find': 'password' },
			h( 'h3', { text: t( 'Password' ) } ),
			h( 'div', { class: 'tsl-s-field' },
				pass,
				h( 'p', { class: 'tsl-s-help', id: passId + '-h', text: ( S.data.kind === 'album' ? t( 'Visitors write it to see this album’s galleries.' ) : t( 'Visitors write it to see the photos.' ) ) + ' ' + t( 'Empty: everyone sees them; you always do. Never in the sitemaps.' ) } )
			)
		);
		const inPages = [
			h( 'h3', { text: t( 'In a page you already have' ) } ),
			h( 'p', { class: 'tsl-s-help', text: t( 'Add the Taselo Gallery block in the editor and choose this gallery.' ) } ),
			h( 'h3', { text: t( 'Shortcode' ) } ),
			h( 'div', { class: 'tsl-s-row tsl-s-row--code' }, code, copy ),
		];
		return [
			// What one comes here for first: a page with the gallery, or the ways to put it in one.
			h( 'div', { class: 'tsl-s-use' }, create, h( 'p', { class: 'tsl-s-help', text: t( 'A draft page opens in the editor. Nothing is published until you say so.' ) } ) ),
			...inPages,
			X.elsewhere && S.data.kind !== 'album' ? X.elsewhere() : null,
			lock,
			X.versions ? X.versions() : null,
			helpBox(),
			// How changes reach the site, and going back: at the end, away from the way in.
			h( 'div', { class: 'tsl-s-plain tsl-s-publishing' }, h( 'h3', { text: t( 'Publishing' ) } ), h( 'div', { class: 'tsl-s-field tsl-s-field--switch' }, h( 'label', { class: 'tsl-s-label', for: autoId, text: t( 'Publish every change by itself' ) } ), autoBox, h( 'p', { class: 'tsl-s-help', text: t( 'Off: your site changes only when you choose Publish.' ) } ) ), back ),
		].filter( Boolean );
	}

	/* Rail ------------------------------------------------------------------------------------------ */
	const TABS = [ [ 'style', 'Design', styleTab ], [ 'items', 'Items', itemsTab ], [ 'lightbox', 'Lightbox', lightboxTab ], [ 'use', 'Use it', useTab ] ];
	const tabs = h( 'div', { class: 'tsl-s-tabs', role: 'tablist', 'aria-label': t( 'Settings' ) }, TABS.map( ( [ key, label ] ) =>
		h( 'button', {
			type: 'button', role: 'tab', id: 'tsl-s-tab-' + key, 'aria-controls': 'tsl-s-panel', 'data-tab': key,
			onclick: () => {
				if ( key === 'lightbox' && S.tab !== 'lightbox' ) {
					beforeLightbox = S.tab;
				}
				S.tab = key;
				S.peek = false;
				refresh( true );
				panel.scrollTop = 0;
			},
			onkeydown: ( e ) => {
				const by = { ArrowLeft: -1, ArrowRight: 1 }[ e.key ];
				if ( by ) {
					e.preventDefault();
					const list = [ ...tabs.children ];
					const next = list[ ( list.indexOf( e.currentTarget ) + by * ( document.dir === 'rtl' ? -1 : 1 ) + list.length ) % list.length ];
					next.focus();
					next.click();
				}
			},
		}, icon( key ), h( 'span', { text: t( label ) } ) )
	) );
	const panel = h( 'div', { class: 'tsl-s-panel', id: 'tsl-s-panel', role: 'tabpanel', tabindex: '0' } );

	/* Find a setting: the options of every tab, and the few other things that are in them. */
	// Words that mean nearly the same: whoever looks for one finds the others, in names and groups.
	const ALIKE = [
		'corner,rounded,radius', 'space,gap,margin,padding,distance,spacing', 'colour,color', 'text,font,letter,typography,writing', 'border,frame,outline,stroke',
		'background,backdrop', 'shadow,depth', 'speed,pace,seconds,duration,time', 'video,movie,film,clip,audio,music', 'full screen,fullscreen,lightbox,lightbox,popup,enlarge',
		'autoplay,automatic,by itself,slideshow', 'animation,effect,motion,hover,appear,transition', 'size,height,width,big,small', 'shape,ratio,crop,square,aspect', 'filter,category,categories,tag',
		'order,sort,arrange', 'limit,amount,show first,pages,see the others', 'share,link,copy', 'camera,exif,metadata,lens', 'position,align,alignment,centre,center',
		'look,style,theme,preset,design', 'layout,grid,masonry,mosaic,template', 'slant,tilt,angle', 'phone,mobile,smartphone', 'computer,desktop', 'version,history,undo,restore', 'shortcode,embed,code',
		'thumbnail,preview', 'caption,description,title,heading', 'dark,night,veil,overlay', 'publish,save,live', 'ambient,blur,blurred',
	].map( ( list ) => list.split( ',' ) );
	const flatten = ( ...parts ) => ' ' + plain( parts.filter( Boolean ).join( ' ' ) ).replace( /[^\p{L}\p{N}]+/gu, ' ' ).trim() + ' ';
	const akin = ( w ) => ( w.length > 2 ? ALIKE.filter( ( list ) => list.some( ( x ) => x.startsWith( w ) ) ).flat() : [] );
	/** What a rule asks of one thing (the layout, the screen): the values it names for it, or null. */
	const asksOf = ( rule, key ) => ( ! rule ? null : rule[ 0 ] === 'all' || rule[ 0 ] === 'any' ? rule[ 1 ].map( ( r ) => asksOf( r, key ) ).find( Boolean ) || null : rule[ 0 ] === key && rule[ 1 ][ 0 ].charAt( 0 ) !== '!' ? rule[ 1 ] : null );
	const deviceName = ( key ) => ( ( b ) => ( b ? b.textContent : '' ) )( devices.querySelector( '[data-device="' + key + '"]' ) );
	/**
	 * What keeps an option away now: the key of what it depends on, or '' when nothing here can change it.
	 * '_device' is the screen chosen at the top; '_fact' something about the gallery that no setting here leads to.
	 */
	function barrier( rule ) {
		if ( shows( rule ) ) {
			return null;
		}
		if ( rule[ 0 ] === 'all' || rule[ 0 ] === 'any' ) {
			const all = rule[ 1 ].map( barrier ).filter( ( x ) => x !== null );
			return rule[ 0 ] === 'all' && all.includes( '' ) ? '' : all.find( Boolean ) || '';
		}
		// The kind (gallery or album) never changes.
		return { _categories: 'categories', _videos: 'media', _audios: 'media', _notes: 'text', _device: '_device', _kind: '' }[ rule[ 0 ] ] ?? ( options[ rule[ 0 ] ] ? rule[ 0 ] : rule[ 0 ].charAt( 0 ) === '_' ? '_fact' : '' );
	}
	function settings() {
		const album = S.data.kind === 'album';
		const layout = options.layout.choices.find( ( o ) => o.value === S.data.layout );
		let scope = '';
		let part = '';
		const all = D.options.map( ( c ) => {
			const own = D.layoutKeys.includes( c.key );
			// An option of another layout says which: the first its rule names.
			const of = ( own && asksOf( c.show_if, 'layout' ) ) || [];
			const home = ( ! of.includes( S.data.layout ) && options.layout.choices.find( ( o ) => of.includes( o.value ) ) ) || layout;
			// The name of a group stands over its first option: those after it, of the same layouts, are under it too.
			part = c.part || ( own && of.join() === scope ? part : '' );
			scope = of.join();
			const tab = own ? 'style' : inLightbox( c ) ? 'lightbox' : inCategories( c ) || inOrder( c ) ? 'items' : 'style';
			const bare = own || tab === 'lightbox' || c.ui === 'layouts';
			return {
				key: c.key, label: c.label, tab, to: barrier( c.show_if ), part, screen: ( asksOf( c.show_if, '_device' ) || [] )[ 0 ] || '',
				panel: own ? t( 'Options: %s', home ? home.label : '' ) : inCategories( c ) ? t( 'Categories' ) : bare ? '' : c.panel,
				more: [ c.help, c.type === 'color' ? 'colour color' : '' ].concat( c.choices.map( ( o ) => o.label ) ),
				group: bare ? '' : inCategories( c ) ? 'categories' : c.panel,
				at: c.ui === 'layouts' ? '.tsl-s-layout-now' : '[data-control="' + c.key + '"]',
			};
		} ).concat( [
			{ key: 'styles', label: t( 'My styles' ), tab: 'style', at: '.tsl-s-styles' },
			...( X.settings ? X.settings() : [] ),
			{ key: 'categories', label: t( 'Categories' ), more: [ t( 'Visitors use them to see only some photos.' ) ], tab: 'items', group: 'categories', at: '[data-find="categories"]' },
			...( D.canCss ? [ { key: 'own_css', label: t( 'Own CSS' ), more: [ t( 'For who knows CSS. It changes this gallery only.' ) ], tab: 'style', group: 'own_css', at: '[data-find="own_css"]' } ] : [] ),
			...( S.data.items.length ? [ { key: 'text', label: t( 'Add a text' ), tab: 'items', at: '[data-find="text"]' } ] : [] ),
			{ key: 'media', label: t( 'Add a video or audio' ), tab: 'items', at: '.tsl-s-adds [aria-controls], .tsl-s-group' },
			{ key: 'page', label: t( 'Create a page with this gallery' ), tab: 'use', at: '.tsl-s-use' },
			{ key: 'shortcode', label: t( 'Shortcode' ), tab: 'use', at: '.tsl-s-code' },
			{ key: 'password', label: t( 'Password' ), more: [ t( 'Visitors write it to see the photos.' ), 'protect private lock' ], tab: 'use', at: '[data-find="password"]' },
			{ key: 'auto', label: t( 'Publish every change by itself' ), more: [ t( 'Off: your site changes only when you choose Publish.' ) ], tab: 'use', at: '#tsl-s-auto' },
		] );
		// Left out: what this gallery can never have (a screen that is not at the top is one).
		const here = all.filter( ( s ) => s.to !== '' && ! ( s.to === '_device' && ! deviceName( s.screen ) ) && ! ( s.tab === 'items' && ( album || ( s.group === 'categories' && ! S.data.items.length ) ) ) );
		return here.filter( ( s ) => ! s.to || s.to.charAt( 0 ) === '_' || here.some( ( x ) => x.key === s.to ) );
	}
	function findSettings( text ) {
		const words = flatten( text ).trim().split( ' ' ).filter( Boolean ).map( ( w ) => ( w.length > 4 ? w.replace( /(ies|y|s)$/, '' ) : w ) );
		if ( ! words.length ) {
			return [];
		}
		return settings().map( ( s ) => {
			const name = flatten( s.label );
			const more = flatten( ...( s.more || [] ) );
			const place = flatten( s.panel, s.part );
			const marks = words.map( ( w ) => {
				const near = akin( w );
				return name.startsWith( ' ' + w ) ? 7 : name.includes( ' ' + w ) ? 6 : w.length > 2 && name.includes( w ) ? 4 : more.includes( ' ' + w ) ? 3 : near.some( ( x ) => name.includes( ' ' + x ) ) ? 2.5 : place.includes( ' ' + w ) ? 1 : 0;
			} );
			return [ s, marks.includes( 0 ) ? -9 : marks.reduce( ( x, y ) => x + y ) - ( s.to ? 3 : 0 ) ];
		} ).filter( ( x ) => x[ 1 ] > -9 ).sort( ( x, y ) => y[ 1 ] - x[ 1 ] ).map( ( x ) => x[ 0 ] ).slice( 0, 20 );
	}
	const tabName = ( key ) => t( key === 'items' && S.data.kind === 'album' ? 'Galleries' : TABS.find( ( x ) => x[ 0 ] === key )[ 1 ] );
	const reason = ( s ) => ( s.to === '_device' ? t( 'With %s chosen at the top', deviceName( s.screen ) ) : s.to === '_fact' ? t( 'Not for this gallery as it is now' ) : s.to === 'text' ? t( 'When there are texts' ) : s.to === 'layout' ? t( 'Not with the layout in use' ) : s.to === 'categories' ? t( 'When there are categories' ) : s.to === 'media' ? t( 'When there are videos or audio' ) : t( 'Depends on: %s', options[ s.to ].label ) );
	let markTimer = 0;
	/** Opens the tab and the group of a setting, or of what it depends on, and puts the focus there. */
	function goTo( s, quiet ) {
		for ( let i = 0; i < 4 && s.to; i++ ) {
			const screen = s.to === '_device';
			if ( screen ) {
				device( s.screen ); // made for another screen: that screen first, then what else keeps it away
			}
			const next = settings().find( ( x ) => x.key === ( screen ? s.key : s.to ) );
			if ( ! next || ( screen && next.to === '_device' ) ) {
				break;
			}
			s = next;
		}
		S.tab = s.tab;
		if ( s.key === 'media' || s.key === 'text' ) {
			S.many = null;
		}
		if ( s.group ) {
			openGroups[ s.group ] = true;
		}
		refresh( true );
		const node = panel.querySelector( s.at );
		if ( ! node || ( s.to && node.hidden ) ) {
			// Not there now, and nothing here leads to it: at least why.
			if ( s.to && ! quiet ) {
				toast( reason( s ) );
			}
			return null;
		}
		// An option of one screen only (the columns on a phone) is seen with that screen at the top.
		const screens = ( node.dataset.screens || '' ).split( ' ' ).filter( Boolean );
		if ( screens.length && ! screens.includes( screenOf() ) ) {
			device( screens[ 0 ] );
		}
		const box = node.closest( 'details' );
		if ( box ) {
			box.open = true;
		}
		const field = [ 'button[aria-pressed="true"]:not(.tsl-s-link)', 'input[type="range"]', 'input, select, textarea', 'summary', 'button' ].map( ( x ) => ( node.matches( x ) ? node : node.querySelector( x ) ) ).find( ( x ) => x && ! x.closest( '[hidden]' ) );
		const whole = node.closest( '.tsl-s-field' ) || node;
		// The name of a group over an option is not what was found: the mark starts under it (see .has-group-name.is-found).
		const first = whole.querySelector( ':scope > .tsl-s-group-name + *' );
		whole.style.setProperty( '--tsl-s-found-top', first ? Math.round( first.getBoundingClientRect().top - whole.getBoundingClientRect().top ) + 'px' : '' );
		if ( getComputedStyle( panel ).overflowY === 'visible' ) {
			whole.scrollIntoView( { block: 'center' } );
		} else {
			// Only the options move, not the page.
			const b = whole.getBoundingClientRect();
			const p = panel.getBoundingClientRect();
			panel.scrollTop += b.top - p.top - Math.max( 20, ( p.height - b.height ) / 2 );
		}
		if ( quiet ) { // a guide rings it, and keeps the focus
			return whole;
		}
		if ( field ) {
			field.focus( { preventScroll: true } );
		}
		clearTimeout( markTimer );
		panel.querySelectorAll( '.is-found' ).forEach( ( x ) => x.classList.remove( 'is-found' ) );
		whole.classList.add( 'is-found' );
		markTimer = setTimeout( () => whole.classList.remove( 'is-found' ), 2400 );
	}
	let results = [];
	let chosen = 0;
	const foundList = h( 'ul', { role: 'listbox', id: 'tsl-s-found', 'aria-label': t( 'Settings found' ) } );
	const foundNone = h( 'p', { class: 'tsl-s-help', text: t( 'No setting found.' ) } );
	const foundBox = h( 'div', { class: 'tsl-s-found', hidden: true, onpointerdown: ( e ) => e.preventDefault() }, foundList, foundNone );
	function showFound( on ) {
		foundBox.hidden = ! on;
		settingInput.setAttribute( 'aria-expanded', String( on && results.length > 0 ) );
		if ( ! on ) {
			settingInput.removeAttribute( 'aria-activedescendant' );
		}
	}
	function point( i ) {
		chosen = i;
		[ ...foundList.children ].forEach( ( li, n ) => li.setAttribute( 'aria-selected', String( n === i ) ) );
		const li = foundList.children[ i ];
		if ( li ) {
			settingInput.setAttribute( 'aria-activedescendant', li.id );
			li.scrollIntoView( { block: 'nearest' } );
		} else {
			settingInput.removeAttribute( 'aria-activedescendant' );
		}
	}
	function drawFound() {
		const text = settingInput.value;
		results = findSettings( text );
		foundList.replaceChildren( ...results.map( ( s, i ) => h(
			'li',
			{
				role: 'option',
				id: 'tsl-s-found-' + i,
				class: s.to ? 'is-away' : '',
				'aria-selected': 'false',
				onclick: () => takeFound( i ),
				onpointermove: () => chosen !== i && point( i ),
			},
			h( 'b', { text: s.label } ),
			h( 'small', { text: [ tabName( s.tab ), s.panel !== tabName( s.tab ) ? s.panel : '', s.part, s.to ? reason( s ) : '' ].filter( Boolean ).join( ' · ' ) } )
		) ) );
		foundList.hidden = ! results.length;
		foundNone.hidden = !! results.length;
		showFound( !! text.trim() );
		if ( text.trim() ) {
			point( 0 );
			speakSoon( results.length ? t( '%d found', results.length ) : t( 'No setting found.' ) );
		}
	}
	function takeFound( i ) {
		const s = results[ i ];
		if ( s ) {
			settingInput.value = '';
			showFound( false );
			goTo( s );
		}
	}
	const settingFind = finder( t( 'Find a setting' ), drawFound, {
		role: 'combobox', 'aria-autocomplete': 'list', 'aria-expanded': 'false', 'aria-controls': 'tsl-s-found', 'aria-keyshortcuts': '/',
		onfocus: () => settingInput.value.trim() && drawFound(),
		onblur: () => showFound( false ),
		onkeydown: ( e ) => {
			if ( e.isComposing ) {
				return;
			}
			const by = { ArrowDown: 1, ArrowUp: -1 }[ e.key ];
			if ( by && results.length && settingInput.value.trim() ) {
				e.preventDefault();
				if ( foundBox.hidden ) {
					drawFound();
				} else {
					point( ( chosen + by + results.length ) % results.length );
				}
			} else if ( e.key === 'Enter' ) {
				e.preventDefault();
				if ( ! foundBox.hidden ) {
					takeFound( chosen );
				}
			} else if ( e.key === 'Escape' && settingInput.value ) {
				e.preventDefault();
				settingInput.value = '';
				showFound( false );
			}
		},
	} );
	const settingInput = settingFind.querySelector( 'input' );

	/* The guide of each layout (its layout.php: fill, guide): the one every plugin shares (tsl-panel.js), and where its
	   steps are here. items, add, groups: the photos; photo: the details of the first one; points: its points;
	   control:key, a setting; preview. */
	const howTo = P.guides( {
		key: 'taseloGalleryGuides-' + D.user,
		now: () => {
			const o = options.layout.choices.find( ( x ) => x.value === S.data.layout ) || { label: '' };
			return Object.assign( { key: S.data.layout, label: o.label }, ( D.guides || {} )[ S.data.layout ] );
		},
		button: () => panel.querySelector( '.tsl-s-how .tsl-s-btn' ) || tabs.querySelector( '[aria-selected="true"]' ),
		find: guidePlace,
		words: { how: t( 'Show me how' ), step: t( '%1$d of %2$d' ), next: t( 'Next' ), back: t( 'Back' ), done: t( 'Got it' ), close: t( 'Close the guide' ), off: t( 'Do not start guides by themselves' ), offSay: t( 'Show me how, under the layout, starts them when you want.' ), name: t( 'Guides start by themselves' ), help: t( 'The first time you choose a layout, a few steps show how it is filled.' ) },
	} );
	function guidePlace( where ) {
		const [ what, name ] = where.split( ':' );
		const inPanel = ( node ) => ( node ? { nodes: [ node ], within: getComputedStyle( panel ).overflowY === 'visible' ? null : panel } : null );
		const show = ( tab ) => {
			S.tab = tab;
			S.peek = false;
			S.many = null;
			refresh( true );
			panel.scrollTop = 0;
		};
		if ( what === 'preview' ) {
			show( 'style' );
			return { nodes: [ stage ] };
		}
		if ( what === 'control' ) {
			const s = settings().find( ( x ) => x.key === name );
			if ( s && root.classList.contains( 'is-alone' ) ) {
				showRail( true );
			}
			return s ? inPanel( goTo( s, true ) ) : null;
		}
		const first = itemKeys().find( ( k ) => k[ 0 ] === 'i' );
		if ( ( what === 'photo' || what === 'points' ) && first && S.data.kind !== 'album' ) {
			S.many = null;
			S.peek = false;
			choose( first, true );
			const box = what === 'points' && panel.querySelector( '[data-find="points"]' );
			if ( box ) {
				box.open = true;
				box.scrollIntoView( { block: 'center' } );
			}
			return inPanel( box || panel.querySelector( '.tsl-s-photo' ) );
		}
		S.pick = '';
		show( 'items' );
		// A gallery that fills itself, or an album, has no wall of photos: what brings them is in the panel.
		return S.wall ? { nodes: [ ( what !== 'items' && wall.querySelector( '[data-tool="wall-' + what + '"]' ) ) || wall.querySelector( '.tsl-s-wall__grid, .tsl-s-wall__bands' ) || wall ], within: wall } : inPanel( panel );
	}

	/* First steps ------------------------------------------------------------------------------------------
	   For who starts: four steps from an empty gallery to a page that shows it, ticked by what has really
	   been done. They stay away once a gallery of the site is in a page, or when they are hidden. */
	const STEPS_KEY = 'taseloGallerySteps-' + D.user;
	const stepsKept = ( () => {
		try {
			return JSON.parse( localStorage.getItem( STEPS_KEY ) || '{}' ) || {};
		} catch ( e ) {
			return {};
		}
	} )();
	const keepSteps = () => {
		try {
			localStorage.setItem( STEPS_KEY, JSON.stringify( stepsKept ) );
		} catch ( e ) {}
	};
	const stepsHere = stepsKept[ D.collection ] || ( stepsKept[ D.collection ] = {} );
	const pagesOf = ( g ) => ( g && g.pages ) || [];
	const inAPage = ( D.galleries || [] ).some( ( g ) => pagesOf( g ).length );
	const thisInAPage = pagesOf( ( D.galleries || [] ).find( ( g ) => g.id === D.collection ) ).length > 0;
	let stepsOn = S.data.kind !== 'album' && ! stepsKept.off && ! inAPage;
	if ( D.live ) {
		stepsHere.published = 1;
	}
	const STEPS = [
		{ key: 'add', label: 'Add photos', help: 'Drop photos on the panel, or choose Add.', done: () => ! isEmpty(), go: () => ( S.tab = 'items' ) },
		{ key: 'design', label: 'Choose how it looks', help: 'In Design, choose a layout and the options you like.', done: () => !! stepsHere.design, go: () => ( S.tab = 'style' ) },
		{ key: 'published', label: 'Publish', help: 'Your site changes when you choose Publish.', done: () => !! stepsHere.published, go: () => ( publishBtn.disabled || publishBtn.hidden ? null : publishBtn.click() ) },
		{ key: 'page', label: 'Put it in a page', help: 'We make a draft page with it, for you to check.', done: () => thisInAPage, go: ( now ) => {
			S.tab = 'use';
			makePage = !! now;
		} },
	];
	const stepsList = h( 'ol', { class: 'tsl-s-steps__list' } );
	const stepsCount = h( 'span', { class: 'tsl-s-steps__count' } );
	const stepsBar = h( 'span', { class: 'tsl-s-steps__bar', 'aria-hidden': 'true' }, h( 'span' ) );
	const stepsNext = h( 'div', { class: 'tsl-s-steps__next' } );
	const stepsMore = h( 'details', { class: 'tsl-s-steps__more' }, h( 'summary', {}, h( 'span', { text: t( 'All the steps' ) } ), icon( 'down' ) ), stepsList );
	const stepsBox = h( 'section', { class: 'tsl-s-steps', 'aria-label': t( 'First steps' ), hidden: true },
		h( 'div', { class: 'tsl-s-steps__head' }, h( 'strong', { text: t( 'First steps' ) } ), stepsCount, iconBtn( t( 'Hide the first steps' ), 'close', { class: 'tsl-s-icon tsl-s-steps__off', onclick: () => {
			stepsKept.off = true;
			keepSteps();
			stepsOn = false;
			refresh( true ); // Use it offers them again
			settingInput.focus();
			speak( t( 'The first steps are hidden. Use it shows them again.' ) );
		} } ) ),
		stepsBar, stepsNext, stepsMore );
	let stepsSign = '';
	/** The look of the gallery: everything in it but what it shows. */
	const looksLike = () => JSON.stringify( Object.entries( S.data ).filter( ( [ k ] ) => ! [ 'items', 'kind', 'cover', 'categories', 'password' ].includes( k ) ) );
	const firstLook = looksLike();
	let makePage = false; // Create the page, asked from the first steps
	/** A step taken: its tab opens, and the focus goes there. */
	function takeStep( step, now ) {
		if ( now && step.key === 'design' && S.tab === 'style' ) { // the look it has is fine
			stepsHere.design = 1;
			keepSteps();
			updateSteps();
			return;
		}
		step.go( now );
		S.peek = false;
		refresh( true );
		panel.scrollTop = 0;
		if ( makePage ) {
			makePage = false;
			panel.querySelector( '.tsl-s-use .tsl-s-btn' ).click();
			return;
		}
		const at = step.key === 'page' ? panel.querySelector( '.tsl-s-use .tsl-s-btn' ) : ( step.key === 'add' && root.querySelector( '.tsl-s-wall .tsl-s-btn--main' ) ) || tabs.querySelector( '[aria-selected="true"]' );
		if ( at && step.key !== 'published' ) {
			at.focus( { preventScroll: true } );
		}
	}
	function updateSteps() {
		// What has been done since: a look chosen, not only looked at; a version on the site.
		const look = looksLike();
		if ( ! stepsHere.design && ! isEmpty() && look !== firstLook ) {
			stepsHere.design = 1;
			keepSteps();
		}
		if ( wentLive && ! hasDraft && ! pending && ! isEmpty() && ! stepsHere.published ) {
			stepsHere.published = 1;
			keepSteps();
		}
		const done = STEPS.map( ( s ) => s.done() );
		const count = done.filter( Boolean ).length;
		const next = STEPS[ done.indexOf( false ) ];
		const sign = ( stepsOn ? 1 : 0 ) + done.join() + S.tab;
		if ( sign === stepsSign ) {
			return;
		}
		stepsSign = sign;
		stepsBox.hidden = ! stepsOn;
		if ( ! stepsOn ) {
			return;
		}
		stepsCount.textContent = t( '%1$d of %2$d', next ? STEPS.indexOf( next ) + 1 : count, STEPS.length ); // the step shown under it
		stepsBar.firstChild.style.width = ( 100 * count / STEPS.length ) + '%';
		stepsList.replaceChildren( ...STEPS.map( ( s, i ) => h( 'li', { class: done[ i ] ? 'is-done' : s === next ? 'is-next' : '' },
			h( 'button', { type: 'button', class: 'tsl-s-steps__step', onclick: () => takeStep( s ) }, h( 'span', { class: 'tsl-s-steps__tick', 'aria-hidden': 'true' }, done[ i ] ? icon( 'check' ) : String( i + 1 ) ), h( 'span', { text: t( s.label ) } ),
				done[ i ] ? h( 'span', { class: 'screen-reader-text', text: t( 'Done' ) } ) : null )
		) ) );
		stepsNext.replaceChildren( ...[ next ? h( 'p', {}, h( 'strong', { text: t( next.label ) } ), ' ', h( 'span', { class: 'tsl-s-help', text: t( next.help ) } ) ) : h( 'p', { text: t( 'Done: this gallery is in a page.' ) } ),
			next ? btn( t( next.key === 'published' ? 'Publish' : next.key === 'page' ? 'Create the page' : next.key === 'design' && S.tab === 'style' ? 'Keep this look' : 'Go there' ), { class: 'tsl-s-btn tsl-s-btn--main', onclick: () => takeStep( next, true ) } ) : null ].filter( Boolean ) ); // a null would be written as "null"
	}
	/** Once, for who opens the panel for the first time: what the four steps are. */
	function welcome() {
		stepsKept.welcomed = true;
		keepSteps();
		const box = ask( t( 'Welcome to Taselo Gallery' ), [
			h( 'p', { text: t( 'Four steps, and your gallery is on your site:' ) } ),
			h( 'ol', { class: 'tsl-s-welcome' }, STEPS.map( ( s ) => h( 'li', {}, h( 'strong', { text: t( s.label ) } ), h( 'span', { class: 'tsl-s-help', text: t( s.help ) } ) ) ) ),
			h( 'p', { class: 'tsl-s-help' }, t( 'The first steps stay at the top of the options, and tick themselves as you go.' ) + ' ', h( 'a', { href: 'https://taselo.com/docs/gallery', target: '_blank', rel: 'noopener', text: t( 'Read the guide' ) } ) ),
		], null, t( 'Start: add photos' ) );
		box.classList.add( 'tsl-s-ask--welcome' );
	}
	/** In Use it: the guide, and the steps again for who hid them. */
	function helpBox() {
		return h( 'div', { class: 'tsl-s-plain tsl-s-helpbox' },
			h( 'h3', { text: t( 'Help' ) } ),
			h( 'a', { class: 'tsl-s-link', href: 'https://taselo.com/docs/gallery', target: '_blank', rel: 'noopener', text: t( 'Read the guide' ) } ),
			howTo.choice(),
			stepsOn || S.data.kind === 'album' ? null : btn( t( 'Show the first steps' ), { class: 'tsl-s-link', onclick: () => {
				stepsKept.off = false;
				keepSteps();
				stepsOn = true;
				updateSteps();
				refresh( true );
				stepsBox.querySelector( 'button' ).focus();
			} } )
		);
	}

	stepsReady = true;

	const rail = h( 'aside', { class: 'tsl-s-rail', id: 'tsl-s-rail' }, h( 'div', { class: 'tsl-s-settings', role: 'search' }, settingFind, foundBox, stepsBox ), tabs, panel );

	let built = '';
	/** Nothing in it yet: no photos (or galleries, in an album), and nothing that fills it by itself. */
	const isEmpty = () => ! HOME && ! S.coming.length && ( S.data.kind === 'album' ? ! ( S.data.albums || [] ).length : ! S.data.items.length && ! fillsItself() );
	let guideDue = ! HOME && S.data.kind !== 'album' && ! S.data.items.length;
	function refresh( all ) {
		// An empty gallery has only Photos: the other tabs would show nothing.
		if ( isEmpty() && S.tab !== 'items' ) {
			S.tab = 'items';
			S.peek = false;
		}
		S.wall = wallOn();
		const sign = S.tab + '|' + S.stack + '|' + ( S.wall ? 'wall|' : '' ) + S.styles.length + ( X.sign ? X.sign() : '' ) + '|' + layoutNow() + '|' + ( S.tab === 'items' ? S.pick + '|' + S.data.kind + '|' + S.data.albums.join() + '|' + itemKeys().join() + S.paint + ( S.many ? 'many' : '' ) + ( S.many && S.writing ? 'w' : '' ) + S.shown + S.data.categories.map( ( c ) => c.id ).join() : '' );
		if ( all || sign !== built ) {
			const at = panel.scrollTop;
			const active = document.activeElement;
			const tool = active && active.dataset ? active.dataset.tool : '';
			built = sign;
			watchers = [];
			panel.replaceChildren( ...TABS.find( ( x ) => x[ 0 ] === S.tab )[ 2 ]().flat().filter( ( x ) => x !== null && x !== undefined && x !== false ) ); // what a tab leaves out is not written as "null"
			panel.setAttribute( 'aria-labelledby', 'tsl-s-tab-' + S.tab );
			panel.scrollTop = at;
			if ( tool ) {
				const again = panel.querySelector( '[data-tool="' + tool + '"]:not(:disabled)' ) || panel.querySelector( '[data-tool]:not(:disabled)' );
				if ( again ) {
					again.focus( { preventScroll: true } );
				}
			}
			tabs.querySelector( '[data-tab="items"] span' ).textContent = t( S.data.kind === 'album' ? 'Galleries' : 'Items' );
			tabs.querySelectorAll( 'button' ).forEach( ( b ) => {
				const on = b.dataset.tab === S.tab;
				b.setAttribute( 'aria-selected', String( on ) );
				b.tabIndex = on ? 0 : -1;
			} );
		}
		watchers.forEach( ( fn ) => fn() );
		drawWall();
		// The first photos of a new gallery are in, and none is still on its way: the guide of its layout.
		if ( guideDue && S.data.items.length && ! uploading && ! S.coming.length ) {
			guideDue = false;
			howTo.chosen();
		}
		// The Lightbox tab shows the lightbox itself in the preview, open on a photo.
		const viewing = S.tab === 'lightbox' && S.data.kind !== 'album' && valueOf( 'lightbox' ) !== false;
		if ( viewing !== lastViewing ) {
			lastViewing = viewing;
			post( { lightbox: viewing } );
		}
		// The tabs say where something was changed from how the style starts.
		const changedIn = { style: false, lightbox: false };
		if ( S.data.kind !== 'album' ) {
			D.options.forEach( ( c ) => {
				if ( [ 'looks', 'layouts' ].includes( c.ui ) || inCategories( c ) || inOrder( c ) || ! shows( c.show_if ) || ! isChanged( c ) ) {
					return;
				}
				changedIn[ inLightbox( c ) ? 'lightbox' : 'style' ] = true;
			} );
		}
		tabs.querySelectorAll( 'button' ).forEach( ( b ) => b.classList.toggle( 'is-changed', !! changedIn[ b.dataset.tab ] ) );
		const empty = isEmpty();
		tabs.querySelectorAll( 'button' ).forEach( ( b ) => {
			const off = empty && b.dataset.tab !== 'items';
			b.disabled = off;
			b.title = off ? t( S.data.kind === 'album' ? 'Add galleries first' : 'Add items first' ) : '';
		} );
		undoBtn.disabled = ! past.length;
		redoBtn.disabled = ! future.length;
		if ( document.activeElement !== nameInput ) {
			nameInput.value = S.name;
		}
		updateSteps();
	}

	/* Files dropped on the panel ------------------------------------------------------------------------ */
	const drop = h( 'div', { class: 'tsl-s-drop', hidden: true }, h( 'p', { text: t( 'Drop photos and videos here' ) } ) );
	const isFiles = ( e ) => D.canUpload && S.data.kind !== 'album' && e.dataTransfer && [ ...e.dataTransfer.types ].includes( 'Files' );
	let depth = 0;
	root.addEventListener( 'dragenter', ( e ) => isFiles( e ) && ++depth && ( drop.hidden = false ) );
	root.addEventListener( 'dragleave', ( e ) => isFiles( e ) && ! --depth && ( drop.hidden = true ) );
	root.addEventListener( 'dragover', ( e ) => isFiles( e ) && e.preventDefault() );
	/** What was dropped, with the files inside its folders, and the names of what cannot be read.
	    The preview has the same function (tsl-editor-frame.js). */
	async function filesOf( data ) {
		const entries = [ ...data.items ].filter( ( x ) => x.kind === 'file' ).map( ( x ) => ( x.webkitGetAsEntry ? x.webkitGetAsEntry() : null ) );
		const files = [ ...data.files ];
		const lost = [];
		if ( ! entries.some( ( x ) => x && x.isDirectory ) ) {
			return { files, lost };
		}
		const out = [];
		const open = async ( entry, deep ) => {
			try {
				if ( entry.isFile ) {
					const file = await new Promise( ( yes, no ) => entry.file( yes, no ) );
					file.taseloPath = entry.fullPath; // the folders it was in
					out.push( file );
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
		return { files: out, lost };
	}
	root.addEventListener( 'drop', ( e ) => {
		if ( isFiles( e ) ) {
			e.preventDefault();
			depth = 0;
			drop.hidden = true;
			filesOf( e.dataTransfer ).then( ( r ) => upload( r.files, r.lost ) );
		}
	} );

	/* Keys --------------------------------------------------------------------------------------------- */
	document.addEventListener( 'keydown', ( e ) => {
		if ( ! ( e.metaKey || e.ctrlKey ) || e.altKey ) {
			return;
		}
		const k = e.key.toLowerCase();
		const typing = e.target.matches && e.target.matches( 'input[type="text"], input[type="search"], input[type="url"], input[type="number"], textarea' );
		if ( k === 's' ) {
			e.preventDefault();
			flush();
		} else if ( ! typing && ( k === 'z' || k === 'y' ) ) {
			e.preventDefault();
			( k === 'y' || e.shiftKey ? redo : undo )();
		}
	} );

	/** Backspace or Delete: the chosen photos leave the gallery (they stay in the media library; Ctrl+Z brings them back). */
	function removeChosen() {
		if ( HOME || document.querySelector( 'dialog[open]' ) || document.body.classList.contains( 'modal-open' ) ) {
			return false;
		}
		// Several photos are chosen in Items, and only there are they in sight: from another tab a key would take them
		// away unseen. One photo is marked in the preview too, whatever the tab.
		if ( S.many && S.many.size && S.tab !== 'items' ) {
			return false;
		}
		if ( S.many && S.many.size ) {
			removeMany();
		} else if ( S.pick && itemKeys().includes( S.pick ) ) {
			remove( S.pick );
		} else {
			return false;
		}
		return true;
	}
	document.addEventListener( 'keydown', ( e ) => {
		if ( ( e.key !== 'Backspace' && e.key !== 'Delete' ) || e.metaKey || e.ctrlKey || e.altKey || e.defaultPrevented ) {
			return;
		}
		const busy = e.target.closest && e.target.closest( 'input, textarea, select, [contenteditable]:not([contenteditable="false"])' );
		if ( ! busy && removeChosen() ) {
			e.preventDefault();
			toast( t( 'Removed from the gallery.' ), undo ); // a key is pressed by mistake more easily than a button
		}
	} );

	/* Large galleries: the details of the other photos arrive a little at a time. */
	( async () => {
		const missing = HOME ? [] : photoIds().filter( ( id ) => ! S.photos[ id ] );
		for ( let i = 0; i < missing.length; i += 400 ) {
			try {
				Object.assign( S.photos, await api( { path: D.path + '/info', method: 'POST', data: { collection: D.collection, ids: missing.slice( i, i + 400 ) } } ) );
			} catch ( e ) {
				// The connection is gone for a moment: the same ones again.
				i -= 400;
				await new Promise( ( done ) => setTimeout( done, 5000 ) );
			}
		}
		if ( missing.length && S.tab === 'items' ) {
			refresh( true );
		}
	} )();

	/* The page of the galleries ------------------------------------------------------------------------
	   Cards: an album is a folder. A card is dragged among the others, or onto an album to go inside. */
	let folder = HOME ? params.get( 'album' ) || '' : '';
	let looking = '';
	let picked = null; // the cards selected, when selecting
	const home = h( 'main', { class: 'tsl-s-home' } );
	const homeBar = h( 'div', { class: 'tsl-s-bar tsl-s-bar--home' } );
	const byId = ( id ) => galleries.find( ( g ) => g.id === id );
	const albumsOf = ( id ) => galleries.filter( ( a ) => a.kind === 'album' && a.items.includes( id ) );
	const itemsOf = ( a ) => a.items.map( byId ).filter( ( g ) => g && g.kind !== 'album' );
	/* What is seen, and in which order: for whoever looks, never for the site. */
	const VIEW = 'taseloGalleryView-' + D.user;
	// Empty and Not on any page: to tidy up (they show only when there is something in them).
	const KINDS = [ [ 'all', 'All' ], [ 'photos', 'Galleries' ], [ 'album', 'Albums' ], [ 'empty', 'Empty' ], [ 'unused', 'Not on any page' ] ];
	const ORDERS = [ [ 'own', 'Your order' ], [ 'name', 'Name' ], [ 'new', 'Newest changed' ] ];
	// How the cards are seen: large, medium, small, or a list of rows.
	const LOOKS = [ [ 'l', 2, 'Large' ], [ 'm', 3, 'Medium' ], [ 's', 4, 'Small' ], [ 'list', 0, 'List' ] ];
	const view = { kind: 'all', order: 'own', look: 'l' };
	try {
		const kept = JSON.parse( localStorage.getItem( VIEW ) ) || {};
		view.kind = KINDS.some( ( x ) => x[ 0 ] === kept.kind ) ? kept.kind : 'all';
		view.order = ORDERS.some( ( x ) => x[ 0 ] === kept.order ) ? kept.order : 'own';
		view.look = LOOKS.some( ( x ) => x[ 0 ] === kept.look ) ? kept.look : 'l';
	} catch ( e ) {}
	const bareCard = ( g ) => g.kind !== 'album' && ! g.count;
	const isUnused = ( g ) => g.kind !== 'album' && ! ( g.pages || [] ).length;
	const tidy = { empty: bareCard, unused: isUnused };
	const byName = new Intl.Collator( document.documentElement.lang || undefined, { numeric: true, sensitivity: 'base' } );
	const PART = 60; // cards drawn at once: the others follow
	let drawn = PART;
	let turn = 0;
	let seen = '';
	let flat = false; // the galleries of the albums are among the others
	let frozen = ''; // why the cards cannot be moved now
	/** The search is there when there is something to look through. */
	const findable = () => !! looking || galleries.filter( ( g ) => ! g.blank ).length > 7;
	const kindNow = () => ( findable() && ( ! folder || wordsOf( looking ).length ) ? view.kind : 'all' );
	const orderNow = () => ( findable() ? view.order : 'own' );
	const shownCards = () => {
		const words = wordsOf( looking );
		const kind = kindNow();
		const a = folder && ! words.length ? byId( folder ) : null;
		// What is in an album is seen in the album, unless someone looks for it.
		const list = ( a ? itemsOf( a ) : galleries.filter( ( g ) => ! g.blank && ( words.length ? hasWords( plain( g.name ), words ) : kind === 'photos' || tidy[ kind ] || g.kind === 'album' || ! albumsOf( g.id ).length ) ) ).filter( ( g ) => kind === 'all' || ( tidy[ kind ] ? tidy[ kind ]( g ) : g.kind === kind ) );
		const nameIn = ( g ) => ( a && X.askEntry && ( a.entries[ g.id ] || {} ).name ) || g.name;
		return orderNow() === 'name' ? list.sort( ( x, y ) => byName.compare( nameIn( x ), nameIn( y ) ) ) : orderNow() === 'new' ? list.sort( ( x, y ) => y.changed - x.changed ) : list;
	};
	/** Saves what has been arranged, seen at once; back = how to undo it. */
	async function arrange( data, text, back ) {
		const before = galleries;
		const set3 = ( g, patch ) => Object.assign( {}, g, patch );
		if ( data.order ) {
			galleries = data.order.map( byId ).concat( galleries.filter( ( g ) => ! data.order.includes( g.id ) ) ).filter( Boolean );
		}
		if ( data.items ) {
			galleries = galleries.map( ( g ) => ( data.items[ g.id ] ? set3( g, { items: data.items[ g.id ], count: data.items[ g.id ].length } ) : g ) );
		}
		drawHome();
		try {
			galleries = ( await api( { path: D.path + '/organise', method: 'POST', data } ) ).galleries;
			drawHome();
			if ( text ) {
				back ? toast( text, () => arrange( back, '' ) ) : toast( text );
			}
		} catch ( e ) {
			galleries = before;
			drawHome();
			fail( e );
		}
	}
	const entriesBack = ( a ) => ( { [ a.id ]: Object.fromEntries( Object.entries( a.entries ).map( ( [ id, e ] ) => [ id, { name: e.name, caption: e.caption, cover: e.cover } ] ) ) } );
	function putInside( g, a ) {
		if ( a.items.includes( g.id ) ) {
			toast( t( '%s is already in this album.', g.name ) );
			return;
		}
		arrange( { items: { [ a.id ]: a.items.concat( g.id ) } }, t( '%1$s is now in %2$s.', g.name, a.name ), { items: { [ a.id ]: a.items } } );
	}
	function putOutside( g ) {
		const a = byId( folder );
		arrange( { items: { [ a.id ]: a.items.filter( ( id ) => id !== g.id ) } }, t( '%s is no longer in this album.', g.name ), { items: { [ a.id ]: a.items }, entries: entriesBack( a ) } );
	}
	/** Puts a card before or after another one. */
	function moveCard( g, target, after ) {
		const whole = folder ? byId( folder ).items : galleries.map( ( x ) => x.id );
		const list = whole.filter( ( id ) => id !== g.id );
		list.splice( list.indexOf( target.id ) + ( after ? 1 : 0 ), 0, g.id );
		if ( list.join() !== whole.join() ) {
			arrange( folder ? { items: { [ folder ]: list } } : { order: list } );
			const all = shownCards();
			speak( t( '%1$s: %2$d of %3$d', g.name, all.findIndex( ( x ) => x.id === g.id ) + 1, all.length ) );
		}
	}
	const changeCover = ( g ) => library( { title: t( 'Cover' ), multiple: false }, ( [ a ] ) => arrange( { covers: { [ g.id ]: a.id } } ) );
	const inAlbums = ( g ) => {
		const all = galleries.filter( ( a ) => a.kind === 'album' );
		askTicks( t( 'Albums of %s', g.name ), all.map( ( a ) => [ a.id, a.name, about( a ), a.picture, a.items.includes( g.id ) ] ), ( ids ) => {
			const items = {};
			all.forEach( ( a ) => {
				if ( ids.includes( a.id ) !== a.items.includes( g.id ) ) {
					items[ a.id ] = ids.includes( a.id ) ? a.items.concat( g.id ) : a.items.filter( ( x ) => x !== g.id );
				}
			} );
			if ( Object.keys( items ).length ) {
				const changed = all.filter( ( a ) => items[ a.id ] );
				arrange( { items }, t( 'The albums of %s have been changed.', g.name ), { items: Object.fromEntries( changed.map( ( a ) => [ a.id, a.items ] ) ), entries: Object.assign( {}, ...changed.map( entriesBack ) ) } );
			}
		}, t( 'There are no albums yet.' ) );
	};
	const rename = ( g ) => askText( t( 'Rename' ), g.name, 60, async ( name ) => {
		try {
			update( await api( { path: D.path + '/rename', method: 'POST', data: { id: g.id, name } } ) );
		} catch ( e ) {
			fail( e );
		}
	} );
	function pick( id ) {
		if ( ! picked.delete( id ) ) {
			picked.add( id );
		}
		drawHome();
		speak( t( '%d selected', picked.size ) );
	}
	/** The album a gallery is opened from. */
	const placeOf = ( g ) => ( ! flat || ( folder && byId( folder ).items.includes( g.id ) ) ? folder : ( albumsOf( g.id )[ 0 ] || { id: '' } ).id );
	function openCard( g ) {
		if ( picked ) {
			pick( g.id );
			return;
		}
		if ( g.kind === 'album' ) {
			openFolder( g.id );
		} else {
			go( g.id, placeOf( g ) );
		}
	}
	function openFolder( id, quiet ) {
		folder = byId( id ) ? id : '';
		picked = null;
		looking = '';
		if ( ! quiet ) {
			history.pushState( null, '', addressOf( '', folder ) );
		}
		drawHome();
		const first = home.querySelector( '.tsl-s-tile > a' ) || homeBar.querySelector( '.tsl-s-crumb' );
		if ( first && ! quiet ) {
			first.focus( { preventScroll: true } );
		}
		speak( folder ? byId( folder ).name : t( 'Galleries' ) );
	}
	function tile( g, i, all ) {
		const a = folder && ! flat ? byId( folder ) : null;
		const own = ( a && X.askEntry && a.entries[ g.id ] ) || {};
		const name = own.name || g.name;
		const album = g.kind === 'album';
		const pictures = album && ! g.own ? itemsOf( g ).map( ( x ) => ( X.askEntry && ( g.entries[ x.id ] || {} ).thumb ) || x.picture ).filter( Boolean ).slice( 0, 4 ) : [ own.thumb || g.picture ].filter( Boolean );
		const places = flat && ! album ? albumsOf( g.id ) : [];
		const li = h( 'li', { 'aria-setsize': all.length, 'aria-posinset': i + 1, class: 'tsl-s-tile' + ( places.length ? ' has-place' : '' ) + ( album ? ' is-album' : '' ) + ( picked && picked.has( g.id ) ? ' is-picked' : '' ), 'data-id': g.id } );
		const more = iconBtn( t( 'Actions for %s', name ), 'more', { class: 'tsl-s-icon tsl-s-icon--sm tsl-s-menu__more', 'aria-haspopup': 'menu', 'aria-expanded': 'false', 'data-tool': 'more-' + g.id, onclick: () => ( P.acting && P.acting.button === more ? closeActions( true ) : menuOf( li, home, more, name, [
			[ t( 'Open' ), 'open', () => openCard( g ) ],
			a && X.askEntry && [ t( 'Name and cover in this album' ), 'pencil', () => X.askEntry( g, own, ( e ) => arrange( { entries: { [ a.id ]: { [ g.id ]: e } } } ) ) ],
			album && X.album && [ t( 'Design of the album' ), 'style', () => go( g.id ) ],
			! a && [ t( 'Rename' ), 'pencil', () => rename( g ) ],
			! a && [ t( 'Change the cover' ), 'photos', () => changeCover( g ) ],
			! a && g.own ? [ t( 'Automatic cover' ), 'refresh', () => arrange( { covers: { [ g.id ]: 0 } } ) ] : null,
			! album && [ t( 'Albums…' ), 'album', () => inAlbums( g ) ],
			! frozen && i > 0 && [ t( 'Move back one place' ), 'left', () => moveCard( g, all[ i - 1 ], false ) ],
			! frozen && i < all.length - 1 && [ t( 'Move forward one place' ), 'right', () => moveCard( g, all[ i + 1 ], true ) ],
			! a && [ t( 'Duplicate' ), 'copy', () => duplicate( g ) ],
			a && [ t( 'Take out of the album' ), 'close', () => putOutside( g ) ],
			! a && [ t( 'Move to the trash' ), 'trash', () => toTrash( g ), 'is-danger' ],
		] ) ) } );
		li.append(
			h( 'a', { href: album ? addressOf( '', g.id ) : addressOf( g.id, placeOf( g ) ), draggable: 'false', 'data-tool': 'card-' + g.id, role: picked ? 'checkbox' : null, 'aria-checked': picked ? String( picked.has( g.id ) ) : null, title: picked || frozen ? null : t( 'Hold Alt and press the arrow keys to move it.' ),
				onclick: ( e ) => {
					if ( ! ( e.metaKey || e.ctrlKey || e.shiftKey ) ) {
						e.preventDefault();
						openCard( g );
					}
				},
				onkeydown: ( e ) => {
					if ( picked && e.key === ' ' ) {
						e.preventDefault();
						pick( g.id );
						return;
					}
					const by = { ArrowLeft: -1, ArrowUp: -1, ArrowRight: 1, ArrowDown: 1 }[ e.key ];
					if ( by && e.altKey && all[ i + by ] && ! frozen && ! picked ) {
						e.preventDefault();
						moveCard( g, all[ i + by ], by > 0 );
					} else if ( by && ! ( e.altKey || e.metaKey || e.ctrlKey || e.shiftKey ) ) {
						const cards = [ ...li.parentNode.children ];
						const row = /Up|Down/.test( e.key ) ? cards.filter( ( x ) => x.offsetTop === cards[ 0 ].offsetTop ).length : getComputedStyle( li.parentNode ).direction === 'rtl' ? -1 : 1;
						const next = cards[ i + by * row ];
						if ( next ) {
							e.preventDefault();
							next.querySelector( 'a' ).focus();
						}
					}
				},
			}, h( 'span', { class: 'tsl-s-tile__cover' + ( pictures.length > 1 ? ' is-many' : '' ) }, pictures.length ? pictures.map( ( src ) => h( 'img', { loading: 'lazy', decoding: 'async', src, alt: '', draggable: 'false' } ) ) : icon( album ? 'album' : 'photos' ) ),
				h( 'b', { text: name } ), h( 'small', {}, album ? h( 'span', { class: 'tsl-s-menu__kind', text: t( 'Album' ) } ) : null, album ? about( g ) : stateCard( g ) ),
				// The pages that show it: so nobody wonders where it is, or deletes one a page needs.
				( g.pages || [] ).length ? h( 'small', { class: 'tsl-s-tile__pages', title: g.pages.map( ( x ) => x.title ).join( ', ' ) }, icon( 'use' ), h( 'span', { text: t( 'On: %s', g.pages[ 0 ].title + ( g.pages[ 0 ].status ? ' (' + t( 'draft' ) + ')' : '' ) ) } ), g.pages.length > 1 ? h( 'span', { class: 'tsl-s-tile__more', text: t( '+%d more', g.pages.length - 1 ) } ) : null ) : null ),
			picked ? h( 'span', { class: 'tsl-s-tile__tick', 'aria-hidden': 'true' }, icon( 'check' ) ) : more,
			// An empty gallery says what to do next, on its card: it opens on Media, where photos are added.
			...( ! album && ! g.count && ! picked ? [ btn( t( 'Add photos' ), { class: 'tsl-s-btn tsl-s-tile__add', 'aria-label': t( 'Add photos' ) + ': ' + name, onclick: () => openCard( g ) }, 'plus' ) ] : [] )
		);
		if ( places.length ) {
			li.append( h( 'p', { class: 'tsl-s-tile__place' }, icon( 'album' ), places.map( ( x ) => ( picked ? h( 'span', { text: x.name } ) : h( 'a', { href: addressOf( '', x.id ), text: x.name, 'aria-label': t( 'Open the album %s', x.name ), onclick: ( e ) => {
				if ( ! ( e.metaKey || e.ctrlKey || e.shiftKey ) ) {
					e.preventDefault();
					openFolder( x.id );
				}
			} } ) ) ) ) );
		}
		return li;
	}
	const newInside = async () => {
		if ( opening ) {
			return;
		}
		opening = true;
		try {
			const a = byId( folder );
			const r = await api( { path: D.path + '/create', method: 'POST', data: { name: t( 'New gallery' ) } } );
			await api( { path: D.path + '/organise', method: 'POST', data: { items: { [ a.id ]: a.items.concat( r.id ) } } } );
			later( { text: '%s is ready. You can change its name now.', name: r.name, made: r.id, from: '' } );
			await go( r.id, a.id );
		} catch ( e ) {
			fail( e );
		}
		opening = false;
	};
	function addInside() {
		const a = byId( folder );
		askTicks( t( 'Add galleries' ), galleries.filter( ( g ) => g.kind !== 'album' && ! g.blank ).map( ( g ) => [ g.id, g.name, state( g ), g.thumb, a.items.includes( g.id ) ] ), ( ids ) => {
			const list = a.items.filter( ( id ) => ids.includes( id ) || ! byId( id ) ).concat( ids.filter( ( id ) => ! a.items.includes( id ) ) );
			if ( list.join() !== a.items.join() ) {
				arrange( { items: { [ a.id ]: list } }, t( 'The galleries of %s have been changed.', a.name ), { items: { [ a.id ]: a.items }, entries: entriesBack( a ) } );
			}
		}, t( 'Create a gallery first.' ) );
	}
	const search = finder( t( 'Search galleries' ), ( text ) => {
		looking = text;
		drawHome();
		sayFound();
	}, { 'aria-keyshortcuts': '/' } );
	const searchInput = search.querySelector( 'input' );
	searchInput.addEventListener( 'keydown', ( e ) => {
		const first = e.key === 'ArrowDown' && home.querySelector( '.tsl-s-tile > a' );
		if ( first ) {
			e.preventDefault();
			first.focus();
		}
	} );
	const sayFound = () => {
		const n = shownCards().length;
		speakSoon( n || ! wordsOf( looking ).length ? t( '%d found', n ) : t( 'No gallery or album has this name.' ) );
	};
	function look( patch ) {
		Object.assign( view, patch );
		try {
			localStorage.setItem( VIEW, JSON.stringify( view ) );
		} catch ( e ) {}
		drawHome();
		sayFound();
	}
	function endSearch() {
		looking = '';
		drawHome();
		const back = findBar.hidden ? home.querySelector( '.tsl-s-tile > a' ) : searchInput;
		if ( back ) {
			back.focus();
		}
	}
	const kinds = h( 'div', { class: 'tsl-s-seg tsl-s-kinds', role: 'group', 'aria-label': t( 'What to show' ) }, KINDS.map( ( [ key, label ] ) => h( 'button', { type: 'button', 'data-kind': key, text: t( label ), onclick: () => look( { kind: key } ) } ) ) );
	const orders = h( 'select', { class: 'tsl-s-input', 'aria-label': t( 'Order' ), onchange: ( e ) => look( { order: e.target.value } ) }, ORDERS.map( ( [ value, label ] ) => h( 'option', { value, text: t( label ) } ) ) );
	const findNote = h( 'p', { class: 'tsl-s-help' } );
	const looks = h( 'div', { class: 'tsl-s-seg tsl-s-sizes', role: 'group', 'aria-label': t( 'How to see them' ) }, LOOKS.map( ( [ key, n, words ] ) => h( 'button', { type: 'button', 'data-look': key, title: t( words ), 'aria-label': t( words ), onclick: () => look( { look: key } ) }, n ? squaresIcon( n ) : icon( 'list' ) ) ) );
	const findBar = h( 'div', { class: 'tsl-s-home__find', role: 'search' }, search, kinds, orders, looks, findNote );
	home.addEventListener( 'keydown', ( e ) => {
		if ( e.key === 'Escape' && looking && ! e.defaultPrevented ) {
			e.preventDefault();
			endSearch();
		}
	} );
	const soon = window.requestIdleCallback ? ( fn ) => window.requestIdleCallback( fn, { timeout: 250 } ) : ( fn ) => setTimeout( fn, 40 );
	function startPick() {
		picked = new Set();
		drawHome();
		const first = home.querySelector( '.tsl-s-tile > a' );
		if ( first ) {
			first.focus( { preventScroll: true } );
		}
	}
	function drawHome() {
		closeActions();
		const a = byId( folder );
		folder = a ? folder : '';
		const active = document.activeElement;
		const tool = active && home.contains( active ) ? active.dataset.tool : '';
		const crumb = ( text, here, onclick ) => here ? h( 'span', { class: 'tsl-s-crumb', 'aria-current': 'page' }, h( 'h1', { text } ) ) : h( 'a', { class: 'tsl-s-crumb', href: addressOf( '' ), 'data-out': '1', onclick: ( e ) => {
			e.preventDefault();
			onclick();
		} }, icon( 'photos' ), h( 'span', { text } ) );
		const words = wordsOf( looking );
		const kind = kindNow();
		flat = words.length > 0 || kind === 'photos';
		frozen = words.length ? t( 'To move the cards, clear the search.' ) : orderNow() !== 'own' ? t( 'Only you see this order. To move the cards, choose “Your order”.' ) : kind === 'photos' ? t( 'To move the cards, choose “All”.' ) : '';
		findBar.hidden = ! findable();
		if ( searchInput.value !== looking ) {
			searchInput.value = looking;
		}
		kinds.hidden = !! folder && ! words.length;
		kinds.querySelectorAll( 'button' ).forEach( ( b ) => {
			b.setAttribute( 'aria-pressed', String( b.dataset.kind === view.kind ) );
			// Empty and Not on any page: with how many, and only when there are some (or when chosen).
			const test = tidy[ b.dataset.kind ];
			if ( test ) {
				const n = galleries.filter( ( g ) => ! g.blank && test( g ) ).length;
				b.hidden = ! n && view.kind !== b.dataset.kind;
				b.textContent = t( KINDS.find( ( x ) => x[ 0 ] === b.dataset.kind )[ 1 ] ) + ' (' + n + ')';
			}
		} );
		looks.querySelectorAll( 'button' ).forEach( ( b ) => b.setAttribute( 'aria-pressed', String( b.dataset.look === view.look ) ) );
		orders.value = view.order;
		homeBar.querySelector( '.tsl-s-title' ).replaceChildren( h( 'nav', { class: 'tsl-s-crumbs', 'aria-label': t( 'You are here' ) }, crumb( t( 'Galleries' ), ! a, () => openFolder( '' ) ), a ? [ icon( 'right' ), crumb( a.name, true ) ] : null ) );
		const tools2 = homeBar.querySelector( '.tsl-s-actions' );
		tools2.querySelectorAll( '[data-home]' ).forEach( ( n ) => n.remove() );
		const some2 = picked ? [ ...picked ].map( byId ).filter( Boolean ) : [];
		const leave = () => {
			picked = null;
			drawHome();
			( tools2.querySelector( '[data-tool="select"]' ) || tools2.querySelector( 'button' ) ).focus();
		};
		const asked = ( text, props, ico, fn ) => btn( text, Object.assign( { 'data-home': '1', onclick: () => ( some2.length ? fn() : toast( t( 'Select something first.' ) ) ) }, props ), ico );
		const everyone = shownCards();
		const whole = everyone.length > 0 && everyone.every( ( g ) => picked && picked.has( g.id ) );
		const unseen = some2.filter( ( g ) => ! everyone.includes( g ) ).length;
		tools2.prepend( ...( picked ? [
			h( 'span', { class: 'tsl-s-help', 'data-home': '1', text: unseen ? t( '%1$d selected, %2$d of them not shown now', some2.length, unseen ) : t( '%d selected', some2.length ) } ),
			btn( t( whole ? 'Select none' : 'Select all' ), { 'data-home': '1', onclick: () => {
				// What was chosen in another search stays chosen.
				everyone.forEach( ( g ) => ( whole ? picked.delete( g.id ) : picked.add( g.id ) ) );
				drawHome();
				speak( t( '%d selected', picked.size ) );
				tools2.querySelector( 'button' ).focus();
			} } ),
			asked( t( 'Add to an album' ), {}, 'album', () => {
				const ids = some2.filter( ( g ) => g.kind !== 'album' ).map( ( g ) => g.id );
				const albums = galleries.filter( ( x ) => x.kind === 'album' );
				askTicks( t( 'Add to an album' ), albums.map( ( x ) => [ x.id, x.name, about( x ), x.picture, false ] ), ( into ) => {
					const items = Object.fromEntries( into.map( byId ).map( ( x ) => [ x.id, x.items.concat( ids.filter( ( id ) => ! x.items.includes( id ) ) ) ] ) );
					const back = Object.fromEntries( into.map( byId ).map( ( x ) => [ x.id, x.items ] ) );
					picked = null;
					into.length && ids.length ? arrange( { items }, t( 'Galleries added: %d', ids.length ), { items: back } ) : drawHome();
				}, t( 'There are no albums yet.' ) );
			} ),
			asked( t( 'Export' ), {}, 'export', () => exportFile( some2.map( ( g ) => g.id ) ) ),
			a && ! flat ? asked( t( 'Take out of the album' ), {}, 'close', () => {
				const ids = some2.map( ( g ) => g.id );
				picked = null;
				arrange( { items: { [ a.id ]: a.items.filter( ( id ) => ! ids.includes( id ) ) } }, t( 'Galleries taken out of the album: %d', ids.length ), { items: { [ a.id ]: a.items }, entries: entriesBack( a ) } );
			} ) : null,
			asked( t( 'Move to the trash' ), { class: 'tsl-s-btn tsl-s-danger' }, 'trash', async () => {
				const ids = some2.map( ( g ) => g.id );
				const move = async () => {
					picked = null;
					const r = await several( 'move', ids );
					if ( r ) {
						toast( t( 'In the trash: %d. Blocks that show them now show nothing.', r.keys.length ), () => several( 'restore', r.keys.slice().reverse() ) );
					}
				};
				// Galleries that pages show: say which pages first, as for one gallery.
				const pages = some2.flatMap( ( g ) => g.pages || [] ).filter( ( x, i, all ) => all.findIndex( ( y ) => y.edit === x.edit ) === i );
				if ( pages.length ) {
					ask( t( 'Move to the trash: %d?', ids.length ), [
						h( 'p', { text: t( 'These pages show some of them. After this they show nothing in their place, until you bring them back from the trash.' ) } ),
						h( 'ul', { class: 'tsl-s-ticks' }, pages.map( ( x ) => h( 'li', {}, h( 'a', { href: x.edit, target: '_blank', rel: 'noopener', text: x.title } ) ) ) ),
					], move, t( 'Move to the trash' ) );
					return;
				}
				await move();
			} ),
			btn( t( 'Done' ), { 'data-home': '1', class: 'tsl-s-btn tsl-s-btn--main', onclick: leave } ),
		] : a ? [
			everyone.length ? btn( t( 'Select' ), { 'data-home': '1', 'data-tool': 'select', onclick: startPick } ) : '',
			X.album ? btn( t( 'Design of the album' ), { 'data-home': '1', onclick: () => go( a.id ) }, 'style' ) : '',
			btn( t( 'New gallery' ), { 'data-home': '1', onclick: newInside } ),
			btn( t( 'Add galleries' ), { 'data-home': '1', class: 'tsl-s-btn tsl-s-btn--main', onclick: addInside }, 'plus' ),
		] : [
			// What is used now and then: quiet, as icons; one main button.
			everyone.length ? btn( t( 'Select' ), { 'data-home': '1', 'data-tool': 'select', onclick: startPick } ) : '',
			trashed.length ? btn( String( trashed.length ), { 'data-home': '1', class: 'tsl-s-btn tsl-s-btn--quiet', 'aria-label': t( 'Trash' ) + ' (' + trashed.length + ')', title: t( 'Trash' ), onclick: () => askTrash() }, 'trash' ) : '',
			iconBtn( t( 'Import galleries from a file' ), 'import', { 'data-home': '1', 'data-tool': 'file', class: 'tsl-s-icon tsl-s-icon--bar', onclick: importFile } ),
			D.settings ? iconBtn( t( 'Settings' ), 'gear', { 'data-home': '1', 'data-tool': 'settings', class: 'tsl-s-icon tsl-s-icon--bar', onclick: openSettings } ) : '',
			btn( t( 'New album' ), { 'data-home': '1', title: t( 'Brings galleries together' ), onclick: addAlbum }, 'album' ),
			btn( t( 'New gallery' ), { 'data-home': '1', class: 'tsl-s-btn tsl-s-btn--main', onclick: addGallery }, 'plus' ),
		] ).filter( Boolean ) );
		// Galleries of another plugin on this site: said once, above the cards, with the button to bring them here.
		const importNote = ! a && ! picked && D.import.length ? h( 'div', { class: 'tsl-s-import-note' },
			h( 'p', { text: D.import.length > 1 ? t( 'Other gallery plugins have galleries on this site.' ) : t( '%s has galleries on this site.', D.import[ 0 ].name ) } ),
			btn( D.import.length > 1 ? t( 'Import from another plugin' ) : t( 'Import from %s', D.import[ 0 ].name ), { 'data-tool': 'import', onclick: askImport } )
		) : null;
		const all = everyone;
		const list = h( 'ul', { class: 'tsl-s-tiles is-' + view.look } );
		const add = ( n ) => {
			const from = list.children.length;
			list.append( ...all.slice( from, from + n ).map( ( g, i ) => tile( g, from + i, all ) ) );
			drawn = Math.max( PART, list.children.length );
		};
		// The same cards as before are drawn again all at once: the page stays where it is.
		const sign = [ folder, words.join( ' ' ), kind, orderNow() ].join( '|' );
		const mine = ++turn;
		add( sign === seen ? drawn : PART );
		seen = sign;
		const rest = () => {
			if ( mine === turn && list.children.length < all.length ) {
				add( PART );
				soon( rest );
			}
		};
		soon( rest );
		const nothing = words.length ? t( 'No gallery or album has this name.' ) : a ? t( 'This album is empty' ) : kind === 'album' ? t( 'There are no albums yet.' ) : t( 'No galleries yet' );
		const asks = words.length || kind !== 'all';
		const plainList = ! words.length && kind === 'all' && ! a; // the asks only in the list of everything, not in a search or an album
		home.querySelector( '.tsl-s-home__in' ).replaceChildren( ...[
			plainList ? P.askCard( D.ask ) : null,
			importNote,
			all.length ? list : h( 'div', { class: 'tsl-s-empty' }, h( 'h2', { text: nothing } ), asks ? null : h( 'p', { text: a ? t( 'An album brings several galleries together: add them, or create a new one here.' ) : t( 'Create your first gallery: photos, videos and audio together.' ) } ),
				words.length ? btn( t( 'Clear the search' ), { class: 'tsl-s-btn tsl-s-btn--main', onclick: endSearch } ) : null,
				kind !== 'all' ? btn( t( 'Show galleries and albums' ), { onclick: () => {
					look( { kind: 'all' } );
					searchInput.focus();
				} } ) : null,
				asks || a ? null : btn( t( 'New gallery' ), { class: 'tsl-s-btn tsl-s-btn--main', onclick: addGallery }, 'plus' ) ),
			all.length > 1 && ! picked && ! frozen ? h( 'p', { class: 'tsl-s-help', text: ( a ? t( 'Drag the cards to reorder them, or onto “Galleries” to take them out. Your site changes at once.' ) : t( 'Drag the cards to reorder them, or onto an album to put a gallery inside. Your site changes at once.' ) ) } ) : '',
			plainList && all.length ? P.askLine( D.ask ) : null,
		].filter( Boolean ) );
		findNote.textContent = [ asks && all.length ? t( '%d found', all.length ) : '', all.length > 1 ? frozen : '' ].filter( Boolean ).join( ' · ' );
		dragCards( list );
		if ( tool ) {
			const again3 = home.querySelector( '[data-tool="' + tool + '"]' );
			if ( again3 ) {
				again3.focus( { preventScroll: true } );
			}
		}
	}
	/** Mouse: drag a card. Finger: hold it first. */
	function dragCards( list ) {
		list.addEventListener( 'pointerdown', ( e ) => {
			const li = e.target.closest( '.tsl-s-tile' );
			if ( ! li || e.button !== 0 || frozen || picked || e.target.closest( 'button, .tsl-s-menu__actions' ) ) {
				return;
			}
			const g = byId( li.dataset.id );
			const touch = e.pointerType !== 'mouse';
			const top0 = home.scrollTop;
			const edge = home.getBoundingClientRect();
			let ready2 = ! touch;
			let moving = false;
			let to = null; // { el, how: in, out, before or after }
			const hold = touch ? setTimeout( () => {
				ready2 = true;
				li.classList.add( 'is-held' );
				if ( navigator.vibrate ) {
					navigator.vibrate( 15 );
				}
			}, 320 ) : 0;
			const mark = ( next ) => {
				if ( to ) {
					to.el.classList.remove( 'is-in', 'is-out', 'is-before', 'is-after' );
				}
				to = next;
				if ( to ) {
					to.el.classList.add( 'is-' + to.how );
				}
			};
			const move = ( ev ) => {
				const x = ev.clientX - e.clientX;
				const y = ev.clientY - e.clientY;
				if ( ev.pointerId !== e.pointerId || ( ! moving && Math.hypot( x, y ) < 6 ) ) {
					return;
				}
				if ( ! ready2 ) {
					end( false ); // it is a scroll
					return;
				}
				ev.preventDefault();
				moving = true;
				closeActions();
				li.classList.add( 'is-held' );
				li.style.transform = 'translate(' + x + 'px,' + ( y + home.scrollTop - top0 ) + 'px) rotate(1.5deg)';
				const at = document.elementFromPoint( ev.clientX, ev.clientY );
				const out = at && at.closest( '[data-out]' );
				const card = at && at.closest( '.tsl-s-tile' );
				if ( out ) {
					mark( { el: out, how: 'out' } );
				} else if ( card && card !== li && list.contains( card ) ) {
					const b = card.getBoundingClientRect();
					const part = ( ev.clientX - b.left ) / b.width;
					const rtl = getComputedStyle( list ).direction === 'rtl';
					const into = card.matches( '.is-album' ) && g.kind !== 'album' && part > 0.2 && part < 0.8;
					mark( { el: card, how: into ? 'in' : ( part > 0.5 ) !== rtl ? 'after' : 'before' } );
				} else {
					mark( null );
				}
				home.scrollTop += ev.clientY < edge.top + 50 ? -12 : ev.clientY > edge.bottom - 50 ? 12 : 0;
			};
			const end = ( keep ) => {
				clearTimeout( hold );
				document.removeEventListener( 'pointermove', move );
				document.removeEventListener( 'pointerup', up );
				document.removeEventListener( 'pointercancel', stop );
				document.removeEventListener( 'touchmove', still );
				document.removeEventListener( 'keydown', key, true );
				li.classList.remove( 'is-held' );
				li.style.transform = '';
				const { el, how } = to || {};
				mark( null );
				if ( moving || ( touch && ready2 ) ) {
					// The click that ends a drag opens nothing.
					const eat = ( ev ) => {
						ev.preventDefault();
						ev.stopPropagation();
					};
					document.addEventListener( 'click', eat, { capture: true, once: true } );
					setTimeout( () => document.removeEventListener( 'click', eat, true ), 60 );
				}
				if ( keep && moving && el ) {
					const other = byId( el.dataset.id );
					how === 'out' ? putOutside( g ) : how === 'in' ? putInside( g, other ) : moveCard( g, other, how === 'after' );
				}
			};
			const up = ( ev ) => ev.pointerId === e.pointerId && end( true );
			const stop = ( ev ) => ev.pointerId === e.pointerId && end( false );
			const still = ( ev ) => ready2 && ev.preventDefault();
			const key = ( ev ) => {
				if ( ev.key === 'Escape' ) {
					ev.preventDefault();
					end( false );
				}
			};
			document.addEventListener( 'pointermove', move, { passive: false } );
			document.addEventListener( 'pointerup', up );
			document.addEventListener( 'pointercancel', stop );
			document.addEventListener( 'touchmove', still, { passive: false } );
			document.addEventListener( 'keydown', key, true );
		} );
		list.addEventListener( 'contextmenu', ( e ) => list.querySelector( '.is-held' ) && e.preventDefault() );
		list.addEventListener( 'dragstart', ( e ) => e.preventDefault() );
	}
	/** Files chosen in Media of WordPress: into which gallery, or a new one made with them. */
	function whereTo( ids ) {
		const n = ids.split( ',' ).filter( Boolean ).length;
		const name = 'tsl-s-to-' + ++uid;
		const row = ( value, label, more, pic, on ) => h( 'li', {}, h( 'label', {}, h( 'input', { type: 'radio', name, value, checked: on } ), pic, h( 'span', {}, h( 'b', { text: label } ), h( 'small', { text: more } ) ) ) );
		const list = h( 'ul', { class: 'tsl-s-ticks tsl-s-ticks--one' },
			row( '', t( 'New gallery with these' ), t( 1 === n ? '%d file' : '%d files', n ), h( 'span', { class: 'tsl-s-noimg' }, icon( 'plus' ) ), true ),
			galleries.filter( ( g ) => g.kind !== 'album' && ! g.blank && ! g.auto ).map( ( g ) => row( g.id, g.name, holds( g ), picture( g.thumb ), false ) )
		);
		ask( t( 'Add to Taselo Gallery' ), [ list ], () => {
			const to = list.querySelector( 'input:checked' ).value;
			if ( to ) {
				job( t( 'Loading…' ), { delay: 300 } );
				location.href = addressOf( to ) + '&add=' + encodeURIComponent( ids );
			} else {
				open( '/create', { name: t( 'New gallery' ) }, '', { add: ids } );
			}
		}, t( 'Add' ) );
		list.querySelector( 'input' ).focus();
	}
	function startHome() {
		homeBar.append( backBtn, h( 'div', { class: 'tsl-s-title' } ), h( 'div', { class: 'tsl-s-actions' }, wideBtn ) );
		home.append( findBar, h( 'div', { class: 'tsl-s-home__in' } ) );
		root.classList.add( 'is-home' );
		root.replaceChildren( homeBar, home, toasts );
		drawExpanded();
		drawHome();
		height();
		window.addEventListener( 'popstate', () => openFolder( new URLSearchParams( location.search ).get( 'album' ) || '', true ) );
		earlier();
		// From the Settings and New gallery buttons of Taselo Hub.
		const asked = new URLSearchParams( location.search );
		if ( asked.has( 'new' ) ) {
			asked.delete( 'new' );
			history.replaceState( history.state, '', location.pathname + '?' + asked.toString() );
			addGallery();
		}
		if ( asked.has( 'add' ) ) {
			const ids = asked.get( 'add' );
			asked.delete( 'add' );
			history.replaceState( history.state, '', location.pathname + '?' + asked.toString() );
			whereTo( ids );
		}
		if ( asked.has( 'settings' ) && D.settings ) {
			asked.delete( 'settings' );
			history.replaceState( history.state, '', location.pathname + '?' + asked.toString() );
			openSettings();
		}
	}

	/* “/” goes to the search, unless something else is being written. Ctrl/Cmd + K too, where WordPress does not use it. */
	document.addEventListener( 'keydown', ( e ) => {
		const slash = e.key === '/' && ! ( e.metaKey || e.ctrlKey || e.altKey );
		const k = ( e.metaKey || e.ctrlKey ) && ! ( e.altKey || e.shiftKey ) && e.key.toLowerCase() === 'k' && ! window.wp.coreCommands;
		const busy = e.target.closest && e.target.closest( 'input:not([type="checkbox"], [type="range"], [type="color"]), textarea, select, [contenteditable]:not([contenteditable="false"])' );
		if ( e.defaultPrevented || ! ( slash || k ) || busy || P.acting || ( HOME && findBar.hidden ) || document.body.classList.contains( 'modal-open' ) || document.querySelector( 'dialog[open]' ) ) {
			return;
		}
		e.preventDefault();
		if ( ! HOME && root.classList.contains( 'is-alone' ) ) {
			showRail( true );
		}
		const field = HOME ? searchInput : settingInput;
		field.focus();
		field.select();
	} );

	/* For add-ons --------------------------------------------------------------------------------------- */
	const kit = {
		// The state of the panel and the page.
		devices, device, fit, D, S, X, api, t, speak, clone,
		// Making the screens.
		h, icon, btn, iconBtn, SVG,
		// Changing, saving, showing.
		change, set, snapshot, preview, post, stage, frame, save, settle, takeOver, notTaken, go,
		// Asking and telling.
		ask, askText, askTicks, menuOf, closeActions, toast, fail, later, job,
		// Options and items.
		plain, options, facts, valueOf, control, group, drawing, idOf, fileOf, itemKeys, photoIds, fileItems, nameOf, isAudio, isRemote, isFile,
		// Media.
		choose, move, know, library, near, send, calmly, addMedia,
		// The parts of the screen.
		refresh, state, picture, rail, panel, update, root, setStack,
	};
	// What changes is always asked for anew.
	Object.defineProperties( kit, {
		watchers: { get: () => watchers },
		acting: { get: () => P.acting },
		others: { get: () => D.others },
		opening: { get: () => opening, set: ( on ) => ( opening = on ) },
		working: { get: () => covering, set: ( n ) => ( covering = n ) },
	} );
	[].concat( window.taseloGalleryPanel || [] ).forEach( ( add ) => Object.assign( X, add( kit ) ) );
	Object.assign( SHAPES, X.shapes );
	Object.assign( SPIN, X.spin );
	Object.assign( SCREENS, X.screens );
	Object.assign( HEIGHTS, X.heights );
	Object.assign( facts, X.facts );

	/* Start ---------------------------------------------------------------------------------------------- */
	if ( HOME ) {
		startHome();
		// The address of a gallery that is not in the list any more: the trash if it is there, else that it is gone.
		if ( D.lost ) {
			params.delete( 'collection' );
			history.replaceState( history.state, '', location.pathname + '?' + params );
			trashed.some( ( g ) => g.id === D.lost ) ? askTrash( D.lost ) : toast( t( 'This gallery has been deleted.' ) );
		}
		try {
			const brought = JSON.parse( sessionStorage.getItem( BROUGHT ) || 'null' );
			sessionStorage.removeItem( BROUGHT );
			if ( brought ) {
				broughtFile( brought.made, brought.seen );
			}
		} catch ( e ) {}
		return;
	}
	if ( S.data.kind === 'album' && ! X.album ) {
		location.replace( addressOf( '', D.collection ) ); // A folder has no page of its own.
		return;
	}
	if ( S.data.kind === 'album' ? ! S.data.albums.length : ! S.data.items.length ) {
		S.tab = 'items';
	}
	root.replaceChildren( header, h( 'div', { class: 'tsl-s-body' }, stage, rail ), drop, toasts );
	height();
	status( 'saved' );
	device( 'computer' );
	refresh( true );
	preview( 0 );
	earlier();
	if ( params.has( 'add' ) ) {
		const ids = params.get( 'add' );
		params.delete( 'add' );
		history.replaceState( history.state, '', location.pathname + '?' + params.toString() );
		fromMedia( ids );
	} else if ( stepsOn && ! stepsKept.welcomed && isEmpty() ) {
		welcome();
	}
} )();
