/**
 * The panel of every Taselo plugin: the parts Gallery, Tables and Popups share, written once.
 *
 * Each plugin carries its own copy (assets/engine/tsl-panel.js, from shared/js/ at build), loaded before its tsl-editor.js,
 * which starts with:
 *
 *     const P = window.TaseloPanel( { D, root, key: 'taseloPopups', watch: ( fn ) => watchers.push( fn ) } );
 *     const { t, h, icon, btn, iconBtn, toast, ask, menuOf, … } = P;
 *
 * env:
 *   D, root   the data of the page (window.taseloEditor) and the element of the panel
 *   key       the start of what the panel keeps in the browser: taseloGallery → taseloGalleryRail-1, …
 *   watch     fn => called again at each change of the state (the watchers of the product)
 *   icons     icons of the product's own, or drawn in its own way: { name: 'path' }
 *   ticks     for askTicks: { picture( src ), search: words of its search, none: words when nothing is found }
 *
 * What changes with the product (its words, its layouts, its data) stays in its own tsl-editor.js.
 * No build step, no dependencies beyond wp.apiFetch and wp.a11y.
 */
( function () {
	'use strict';

	/**
	 * The asks of every Taselo plugin (Asks.php), on their own: the panel uses them with its own helpers, and a plugin without the
	 * panel (Kits) calls window.TaseloAsks() and gets the same card and line, drawn the same way (the styles are in tsl-panel.css).
	 */
	window.TaseloAsks = function ( tools ) {
		const ICONS = {
			star: 'M12 4l2.4 5.2 5.6.7-4.1 3.9 1 5.6-4.9-2.8-4.9 2.8 1-5.6L4 9.9l5.6-.7z',
			message: 'M4 5h16v11H9l-5 4z',
			bell: 'M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.94 1.94 0 0 0 3.4 0',
			plus: 'M12 5v14M5 12h14',
			close: 'M6 6l12 12M18 6L6 18',
		};
		const h = ( tools && tools.h ) || ( ( tag, props, ...children ) => {
			const node = document.createElement( tag );
			Object.entries( props || {} ).forEach( ( [ key, value ] ) => {
				if ( key.startsWith( 'on' ) ) {
					node.addEventListener( key.slice( 2 ), value );
				} else if ( key === 'class' ) {
					node.className = value;
				} else if ( key === 'text' ) {
					node.textContent = value;
				} else if ( value !== false && value !== null && value !== undefined ) {
					node.setAttribute( key, value === true ? '' : value );
				}
			} );
			node.append( ...children.flat().filter( ( c ) => c !== null && c !== undefined && c !== false ) );
			return node;
		} );
		const icon = ( tools && tools.icon ) || ( ( name ) => {
			const wrap = document.createElement( 'span' );
			wrap.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="' + ICONS[ name ] + '"/></svg>';
			return wrap.firstChild;
		} );
		const btn = ( tools && tools.btn ) || ( ( text, props, ico ) => h( 'button', Object.assign( { type: 'button', class: 'tsl-s-btn' }, props ), ico && icon( ico ), text ) );
		const iconBtn = ( tools && tools.iconBtn ) || ( ( label, ico, props ) => h( 'button', Object.assign( { type: 'button', class: 'tsl-s-icon', 'aria-label': label, title: label }, props ), icon( ico ) ) );
		const speak = ( tools && tools.speak ) || ( ( text ) => window.wp && window.wp.a11y && window.wp.a11y.speak( text ) );
		// The classes of the page that shows them: the panel's by default; a page with buttons of its own (Kits) gives its own.
		const C = Object.assign( { card: 'tsl-s-import-note tsl-s-askcard', do: 'tsl-s-askcard__do', main: 'tsl-s-btn tsl-s-btn--main', other: 'tsl-s-btn', later: 'tsl-s-link', close: 'tsl-s-icon tsl-s-askcard__close', line: 'tsl-s-help tsl-s-askline' }, tools && tools.classes );

		/**
		 * The asks of every Taselo plugin (Asks.php), at the top of its list: one at a time, with its buttons, Later (once for each ask)
		 * and a cross that closes the card for good. ask: D.ask, or null for nothing. Answered, it goes, and does not come back when the
		 * list is drawn again: the next ask comes on a later visit.
		 */
		function askCard( ask ) {
			const card = ask && ! ask.gone && ask.card;
			if ( ! card ) {
				return null;
			}
			const box = h( 'div', { class: C.card, role: 'region', 'aria-label': card.acts[ 0 ].label } );
			const answer = ( what ) => {
				askTell( ask, what );
				ask.gone = true;
				box.remove();
				if ( what !== 'done' ) {
					speak( what === 'later' ? card.later : ask.close );
				}
			};
			box.append(
				h( 'p', { text: card.text } ),
				h( 'div', { class: C.do },
					...card.acts.map( ( one ) => h( 'a', {
						class: one.main ? C.main : C.other,
						href: one.url,
						target: one.out ? '_blank' : null,
						rel: one.out ? 'noopener' : null,
						onclick: () => answer( 'done' ),
					}, icon( one.icon ), one.label, one.out ? h( 'span', { class: 'screen-reader-text', text: ' ' + ask.new } ) : null ) ),
					card.later ? btn( card.later, { class: C.later, onclick: () => answer( 'later' ) } ) : null
				),
				iconBtn( ask.close, 'close', { class: C.close, onclick: () => answer( 'closed' ) } )
			);
			return box;
		}

		/** What the person did with the ask of now: done, later or closed (Asks::save). */
		function askTell( ask, what ) {
			if ( ! ask || ! ask.card ) {
				return Promise.resolve();
			}
			const body = new URLSearchParams( { action: 'taselo_ask', nonce: ask.nonce, slug: ask.slug, step: ask.card.step, what } );
			return fetch( ask.ajax, { method: 'POST', credentials: 'same-origin', body } ).catch( () => {} );
		}

		/** The quiet line at the bottom of the list: a sentence, its link to the reviews in a new tab. */
		function askLine( ask ) {
			const line = ask && ask.line;
			if ( ! line ) {
				return null;
			}
			return h( 'p', { class: C.line }, line.text + ' ',
				h( 'a', { href: line.url, target: '_blank', rel: 'noopener' }, line.link, h( 'span', { class: 'screen-reader-text', text: ' ' + ask.new } ) ) );
		}

		return { askCard, askLine, askTell };
	};

	window.TaseloPanel = function ( env ) {
		const { D, root } = env;
		const KEY = env.key;
		const watch = ( fn ) => env.watch( fn );
		const api = window.wp.apiFetch;
		const t = ( text, ...values ) => {
			let next = 0;
			return ( D.text[ text ] || text ).replace( /%(?:(\d)\$)?[ds]/g, ( mark, n ) => {
				const i = n ? n - 1 : next++;
				return i < values.length ? values[ i ] : mark;
			} );
		};
		const speak = ( text, how ) => window.wp.a11y && window.wp.a11y.speak( text, how );
		const clone = ( value ) => JSON.parse( JSON.stringify( value ) );
		const plain = ( s ) => s.normalize( 'NFD' ).replace( /\p{M}/gu, '' ).toLowerCase();
		/** The words someone looks for: all of them, in any order. */
		const wordsOf = ( text ) => plain( text ).split( /\s+/ ).filter( Boolean );
		const hasWords = ( text, words ) => words.every( ( w ) => text.includes( w ) );
		let saying = 0;
		/** Says it once whoever is writing has stopped. */
		const speakSoon = ( text ) => {
			clearTimeout( saying );
			saying = setTimeout( () => speak( text ), 600 );
		};

		/* Small helpers --------------------------------------------------------------- */
		let uid = 50000; // the ids of the product begin at 1 (Gallery Pro at 9000)
		function h( tag, props, ...children ) {
			const node = document.createElement( tag );
			Object.entries( props || {} ).forEach( ( [ key, value ] ) => {
				if ( key.startsWith( 'on' ) ) {
					node.addEventListener( key.slice( 2 ), value );
				} else if ( key === 'class' ) {
					node.className = value;
				} else if ( key === 'text' ) {
					node.textContent = value;
				} else if ( key === 'style' ) {
					node.style.cssText = value;
				} else if ( value === true ) {
					node.setAttribute( key, '' );
				} else if ( value !== false && value !== null && value !== undefined ) {
					node.setAttribute( key, value );
				}
			} );
			node.append( ...children.flat().filter( ( c ) => c !== null && c !== undefined && c !== false ) );
			return node;
		}
		const SVG = {
			text: 'M5 7V5h14v2M12 5v14M9 19h6',
			expand: 'M14 4h6v6M20 4l-7 7M10 20H4v-6M4 20l7-7',
			reduce: 'M20 10h-6V4M14 10l7-7M4 14h6v6M10 14l-7 7',
			undo: 'M9 14L4 9l5-5M4 9h10a6 6 0 0 1 0 12h-3',
			redo: 'M15 14l5-5-5-5M20 9H10a6 6 0 0 0 0 12h3',
			computer: 'M3 5h18v11H3zM9 20h6M12 16v4',
			tablet: 'M6 3h12v18H6zM11 18h2',
			phone: 'M8 3h8v18H8zM11 18h2',
			bold: 'M7 5h6a3.5 3.5 0 0 1 0 7H7zM7 12h7a3.5 3.5 0 0 1 0 7H7z',
			italic: 'M11 5h7M6 19h7M14.5 5l-5 14',
			link: 'M10 14a4 4 0 0 0 5.66 0l3-3a4 4 0 0 0-5.66-5.66l-1 1M14 10a4 4 0 0 0-5.66 0l-3 3a4 4 0 0 0 5.66 5.66l1-1',
			eye: 'M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12zM12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6z',
			bolt: 'M13 2 4 14h7l-1 8 9-12h-7z',
			style: 'M4 20c3 0 4-1.5 4-4 0-1.7 1.3-3 3-3s3 1.3 3 3c0 3-3 4-10 4zM13 13l7-9',
			up: 'M6 15l6-6 6 6',
			grip: 'M9 6h.01M15 6h.01M9 12h.01M15 12h.01M9 18h.01M15 18h.01',
			open: 'M14 4h6v6M20 4l-9 9M18 14v6H4V6h6',
			album: 'M4 8h16v12H4zM6 5h12M8 2h8',
			picture: 'M4 5h16v14H4zM4 16l5-5 4 4 3-3 4 4M15.5 9.5h.01',
			photos: 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z',
			items: 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z',
			folder: 'M3 6h6l2 2h10v11H3z',
			lightbox: 'M4 9V4h5M15 4h5v5M20 15v5h-5M9 20H4v-5',
			use: 'M5 12h14M13 6l6 6-6 6',
			plus: 'M12 5v14M5 12h14',
			video: 'M8 5v14l11-7z',
			play: 'M8 5.5v13l10.5-6.5z',
			pause: 'M8 5h2.5v14H8zM13.5 5H16v14h-2.5z',
			audio: 'M9 18V6l10-2v12M9 18a3 3 0 1 1-3-3 3 3 0 0 1 3 3zm10-2a3 3 0 1 1-3-3 3 3 0 0 1 3 3z',
			down: 'M6 9l6 6 6-6',
			close: 'M6 6l12 12M18 6L6 18',
			left: 'M15 5l-7 7 7 7',
			right: 'M9 5l7 7-7 7',
			search: 'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14zM16 16l4.5 4.5',
			more: 'M5 12h.01M12 12h.01M19 12h.01',
			check: 'M5 13l4 4L19 7',
			pencil: 'M4 20h4L19 9l-4-4L4 16zM13 7l4 4',
			copy: 'M9 9h11v11H9zM15 9V4H4v11h5',
			panel: 'M4 5h16v14H4zM15 5v14',
			refresh: 'M20 11a8 8 0 1 0-2 6M20 5v6h-6',
			export: 'M12 15V3M7 8l5-5 5 5M4 14v6h16v-6',
			import: 'M12 3v12M7 10l5 5 5-5M4 14v6h16v-6',
			trash: 'M5 7h14M10 7V4h4v3M7 7l1 13h8l1-13',
			list: 'M9 6h11M9 12h11M9 18h11M4.5 6h.01M4.5 12h.01M4.5 18h.01',
			gear: 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z',
			button: 'M3 8h18v8H3zM8 12h8',
			data: 'M4 5h16v14H4zM4 10h16M4 14.5h16M10 5v14',
			tools: 'M4 7h9M17 7h3M15 5v4M4 17h3M11 17h9M9 15v4',
			merge: 'M3 5h18v14H3zM8 12h8M10.5 9.5L8 12l2.5 2.5M13.5 9.5L16 12l-2.5 2.5',
			cross: 'M6 6l12 12M18 6L6 18',
			star: 'M12 4l2.4 5.2 5.6.7-4.1 3.9 1 5.6-4.9-2.8-4.9 2.8 1-5.6L4 9.9l5.6-.7z',
			label: 'M3 8a3 3 0 0 1 3-3h7l7 7-7 7H6a3 3 0 0 1-3-3zM8 12h.01',
			ticks: 'M4 7l1.5 1.5L8 6M4 16l1.5 1.5L8 15M12 7h8M12 16h8',
			heart: 'M12 20s-8-5-8-11a4.5 4.5 0 0 1 8-2.8A4.5 4.5 0 0 1 20 9c0 6-8 11-8 11z',
			code: 'M8 7l-5 5 5 5M16 7l5 5-5 5',
			cart: 'M3 4h2l2.4 11h10.2L20 8H6.2M9 20a1 1 0 1 0 0-2 1 1 0 0 0 0 2zM17 20a1 1 0 1 0 0-2 1 1 0 0 0 0 2z',
			message: 'M4 5h16v11H9l-5 4z',
			rules: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM12 7v5l3 2',
			bell: 'M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.94 1.94 0 0 0 3.4 0',
		};
		Object.assign( SVG, env.icons );
		function icon( name ) {
			const wrap = document.createElement( 'span' );
			wrap.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="' + SVG[ name ] + '"/></svg>';
			return wrap.firstChild;
		}
		const btn = ( text, props, ico ) => h( 'button', Object.assign( { type: 'button', class: 'tsl-s-btn' }, props ), ico && icon( ico ), text );
		const iconBtn = ( label, ico, props ) => h( 'button', Object.assign( { type: 'button', class: 'tsl-s-icon', 'aria-label': label, title: label }, props ), icon( ico ) );
		/** What the panel keeps in this browser; nothing breaks where it may keep nothing. */
		const store = {
			get: ( key ) => {
				try {
					return localStorage.getItem( key );
				} catch ( e ) {
					return null;
				}
			},
			set: ( key, value ) => {
				try {
					value === null ? localStorage.removeItem( key ) : localStorage.setItem( key, value );
				} catch ( e ) {}
			},
			/** An object kept as JSON: anything else is not ours, and it starts again. */
			object: ( key ) => {
				try {
					const kept = JSON.parse( localStorage.getItem( key ) || '{}' );
					return kept && typeof kept === 'object' && ! Array.isArray( kept ) ? kept : {};
				} catch ( e ) {
					return {};
				}
			},
		};

		/* A small message, with a way back. It leaves by itself, but not while it is being read. */
		const messages = h( 'div', { class: 'tsl-s-messages' } );
		const work = h( 'div', { class: 'tsl-s-works' } );
		const toasts = h( 'div', { class: 'tsl-s-toasts' }, work, messages );
		let toastTimer = 0;
		let onceChanged = null; // a message that leaves at the first change (a way back that no longer fits)
		/** Why it did not work: the words of the server when it gave some, or only that it did not. */
		const failText = ( e ) => ( e && e.code && typeof e.message === 'string' && e.message && ! [ 'fetch_error', 'invalid_json' ].includes( e.code ) ? e.message : t( 'It did not work. Try again.' ) );
		const fail = ( e ) => toast( failText( e ) );
		/** Leaving waits for the save: when that fails, it says so instead of doing nothing. */
		const notSaved = () => toast( t( 'Not saved yet. Check the connection and try again.' ) );
		function toast( text, back ) {
			clearTimeout( toastTimer );
			onceChanged = null;
			const end = () => messages.replaceChildren();
			const start = () => {
				clearTimeout( toastTimer );
				toastTimer = setTimeout( end, Math.max( back || text.length > 70 ? 10000 : 5000, text.length * 60 ) );
			};
			const stop = () => clearTimeout( toastTimer );
			messages.replaceChildren( h( 'div', { class: 'tsl-s-toast', onmouseenter: stop, onmouseleave: start, onfocusin: stop, onfocusout: start },
				h( 'span', { text } ),
				back && h( 'button', { type: 'button', class: 'tsl-s-toast__back', text: t( 'Undo' ), onclick: () => {
					end();
					back();
				} } ),
				h( 'button', { type: 'button', class: 'tsl-s-toast__close', 'aria-label': t( 'Close' ), title: t( 'Close' ), onclick: end }, icon( 'close' ) )
			) );
			speak( text );
			start();
			return end;
		}
		/** The message leaves at the next change: call changed() from the product's change(). */
		const leaveOnChange = ( end ) => ( onceChanged = end );
		function changed() {
			if ( onceChanged ) {
				onceChanged();
				onceChanged = null;
			}
		}
		/** Something that takes time: what it is doing, how far it is, and a way to stop it. */
		function job( text, { delay = 0, stop } = {} ) {
			const title = h( 'b', { text } );
			const about = h( 'small', {} );
			const bar = h( 'progress', { class: 'tsl-s-progress', 'aria-label': text } );
			const card = h( 'div', { class: 'tsl-s-work' }, h( 'span', { class: 'tsl-s-spin', 'aria-hidden': 'true' } ), h( 'div', { class: 'tsl-s-work__what' }, title, about, bar ), stop && h( 'button', { type: 'button', class: 'tsl-s-toast__back', text: t( 'Cancel' ), onclick: stop } ) );
			const timer = setTimeout( () => {
				work.append( card );
				speak( text );
			}, delay );
			return {
				say( main, small, at ) {
					title.textContent = main;
					about.textContent = small || '';
					if ( at === undefined || at === null ) {
						bar.removeAttribute( 'value' );
					} else {
						bar.value = at;
					}
				},
				end() {
					clearTimeout( timer );
					card.remove();
				},
			};
		}
		/** A message for the next page, and taking it there (null when there is none). */
		const LATER = KEY + 'Message-' + D.user;
		function later( message ) {
			try {
				sessionStorage.setItem( LATER, JSON.stringify( message ) );
			} catch ( e ) {}
		}
		function earlier() {
			let m = null;
			try {
				m = JSON.parse( sessionStorage.getItem( LATER ) );
				sessionStorage.removeItem( LATER );
			} catch ( e ) {}
			return m;
		}

		/* Asking ------------------------------------------------------------------------- */
		/** A search field: typed( text ) while someone writes. Escape empties it, Enter sends nothing. */
		function finder( label, typed, props ) {
			return h( 'label', { class: 'tsl-s-menu__search' }, icon( 'search' ), h( 'input', Object.assign( { type: 'search', class: 'tsl-s-input', placeholder: label, 'aria-label': label, autocomplete: 'off', spellcheck: 'false',
				oninput: ( e ) => typed( e.target.value ),
				onkeydown: ( e ) => {
					if ( e.key === 'Enter' ) {
						e.preventDefault();
					} else if ( e.key === 'Escape' && e.target.value && ! e.isComposing ) {
						e.preventDefault();
						e.stopPropagation();
						e.target.value = '';
						typed( '' );
					}
				},
			}, props ) ) );
		}
		/**
		 * A window for one thing: title, what is inside, and what Save does (or nothing to save).
		 * wait: Save sends something, and the window stays until it is saved; if that fails it says why, and nothing written is lost.
		 */
		function ask( title, content, save, label, wait ) {
			const id = 'tsl-s-ask-' + ++uid;
			const back = document.activeElement;
			const tool = back && back.dataset ? back.dataset.tool : '';
			const wrong = h( 'p', { class: 'tsl-s-help tsl-s-ask__wrong', role: 'alert', hidden: true } );
			let busy = false;
			const box = h( 'dialog', { class: 'tsl-s-ask', 'aria-labelledby': id }, h( 'form', { method: 'dialog', onsubmit: async ( e ) => {
				e.preventDefault();
				if ( wait ) {
					if ( busy ) {
						return;
					}
					busy = true;
					wrong.hidden = true;
					try {
						await save();
						box.close();
					} catch ( err ) {
						wrong.hidden = false;
						wrong.textContent = failText( err );
					}
					busy = false;
					return;
				}
				box.close();
				if ( save ) {
					save();
				}
			} }, h( 'div', { class: 'tsl-s-ask__head' }, h( 'h2', { id, text: title } ), iconBtn( t( 'Close' ), 'close', { onclick: () => box.close() } ) ),
				h( 'div', { class: 'tsl-s-ask__in' }, content, wait ? wrong : null ),
				// Only Close: the choice is in the box, not this button, which is a plain one.
				h( 'div', { class: 'tsl-s-ask__foot' }, save ? btn( t( 'Cancel' ), { onclick: () => box.close() } ) : null, h( 'button', { type: 'submit', class: save || label ? 'tsl-s-btn tsl-s-btn--main' : 'tsl-s-btn', text: label || ( save ? t( 'Save' ) : t( 'Close' ) ) } ) )
			) );
			box.addEventListener( 'close', () => {
				box.remove();
				const again = tool && root.querySelector( '[data-tool="' + tool + '"]' );
				if ( back && back.isConnected ) {
					back.focus( { preventScroll: true } );
				} else if ( again ) {
					again.focus( { preventScroll: true } );
				}
			} );
			box.addEventListener( 'keydown', ( e ) => e.stopPropagation() );
			box.addEventListener( 'click', ( e ) => e.target === box && box.close() );
			root.append( box );
			box.showModal();
			return box;
		}
		function askText( title, value, max, done ) {
			const input = h( 'input', { type: 'text', class: 'tsl-s-input', maxlength: max, value, 'aria-label': title } );
			ask( title, input, () => input.value.trim() && input.value.trim() !== value && done( input.value.trim() ) );
			input.focus();
			input.select();
		}
		/** A list to tick: rows = [ id, name, small text, picture, ticked ]. */
		function askTicks( title, rows, done, empty ) {
			const ticks = env.ticks || {};
			const on = new Set( rows.filter( ( r ) => r[ 4 ] ).map( ( r ) => r[ 0 ] ) );
			const list = h( 'ul', { class: 'tsl-s-ticks' } );
			const count = h( 'p', { class: 'tsl-s-help', role: 'status' } );
			const all = rows.map( ( r ) => [ plain( r[ 1 ] ), h( 'li', {}, h( 'label', {}, h( 'input', { type: 'checkbox', checked: on.has( r[ 0 ] ), onchange: ( e ) => ( e.target.checked ? on.add( r[ 0 ] ) : on.delete( r[ 0 ] ) ) } ), ticks.picture ? ticks.picture( r[ 3 ] ) : null, h( 'span', {}, h( 'b', { text: r[ 1 ] } ), h( 'small', { text: r[ 2 ] } ) ) ) ) ] );
			const draw = ( text ) => {
				const words = wordsOf( text );
				const found = all.filter( ( [ name ] ) => hasWords( name, words ) ).map( ( x ) => x[ 1 ] );
				count.textContent = ! words.length ? '' : found.length ? t( '%d found', found.length ) : ticks.none || '';
				list.replaceChildren( ...( found.length ? found : [ h( 'li', { class: 'tsl-s-menu__none' }, rows.length ? btn( t( 'Clear the search' ), { onclick: () => {
					const field = find.querySelector( 'input' );
					field.value = '';
					draw( '' );
					field.focus();
				} } ) : empty ) ] ) );
			};
			const find = h( 'div', { class: 'tsl-s-finder' }, finder( ticks.search || t( 'Search' ), draw ), count );
			draw( '' );
			ask( title, [ rows.length > 7 ? find : null, list ], rows.length ? () => done( rows.map( ( r ) => r[ 0 ] ).filter( ( id ) => on.has( id ) ) ) : null );
		}

		/* Menus ------------------------------------------------------------------------- */
		let acting = null; // the open menu of actions: { box, button, at }
		function closeActions( focus ) {
			if ( acting ) {
				const { box, button } = acting;
				acting = null;
				box.remove();
				button.setAttribute( 'aria-expanded', 'false' );
				if ( focus ) {
					button.focus( { preventScroll: true } );
				}
			}
		}
		/**
		 * A small menu under its button: items = [ text, icon, what it does, class ].
		 * host: where it is drawn (a card, a list of the rail); list: what scrolls under it, so it closes then.
		 */
		function menuOf( host, list, button, name, items ) {
			closeActions();
			const box = h( 'div', { class: 'tsl-s-menu__actions', role: 'menu', 'aria-label': t( 'Actions for %s', name ), onkeydown: ( e ) => {
				const all = [ ...box.children ];
				const at = all.indexOf( document.activeElement );
				const next = { ArrowDown: at + 1, ArrowUp: at - 1, Home: 0, End: all.length - 1 }[ e.key ];
				if ( next !== undefined ) {
					e.preventDefault();
					all[ ( next + all.length ) % all.length ].focus();
				} else if ( e.key === 'Tab' || e.key === 'Escape' ) {
					e.preventDefault();
					e.stopPropagation();
					closeActions( true );
				}
			} }, items.filter( Boolean ).map( ( [ text, ico, fn, cls ] ) => h( 'button', { type: 'button', role: 'menuitem', tabindex: '-1', class: cls || '', onclick: () => {
				closeActions();
				fn();
			} }, icon( ico ), text ) ) );
			acting = { box, button, at: list.scrollTop };
			button.setAttribute( 'aria-expanded', 'true' );
			host.append( box );
			// Under its button, or above it where there is no room.
			const b = button.getBoundingClientRect();
			const p = host.getBoundingClientRect();
			const below = b.bottom - p.top + 4;
			const room = window.innerHeight - p.top - 12;
			box.style.top = ( below + box.offsetHeight <= room ? below : Math.max( 60 - p.top, b.top - p.top - box.offsetHeight - 4 ) ) + 'px';
			if ( host === root ) {
				// Free in the panel (a row, a column, a button among others): under the button, inside the panel.
				box.classList.add( 'is-free' );
				box.style.insetInline = 'auto';
				box.style.left = Math.max( 8, Math.min( b.left - p.left, p.width - box.offsetWidth - 8 ) ) + 'px';
			} else if ( host.matches( '.tsl-s-tile' ) ) {
				// Inside the page, whatever the side the card is on.
				const edge = root.getBoundingClientRect();
				box.style.insetInline = 'auto';
				box.style.left = Math.max( edge.left + 8, Math.min( b.right - box.offsetWidth, edge.right - box.offsetWidth - 8 ) ) - p.left + 'px';
			}
			box.firstChild.focus( { preventScroll: true } );
		}
		/** The button of a menu: a second click closes it. */
		const menuToggle = ( host, list, button, name, items ) => ( acting && acting.button === button ? closeActions( true ) : menuOf( host, list, button, name, items ) );
		document.addEventListener( 'pointerdown', ( e ) => {
			if ( acting && ! acting.box.contains( e.target ) && ! acting.button.contains( e.target ) ) {
				closeActions();
			}
		} );

		/* The frame: the whole window, and the options at the side ---------------------- */
		// The panel in the whole window, without the bar and the menu of WordPress (see Editor::expanded).
		const page = document.documentElement;
		const EXPANDED = KEY + 'Expanded-' + D.user;
		const wideBtn = iconBtn( t( 'Expand the panel' ), 'expand', { class: 'tsl-s-icon tsl-s-wide', onclick: () => expand( ! page.classList.contains( 'tsl-expanded' ) ) } );
		const backBtn = h( 'button', { type: 'button', class: 'tsl-s-btn tsl-s-back', title: t( 'Back to WordPress' ), onclick: () => {
			expand( false );
			wideBtn.focus();
		} }, icon( 'left' ), h( 'span', { text: t( 'Back to WordPress' ) } ) );
		const themeBtn = document.querySelector( '[data-tsl-theme]' );
		const themeHome = themeBtn && themeBtn.parentNode;
		function expand( on ) {
			page.classList.toggle( 'tsl-expanded', on );
			store.set( EXPANDED, on ? '1' : null );
			drawExpanded();
			window.scrollTo( 0, 0 );
			height();
		}
		function drawExpanded() {
			const on = page.classList.contains( 'tsl-expanded' );
			backBtn.hidden = ! on;
			wideBtn.setAttribute( 'aria-pressed', String( on ) );
			wideBtn.title = on ? t( 'Reduce the panel' ) : t( 'Expand the panel' );
			wideBtn.replaceChildren( icon( on ? 'reduce' : 'expand' ) );
			// Light or dark: its button is in the header, which is hidden now.
			if ( themeBtn ) {
				on ? wideBtn.before( themeBtn ) : themeHome.append( themeBtn );
			}
		}
		/** The panel takes the height of the window under the bar of WordPress. */
		function height() {
			root.style.setProperty( '--top', Math.round( root.getBoundingClientRect().top + window.scrollY ) + 'px' );
		}
		window.addEventListener( 'resize', height );
		document.body.classList.add( 'tsl-has-editor' );
		// Without the options on the right, the preview has all the room.
		const RAIL = KEY + 'Rail-' + D.user;
		const railBtn = iconBtn( t( 'Hide the options' ), 'panel', { class: 'tsl-s-icon tsl-s-railbtn', 'aria-controls': 'tsl-s-rail', onclick: () => showRail( root.classList.contains( 'is-alone' ) ) } );
		function showRail( on ) {
			root.classList.toggle( 'is-alone', ! on );
			railBtn.setAttribute( 'aria-expanded', String( on ) );
			railBtn.title = on ? t( 'Hide the options' ) : t( 'Show the options' );
			railBtn.setAttribute( 'aria-label', railBtn.title );
			store.set( RAIL, on ? null : '1' );
		}
		/** The options as they were left: shown, unless they were hidden. */
		const railAsLeft = () => showRail( ! store.get( RAIL ) );

		/* Groups and folds ------------------------------------------------------------- */
		/** A list that folds away (styles, layouts): closed, only its name and the choice in use. The panel remembers it. */
		const FOLDS = KEY + 'Folds';
		const folded = store.object( FOLDS );
		const keepFolds = () => store.set( FOLDS, JSON.stringify( folded ) );
		function fold( key, title, now, ...body ) {
			const chosen = h( 'span', { class: 'tsl-s-fold__now' } );
			const box = h( 'details', { class: 'tsl-s-fold', open: ! folded[ key ] },
				h( 'summary', {}, h( 'span', { class: 'tsl-s-fold__title', text: title } ), chosen, icon( 'down' ) ),
				h( 'div', { class: 'tsl-s-fold__in' }, ...body )
			);
			box.addEventListener( 'toggle', () => {
				folded[ key ] = ! box.open;
				keepFolds();
			} );
			watch( () => ( chosen.textContent = now() ) );
			return box;
		}
		/**
		 * A different layout on each screen: the switch, and under it one row for each screen with its layout (as in
		 * Menus). Off, a layout is one for every screen and fits each by itself; on, a row shows its screen in the
		 * preview and opens its layouts. The same in every Taselo plugin.
		 *   o.on()           whether each screen has its own
		 *   o.turn( on )     turns it on or off
		 *   o.layoutOf( s )  the layout of a screen ('none': not shown there)
		 *   o.nameOf( key )  its name; o.drawing( key ): its small drawing
		 *   o.here()         the screen in the preview; o.pick( s ): shows that screen and opens its layouts
		 * Returns { node, update }: update after every change.
		 */
		function screens( o ) {
			const NAMES = { computer: t( 'Computer' ), tablet: t( 'Tablet' ), phone: t( 'Phone' ) };
			const id = 'tsl-s-each-' + ++uid;
			const box = h( 'input', { type: 'checkbox', role: 'switch', class: 'tsl-switch', id, onchange: ( e ) => o.turn( e.target.checked ) } );
			const help = h( 'p', { class: 'tsl-s-help' } );
			const rows = h( 'div', { class: 'tsl-s-screens', role: 'group', 'aria-label': t( 'The layout of each screen' ) }, Object.keys( NAMES ).map( ( key ) => {
				const art = h( 'span', { class: 'tsl-s-screens__art' } );
				const name = h( 'span', { class: 'tsl-s-screens__layout' } );
				return h( 'button', { type: 'button', class: 'tsl-s-screens__row', 'data-screen': key, onclick: () => o.pick( key ) },
					h( 'span', { class: 'tsl-s-screens__screen' }, icon( key ), h( 'span', { text: NAMES[ key ] } ) ), art, name, icon( 'down' ) );
			} ) );
			const node = h( 'div', { class: 'tsl-s-each' },
				h( 'div', { class: 'tsl-s-field tsl-s-field--switch', 'data-control': 'per_screen' }, h( 'label', { class: 'tsl-s-label', for: id, text: t( 'A different layout on each screen' ) } ), box ),
				rows, help );
			function update() {
				const on = !! o.on();
				box.checked = on;
				rows.hidden = ! on;
				help.textContent = on ? t( 'Each screen has its own layout. Choose one to change it.' ) : t( 'The same on a computer, a tablet and a phone: it fits each screen by itself.' );
				rows.querySelectorAll( '[data-screen]' ).forEach( ( row ) => {
					const key = row.dataset.screen;
					const k = o.layoutOf( key ) || 'none';
					const label = 'none' === k ? t( 'Not shown' ) : o.nameOf( k );
					row.children[ 2 ].textContent = label;
					if ( row.dataset.k !== k ) {
						row.dataset.k = k;
						row.children[ 1 ].replaceChildren( o.drawing( k ) );
					}
					const here = o.here() === key;
					row.classList.toggle( 'is-here', here );
					row.setAttribute( 'aria-current', String( here ) );
					row.setAttribute( 'aria-label', NAMES[ key ] + ': ' + label + '. ' + t( 'Change layout' ) );
				} );
			}
			return { node, update };
		}
		// Which groups of settings are open: the panel remembers them, in this browser, for every item.
		const GROUPS = KEY + 'Groups';
		const openGroups = new Proxy( store.object( GROUPS ), {
			set( all, key, value ) {
				all[ key ] = value;
				store.set( GROUPS, JSON.stringify( all ) );
				return true;
			},
		} );
		/** A group whose first option has the group's own name ("Photo colour" in "Photo colour"): the name is said once. */
		function nameOnce( title, nodes ) {
			const first = nodes.find( Boolean );
			const label = first && first.querySelector && first.querySelector( '.tsl-s-label' );
			if ( label && label.textContent.trim() === title.trim() && ! first.querySelector( 'input[type="checkbox"]' ) ) {
				label.classList.add( 'screen-reader-text' );
			}
			return nodes;
		}
		/**
		 * A group of settings that opens and closes: open as it was left, or as `open` says the first time.
		 * key: what it is remembered by (its title, when the same title cannot be in two places).
		 */
		function groupBox( title, nodes, open, key = title, cls = '' ) {
			const box = h( 'details', { class: ( 'tsl-s-group ' + cls ).trim(), open: key in openGroups ? !! openGroups[ key ] : !! open }, h( 'summary', {}, h( 'span', { text: title } ), icon( 'down' ) ), h( 'div', { class: 'tsl-s-group__in' }, ...nameOnce( title, nodes.flat().filter( Boolean ) ) ) );
			box.addEventListener( 'toggle', () => ( openGroups[ key ] = box.open ) );
			return box;
		}


		const { askCard, askLine, askTell } = window.TaseloAsks( { h, icon, btn, iconBtn, speak } );

		const P = {
			D, root, api, t, speak, speakSoon, clone, plain, wordsOf, hasWords,
			h, SVG, icon, btn, iconBtn, store, uid: () => ++uid,
			messages, work, toasts, toast, fail, failText, notSaved, job, later, earlier, leaveOnChange, changed,
			finder, ask, askText, askTicks,
			closeActions, menuOf, menuToggle,
			page, wideBtn, backBtn, themeBtn, expand, drawExpanded, height, railBtn, showRail, railAsLeft,
			folded, keepFolds, fold, screens, openGroups, nameOnce, groupBox, askCard, askLine, askTell,
		};
		// What changes is always asked for anew.
		Object.defineProperty( P, 'acting', { get: () => acting } );
		return P;
	};
} )();
