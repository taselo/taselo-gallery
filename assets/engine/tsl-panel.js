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
		/** Whether the last thing used was the keyboard. */
		let byKey = false;
		document.addEventListener( 'keydown', () => ( byKey = true ), true );
		document.addEventListener( 'pointerdown', () => ( byKey = false ), true );
		/**
		 * A window for one thing: title, what is inside, and what Save does (or nothing to save).
		 * wait: Save sends something, and the window stays until it is saved; if that fails it says why, and nothing written is lost.
		 * unsaved: whether something was changed. Then Escape, the cross and a click outside ask before they close; Cancel does not.
		 */
		function ask( title, content, save, label, wait, unsaved ) {
			const id = 'tsl-s-ask-' + ++uid;
			const back = document.activeElement;
			const tool = back && back.dataset ? back.dataset.tool : '';
			const wrong = h( 'p', { class: 'tsl-s-help tsl-s-ask__wrong', role: 'alert', hidden: true } );
			let busy = false;
			let asking = false;
			/** Whether it may close: at once when nothing was changed, else as answered. */
			const mayClose = async () => {
				if ( ! unsaved || ! unsaved() ) {
					return true;
				}
				if ( asking ) {
					return false;
				}
				asking = true;
				const yes = await window.TaseloAsk( { title: t( 'Close without saving?' ), text: t( 'Your changes will be lost.' ), yes: t( 'Close without saving' ), no: t( 'Keep editing' ), danger: true } );
				asking = false;
				return yes;
			};
			const leave = async () => await mayClose() && box.close();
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
			} }, h( 'div', { class: 'tsl-s-ask__head' }, h( 'h2', { id, text: title } ), iconBtn( t( 'Close' ), 'close', { onclick: leave } ) ),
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
			box.mayClose = mayClose;
			box.addEventListener( 'keydown', ( e ) => {
				e.stopPropagation();
				if ( e.key === 'Escape' && unsaved && unsaved() ) {
					e.preventDefault();
					leave();
				}
			} );
			box.addEventListener( 'cancel', ( e ) => { // Escape said in another way: the back gesture of a phone
				if ( e.target === box && unsaved && unsaved() ) {
					e.preventDefault();
					leave();
				}
			} );
			box.addEventListener( 'click', ( e ) => e.target === box && leave() );
			root.append( box );
			box.showModal();
			if ( ! byKey ) { // opened with the mouse or a finger: the window has the focus, no button is ringed
				box.tabIndex = -1;
				box.classList.add( 'is-byhand' );
				box.addEventListener( 'keydown', () => box.classList.remove( 'is-byhand' ), { capture: true, once: true } );
				box.focus( { preventScroll: true } );
			}
			return box;
		}
		/** The first choice of a new thing: the examples, large, and the other ways to begin in a line under them.
		   o.title, o.help   what is asked, in the words of who chooses
		   o.groups          [ [ its name or '', [ { cover, name, more, run() } ] ] ]; run() gives true once it leaves the page
		   o.others          [ { name, icon, run(), more } ], and o.or, the words before them
		   e                 the click that opened it; without one it opened by itself, and no example takes the focus */
		const PICKED = 'taseloPicked-' + D.path + '-' + D.user;
		function pick( o, e ) {
			store.set( PICKED, '1' ); // seen, however it was opened
			const card = ( s ) => h( 'button', { type: 'button', class: 'tsl-s-pick__one', onclick: async ( ev ) => {
				const one = ev.currentTarget;
				one.classList.add( 'is-chosen' );
				if ( await s.run() !== true ) { // it did not work: all of them can be chosen again
					one.classList.remove( 'is-chosen' );
				}
			} }, h( 'span', { class: 'tsl-s-pick__cover', 'aria-hidden': 'true' }, s.cover ), h( 'span', { class: 'tsl-s-pick__words' }, h( 'b', { text: s.name } ), s.more ? h( 'small', { text: s.more } ) : null ) );
			const most = Math.max( ...o.groups.map( ( g ) => g[ 1 ].length ) );
			const box = ask( o.title, [
				h( 'p', { class: 'tsl-s-help', text: o.help } ),
				...o.groups.map( ( [ name, list ] ) => h( 'section', {}, name ? h( 'h3', { class: 'tsl-s-family__name', text: name } ) : null, h( 'div', { class: 'tsl-s-pick__all' }, list.map( card ) ) ) ),
			] );
			box.classList.add( 'tsl-s-pick', most < 5 && o.groups.length < 2 ? 'is-2' : most < 7 && o.groups.length < 2 ? 'is-3' : 'is-4' );
			const foot = box.querySelector( '.tsl-s-ask__foot' );
			const others = ( o.others || [] ).filter( Boolean );
			if ( others.length ) {
				foot.replaceChildren( h( 'span', { class: 'tsl-s-pick__or', text: o.or } ), ...others.map( ( x ) => btn( x.name, { class: 'tsl-s-btn tsl-s-btn--quiet', title: x.more || null, onclick: () => {
					if ( x.leaves ) {
						box.close();
					}
					x.run();
				} }, x.icon ) ) );
			} else {
				foot.remove(); // the cross closes it
			}
			if ( e ) {
				box.querySelector( '.tsl-s-pick__one' ).focus();
			}
			return box;
		}
		/** Opens the first choice by itself, once, where nothing was made yet; who closes it finds it again under its button. */
		function pickFirst( empty, open ) {
			if ( empty && ! D.lost && ! root.querySelector( 'dialog[open]' ) && ! store.get( PICKED ) ) {
				open();
			}
		}
		/** A setting that is on or off, with its switch: { node, input, on() }. */
		function switchField( label, help, on ) {
			const id = 'tsl-s-sw-' + ++uid;
			const input = h( 'input', { type: 'checkbox', role: 'switch', class: 'tsl-switch', id, checked: !! on, 'aria-describedby': help ? id + 'h' : null } );
			return {
				node: h( 'div', { class: 'tsl-s-field tsl-s-field--switch' }, h( 'label', { class: 'tsl-s-label', for: id, text: label } ), input, help ? h( 'p', { class: 'tsl-s-help', id: id + 'h', text: help } ) : null ),
				input,
				on: () => input.checked,
			};
		}
		/** One choice of a few, each with a line that says what it does. */
		function choices( name, list, on ) {
			return list.map( ( [ value, label, more ] ) => h( 'label', { class: 'tsl-s-choice' }, h( 'input', { type: 'radio', name, value, checked: on === value } ), h( 'span', {}, h( 'b', { text: label } ), h( 'small', { text: more } ) ) ) );
		}
		/** The colours of the site, as they are now: they are of every Taselo plugin, so they are chosen once, in the Hub. */
		function coloursLine( now, may ) {
			const c = now || {};
			const dots = [ c.main, c.ink, c.bg ].filter( Boolean );
			const url = 'admin.php?page=taselo#tsl-colours';
			return h( 'fieldset', { class: 'tsl-s-field tsl-s-set' },
				h( 'legend', { class: 'tsl-s-label', text: t( 'Colours of your site' ) } ),
				h( 'p', { class: 'tsl-s-help', text: t( 'The same for all your Taselo plugins.' ) } ),
				h( 'div', { class: 'tsl-s-sitecolours' },
					dots.length ? h( 'span', { class: 'tsl-s-sitecolours__dots', 'aria-hidden': 'true' }, dots.map( ( hex ) => {
						const dot = h( 'i' );
						dot.style.background = hex;
						return dot;
					} ) ) : null,
					h( 'a', { class: 'tsl-s-btn', href: url, text: t( 'Choose them in the Hub' ), onclick: async ( e ) => {
						if ( may && ! e.metaKey && ! e.ctrlKey ) {
							e.preventDefault();
							if ( await may() ) {
								location.href = url;
							}
						}
					} } )
				)
			);
		}
		/**
		 * The Settings of a plugin (the gear of its list), in the same order everywhere: what is its own, who can use it, the
		 * colours of the site, and what happens if it is deleted.
		 * o.now    the settings now: who, leave, colours
		 * o.first  the parts of this plugin; o.read(), what they say; o.state(), the same without checking it (optional)
		 * o.who    { title, authors }: the question, and what authors could do
		 * o.leave  { title, keep, gone, warn }: the question, the words of the two answers, and the warning
		 * o.save   sends the new settings; if it fails the window stays open, with everything as it was written
		 * o.group  each part in a group that opens, for a plugin with many (Gallery): fn( part )
		 */
		function askSettings( o ) {
			const id = 'tsl-s-set-' + ++uid;
			const who = h( 'fieldset', { class: 'tsl-s-field tsl-s-set' },
				h( 'legend', { class: 'tsl-s-label', text: o.who.title } ),
				...choices( id + 'w', [
					[ 'manage_options', t( 'Administrators' ), t( 'Only people who manage the site.' ) ],
					[ 'edit_pages', t( 'Editors and administrators' ), t( 'Anyone who can edit every page.' ) ],
					[ 'publish_posts', t( 'Authors too' ), o.who.authors ],
				], o.now.who || 'edit_pages' )
			);
			const warn = h( 'p', { class: 'tsl-s-help tsl-s-warn', hidden: ! o.now.leave, text: o.leave.warn } );
			const leave = h( 'fieldset', { class: 'tsl-s-field tsl-s-set', onchange: ( e ) => ( warn.hidden = e.target.value !== '1' ) },
				h( 'legend', { class: 'tsl-s-label', text: o.leave.title } ),
				...choices( id + 'l', [
					[ '0', o.leave.keep, t( 'They come back if you install it again.' ) ],
					[ '1', t( 'Delete them too' ), o.leave.gone ],
				], o.now.leave ? '1' : '0' ),
				warn
			);
			const read = () => Object.assign( {
				who: who.querySelector( 'input:checked' ).value,
				leave: leave.querySelector( 'input:checked' ).value === '1',
			}, o.read ? o.read() : {} );
			// What is chosen now, to know whether something was changed: o.state() for a plugin whose read() does more than read.
			const state = () => JSON.stringify( [ who.querySelector( 'input:checked' ).value, leave.querySelector( 'input:checked' ).value, o.state ? o.state() : read() ] );
			const before = state();
			const unsaved = () => state() !== before;
			let box = null;
			const colours = coloursLine( o.now.colours, () => box.mayClose() );
			const parts = [ ...( o.first || [] ), who, colours, leave ].filter( Boolean );
			box = ask( t( 'Settings' ), o.group ? parts.map( o.group ) : parts, async () => {
				await o.save( read() );
				toast( o.saved ? o.saved() : t( 'Saved' ) );
			}, '', true, unsaved );
			const start = box.querySelector( '.tsl-s-ask__in :is(summary, input:checked, input)' );
			if ( start && byKey ) {
				start.focus();
			}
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
			const above = b.top - p.top - box.offsetHeight - 4;
			const least = Math.max( 60, list.getBoundingClientRect().top + 8 ) - p.top; // never under the head of the panel
			box.style.top = ( below + box.offsetHeight <= room ? below : above >= least ? above : Math.max( least, room - box.offsetHeight ) ) + 'px';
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
			const box = h( 'input', { type: 'checkbox', role: 'switch', class: 'tsl-switch', id, 'aria-describedby': id + '-help', onchange: ( e ) => o.turn( e.target.checked ) } );
			const help = h( 'p', { class: 'tsl-s-help', id: id + '-help' } );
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
			const inner = h( 'div', { class: 'tsl-s-group__in' }, ...nameOnce( title, nodes.flat().filter( Boolean ) ) );
			const box = h( 'details', { class: ( 'tsl-s-group ' + cls ).trim(), open: key in openGroups ? !! openGroups[ key ] : !! open }, h( 'summary', {}, h( 'span', { text: title } ), icon( 'down' ) ), inner );
			box.addEventListener( 'toggle', () => ( openGroups[ key ] = box.open ) );
			// A group whose options are all hidden for this layout is hidden too: never a heading that opens on nothing.
			const empty = () => ( box.hidden = inner.children.length > 0 && [ ...inner.children ].every( ( n ) => n.hidden ) );
			new MutationObserver( empty ).observe( inner, { childList: true, attributes: true, attributeFilter: [ 'hidden' ], subtree: true } );
			empty();
			return box;
		}


		/* A guide on the panel: a ring around one thing at a time, and a small window that says what it is for. The
		   panel stays free: who follows it can write and choose while it is open.
		   o.name     what it is the guide of, above the title
		   o.steps    [ { title, text, at() } ]: at() opens what is needed and gives { nodes, within }: what to ring, and
		              the box it scrolls in, if any
		   o.words    { step: '%1$d of %2$d', next, back, done, close }, in the words of the product
		   o.off      when it started by itself: a link that stops them all
		   o.back     gives where the focus goes when it closes */
		let guiding = null;
		function guide( o ) {
			if ( guiding ) {
				guiding();
			}
			const id = 'tsl-s-guide-' + ++uid;
			const still = window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
			let at = 0;
			let spot = null;
			let seen = '';
			let frame = 0;
			let moving = 0;
			const ring = h( 'div', { class: 'tsl-s-guide__ring', 'aria-hidden': 'true' } );
			const count = h( 'span', { class: 'tsl-s-guide__count' } );
			const title = h( 'strong', { class: 'tsl-s-guide__title', id } );
			const text = h( 'p', { id: id + '-t' } );
			const dots = h( 'span', { class: 'tsl-s-guide__dots', 'aria-hidden': 'true' }, o.steps.map( () => h( 'span' ) ) );
			const back = btn( o.words.back, { onclick: () => go( at - 1 ) } );
			const next = btn( '', { class: 'tsl-s-btn tsl-s-btn--main', onclick: () => ( at === o.steps.length - 1 ? close() : go( at + 1 ) ) } );
			const box = h( 'div', { class: 'tsl-s-guide', role: 'dialog', 'aria-labelledby': id, 'aria-describedby': id + '-t' },
				h( 'div', { class: 'tsl-s-guide__head' }, h( 'span', { text: o.name } ), count, iconBtn( o.words.close, 'close', { class: 'tsl-s-icon tsl-s-icon--sm', onclick: close } ) ),
				title, text, h( 'div', { class: 'tsl-s-guide__foot' }, dots, back, next ),
				o.off ? h( 'button', { type: 'button', class: 'tsl-s-link tsl-s-guide__off', text: o.words.off, onclick: () => {
					close();
					o.off();
				} } ) : null );
			const onKey = ( e ) => {
				if ( e.key === 'Escape' && ( box.contains( e.target ) || e.target === document.body ) && ! document.querySelector( 'dialog[open]' ) ) {
					e.preventDefault();
					close();
				}
			};
			// Another tab chosen by hand: who does that knows where to go, and the guide is no longer about what shows.
			const onTab = ( e ) => {
				if ( e.isTrusted && e.target.closest( '[role="tab"]' ) ) {
					close();
				}
			};
			/** The place of what is ringed, as much of it as is in sight. */
			function area() {
				const all = ( ( spot && spot.nodes ) || [] ).filter( ( n ) => n && n.isConnected ).map( ( n ) => n.getBoundingClientRect() ).filter( ( r ) => r.width && r.height );
				if ( ! all.length ) {
					return null;
				}
				const b = spot.within ? spot.within.getBoundingClientRect() : { left: 0, top: 0, right: innerWidth, bottom: innerHeight };
				const r = {
					left: Math.max( 4, b.left, Math.min( ...all.map( ( x ) => x.left ) ) - 5 ), top: Math.max( 4, b.top, Math.min( ...all.map( ( x ) => x.top ) ) - 5 ),
					right: Math.min( innerWidth - 4, b.right, Math.max( ...all.map( ( x ) => x.right ) ) + 5 ), bottom: Math.min( innerHeight - 4, b.bottom, Math.max( ...all.map( ( x ) => x.bottom ) ) + 5 ),
				};
				return r.right - r.left > 8 && r.bottom - r.top > 8 ? r : null;
			}
			/** Beside what is ringed, never over it unless it takes the whole screen, nor over the tabs and the first
			    steps: what comes next is pressed there. */
			function place() {
				frame = requestAnimationFrame( place );
				const r = area();
				const w = box.offsetWidth;
				const tall = box.offsetHeight;
				const sign = [ r && Object.values( r ).map( Math.round ), w, tall, innerWidth, innerHeight ].join();
				if ( sign === seen ) {
					return;
				}
				seen = sign;
				ring.hidden = ! r;
				const low = innerHeight - tall - 16;
				const keep = ( x, y ) => [ Math.max( 16, Math.min( innerWidth - w - 16, x ) ), Math.max( 16, Math.min( low, y ) ) ];
				let to = keep( ( innerWidth - w ) / 2, low );
				if ( r ) {
					ring.style.cssText = 'left:' + r.left + 'px;top:' + r.top + 'px;width:' + ( r.right - r.left ) + 'px;height:' + ( r.bottom - r.top ) + 'px';
					const mid = ( r.left + r.right - w ) / 2;
					const busy = [ ...root.querySelectorAll( '[role="tablist"], .tsl-s-steps' ) ].map( ( n ) => n.getBoundingClientRect() ).filter( ( b ) => b.width && b.height );
					const clear = ( p ) => ! busy.some( ( b ) => p[ 0 ] < b.right && p[ 0 ] + w > b.left && p[ 1 ] < b.bottom && p[ 1 ] + tall > b.top );
					const places = [
						r.left - w - 30 > 0 && r.right > innerWidth * 0.72 && keep( r.left - w - 14, r.top ),
						r.right + w + 30 < innerWidth * 0.72 && keep( r.right + 14, r.top ),
						low > r.bottom - 24 && keep( mid, r.bottom + 14 ), // under it, or as good as
						r.right + w + 30 < innerWidth && keep( r.right + 14, r.top ),
						r.left - w - 30 > 0 && keep( r.left - w - 14, r.top ),
						r.top - tall - 30 > 0 && keep( mid, r.top - tall - 14 ),
						keep( mid, r.bottom - tall - 20 ),
					].filter( Boolean );
					to = places.find( clear ) || places[ 0 ];
				}
				box.style.transform = 'translate(' + Math.round( to[ 0 ] ) + 'px,' + Math.round( to[ 1 ] ) + 'px)';
			}
			function go( to ) {
				at = to;
				const step = o.steps[ at ];
				clearTimeout( moving );
				if ( ! still && box.isConnected ) { // it glides from a step to the next; while the panel scrolls it stays with its thing
					[ ring, box ].forEach( ( x ) => x.classList.add( 'is-moving' ) );
					moving = setTimeout( () => [ ring, box ].forEach( ( x ) => x.classList.remove( 'is-moving' ) ), 420 );
				}
				spot = step.at();
				const seenAt = area();
				const first = spot && ( spot.nodes || [] ).find( ( n ) => n && n.isConnected );
				if ( first && ( ! seenAt || seenAt.bottom - seenAt.top < Math.min( 40, first.offsetHeight ) ) ) { // on a phone the whole page scrolls
					first.scrollIntoView( { block: first.offsetHeight > innerHeight * 0.4 ? 'start' : 'center' } );
				}
				const now = area();
				if ( now && innerWidth < 900 && now.top > 60 && now.bottom + 260 > innerHeight && now.top < 260 ) {
					window.scrollBy( 0, now.top - 60 ); // room under it for these words
				}
				seen = '';
				title.textContent = step.title;
				text.textContent = step.text;
				count.textContent = fillIn( o.words.step, at + 1, o.steps.length );
				[ ...dots.children ].forEach( ( d, i ) => d.classList.toggle( 'is-on', i <= at ) );
				back.hidden = at === 0;
				next.textContent = at === o.steps.length - 1 ? o.words.done : o.words.next;
				next.focus( { preventScroll: true } );
				speak( step.title + '. ' + step.text );
			}
			function close() {
				cancelAnimationFrame( frame );
				clearTimeout( moving );
				document.removeEventListener( 'keydown', onKey );
				root.removeEventListener( 'click', onTab );
				const had = box.contains( document.activeElement ) || document.activeElement === document.body; // Safari gives a clicked button no focus
				ring.remove();
				box.remove();
				guiding = null;
				const to = had && o.back && o.back();
				if ( to ) {
					to.focus( { preventScroll: true } );
				}
			}
			const fillIn = ( words, a, b ) => words.replace( '%1$d', a ).replace( '%2$d', b );
			guiding = close;
			root.append( ring, box );
			document.addEventListener( 'keydown', onKey );
			root.addEventListener( 'click', onTab );
			go( 0 );
			place();
		}

		/* The guide of each layout: under the layout in use, how it is filled and a button that shows it step by step. It
		   also starts by itself the first time a layout is chosen, until that is turned off.
		   o.key      where the panel keeps what was seen, in this browser
		   o.now()    the layout in use: { key, label, fill, guide: [ { at, title, text } ] } (its layout.php: fill, guide)
		   o.find( at )  opens the place a step names and gives { nodes, within }; null when it is not there now
		   o.before() if there is something to make ready first (an example, where there is nothing yet)
		   o.button() the button that chooses the layout, for the focus
		   o.words    { how, step, next, back, done, close, off, offSay, name, help }, in the words of the product */
		function guides( o ) {
			const kept = store.object( o.key );
			const keep = () => store.set( o.key, JSON.stringify( kept ) );
			let waiting = 0;
			const fill = h( 'p', { class: 'tsl-s-help' } );
			const how = btn( o.words.how, { onclick: () => start() }, 'play' );
			const node = h( 'div', { class: 'tsl-s-how' }, fill, how );
			function update() {
				const l = o.now();
				fill.textContent = l.fill || '';
				how.hidden = ! ( l.guide || [] ).length;
				how.setAttribute( 'aria-label', o.words.how + ': ' + l.label );
				node.hidden = ! l.fill && how.hidden;
			}
			function start( alone ) {
				clearTimeout( waiting );
				if ( o.before ) {
					o.before();
				}
				const l = o.now();
				if ( ! ( l.guide || [] ).length ) {
					return;
				}
				kept[ l.key ] = 1;
				keep();
				guide( {
					name: l.label,
					words: o.words,
					steps: l.guide.map( ( s ) => ( { title: s.title, text: s.text, at: () => o.find( s.at ) } ) ),
					off: alone ? () => {
						kept.off = 1;
						keep();
						toast( o.words.offSay );
					} : null,
					back: o.button,
				} );
			}
			return {
				node,
				update,
				start,
				/** A layout was just chosen: its guide, if it was never seen. */
				chosen() {
					clearTimeout( waiting );
					if ( ! kept.off && ! kept[ o.now().key ] ) {
						waiting = setTimeout( () => document.querySelector( 'dialog[open]' ) || start( true ), 450 );
					}
				},
				/** For Use it, Help: whether they start by themselves. */
				choice() {
					const id = 'tsl-s-guides-' + ++uid;
					return h( 'div', { class: 'tsl-s-field tsl-s-field--switch' }, h( 'label', { class: 'tsl-s-label', for: id, text: o.words.name } ),
						h( 'input', { type: 'checkbox', class: 'tsl-switch', role: 'switch', id, checked: ! kept.off, onchange: ( e ) => {
							if ( e.target.checked ) {
								Object.keys( kept ).forEach( ( k ) => delete kept[ k ] ); // on again: all of them, from the start
							} else {
								kept.off = 1;
							}
							keep();
						} } ), h( 'p', { class: 'tsl-s-help', text: o.words.help } ) );
				},
			};
		}

		const { askCard, askLine, askTell } = window.TaseloAsks( { h, icon, btn, iconBtn, speak } );

		const P = {
			D, root, api, t, speak, speakSoon, clone, plain, wordsOf, hasWords,
			h, SVG, icon, btn, iconBtn, store, uid: () => ++uid,
			messages, work, toasts, toast, fail, failText, notSaved, job, later, earlier, leaveOnChange, changed,
			finder, ask, pick, pickFirst, askText, askTicks, askSettings, switchField, coloursLine,
			closeActions, menuOf, menuToggle,
			page, wideBtn, backBtn, themeBtn, expand, drawExpanded, height, railBtn, showRail, railAsLeft,
			folded, keepFolds, fold, screens, openGroups, nameOnce, groupBox, askCard, askLine, askTell, guide, guides,
		};
		// What changes is always asked for anew.
		Object.defineProperty( P, 'acting', { get: () => acting } );
		return P;
	};
} )();
