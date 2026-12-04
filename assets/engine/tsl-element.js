/**
 * Taselo rendering engine.
 *
 * One small base class for every Taselo web component (<tsl-gallery>…).
 * The same code runs inside the WordPress block today and in the universal
 * widget later, so each product's view is written once.
 *
 * A component gets its data in the shared Taselo format
 * ({ schema, updated, data }) from either:
 *   - an inline <script type="application/json"> child (WordPress, no request), or
 *   - a `src` attribute pointing to a JSON endpoint (widget on any website).
 *
 * Components use the light DOM, so they inherit the site's own fonts and colours.
 */
( function () {
	'use strict';

	if ( window.TaseloElement ) {
		return; // Another Taselo plugin already loaded the engine.
	}

	const escapeHtml = ( value ) =>
		String( value ?? '' ).replace( /[&<>"']/g, ( ch ) => ( {
			'&': '&amp;',
			'<': '&lt;',
			'>': '&gt;',
			'"': '&quot;',
			"'": '&#39;',
		}[ ch ] ) );

	class TaseloElement extends HTMLElement {
		/** Product components override this and return an HTML string. */
		template( /* data */ ) {
			return '';
		}

		connectedCallback() {
			// Ends with: jQuery changes the type to "true/application/json" while it adds HTML to a page.
			const inline = this.querySelector( 'script[type$="application/json"]' );
			if ( inline ) {
				this.load( JSON.parse( inline.textContent ) );
				return;
			}
			const src = this.getAttribute( 'src' );
			if ( src ) {
				fetch( src, { credentials: 'omit' } )
					.then( ( r ) => ( r.ok ? r.json() : Promise.reject( r.status ) ) )
					.then( ( envelope ) => this.load( envelope ) )
					.catch( () => this.setAttribute( 'data-error', '' ) );
			}
		}

		load( envelope ) {
			this.envelope = envelope;
			const body = this.querySelector( '.tsl-body' ) || this.appendChild( document.createElement( 'div' ) );
			body.className = 'tsl-body';
			body.innerHTML = this.template( envelope.data || {} );
			this.setAttribute( 'data-ready', '' );
		}
	}

	TaseloElement.escape = escapeHtml;
	window.TaseloElement = TaseloElement;
} )();
