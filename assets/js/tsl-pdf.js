/**
 * A PDF in the panel of Taselo Gallery: its pages become pictures here, in the browser, and go in the gallery
 * as photos, with Book as the layout. The reader of PDFs (assets/pdf, PDF.js) is loaded when one is chosen.
 *
 * Other scripts join in before this one: window.taseloGalleryPdf = [ ( kit ) => ( { … } ) ]. Each may answer with:
 * read( doc, page ) more that is kept of a page; acts( pdf ) more for the card of a book; fields( pdf, edit ) more
 * choices on that card, each kept with the book by edit( { … } ); added( made ) the pages that were added, each with
 * what read() gave (its more); asks( parts, how ) more choices in the window of a new PDF: { nodes, read() }, read giving
 * what is kept with the new book (with layout: the one an empty gallery takes, Book when none); say( words ) other
 * words for the panel's own, for the layout of an add-on.
 */
( function () {
	'use strict';

	const SIDE = 2400; // the long side of a page, in pixels: small print reads well on a phone, enlarged
	const SHARP = 4000; // the long side of a page of small print (a price list), so that it is sharp in the lightbox, zoomed in
	const CANVAS = 16e6; // the most pixels of a drawing: Safari on a phone draws no more
	const LANES = 3; // pages on their way to the site at once

	( window.taseloGalleryPanel = window.taseloGalleryPanel || [] ).push( ( K ) => {
		const { D, S, X, api, t, speak, h, icon, btn, change, ask, toast, job, know, send, refresh } = K;
		/* What add-ons add: see above. */
		const parts = [];
		const answers = ( what, ...about ) => parts.filter( ( p ) => p[ what ] ).map( ( p ) => p[ what ]( ...about ) );
		/** The panel's words, or those an add-on says instead (its layout calls a book something else). */
		const say = ( words, ...more ) => {
			const other = answers( 'say', words ).find( Boolean );
			return other ? t( other, ...more ) : t( words, ...more );
		};
		if ( ! D.pdf ) {
			return {};
		}
		K.SVG.pdf = 'M6 3h8l4 4v14H6zM14 3v4h4M9 12h6M9 16h6';
		const was = { start: X.start, started: X.started };
		const isPdf = ( f ) => /\.pdf$/i.test( f.name ) || f.type === 'application/pdf';
		const inBook = ( pdf, m ) => m.kind === 'photo' && pdf.pages.includes( m.id );
		/* The books of this gallery, each from a PDF (what was saved when a gallery had one is the first). */
		const books = () => ( Array.isArray( S.data.pdfs ) ? S.data.pdfs : [ S.data.pdf ] ).filter( ( pdf ) => pdf && Array.isArray( pdf.pages ) && S.data.items.some( ( m ) => inBook( pdf, m ) ) ).map( ( pdf ) => [ S.data.items.findIndex( ( m ) => inBook( pdf, m ) ), pdf ] ).sort( ( a, b ) => a[ 0 ] - b[ 0 ] ).map( ( x ) => x[ 1 ] ); // in the order of the wall
		const keep = ( list ) => {
			S.data.pdfs = list.length ? list : null;
			delete S.data.pdf;
		};
		/* The reader -------------------------------------------------------------------------------------- */
		let reader = null;
		const at = ( file ) => D.pdf.reader + file + '?ver=' + D.pdf.v;
		const load = () => ( reader = reader || import( at( 'pdf.min.js' ) ).then( ( lib ) => {
			lib.GlobalWorkerOptions.workerSrc = at( 'pdf.worker.min.js' );
			return lib;
		} ).catch( ( e ) => {
			reader = null;
			throw e;
		} ) );
		async function open( file, password ) {
			const lib = await load();
			return lib.getDocument( {
				data: new Uint8Array( await file.arrayBuffer() ),
				password,
				cMapUrl: D.pdf.reader + 'cmaps/',
				cMapPacked: true,
				standardFontDataUrl: D.pdf.reader + 'standard_fonts/',
				wasmUrl: D.pdf.reader + 'wasm/',
				iccUrl: D.pdf.reader + 'iccs/',
				isEvalSupported: false,
			} ).promise;
		}
		/** One page as a picture: so many pixels on its long side (a spread: on each of its pages). */
		async function draw( page, side, two = false ) {
			const one = page.getViewport( { scale: 1 } );
			const k = two ? 2 : 1;
			const scale = Math.min( side / Math.max( one.width / k, one.height ), Math.sqrt( Math.min( CANVAS, side * side * k ) / ( one.width * one.height ) ) );
			const viewport = page.getViewport( { scale } );
			const canvas = document.createElement( 'canvas' );
			canvas.width = Math.round( viewport.width );
			canvas.height = Math.round( viewport.height );
			// As for printing: drawn without waiting for the screen, it goes on when another tab is in front.
			await page.render( { canvas, viewport, background: '#ffffff', intent: 'print' } ).promise;
			return canvas;
		}
		const blobOf = ( canvas, type, q ) => new Promise( ( done ) => canvas.toBlob( done, type, q ) );
		let webp = true;
		async function pictureOf( canvas, q = 0.86 ) {
			const blob = webp && await blobOf( canvas, 'image/webp', q );
			webp = !! blob && blob.type === 'image/webp';
			return webp ? blob : blobOf( canvas, 'image/jpeg', q + 0.02 ); // Safari makes no webp
		}
		/** The smaller copies of a page, each made from the one before: the site, which is slow at it, makes none. */
		async function copiesOf( canvas ) {
			const out = {};
			const list = Object.entries( D.pdf.sizes || {} ).sort( ( a, b ) => Math.max( b[ 1 ].width, b[ 1 ].height ) - Math.max( a[ 1 ].width, a[ 1 ].height ) );
			let from = canvas;
			const own = [];
			for ( const [ name, size ] of list ) {
				const w = Number( size.width ) || 0;
				const hh = Number( size.height ) || 0;
				const cut = size.crop && w && hh;
				const k = cut ? Math.max( w / from.width, hh / from.height ) : Math.min( w ? w / from.width : Infinity, hh ? hh / from.height : Infinity );
				if ( ! ( k < 1 ) ) {
					continue;
				}
				const c = document.createElement( 'canvas' );
				c.width = cut ? w : Math.max( 1, Math.round( from.width * k ) );
				c.height = cut ? hh : Math.max( 1, Math.round( from.height * k ) );
				own.push( c );
				const x = c.getContext( '2d' );
				x.imageSmoothingQuality = 'high';
				x.drawImage( from, ( c.width - from.width * k ) / 2, ( c.height - from.height * k ) / 2, from.width * k, from.height * k );
				out[ name ] = await pictureOf( c, 0.82 );
				if ( ! cut ) {
					from = c;
				}
			}
			own.forEach( ( c ) => ( c.width = c.height = 0 ) );
			return out;
		}
		/** A page goes to the site with its copies. Should that fail, it goes alone, as any photo. */
		async function sendPage( picture, copies, stopper ) {
			const form = new FormData();
			form.append( 'file', picture, picture.name );
			Object.entries( copies ).forEach( ( [ name, blob ] ) => form.append( 'taselo_sizes[' + name + ']', blob, name + '.' + blob.type.split( '/' )[ 1 ] ) );
			try {
				return await api( { path: '/wp/v2/media?' + new URLSearchParams( Object.assign( {}, D.mediaArgs, { taselo_page: 1 } ) ), method: 'POST', body: form } );
			} catch ( e ) {
				if ( ! stopper.on ) {
					throw e;
				}
				return send( picture, () => {}, { stop() {} } );
			}
		}
		/**
		 * Pages side by side: two pages of a magazine on one page of the PDF, as InDesign saves its spreads. Each may
		 * become two pages of the book. wide: the pages that lie, which can be cut. guess: those as wide as two of the
		 * PDF's upright pages (its cover, its back), cut unless the person says no; when all the pages lie (slides,
		 * or a magazine saved all in spreads), none is guessed, and the person says.
		 */
		async function spreadsOf( doc ) {
			const shape = {};
			for ( let n = 1; n <= doc.numPages; n++ ) {
				try {
					const { width, height } = ( await doc.getPage( n ) ).getViewport( { scale: 1 } );
					shape[ n ] = width / height;
				} catch ( e ) {}
			}
			const all = Object.keys( shape ).map( Number );
			const upright = Math.min( ...Object.values( shape ) );
			return {
				wide: new Set( all.filter( ( n ) => shape[ n ] > 1.2 ) ),
				guess: new Set( upright < 1 ? all.filter( ( n ) => shape[ n ] > upright * 1.8 && shape[ n ] < upright * 2.2 ) : [] ),
			};
		}
		/** One half of a spread: 0 the left page, 1 the right one. */
		function halfOf( canvas, side ) {
			const c = document.createElement( 'canvas' );
			const w = Math.floor( canvas.width / 2 );
			c.width = w;
			c.height = canvas.height;
			c.getContext( '2d' ).drawImage( canvas, side * ( canvas.width - w ), 0, w, canvas.height, 0, 0, w, canvas.height );
			return c;
		}
		/** What is on one half of a spread, in hundredths of that half: the links of a page, cut at the fold. */
		const inHalf = ( list, side ) => list.map( ( o ) => {
			const x = Math.max( o.x, side * 50 );
			const w = Math.min( o.x + o.w, 50 + side * 50 ) - x;
			return w > 0.5 ? Object.assign( {}, o, { x: Math.round( ( x - side * 50 ) * 200 ) / 100, w: Math.round( w * 200 ) / 100 } ) : null;
		} ).filter( Boolean );
		/**
		 * How large a page is drawn: a page of small print larger, so that its small words are some 36 pixels tall and
		 * read sharp when the lightbox zooms in. A page of photos, or of large words, stays as it is: lighter.
		 */
		async function sideOf( page ) {
			try {
				const { items } = await page.getTextContent();
				const tall = page.getViewport( { scale: 1 } ).height;
				const words = items.map( ( x ) => [ Math.hypot( ( x.transform || [] )[ 2 ] || 0, ( x.transform || [] )[ 3 ] || 0 ), ( x.str || '' ).replace( /\s/g, '' ).length ] ).filter( ( [ size, n ] ) => size > 0 && n > 0 ).sort( ( a, b ) => a[ 0 ] - b[ 0 ] );
				const all = words.reduce( ( sum, [ , n ] ) => sum + n, 0 );
				if ( all < 200 ) {
					return SIDE; // few words: a cover, a photo
				}
				// The size of the small words: those of the smallest tenth of the letters.
				let count = 0;
				const small = ( words.find( ( [ , n ] ) => ( count += n ) >= all / 10 ) || words[ 0 ] )[ 0 ];
				const want = ( 36 * tall ) / small;
				return want > SIDE * 1.15 ? Math.round( Math.min( SHARP, want ) ) : SIDE;
			} catch ( e ) {
				return SIDE;
			}
		}
		async function wordsOf( page, side = -1 ) {
			try {
				let { items } = await page.getTextContent();
				if ( side >= 0 ) {
					const view = page.getViewport( { scale: 1 } );
					items = items.filter( ( x ) => ( view.convertToViewportPoint( ( x.transform || [] )[ 4 ] || 0, ( x.transform || [] )[ 5 ] || 0 )[ 0 ] < view.width / 2 ) === ( side === 0 ) );
				}
				return items.map( ( x ) => ( x.str || '' ) + ( x.hasEOL ? '\n' : ' ' ) ).join( '' ).replace( /[ \t]+/g, ' ' ).replace( / ?\n ?/g, '\n' ).trim();
			} catch ( e ) {
				return '';
			}
		}

		/* Which pages ------------------------------------------------------------------------------------- */
		let busy = false;
		let waiting = []; // the other PDFs, when several were given at once
		/** The window where a PDF is chosen; how: its title, a note, whether the PDF was downloaded, what is done with the pages. */
		function dialog( first, how = {} ) {
			if ( busy ) {
				return;
			}
			if ( S.data.kind === 'album' ) {
				toast( t( 'A PDF goes in a gallery. Open one of this album, or create a new one.' ) );
				return;
			}
			if ( ! how.done && books().length >= D.pdf.books ) {
				waiting = [];
				toast( t( 'A gallery has up to %d books.', D.pdf.books ) );
				return;
			}
			let doc = null;
			let file = null;
			let going = false; // Add was chosen: the document is needed after the window closes
			let turn = 0;
			const on = new Set();
			const input = h( 'input', { type: 'file', accept: '.pdf,application/pdf', hidden: true, multiple: ! how.done, onchange: () => given( [ ...input.files ] ) } );
			const given = ( files ) => {
				if ( files.length ) {
					waiting = how.done ? [] : files.slice( 1 );
					take( files[ 0 ] );
				}
			};
			const choose = btn( t( 'Choose a PDF' ), { class: 'tsl-s-btn tsl-s-btn--main', onclick: () => input.click() }, 'pdf' );
			const says = h( 'p', { class: 'tsl-s-help tsl-s-pdf__says', role: 'status' } );
			const start = h( 'div', { class: 'tsl-s-pdf__start' }, choose, h( 'p', { class: 'tsl-s-help', text: t( 'Or drop it here. Its pages become pictures.' ) } ),
				how.note ? h( 'p', { class: 'tsl-s-help', text: how.note } ) : null );
			const grid = h( 'div', { class: 'tsl-s-pdf__pages', role: 'group', 'aria-label': t( 'All the pages' ) } );
			const down = h( 'input', { type: 'checkbox', class: 'tsl-switch', role: 'switch', id: 'tsl-s-pdf-down', 'aria-describedby': 'tsl-s-pdf-downh', checked: !! how.download } );
			// Pages side by side: shown only when the PDF has pages that lie.
			let sides = { wide: new Set(), guess: new Set() };
			const split = h( 'input', { type: 'checkbox', class: 'tsl-switch', role: 'switch', id: 'tsl-s-pdf-split', 'aria-describedby': 'tsl-s-pdf-splith', onchange: () => count() } );
			const splitting = h( 'div', { hidden: true }, h( 'div', { class: 'tsl-s-field tsl-s-field--switch' }, h( 'label', { class: 'tsl-s-label', for: 'tsl-s-pdf-split', text: t( 'Cut the pages side by side in two' ) } ), split ),
				h( 'p', { class: 'tsl-s-help', id: 'tsl-s-pdf-splith', text: t( 'For a magazine saved as spreads: each wide page becomes two pages of the book. Leave it off for slides.' ) } ) );
			const downHelp = h( 'p', { class: 'tsl-s-help', id: 'tsl-s-pdf-downh', text: say( 'Adds a button under the book. The file goes in your media library.' ) } );
			/** The pages that will be cut: those guessed, or every wide one when none could be guessed. */
			const cut = () => ( split.checked ? ( sides.guess.size ? sides.guess : sides.wide ) : new Set() );
			// A PDF with a password: it is asked here, used to read the file in this browser, and kept nowhere.
			const key = h( 'input', { type: 'password', class: 'tsl-s-input', id: 'tsl-s-pdf-key', autocomplete: 'off', spellcheck: false, 'data-1p-ignore': '', 'data-lpignore': 'true', onkeydown: ( e ) => {
				if ( e.key === 'Enter' && ! e.isComposing ) {
					e.preventDefault();
					e.stopPropagation();
					unlock();
				}
			} } );
			const unlock = () => ( key.value ? take( file, key.value ) : key.focus() );
			const lock = h( 'div', { class: 'tsl-s-pdf__lock', hidden: true },
				h( 'div', { class: 'tsl-s-field' }, h( 'label', { class: 'tsl-s-label', for: 'tsl-s-pdf-key', text: t( 'Password of the PDF' ) } ), h( 'div', { class: 'tsl-s-pdf__key' }, key, h( 'button', { type: 'button', class: 'tsl-s-btn tsl-s-btn--main', text: t( 'Open' ), onclick: unlock } ) ),
					h( 'p', { class: 'tsl-s-help', text: t( 'It stays in this browser and is not saved. The pages of the book can be seen by everyone.' ) } ) ),
				h( 'button', { type: 'button', class: 'tsl-s-btn', text: t( 'Choose another PDF' ), onclick: () => input.click() } ) );
			const locked = h( 'p', { class: 'tsl-s-help', hidden: true, text: t( 'This PDF has a password: who downloads it needs the password to open it.' ) } );
			const rest = h( 'div', { class: 'tsl-s-pdf__rest', hidden: true },
				h( 'p', { class: 'tsl-s-help', text: t( 'Click a page to leave it out, or to put it back.' ) } ), grid,
				splitting,
				h( 'div', {}, h( 'div', { class: 'tsl-s-field tsl-s-field--switch' }, h( 'label', { class: 'tsl-s-label', for: 'tsl-s-pdf-down', text: t( 'Visitors can download the PDF' ) } ), down ),
					downHelp, locked ) );
			// What add-ons ask of a new PDF: how it is shown, how it was folded. Not when a PDF is replaced.
			const asked = how.done ? [] : answers( 'asks', { rest, splitting, downHelp, split }, how );
			asked.forEach( ( a ) => a && a.nodes && rest.prepend( ...[].concat( a.nodes ) ) );
			const body = h( 'div', { class: 'tsl-s-pdf' }, start, says, lock, rest, input );
			const box = ask( how.title || t( 'Add a PDF' ), body, () => {
				if ( doc && on.size ) {
					going = true;
					const more = Object.assign( {}, ...asked.map( ( a ) => ( a && a.read ? a.read() : {} ) ) );
					make( doc, file, [ ...on ].sort( ( a, b ) => a - b ), down.checked, how.done, cut(), more );
				}
			}, t( 'Add a PDF' ) );
			const add = box.querySelector( '.tsl-s-ask__foot .tsl-s-btn--main' );
			add.hidden = true;
			box.addEventListener( 'close', () => {
				turn++;
				// After the click on Add, which comes after this.
				setTimeout( () => {
					if ( ! going ) {
						waiting = [];
						if ( doc ) {
							doc.loadingTask.destroy();
						}
					}
				} );
			} );
			box.addEventListener( 'dragover', ( e ) => e.preventDefault() );
			box.addEventListener( 'drop', ( e ) => {
				e.preventDefault();
				e.stopPropagation();
				given( [ ...e.dataTransfer.files ].filter( isPdf ) );
			} );
			const count = () => {
				says.textContent = t( 'Pages chosen: %1$d of %2$d', on.size, doc.numPages );
				// The pages of the book: a page that is cut gives two.
				const cuts = cut();
				const pages = Math.min( Math.max( D.pdf.most, on.size ), on.size + [ ...on ].filter( ( n ) => cuts.has( n ) ).length );
				add.disabled = ! on.size;
				add.textContent = pages === 1 ? t( 'Add' ) : t( 'Add %d pages', pages );
			};
			async function take( f, password ) {
				const mine = ++turn;
				file = f;
				start.hidden = true;
				says.textContent = t( 'Reading the PDF…' );
				if ( ! password ) {
					key.value = '';
					lock.hidden = true;
					body.classList.add( 'is-reading' );
				}
				let found = null;
				try {
					found = await open( f, password );
				} catch ( e ) {
					if ( mine === turn ) {
						const asks = !! e && e.name === 'PasswordException';
						start.hidden = asks;
						lock.hidden = ! asks;
						says.textContent = t( ! asks ? 'This file could not be read as a PDF.' : password ? 'That is not its password. Try again.' : 'This PDF has a password.' );
						input.value = '';
						if ( asks ) {
							body.classList.remove( 'is-reading' ); // before the field, which is seen now
							key.focus();
							key.select();
						}
					}
				}
				if ( mine === turn ) {
					body.classList.remove( 'is-reading' ); // another file may be on its way
				}
				if ( ! found ) {
					return;
				}
				if ( mine !== turn || ! box.isConnected ) {
					found.loadingTask.destroy();
					return;
				}
				doc = found;
				key.value = '';
				lock.hidden = true;
				locked.hidden = ! password;
				box.classList.add( 'is-wide', 'is-pdf' );
				rest.hidden = false;
				add.hidden = false;
				const tiles = [];
				for ( let n = 1; n <= doc.numPages; n++ ) {
					if ( n <= D.pdf.most ) {
						on.add( n );
					}
					const tile = h( 'button', { type: 'button', class: 'tsl-s-pdf__page', 'aria-pressed': String( on.has( n ) ), 'aria-label': t( 'Page %d', n ), onclick: () => {
						if ( ! on.has( n ) && on.size >= D.pdf.most ) {
							says.textContent = t( 'A book has up to %d pages: leave one out to add another.', D.pdf.most );
							return;
						}
						on.has( n ) ? on.delete( n ) : on.add( n );
						tile.setAttribute( 'aria-pressed', String( on.has( n ) ) );
						count();
					} }, h( 'span', { class: 'tsl-s-pdf__sheet' } ), h( 'span', { class: 'tsl-s-pdf__n', text: String( n ) } ) );
					tiles.push( tile );
				}
				grid.replaceChildren( ...tiles );
				sides = await spreadsOf( doc );
				if ( mine !== turn ) {
					return;
				}
				splitting.hidden = ! sides.wide.size;
				split.checked = sides.guess.size > 0;
				count();
				add.focus( { preventScroll: true } );
				for ( let n = 1; n <= tiles.length && mine === turn; n++ ) {
					try {
						const page = await doc.getPage( n );
						const canvas = await draw( page, 320 );
						tiles[ n - 1 ].firstChild.style.aspectRatio = canvas.width + ' / ' + canvas.height;
						tiles[ n - 1 ].firstChild.append( canvas );
						page.cleanup();
					} catch ( e ) {} // its number is there
				}
			}
			if ( first ) {
				take( first );
			}
		}

		/* The pages are made, one after the other --------------------------------------------------------- */
		async function make( doc, file, list, download, done, spreads = new Set(), more = {} ) {
			busy = true;
			K.working = 1; // closing the page asks first
			const stopper = { on: true, stop() {} };
			const said = file.name.replace( /\.pdf$/i, '' ).replace( /[_-]+/g, ' ' ).trim() || 'PDF';
			const name = said[ 0 ].toUpperCase() + said.slice( 1 );
			const slug = file.name.replace( /\.pdf$/i, '' ).toLowerCase().normalize( 'NFD' ).replace( /[^a-z0-9]+/g, '-' ).replace( /^-+|-+$/g, '' ) || 'pdf';
			// The pages of the book: a spread gives two, its left page then its right one. Each keeps the number of its page in the PDF, where its links lead.
			const sheets = list.flatMap( ( n ) => ( spreads.has( n ) ? [ [ n, 0 ], [ n, 1 ] ] : [ [ n, -1 ] ] ) ).slice( 0, Math.max( D.pdf.most, list.length ) );
			const wait = job( t( 'Page %1$d of %2$d', 1, sheets.length ), { stop: () => {
				stopper.on = false; // the pages on their way arrive, and are taken away with the others
			} } );
			const made = []; // in the order of the book, as they arrive
			const flight = new Set(); // the pages on their way: a few at a time, while the next is drawn
			let missed = null;
			let told = false;
			try {
				const tell = () => wait.say( t( 'Page %1$d of %2$d', Math.min( made.filter( Boolean ).length + 1, sheets.length ), sheets.length ), file.name, made.filter( Boolean ).length / sheets.length );
				let spread = null; // the spread drawn for its left page, kept for its right one
				for ( const [ i, [ n, side ] ] of sheets.entries() ) {
					const page = await doc.getPage( n );
					let canvas;
					let more;
					if ( side < 0 ) {
						canvas = await draw( page, await sideOf( page ) );
						more = Object.assign( {}, ...await Promise.all( answers( 'read', doc, page ) ) );
					} else {
						if ( ! spread || spread.n !== n ) {
							spread = { n, canvas: await draw( page, await sideOf( page ), true ), more: Object.assign( {}, ...await Promise.all( answers( 'read', doc, page ) ) ) };
						}
						canvas = halfOf( spread.canvas, side );
						// What has a place on the page (x and w, in hundredths) is cut at the fold, as its links.
						more = Object.fromEntries( Object.entries( spread.more ).map( ( [ k, v ] ) => [ k, Array.isArray( v ) && v.every( ( o ) => o && typeof o.x === 'number' && typeof o.w === 'number' ) ? inHalf( v, side ) : v ] ) );
						if ( side === 1 ) {
							spread.canvas.width = spread.canvas.height = 0;
							spread = null;
						}
					}
					const text = await wordsOf( page, side );
					const copies = await copiesOf( canvas );
					const blob = await pictureOf( canvas );
					canvas.width = canvas.height = 0; // its memory is free at once (Safari has little)
					page.cleanup();
					const picture = new File( [ blob ], slug + '-' + String( i + 1 ).padStart( 2, '0' ) + ( blob.type === 'image/webp' ? '.webp' : '.jpg' ), { type: blob.type } );
					while ( flight.size >= LANES ) {
						await Promise.race( flight );
					}
					if ( ! stopper.on || missed ) {
						throw missed || { code: 'stopped' };
					}
					const going = sendPage( picture, copies, stopper ).then( ( m ) => {
						made[ i ] = { id: m.id, m, text, n, more, name: t( '%1$s, page %2$d', name, spreads.size ? i + 1 : n ) };
						tell();
					}, ( e ) => ( missed = missed || e ) ).then( () => flight.delete( going ) );
					flight.add( going );
				}
				await Promise.all( flight );
				if ( ! stopper.on || missed ) {
					throw missed || { code: 'stopped' };
				}
				wait.say( t( 'Saving the PDF…' ), file.name );
				// The names and the words of the pages, a few at a time.
				for ( let i = 0; i < made.length; i += 15 ) {
					await api( { path: '/taselo/v1/gallery/pages', method: 'POST', data: { pages: made.slice( i, i + 15 ).map( ( x ) => Object.assign( {}, x.more, { id: x.id, name: x.name, text: x.text, n: x.n } ) ) } } );
				}
			} catch ( e ) {
				// All or nothing: the pages that had arrived are taken away again.
				await Promise.all( flight );
				const gone = made.filter( Boolean );
				const away = async () => {
					for ( let x = gone.pop(); x; x = gone.pop() ) {
						await api( { path: '/wp/v2/media/' + x.id + '?force=true', method: 'DELETE' } ).catch( () => {} );
					}
				};
				await Promise.all( Array.from( { length: LANES }, away ) ); // a few at a time: there may be two hundred
				if ( stopper.on ) {
					toast( ( e && e.code !== 'big' && e.message ) || t( 'Nothing was added: a page did not arrive. Try again.' ) );
				}
				told = true;
			}
			let pdf = 0;
			if ( ! told && download ) {
				try {
					pdf = ( await send( new File( [ file ], file.name, { type: 'application/pdf' } ), () => {}, {} ) ).id;
				} catch ( e ) {
					toast( t( 'The pages are in, but the PDF could not be uploaded, so it cannot be downloaded.' ) );
				}
			}
			doc.loadingTask.destroy();
			wait.end();
			busy = false;
			K.working = 0;
			if ( ! told ) {
				( done || put )( made, name, pdf, download && pdf > 0, more );
				if ( ! download || pdf ) {
					toast( t( 'Pages added: %d', made.length ) );
				}
				speak( t( 'Pages added: %d', made.length ) );
				answers( 'added', made );
			}
			const next = waiting.shift();
			if ( next ) {
				dialog( next );
			}
		}
		/** The pages that have arrived, known to the panel. */
		function learn( made ) {
			if ( X.handBack ) {
				X.handBack();
			}
			made.forEach( ( { m, name: title } ) => {
				const md = m.media_details || {};
				know( { id: m.id, url: m.source_url, alt: title, title, width: md.width, height: md.height, filesizeInBytes: md.filesize, sizes: Object.fromEntries( Object.entries( md.sizes || {} ).map( ( [ k, v ] ) => [ k, { url: v.source_url } ] ) ) } );
			} );
			return made.map( ( x ) => x.id );
		}
		function seen() {
			S.tab = 'items';
			S.pick = '';
			S.stack = '';
			refresh( true );
		}
		function put( made, name, file, download, more = {} ) {
			const ids = learn( made );
			const list = books();
			const { layout: becomes = 'book', ...own } = more;
			const alone = ! S.data.items.length;
			change( () => {
				S.data.items.push( ...ids.map( ( id ) => ( { kind: 'photo', id } ) ) );
				keep( [ ...list, Object.assign( { key: Math.min( ...ids ), name, file, download, pages: ids }, own ) ] );
				if ( alone ) {
					// An empty gallery becomes the book (or what was chosen for it): its pages have the shape of the PDF.
					if ( S.data.layout !== becomes ) {
						const keys = D.layoutKeys || [];
						const pick = ( from ) => Object.fromEntries( keys.filter( ( k ) => from[ k ] !== undefined ).map( ( k ) => [ k, from[ k ] ] ) );
						S.data.layouts = Object.assign( {}, S.data.layouts, { [ S.data.layout ]: pick( S.data ) } );
						Object.assign( S.data, pick( D.layoutDefaults || {} ) );
						S.data.layout = becomes;
					}
					S.data.ratio = 'original';
					S.data.captions = 'none';
					S.data.hover = 'none'; // a page to read does not move under the mouse
				}
			} );
			seen();
			// The book is seen at once; a PDF added to others is chosen, so that its card is at hand.
			const peek = alone && ! waiting.length && K.root.querySelector( '[data-tool="wall-peek"]' );
			if ( peek ) {
				peek.click();
			} else if ( ! alone && ! waiting.length ) {
				S.pick = 'i' + Math.min( ...ids );
				refresh( true );
			}
		}

		/* In the panel ------------------------------------------------------------------------------------- */
		const edit = ( pdf, what ) => change( () => keep( books().map( ( one ) => ( one === pdf ? Object.assign( {}, one, what ) : one ) ) ) );
		const drop = ( pdf ) => {
			change( () => {
				const list = books().filter( ( one ) => one !== pdf );
				S.data.items = S.data.items.filter( ( m ) => ! inBook( pdf, m ) );
				keep( list );
			} );
			S.pick = '';
			refresh( true );
			toast( say( 'Book removed. Its pages stay in the media library.' ) );
		};
		// A book is known by a page it has: its place among the others may change.
		const now = ( pdf ) => books().find( ( one ) => one.pages.includes( pdf.pages[ 0 ] ) ) || pdf;
		const idOf = ( pdf ) => 'pdf' + Math.min( ...pdf.pages );
		const nameOf = ( pdf ) => pdf.name || t( 'PDF' );
		/** What can be done with a book: at the side, when its tile is chosen or it is open. */
		function card( pdf, open ) {
			const id = 'tsl-s-pdf-dl';
			const name = nameOf( pdf );
			const input = h( 'input', { type: 'text', class: 'tsl-s-input', value: pdf.name || '', 'aria-label': t( 'Name of the book' ), placeholder: t( 'Name of the book' ), maxlength: 120, onchange: () => {
				edit( now( pdf ), { name: input.value.trim(), renamed: true } );
				refresh();
			} } );
			const bin = t( 'Remove: %s', name );
			const acts = answers( 'acts', pdf ).flat();
			return h( 'div', { class: 'tsl-s-photo tsl-s-pdfcards' }, h( 'div', { class: 'tsl-s-field tsl-s-pdfcard' },
				h( 'span', { class: 'tsl-s-pdfcard__name' }, icon( 'pdf' ), input, h( 'small', { text: t( 'Pages: %d', keysOf( pdf ).length ) } ) ),
				pdf.file ? h( 'div', { class: 'tsl-s-field tsl-s-field--switch' }, h( 'label', { class: 'tsl-s-label', for: id, text: t( 'Visitors can download the PDF' ) } ),
					h( 'input', { type: 'checkbox', class: 'tsl-switch', role: 'switch', id, checked: !! pdf.download, onchange: ( e ) => edit( now( pdf ), { download: e.target.checked } ) } ) ) : null,
				// What an add-on lets you choose for this book alone.
				...answers( 'fields', pdf, ( what ) => edit( now( pdf ), what ) ).flat(),
				open || ! K.setStack ? null : btn( t( 'See the pages' ), { 'data-tool': 'pdf-open', class: 'tsl-s-btn tsl-s-btn--main', onclick: () => K.setStack( idOf( now( pdf ) ) ) }, 'photos' ),
				h( 'div', { class: 'tsl-s-pdfcard__acts' },
					...acts,
					! acts.length ? btn( t( 'Remove the PDF' ), { 'data-tool': 'pdf-remove', onclick: () => drop( now( pdf ) ) }, 'trash' ) : h( 'button', { type: 'button', class: 'tsl-s-icon tsl-s-icon--sm', 'aria-label': bin, title: bin, 'data-tool': 'pdf-remove', onclick: () => drop( now( pdf ) ) }, icon( 'trash' ) )
				)
			),
			open ? h( 'p', { class: 'tsl-s-help', text: t( 'Drag the pages to put them in order. The first is the cover.' ) } ) : h( 'div', {},
				btn( t( 'Add another PDF' ), { 'data-tool': 'pdf-add', onclick: () => dialog() }, 'plus' ),
				books().length === 1 ? h( 'p', { class: 'tsl-s-help', text: say( 'With more than one, visitors read them one after the other, as one book.' ) } ) : null ) );
		}
		const keysOf = ( pdf ) => S.data.items.filter( ( m ) => inBook( pdf, m ) ).map( ( m ) => 'i' + m.id );
		/** The tile of a book: its cover on the other sheets, its name, how many pages. */
		function face( pdf, keys ) {
			const p = S.photos[ Number( keys[ 0 ].slice( 1 ) ) ] || {};
			const shape = p.w && p.h ? p.w + '/' + p.h : '3/4';
			const src = p.medium || p.thumb;
			return [
				h( 'span', { class: 'tsl-s-bookface' }, h( 'span', { class: 'tsl-s-bookface__sheets' + ( keys.length > 1 ? ' has-more' : '' ) + ( p.w > p.h ? ' is-wide' : '' ), style: 'aspect-ratio:' + shape },
					src ? h( 'img', { src, alt: '', loading: 'lazy', draggable: 'false' } ) : icon( 'pdf' ) ) ),
				h( 'span', { class: 'tsl-s-bookname' }, h( 'b', { text: nameOf( pdf ) } ), h( 'small', { text: t( 'Pages: %d', keys.length ) } ) ),
			];
		}
		[].concat( window.taseloGalleryPdf || [] ).forEach( ( add ) => parts.push( add( { K, books, keep, dialog, learn, seen, now } ) || {} ) );
		return {
			adds: () => [ [ t( 'Add a PDF' ), 'pdf', () => dialog() ] ],
			accept: ( X.accept || '' ) + ',.pdf,application/pdf',
			apart( files ) {
				const mine = files.filter( isPdf );
				if ( mine.length && ! busy ) {
					waiting = mine.slice( 1 );
					dialog( mine[ 0 ] );
				}
				return files.filter( ( f ) => ! mine.includes( f ) );
			},
			start: () => [ ...( was.start ? was.start() : [] ), { key: 'pdf', label: say( 'A PDF, as a book' ), note: say( 'A catalogue, a brochure or a price list, with pages that turn.' ) } ],
			started: ( key ) => ( key === 'pdf' ? dialog() : was.started && was.started( key ) ),
			/* On the wall each book is one tile. */
			stacks: () => books().map( ( pdf ) => {
				const keys = keysOf( pdf );
				return { id: idOf( pdf ), keys, name: nameOf( pdf ), label: nameOf( pdf ) + ', ' + t( 'Pages: %d', keys.length ), tile: () => face( pdf, keys ), box: ( open ) => card( now( pdf ), open ) };
			} ),
		};
	} );
} )();
