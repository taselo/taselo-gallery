/**
 * Taselo admin behaviour, shared by every product page. Vanilla JS.
 *
 *  Repeating items
 *    <template data-tsl-template="KEY" data-token="__i__">…</template>
 *    <ul data-tsl-list="KEY" data-next="3">…</ul>
 *    <button data-tsl-add="KEY">   appends the template, replacing the token with data-next
 *    [data-tsl-item]               one item; [data-tsl-remove] inside removes it
 *    [data-tsl-handle]             drag to reorder; ArrowUp/ArrowDown when focused
 *  Media             <ul data-tsl-media data-multiple="0|1" data-name="tsl[images][]">
 *  Live preview      <input data-tsl-var="--login-bg"> sets the CSS variable on .tsl-admin
 *  Copy              <button data-tsl-copy="INPUT_ID">
 *  Save bar          the form gets .is-dirty after any change, and leaving warns.
 */
( function () {
	'use strict';

	if ( window.TaseloAdminLoaded ) {
		return;
	}
	window.TaseloAdminLoaded = true;

	const i18n = window.taseloAdmin || { unsaved: 'Unsaved changes', saved: 'All changes saved', copied: 'Copied', remove: 'Remove image', reorder: 'Drag to reorder' };
	const root = () => document.querySelector( '.tsl-admin' );

	/* Dirty state ------------------------------------------------------------ */
	let dirty = false;
	function markDirty() {
		const form = document.querySelector( '[data-tsl-form]' );
		if ( ! form || dirty ) {
			return;
		}
		dirty = true;
		form.classList.add( 'is-dirty' );
		const status = form.querySelector( '[data-tsl-status]' );
		if ( status ) {
			status.textContent = i18n.unsaved;
		}
	}
	document.addEventListener( 'input', ( e ) => e.target.closest( '[data-tsl-form]' ) && markDirty() );
	document.addEventListener( 'change', ( e ) => e.target.closest( '[data-tsl-form]' ) && markDirty() );
	document.addEventListener( 'submit', ( e ) => {
		if ( e.target.matches( '[data-tsl-form]' ) ) {
			dirty = false;
		}
	} );
	window.addEventListener( 'beforeunload', ( e ) => {
		if ( dirty ) {
			e.preventDefault();
			e.returnValue = '';
		}
	} );

	/* Questions in a window of Taselo, never the browser's own ------------------
	   TaseloAsk( { title, text, yes, no, danger } ) → a promise of true (yes) or false.
	   The first sentence of text becomes the title when there is none. */
	const SVG_CLOSE = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18"/></svg>';
	window.TaseloAsk = ( o ) => new Promise( ( done ) => {
		let title = o.title || '';
		let text = o.text || '';
		if ( ! title ) {
			const cut = text.search( /[?.!](\s|$)/ );
			title = cut > -1 ? text.slice( 0, cut + 1 ) : text;
			text = cut > -1 ? text.slice( cut + 1 ).trim() : '';
		}
		const back = document.activeElement;
		const id = 'tsl-ask-' + Date.now();
		const box = document.createElement( 'dialog' );
		box.className = 'tsl-s-ask tsl-s-ask--sure';
		box.setAttribute( 'aria-labelledby', id );
		box.innerHTML = '<form method="dialog"><div class="tsl-s-ask__head"><h2></h2><button type="button" class="tsl-s-icon" data-no>' + SVG_CLOSE + '</button></div>'
			+ '<div class="tsl-s-ask__in"><p></p></div>'
			+ '<div class="tsl-s-ask__foot"><button type="button" class="tsl-s-btn" data-no></button><button type="submit" class="tsl-s-btn tsl-s-btn--main"></button></div></form>';
		const [ close, no ] = box.querySelectorAll( '[data-no]' );
		const yes = box.querySelector( '[type="submit"]' );
		box.querySelector( 'h2' ).id = id;
		box.querySelector( 'h2' ).textContent = title;
		box.querySelector( '.tsl-s-ask__in p' ).textContent = text;
		box.querySelector( '.tsl-s-ask__in' ).hidden = ! text;
		close.setAttribute( 'aria-label', o.no || 'Cancel' );
		no.textContent = o.no || 'Cancel';
		yes.textContent = o.yes || 'OK';
		yes.classList.toggle( 'is-danger', !! o.danger );
		let answer = false;
		box.querySelector( 'form' ).addEventListener( 'submit', ( e ) => {
			e.preventDefault();
			answer = true;
			box.close();
		} );
		[ close, no ].forEach( ( b ) => b.addEventListener( 'click', () => box.close() ) );
		box.addEventListener( 'click', ( e ) => e.target === box && box.close() );
		box.addEventListener( 'keydown', ( e ) => e.stopPropagation() );
		box.addEventListener( 'close', () => {
			box.remove();
			if ( back && back.isConnected ) {
				back.focus( { preventScroll: true } );
			}
			done( answer );
		} );
		( document.querySelector( '.tsl-editor' ) || document.body ).append( box );
		box.showModal();
		// A question that destroys something starts on the safe answer.
		( o.danger ? no : yes ).focus();
	} );

	/* Confirmation for destructive forms (delete a collection) --------------- */
	document.addEventListener( 'submit', ( e ) => {
		const form = e.target;
		const message = form.getAttribute && form.getAttribute( 'data-tsl-confirm' );
		if ( message && ! form.dataset.sure ) {
			e.preventDefault();
			window.TaseloAsk( { text: message, yes: form.getAttribute( 'data-tsl-yes' ) || '', no: form.getAttribute( 'data-tsl-no' ) || '', danger: true } ).then( ( ok ) => {
				if ( ok ) {
					form.dataset.sure = '1';
					form.requestSubmit ? form.requestSubmit() : form.submit();
				}
			} );
		}
	} );

	/* Repeating items ------------------------------------------------------- */
	let uid = 0;
	function addItem( key ) {
		const tpl = document.querySelector( 'template[data-tsl-template="' + key + '"]' );
		const list = document.querySelector( '[data-tsl-list="' + key + '"]' );
		if ( ! tpl || ! list ) {
			return;
		}
		const token = tpl.getAttribute( 'data-token' ) || '__i__';
		const next = Number( list.getAttribute( 'data-next' ) || list.children.length );
		list.insertAdjacentHTML( 'beforeend', tpl.innerHTML.split( token ).join( String( next ) ) );
		list.setAttribute( 'data-next', String( next + 1 ) );
		const added = list.lastElementChild;
		// Templates are cloned, so give their ids (and the labels pointing at them) new values.
		added.querySelectorAll( '[id]' ).forEach( ( el ) => {
			const fresh = el.id + '-n' + ( ++uid );
			added.querySelectorAll( 'label[for="' + el.id + '"]' ).forEach( ( l ) => l.setAttribute( 'for', fresh ) );
			el.id = fresh;
		} );
		const field = added && added.querySelector( 'input:not([type=hidden]), textarea' );
		if ( field ) {
			field.focus();
		}
		markDirty();
	}

	document.addEventListener( 'click', ( e ) => {
		const add = e.target.closest( '[data-tsl-add]' );
		if ( add ) {
			e.preventDefault();
			addItem( add.getAttribute( 'data-tsl-add' ) );
			return;
		}
		const remove = e.target.closest( '[data-tsl-remove]' );
		if ( remove ) {
			e.preventDefault();
			const item = remove.closest( '[data-tsl-item]' );
			if ( item ) {
				const list = item.parentElement;
				item.remove();
				markDirty();
				const focus = list && list.querySelector( '[data-tsl-add], [data-tsl-media-add]' );
				if ( focus ) {
					focus.focus();
				}
			}
			return;
		}
		const copy = e.target.closest( '[data-tsl-copy]' );
		if ( copy ) {
			const input = document.getElementById( copy.getAttribute( 'data-tsl-copy' ) );
			if ( input && navigator.clipboard ) {
				navigator.clipboard.writeText( input.value ).then( () => {
					const label = copy.textContent;
					copy.textContent = i18n.copied;
					setTimeout( () => ( copy.textContent = label ), 1400 );
				} );
			}
		}
	} );

	/* Reorder: drag the handle, or ArrowUp/ArrowDown on it ----------------------- */
	let dragged = null;
	document.addEventListener( 'mousedown', ( e ) => {
		const handle = e.target.closest( '[data-tsl-handle]' );
		const item = handle && handle.closest( '[data-tsl-item]' );
		if ( item ) {
			item.setAttribute( 'draggable', 'true' );
		}
	} );
	document.addEventListener( 'dragstart', ( e ) => {
		const item = e.target.closest && e.target.closest( '[data-tsl-item][draggable="true"]' );
		if ( ! item ) {
			return;
		}
		dragged = item;
		item.classList.add( 'is-dragging' );
		e.dataTransfer.effectAllowed = 'move';
		e.dataTransfer.setData( 'text/plain', '' );
	} );
	document.addEventListener( 'dragover', ( e ) => {
		if ( ! dragged ) {
			return;
		}
		const over = e.target.closest( '[data-tsl-item]' );
		if ( ! over || over === dragged || over.parentElement !== dragged.parentElement ) {
			return;
		}
		e.preventDefault();
		const rect = over.getBoundingClientRect();
		const horizontal = getComputedStyle( over.parentElement ).display === 'grid' && rect.width < over.parentElement.clientWidth / 2;
		const after = horizontal ? e.clientX > rect.left + rect.width / 2 : e.clientY > rect.top + rect.height / 2;
		over.parentElement.insertBefore( dragged, after ? over.nextSibling : over );
	} );
	document.addEventListener( 'dragend', () => {
		if ( dragged ) {
			dragged.classList.remove( 'is-dragging' );
			dragged.removeAttribute( 'draggable' );
			dragged = null;
			markDirty();
		}
	} );
	document.addEventListener( 'keydown', ( e ) => {
		const handle = e.target.closest && e.target.closest( '[data-tsl-handle]' );
		if ( ! handle || ( e.key !== 'ArrowUp' && e.key !== 'ArrowDown' && e.key !== 'ArrowLeft' && e.key !== 'ArrowRight' ) ) {
			return;
		}
		const item = handle.closest( '[data-tsl-item]' );
		const back = e.key === 'ArrowUp' || e.key === 'ArrowLeft';
		const sibling = back ? item.previousElementSibling : item.nextElementSibling;
		if ( ! sibling || ! sibling.matches( '[data-tsl-item]' ) ) {
			return;
		}
		e.preventDefault();
		item.parentElement.insertBefore( item, back ? sibling : sibling.nextSibling );
		handle.focus();
		markDirty();
	} );

	/* Media library ------------------------------------------------------------ */
	function escapeAttr( value ) {
		return String( value ).replace( /[&<>"']/g, ( c ) => '&#' + c.charCodeAt( 0 ) + ';' );
	}
	document.addEventListener( 'click', ( e ) => {
		const button = e.target.closest( '[data-tsl-media-add]' );
		if ( ! button || ! window.wp || ! window.wp.media ) {
			return;
		}
		e.preventDefault();
		const box = button.closest( '[data-tsl-media]' );
		const multiple = box.getAttribute( 'data-multiple' ) === '1';
		const name = box.getAttribute( 'data-name' );
		const frame = window.wp.media( {
			title: box.getAttribute( 'data-title' ) || '',
			multiple: multiple ? 'add' : false,
			library: { type: 'image' },
		} );
		frame.on( 'select', () => {
			const addTile = box.querySelector( '.tsl-media__add' );
			if ( ! multiple ) {
				box.querySelectorAll( '[data-tsl-item]' ).forEach( ( el ) => el.remove() );
			}
			frame.state().get( 'selection' ).toJSON().forEach( ( a ) => {
				if ( multiple && box.querySelector( 'input[value="' + a.id + '"]' ) ) {
					return;
				}
				const src = ( a.sizes && ( a.sizes.thumbnail || a.sizes.medium ) || a ).url;
				addTile.insertAdjacentHTML(
					'beforebegin',
					'<li class="tsl-media__item" data-tsl-item><img src="' + escapeAttr( src ) + '" alt="">' +
						'<input type="hidden" name="' + escapeAttr( name ) + '" value="' + Number( a.id ) + '">' +
						'<button type="button" class="tsl-media__remove" data-tsl-remove aria-label="' + i18n.remove + '">×</button>' +
						'<button type="button" class="tsl-handle" data-tsl-handle aria-label="' + i18n.reorder + '">⠿</button></li>'
				);
				const preview = document.querySelector( '[data-tsl-media-preview="' + box.getAttribute( 'data-preview' ) + '"]' );
				if ( preview ) {
					preview.src = a.url;
					preview.hidden = false;
				}
			} );
			markDirty();
		} );
		frame.open();
	} );

	/* File picker (audio, video…): writes the chosen file URL into an input ------ */
	document.addEventListener( 'click', ( e ) => {
		const button = e.target.closest( '[data-tsl-file]' );
		if ( ! button || ! window.wp || ! window.wp.media ) {
			return;
		}
		e.preventDefault();
		const input = document.getElementById( button.getAttribute( 'data-tsl-file' ) );
		const type = button.getAttribute( 'data-type' );
		const frame = window.wp.media( { multiple: false, library: type ? { type } : {} } );
		frame.on( 'select', () => {
			const file = frame.state().get( 'selection' ).first().toJSON();
			input.value = file.url;
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			// Fill an empty title next to it from the file's title.
			const row = input.closest( '[data-tsl-item]' );
			const title = row && row.querySelector( 'input[name$="[title]"]' );
			if ( title && ! title.value && file.title ) {
				title.value = file.title;
			}
		} );
		frame.open();
	} );

	/* Colour fields: hex label + live preview variables ------------------------- */
	function applyVar( input ) {
		const hex = input.parentElement && input.parentElement.querySelector( '[data-tsl-hex]' );
		if ( hex ) {
			hex.textContent = input.value.toUpperCase();
		}
		const variable = input.getAttribute( 'data-tsl-var' );
		if ( variable && root() ) {
			root().style.setProperty( variable, input.value );
		}
	}
	document.addEventListener( 'input', ( e ) => {
		if ( e.target.matches && e.target.matches( 'input[type="color"]' ) ) {
			applyVar( e.target );
		}
	} );
	const initColours = () => document.querySelectorAll( '.tsl-admin input[type="color"]' ).forEach( applyVar );
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', initColours );
	} else {
		initColours();
	}
} )();


/* Panel theme: auto → dark → light. Saved for this user, applied instantly. */
( function () {
	'use strict';
	const order = [ 'auto', 'dark', 'light' ];
	document.addEventListener( 'click', ( event ) => {
		const button = event.target.closest( '[data-tsl-theme]' );
		if ( ! button ) {
			return;
		}
		const data = window.taseloAdmin || {};
		const next = order[ ( order.indexOf( button.dataset.mode ) + 1 ) % order.length ];
		button.dataset.mode = next;
		document.body.classList.remove( 'tsl-theme-auto', 'tsl-theme-dark', 'tsl-theme-light' );
		document.body.classList.add( 'tsl-theme-' + next );
		const label = ( data.themes || {} )[ next ];
		if ( label ) {
			button.title = label;
		}
		if ( data.ajax && data.nonce ) {
			const body = new URLSearchParams( { action: 'taselo_admin_theme', nonce: data.nonce, mode: next } );
			window.fetch( data.ajax, { method: 'POST', credentials: 'same-origin', body } );
		}
	} );
	// A soft light follows the mouse on the tile of a gallery or a table (the panel's style sheet).
	// Only with a mouse, and not with less motion.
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
				const tile = last.target.closest && last.target.closest( '.tsl-s-tile > a' );
				if ( tile ) {
					const r = tile.getBoundingClientRect();
					tile.style.setProperty( '--tsl-mx', ( last.clientX - r.left ) + 'px' );
					tile.style.setProperty( '--tsl-my', ( last.clientY - r.top ) + 'px' );
				}
			} );
		}, { passive: true } );
	}
	const initTitle = () => {
		const button = document.querySelector( '[data-tsl-theme]' );
		const label = ( ( window.taseloAdmin || {} ).themes || {} )[ button ? button.dataset.mode : '' ];
		if ( button && label ) {
			button.title = label;
		}
	};
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', initTitle );
	} else {
		initTitle();
	}
	/* The colours of the site, in the Settings of every Taselo plugin -----------
	   TaseloColours( now, t ) → { node, read }. now: Hub::colours_now() (main, ink, bg, from, theme { main, ink }).
	   t: the words of the plugin. read() gives what to save, or null when nothing was touched. */
	window.TaseloColours = ( now, t ) => {
		const make = ( tag, props, ...kids ) => {
			const n = Object.assign( document.createElement( tag ), props || {} );
			n.append( ...kids.filter( Boolean ) );
			return n;
		};
		const onOf = ( hex ) => {
			const n = parseInt( String( hex ).slice( 1 ), 16 ) || 0;
			const lin = ( c ) => ( ( c /= 255 ) <= 0.03928 ? c / 12.92 : ( ( c + 0.055 ) / 1.055 ) ** 2.4 );
			return 0.2126 * lin( ( n >> 16 ) & 255 ) + 0.7152 * lin( ( n >> 8 ) & 255 ) + 0.0722 * lin( n & 255 ) > 0.179 ? '#0a0a0a' : '#ffffff';
		};
		const theme = now.theme || {};
		let touched = false;
		let toTheme = false;
		const swatch = ( value, label ) => {
			const input = make( 'input', { type: 'color', value } );
			return { input, node: make( 'label', { className: 'tsl-colours__swatch' }, input, make( 'span', { textContent: label } ) ) };
		};
		const main = swatch( now.main || theme.main || '#10b981', t( 'Main colour' ) );
		const ink = swatch( now.ink || theme.ink || '#1c1f24', t( 'Text' ) );
		const bg = swatch( now.bg || '#f5f5f4', t( 'Background' ) );
		bg.node.lastChild.className = 'screen-reader-text'; // said by the switch beside it
		// The background is there only when it is wanted: its switch shows the colour.
		const own = make( 'input', { type: 'checkbox', className: 'tsl-switch', checked: !! now.bg } );
		own.setAttribute( 'role', 'switch' );
		const ownLabel = make( 'label', { className: 'tsl-colours__own' }, own, make( 'span', { textContent: t( 'Background' ) } ) );
		const from = make( 'p', { className: 'tsl-s-help tsl-colours__from' } );
		const back = make( 'button', { type: 'button', className: 'tsl-s-link tsl-colours__back', textContent: t( 'Use the colours of the theme' ) } );
		const art = make( 'span', { className: 'tsl-colours__art', ariaHidden: 'true' },
			make( 'b', { textContent: 'Aa' } ), make( 'i' ), make( 'i' ), make( 'span', { textContent: 'Aa' } ) );
		const paint = () => {
			bg.node.hidden = ! own.checked;
			art.style.setProperty( '--hc-main', main.input.value );
			art.style.setProperty( '--hc-on', onOf( main.input.value ) );
			art.style.setProperty( '--hc-ink', ink.input.value );
			art.style.setProperty( '--hc-bg', own.checked ? bg.input.value : '#ffffff' );
			const themed = toTheme || ( ! touched && now.from !== 'mine' );
			from.textContent = themed && ( theme.main || now.from === 'theme' ) ? t( 'Now they are your theme’s colours.' ) : '';
			from.hidden = ! from.textContent;
			back.hidden = themed || ! theme.main;
		};
		const node = make( 'fieldset', { className: 'tsl-s-field tsl-s-set tsl-colours' },
			make( 'legend', { className: 'tsl-s-label', textContent: t( 'Colours of your site' ) } ),
			make( 'p', { className: 'tsl-s-help', textContent: t( 'Choose them once: every Taselo plugin has them among its quick styles, as Your colours.' ) } ),
			make( 'div', { className: 'tsl-colours__row' }, make( 'div', { className: 'tsl-colours__swatches' }, main.node, ink.node, ownLabel, bg.node ), art ),
			from,
			back
		);
		node.addEventListener( 'input', () => {
			touched = true;
			toTheme = false;
			paint();
		} );
		node.addEventListener( 'change', () => {
			touched = true;
			toTheme = false;
			paint();
		} );
		back.addEventListener( 'click', () => {
			main.input.value = theme.main || main.input.value;
			ink.input.value = theme.ink || ink.input.value;
			own.checked = false;
			touched = true;
			toTheme = true;
			paint();
		} );
		paint();
		return {
			node,
			read: () => ( touched ? ( toTheme ? { theme: true } : { main: main.input.value, ink: ink.input.value, bg: own.checked ? bg.input.value : '' } ) : null ),
		};
	};
} )();
