/**
 * Taselo lightbox — shared by every Taselo plugin (photos, videos and sound).
 * Loaded once even when several plugins are active.
 *
 *   TaseloLightbox.open( items, index, opener, options? )
 *   options.more = async () => more items, [] when there are none; options.total = how many in all.
 *   options = { thumbs, zoom, full, slideshow, share, download, captions, info, ambient, seconds }
 *   options.download = a button that saves the file of the photo (not of a YouTube or Vimeo video).
 *   options.protect = no menu to save the photo and no dragging it away (the Download button, when on, still saves it).
 *   options.open = how it opens: grow (from options.from, a picture on the page), fade, rise or none.
 *   options.change = from one photo to the next: fade, slide or none.
 *   options.networks = services in the share menu, when the device has no share menu of its own:
 *     whatsapp, facebook, x, pinterest, linkedin, telegram, email. [] = the button copies the link.
 *   item = {
 *     type: 'image' | 'video', src, ratio?, caption?, alt?, poster?, button? { text, url, new },
 *     srcset?, width?, height?   the right file for each screen, at its real proportions
 *     thumb?                     small picture for the strip at the bottom
 *     info?                      a line about how the photo was taken
 *     filter?                    the filter of this photo, instead of options.filter ('none' = no filter)
 *     tile?                      its picture on the page, where the photo goes back when the lightbox closes
 *     hash?                      address of the photo, for "Copy link" and the Back button
 *   }
 *
 * Native <dialog> (focus trap and Escape for free). Arrows, keyboard, swipe, zoom by
 * button, double click or pinch, slideshow with pause, thumbnails, link to each photo.
 * Videos: YouTube and Vimeo in privacy mode (youtube-nocookie, Vimeo dnt), Dailymotion and TikTok, files with the
 * browser's own player.
 *
 * Other kinds of items and buttons come from outside: window.taseloLightboxParts = [ { … } ], each with
 * any of these (v = the lightbox: dialog, stage, options, items, index, show, and the functions below):
 *   start( v )          before it opens, for example to dress v.dialog
 *   tools( v )          more buttons, before "Close"
 *   change( v, it )     another item is about to come
 *   stage( v, it )      draws an item in v.stage: → { destroy?, still? } or nothing
 *   photo( v, it, img ) draws a photo in a way of its own: → an element or nothing
 *
 * Also exposes TaseloLightbox.parseVideo( url ) → { provider, id, embed } | null.
 */
( function () {
	'use strict';

	if ( window.TaseloLightbox ) {
		return;
	}

	const MAX_ZOOM = 4;
	const DEFAULTS = { thumbs: true, zoom: true, full: false, slideshow: true, share: true, download: false, protect: false, captions: true, info: false, ambient: true, seconds: 4, open: 'grow', change: 'fade', networks: [] };

	/** Seconds from "90", "90s", "1m30s" or "1h2m3s" (a start time in a link): 0 when there is none. */
	function seconds( text ) {
		const m = String( text || '' ).match( /^(?:(\d+)h)?(?:(\d+)m)?(?:(\d+)s?)?$/ );
		return m ? ( Number( m[ 1 ] ) || 0 ) * 3600 + ( Number( m[ 2 ] ) || 0 ) * 60 + ( Number( m[ 3 ] ) || 0 ) : 0;
	}

	function parseVideo( url ) {
		url = String( url );
		// Where it starts, if the link says it: ?t=90, &start=90, #t=1m30s.
		const at = seconds( ( url.match( /[?&#](?:t|start)=([\dhms]+)/ ) || [] )[ 1 ] );
		let m = url.match( /(?:youtube\.com\/(?:watch\?(?:.*&)?v=|embed\/|shorts\/|live\/)|youtu\.be\/)([\w-]{11})/ );
		if ( m ) {
			return { provider: 'youtube', id: m[ 1 ], embed: 'https://www.youtube-nocookie.com/embed/' + m[ 1 ] + '?autoplay=1&rel=0&modestbranding=1&playsinline=1' + ( at ? '&start=' + at : '' ) };
		}
		// Vimeo, also a video that is not listed: its private code comes after the number, or as h=.
		m = url.match( /vimeo\.com\/(?:[^?#]*\/)?(\d{5,})(?:\/([0-9a-f]{6,}))?/ );
		if ( m ) {
			const hash = m[ 2 ] || ( url.match( /[?&]h=([0-9a-f]{6,})/ ) || [] )[ 1 ] || '';
			return { provider: 'vimeo', id: m[ 1 ], embed: 'https://player.vimeo.com/video/' + m[ 1 ] + '?autoplay=1&dnt=1' + ( hash ? '&h=' + hash : '' ) + ( at ? '#t=' + at + 's' : '' ) };
		}
		m = url.match( /(?:dailymotion\.com\/(?:embed\/)?video\/|dai\.ly\/)([a-z0-9]{5,})/i );
		if ( m ) {
			return { provider: 'dailymotion', id: m[ 1 ], embed: 'https://www.dailymotion.com/embed/video/' + m[ 1 ] + '?autoplay=1&queue-enable=false' + ( at ? '&start=' + at : '' ) };
		}
		// TikTok: upright; its own player, without the videos it would suggest after.
		m = url.match( /tiktok\.com\/(?:@[\w.-]+\/video|embed(?:\/v2)?|player\/v1)\/(\d{8,})/ );
		if ( m ) {
			return { provider: 'tiktok', id: m[ 1 ], embed: 'https://www.tiktok.com/player/v1/' + m[ 1 ] + '?autoplay=1&rel=0&music_info=0&description=0' };
		}
		if ( /\.(mp4|webm|mov|m4v|ogv)(\?|#|$)/i.test( url ) ) {
			return { provider: 'file', id: '', embed: url };
		}
		return null;
	}

	/* Text in the site's language (added by the plugin), or English. */
	const t = ( text, ...values ) => values.reduce( ( s, v, i ) => s.replace( '%' + ( i + 1 ) + '$d', v ).replace( '%d', v ), ( window.taseloI18n || {} )[ text ] || text );

	const ICONS = {
		zoom: '<circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4M8 11h6"/><path class="is-plus" d="M11 8v6"/>',
		full: '<path class="is-plus" d="M4 9V4h5M15 4h5v5M20 15v5h-5M9 20H4v-5"/><path class="is-pause" d="M9 4v5H4M20 9h-5V4M15 20v-5h5M4 15h5v5"/>',
		play: '<path class="is-play" d="M8 5v14l11-7z"/><path class="is-pause" d="M8 5v14M16 5v14"/>',
		share: '<path d="M10 14a4 4 0 0 0 6 .4l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-6-.4l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
		sheet: '<path d="M12 15V4M8 8l4-4 4 4M7 12H5.5v8h13v-8H17"/>',
		save: '<path d="M12 4v11M7 11l5 5 5-5M5 20h14"/>',
		close: '<path d="M6 6l12 12M18 6L6 18"/>',
		prev: '<path d="M15 5l-7 7 7 7"/>',
		next: '<path d="M9 5l7 7-7 7"/>',
	};

	ICONS.email = '<path d="M4 6h16v12H4zM4 7l8 6 8-6"/>';

	/* Where each service takes a link: plain addresses, nothing of theirs is loaded.
	   a = the link, b = its title, c = the picture. */
	const NETWORKS = {
		whatsapp: [ 'WhatsApp', ( a, b ) => 'https://wa.me/?text=' + b + '%20' + a ],
		facebook: [ 'Facebook', ( a ) => 'https://www.facebook.com/sharer/sharer.php?u=' + a ],
		x: [ 'X', ( a, b ) => 'https://x.com/intent/post?url=' + a + '&text=' + b ],
		pinterest: [ 'Pinterest', ( a, b, c ) => 'https://www.pinterest.com/pin/create/button/?url=' + a + '&media=' + c + '&description=' + b ],
		linkedin: [ 'LinkedIn', ( a ) => 'https://www.linkedin.com/sharing/share-offsite/?url=' + a ],
		telegram: [ 'Telegram', ( a, b ) => 'https://t.me/share/url?url=' + a + '&text=' + b ],
		email: [ 'Email', ( a, b ) => 'mailto:?subject=' + b + '&body=' + b + '%0D%0A' + a ],
	};
	let menus = 0;

	function el( tag, className, props ) {
		const node = document.createElement( tag );
		node.className = className || '';
		return Object.assign( node, props );
	}

	function button( name, label, extra ) {
		const b = el( 'button', 'tsl-lightbox__btn tsl-lightbox__' + name + ( extra || '' ), { type: 'button' } );
		b.setAttribute( 'aria-label', label );
		b.title = label; // what an icon does, also for the mouse
		b.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">' + ICONS[ name ] + '</svg>';
		return b;
	}

	function picture( source, alt, width ) {
		const img = el( 'img', '', { alt: alt || '', draggable: false } );
		if ( source.srcset ) {
			img.sizes = Math.ceil( width ) + 'px';
			img.srcset = source.srcset;
		}
		img.src = source.src;
		return img;
	}

	const calm = () => window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

	/** Where the picture on the page is, and which part of it is seen there. */
	function placeOf( img ) {
		if ( ! img || ! img.isConnected || ! img.complete || ! img.naturalWidth || ! img.animate || calm() ) {
			return null;
		}
		const frame = img.parentElement;
		const a = img.getBoundingClientRect();
		const b = frame.getBoundingClientRect();
		const left = Math.max( a.left, b.left );
		const top = Math.max( a.top, b.top );
		const width = Math.min( a.right, b.right ) - left;
		const height = Math.min( a.bottom, b.bottom ) - top;
		if ( width < 8 || height < 8 || top > window.innerHeight || top + height < 0 || left > window.innerWidth || left + width < 0 ) {
			return null;
		}
		// Scrolled away inside a carousel, or cut off by a box around it: there is nothing to fly to.
		for ( let n = frame.parentElement; n && n !== document.body && n !== document.documentElement; n = n.parentElement ) {
			const s = getComputedStyle( n );
			if ( s.overflowX !== 'visible' || s.overflowY !== 'visible' ) {
				const c = n.getBoundingClientRect();
				if ( Math.min( left + width, c.right ) - Math.max( left, c.left ) < width / 2 || Math.min( top + height, c.bottom ) - Math.max( top, c.top ) < height / 2 ) {
					return null;
				}
			}
		}
		const style = getComputedStyle( img );
		return {
			src: img.currentSrc || img.src,
			at: style.objectPosition,
			filter: style.filter,
			round: [ img, frame, frame.parentElement ].map( ( n ) => getComputedStyle( n ).borderTopLeftRadius ).find( ( r ) => parseFloat( r ) ) || '0px',
			left, top, width, height,
		};
	}
	/** The box of something that flies between the page and the lightbox. */
	const boxAt = ( r, round ) => ( { left: r.left + 'px', top: r.top + 'px', width: r.width + 'px', height: r.height + 'px', borderRadius: round } );
	/** A colour filter can only change little by little into another of the same kind. */
	const tinted = ( from, to ) => ( /url/.test( from + to ) || from === to ? [ {}, {} ] : [ { filter: from }, { filter: to } ] );

	function open( items, index, opener, options ) {
		const o = Object.assign( {}, DEFAULTS, options );
		if ( ! items || ! items.length ) {
			return;
		}
		index = Math.max( 0, index || 0 );
		const many = items.length > 1;
		const rtl = getComputedStyle( document.documentElement ).direction === 'rtl' ? -1 : 1;

		/* Structure ------------------------------------------------------------- */
		const dialog = el( 'dialog', 'tsl-lightbox' );
		dialog.setAttribute( 'aria-label', t( 'Lightbox' ) );
		if ( o.protect ) {
			dialog.classList.add( 'is-protected' );
			[ 'contextmenu', 'dragstart' ].forEach( ( type ) => dialog.addEventListener( type, ( e ) => ( type === 'dragstart' || e.target.closest( 'img, video, canvas, picture' ) ) && e.preventDefault() ) );
		}
		const ambient = el( 'div', 'tsl-lightbox__ambient' );
		const bar = el( 'div', 'tsl-lightbox__bar' );
		const count = el( 'p', 'tsl-lightbox__count' );
		const tools = el( 'div', 'tsl-lightbox__tools' );
		const zoomBtn = button( 'zoom', t( 'Zoom in' ) );
		const fullBtn = button( 'full', t( 'Full screen' ) );
		const playBtn = button( 'play', t( 'Play slideshow' ) );
		// On a phone or a tablet, the system's own share menu. It can copy the link too.
		const sheet = !! navigator.share && window.matchMedia( '(pointer: coarse)' ).matches;
		const networks = sheet || ! Array.isArray( o.networks ) ? [] : [ ...new Set( o.networks ) ].filter( ( n ) => Object.hasOwn( NETWORKS, n ) );
		const shareBtn = sheet || networks.length ? button( 'sheet', t( 'Share this photo' ) ) : button( 'share', t( 'Copy the link to this photo' ) );
		const menu = networks.length ? el( 'div', 'tsl-lightbox__networks', { hidden: true, id: 'tsl-share-' + ++menus } ) : null;
		const saveBtn = button( 'save', t( 'Download' ) );
		const closeBtn = button( 'close', t( 'Close' ) );
		const prevBtn = button( 'prev', t( 'Previous' ), ' tsl-lightbox__nav' );
		const nextBtn = button( 'next', t( 'Next' ), ' tsl-lightbox__nav' );
		const stage = el( 'div', 'tsl-lightbox__stage' );
		const caption = el( 'p', 'tsl-lightbox__caption' );
		const strip = el( 'div', 'tsl-lightbox__strip' );
		const toast = el( 'p', 'tsl-lightbox__toast', { hidden: true } );
		let held = null; // what someone else has drawn on stage
		const adds = [].concat( window.taseloLightboxParts || [] );
		const status = el( 'p', 'tsl-lightbox__status' );
		status.setAttribute( 'role', 'status' );
		const v = { dialog, stage, options: o, items, el, t, picture, parseVideo, show: ( i ) => show( i ), get index() {
			return index;
		} };

		tools.append( ...( o.zoom ? [ zoomBtn ] : [] ), ...( many && o.slideshow ? [ playBtn ] : [] ), ...( o.share ? [ shareBtn ] : [] ), ...( o.share && menu ? [ menu ] : [] ), ...( o.download ? [ saveBtn ] : [] ), ...adds.flatMap( ( x ) => ( x.tools ? x.tools( v ) : [] ) ), ...( o.full && document.fullscreenEnabled ? [ fullBtn ] : [] ), closeBtn );
		bar.append( count, tools );
		adds.forEach( ( x ) => x.start && x.start( v ) );
		dialog.append( ...( o.ambient ? [ ambient ] : [] ), bar, stage, ...( many ? [ prevBtn, nextBtn ] : [] ), caption, ...( many && o.thumbs ? [ strip ] : [] ), toast, status );
		dialog.classList.toggle( 'is-single', ! many );
		if ( /^tsl-fx-\d+$/.test( o.filter || '' ) ) {
			dialog.classList.add( 'has-filter' );
			dialog.style.setProperty( '--fx', 'url(#' + o.filter + ')' );
		} else if ( /^[a-z]+$/.test( o.filter || '' ) ) {
			dialog.classList.add( 'has-filter', 'tsl-lightbox--fx-' + o.filter );
		}
		const still = o.change === 'none' || calm(); // no movement between photos
		dialog.classList.toggle( 'is-rising', o.open === 'rise' );
		dialog.classList.toggle( 'is-plain', o.open === 'none' );
		dialog.classList.toggle( 'is-still', still );
		// The gallery panel shows the lightbox while its settings change: a new one takes the place of the old,
		// unseen until its photo is there, with no motion and nothing in the history of the page.
		const quiet = !! window.taseloLightboxQuiet;
		dialog.classList.toggle( 'is-quiet', quiet );
		dialog.classList.toggle( 'is-hold', quiet );
		const unhold = () => dialog.classList.remove( 'is-hold' );
		document.body.appendChild( dialog );

		const addThumbs = ( from ) => items.slice( from ).forEach( ( it, k ) => {
			const i = from + k;
			const b = el( 'button', 'tsl-lightbox__thumb', { type: 'button' } );
			b.setAttribute( 'aria-label', it.caption || it.alt || t( 'Go to photo %d', i + 1 ) );
			const src = it.thumb || it.poster || ( it.type === 'image' ? it.src : '' );
			if ( src ) {
				b.append( el( 'img', '', { alt: '', loading: 'lazy', decoding: 'async', src } ) );
			} else {
				b.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true">' + ( it.icon || ICONS.play ) + '</svg>';
			}
			b.addEventListener( 'click', () => {
				stop();
				show( i );
			} );
			strip.append( b );
		} );
		if ( many ) {
			addThumbs( 0 );
		}
		// The photo on screen in the middle of the strip; a long way off, at once.
		const centre = ( now ) => {
			const on = strip.children[ index ];
			if ( on ) {
				const left = on.offsetLeft - ( strip.clientWidth - on.offsetWidth ) / 2;
				strip.scrollTo( { left, behavior: now || Math.abs( left - strip.scrollLeft ) > 2 * strip.clientWidth ? 'instant' : 'auto' } );
			}
		};
		const total = () => Math.max( items.length, o.total || 0 );
		let loading = false;
		async function more() {
			if ( loading || ! o.more || items.length >= total() ) {
				return;
			}
			loading = true;
			try {
				const next = await o.more();
				const from = items.length;
				if ( next && next.length ) {
					items.push( ...next );
					addThumbs( from );
					centre( true );
				} else {
					o.total = items.length;
				}
			} catch ( e ) {
				o.total = items.length;
			}
			loading = false;
		}

		/* Size: the largest that fits, never beyond the photo's own pixels ---------- */
		let current = null; // the picture or slider on stage
		let scale = 1;
		const ratioOf = ( it ) => ( it.width && it.height ? it.width / it.height : 0 );
		function fit( it ) {
			const style = getComputedStyle( stage );
			const w = stage.clientWidth - parseFloat( style.paddingLeft ) - parseFloat( style.paddingRight );
			const h = stage.clientHeight - parseFloat( style.paddingTop ) - parseFloat( style.paddingBottom );
			const img = current && ( current.matches( 'img' ) ? current : current.querySelector( 'img' ) );
			const ratio = ratioOf( it ) || ( img && img.naturalWidth ? img.naturalWidth / img.naturalHeight : 1.5 );
			const width = Math.min( w, h * ratio, it.width || ( img && img.naturalWidth ) || Infinity );
			return { width, height: width / ratio };
		}
		function size() {
			const it = items[ index ];
			if ( ! current || it.type !== 'image' ) {
				return;
			}
			const f = fit( it );
			current.style.width = f.width * scale + 'px';
			current.style.height = f.height * scale + 'px';
			current.querySelectorAll( 'img' ).forEach( ( img ) => img.srcset && ( img.sizes = Math.ceil( f.width * ( held ? 1 : scale ) ) + 'px' ) );
			if ( current.srcset ) {
				current.sizes = Math.ceil( f.width * scale ) + 'px';
			}
		}

		/* Zoom: the stage scrolls, so mouse, touch and keyboard all work ------------- */
		function setScale( next, x, y ) {
			const it = items[ index ];
			if ( ! o.zoom || it.type !== 'image' || held || ! current ) {
				return;
			}
			next = Math.max( 1, Math.min( MAX_ZOOM, next ) );
			if ( next > 1 ) {
				settle(); // not under its small picture
			}
			const box = stage.getBoundingClientRect();
			const pic = current.getBoundingClientRect();
			const px = x === undefined ? box.left + box.width / 2 : x;
			const py = y === undefined ? box.top + box.height / 2 : y;
			// The point of the photo under the pointer stays under the pointer.
			const rx = ( px - pic.left ) / pic.width;
			const ry = ( py - pic.top ) / pic.height;
			scale = next < 1.05 ? 1 : next;
			const on = scale > 1;
			stage.classList.toggle( 'is-zoomed', on );
			stage.tabIndex = on ? 0 : -1;
			zoomBtn.classList.toggle( 'is-on', on ); // its name says what it does now: not a pressed button too
			zoomBtn.setAttribute( 'aria-label', on ? t( 'Zoom out' ) : t( 'Zoom in' ) );
			zoomBtn.title = zoomBtn.getAttribute( 'aria-label' );
			size();
			if ( on ) {
				const now = current.getBoundingClientRect();
				stage.scrollLeft += now.left + rx * now.width - px;
				stage.scrollTop += now.top + ry * now.height - py;
			}
		}
		const toggleZoom = ( x, y ) => {
			stop();
			setScale( scale > 1 ? 1 : 2.2, x, y );
		};

		/* The picture of the page grows into the photo ------------------------------- */
		let ghost = null;
		let ready = null; // the photo on stage is there
		function settle() {
			if ( ghost ) {
				ghost.remove();
				ghost = null;
				stage.classList.remove( 'is-waiting' );
			}
		}
		function grow( place ) {
			const it = items[ index ];
			const on = place && ( current || stage.querySelector( '.tsl-lightbox__video, [data-place]' ) );
			const end = on ? on.getBoundingClientRect() : null;
			if ( ! end || ! end.width || ! end.height ) {
				return;
			}
			const home = dialog.getBoundingClientRect();
			const inside = ( r ) => ( { left: r.left - home.left, top: r.top - home.top, width: r.width, height: r.height } );
			const mine = el( 'div', 'tsl-lightbox__ghost' );
			const pic = el( 'img', '', { alt: '', draggable: false, src: place.src } );
			const still = it.type === 'image' && !! current;
			const [ f0, f1 ] = tinted( place.filter, still ? getComputedStyle( current.matches( '.tsl-lightbox__photo' ) ? current : current.querySelector( 'img' ) ).filter : 'none' );
			pic.style.objectPosition = place.at;
			mine.setAttribute( 'aria-hidden', 'true' );
			mine.append( pic );
			Object.assign( mine.style, boxAt( inside( end ), '4px' ) );
			Object.assign( pic.style, f1 );
			ghost = mine;
			dialog.classList.add( 'is-growing' );
			stage.classList.add( 'is-waiting' );
			dialog.append( mine );
			const move = mine.animate( [ boxAt( inside( place ), place.round ), boxAt( inside( end ), '4px' ) ], { duration: 340, easing: 'cubic-bezier(0.2, 0.7, 0.2, 1)' } );
			pic.animate( [ Object.assign( { objectPosition: place.at }, f0 ), Object.assign( { objectPosition: '50% 50%' }, f1 ) ], { duration: 340, easing: 'ease-out', fill: 'forwards' } );
			// The photo is fully drawn under its small picture before that fades away.
			const drawn = Promise.resolve( still ? ready : null ).then( () => new Promise( ( done ) => setTimeout( done, 280 ) ) );
			const last = () => {
				if ( ghost === mine ) {
					stage.classList.remove( 'is-waiting' );
					const gone = () => ghost === mine && settle();
					mine.animate( [ { opacity: 1 }, { opacity: 0 } ], { duration: 180, fill: 'forwards' } ).finished.then( gone, gone );
				}
			};
			Promise.all( [ move.finished, drawn ] ).then( last, last );
		}

		/** Back to its place on the page, while the lightbox goes. */
		function shrink( img, box ) {
			const place = placeOf( items[ index ].tile );
			if ( ! place ) {
				return false;
			}
			const exit = el( 'div', 'tsl-lightbox-exit' );
			const pic = el( 'img', '', { alt: '', src: img.currentSrc || img.src } );
			const [ f0, f1 ] = tinted( box.filter, place.filter );
			exit.setAttribute( 'aria-hidden', 'true' );
			exit.style.setProperty( '--v-bg', box.back );
			exit.append( el( 'div', '' ), pic );
			document.body.append( exit );
			exit.firstChild.animate( [ { opacity: 1 }, { opacity: 0 } ], { duration: 260, fill: 'forwards' } );
			const move = pic.animate(
				[ Object.assign( boxAt( box, '4px' ), { objectPosition: '50% 50%' }, f0 ), Object.assign( boxAt( place, place.round ), { objectPosition: place.at }, f1 ) ],
				{ duration: 280, easing: 'cubic-bezier(0.3, 0, 0.2, 1)', fill: 'both' }
			);
			const gone = () => {
				exit.remove();
				window.removeEventListener( 'resize', gone );
			};
			move.finished.then( gone, gone );
			setTimeout( gone, 800 ); // also when the page stops moving in the meantime
			window.addEventListener( 'resize', gone ); // its place is another one now
			return true;
		}

		/** No place to go back to (a video, a zoomed photo, a tile out of sight): what was seen fades away over the page. */
		function fade( img, box ) {
			if ( calm() || o.open === 'none' || ! dialog.animate ) {
				return;
			}
			const exit = el( 'div', 'tsl-lightbox-exit' );
			exit.setAttribute( 'aria-hidden', 'true' );
			exit.style.setProperty( '--v-bg', box.back );
			exit.append( el( 'div', '' ) );
			if ( img ) {
				const pic = el( 'img', '', { alt: '', src: img.currentSrc || img.src } );
				Object.assign( pic.style, boxAt( box, '4px' ), { filter: box.filter } );
				exit.append( pic );
			}
			document.body.append( exit );
			const gone = () => exit.remove();
			exit.animate( [ { opacity: 1 }, { opacity: 0 } ], { duration: 200, easing: 'ease-out', fill: 'forwards' } ).finished.then( gone, gone );
			setTimeout( gone, 800 );
		}

		/** The photo before goes away while the next one comes. */
		function leave( way ) {
			if ( ! way || still || ! current || ! current.matches( 'img' ) || scale > 1 || ghost || ! current.animate ) {
				return;
			}
			const old = current;
			const home = dialog.getBoundingClientRect();
			const r = old.getBoundingClientRect();
			if ( ! old.classList.contains( 'is-in' ) || ! r.width ) {
				return;
			}
			old.className = 'tsl-lightbox__photo tsl-lightbox__old is-in';
			old.alt = '';
			old.setAttribute( 'aria-hidden', 'true' );
			Object.assign( old.style, { left: r.left - home.left + 'px', top: r.top - home.top + 'px' } );
			dialog.append( old );
			const gone = () => old.remove();
			old.animate( [ { opacity: 1, transform: 'none' }, { opacity: 0, transform: o.change === 'slide' ? 'translateX(' + way * -90 + 'px)' : 'none' } ], { duration: 240, easing: 'ease-out', fill: 'forwards' } ).finished.then( gone, gone );
			setTimeout( gone, 800 );
		}

		function letGo() {
			if ( held && held.destroy ) {
				held.destroy();
			}
			held = null;
		}

		/* One item on stage ---------------------------------------------------------- */
		function show( i ) {
			// Before the first there is nothing while the last photos are not here yet: no going round to the middle.
			if ( i < 0 && items.length < total() ) {
				i = 0;
			}
			// The photo already there (Previous on the only one seen, Home on the first, its own thumbnail): it stays, without a blink.
			if ( ( i + items.length ) % items.length === index && stage.firstChild ) {
				return;
			}
			const way = Math.sign( i - index ) * rtl;
			index = ( i + items.length ) % items.length;
			const it = items[ index ];
			letGo();
			closeMenu();
			settle();
			leave( way );
			stage.replaceChildren();
			stage.classList.remove( 'is-zoomed' );
			stage.tabIndex = -1;
			stage.scrollTo( 0, 0 );
			current = null;
			scale = 1;
			zoomBtn.classList.remove( 'is-on' );
			zoomBtn.setAttribute( 'aria-label', t( 'Zoom in' ) );
			zoomBtn.title = zoomBtn.getAttribute( 'aria-label' );
			shareBtn.classList.toggle( 'is-off', ! it.hash );
			saveBtn.classList.toggle( 'is-off', it.type === 'video' && !! ( parseVideo( it.src ) || {} ).id ); // a video of YouTube or Vimeo is not a file
			adds.forEach( ( x ) => x.change && x.change( v, it ) );
			adds.some( ( x ) => ( held = ( x.stage && x.stage( v, it ) ) || null ) );

			if ( held ) {
				// Someone else has drawn it.
			} else if ( it.type === 'video' ) {
				const box = el( 'div', 'tsl-lightbox__video' );
				if ( it.ratio ) {
					box.style.setProperty( '--ratio', it.ratio );
				}
				const video = parseVideo( it.src );
				stage.append( box );
				if ( video && [ 'youtube', 'vimeo' ].includes( video.provider ) && o.bar && window.TaseloPlayer && window.TaseloPlayer.mountRemote ) { // our buttons can drive these two
					box.classList.add( 'has-bar' );
					window.TaseloPlayer.mountRemote( box, { provider: video.provider, embed: video.embed, title: it.caption || t( 'Video' ) } );
				} else if ( video && video.provider !== 'file' ) {
					const frame = el( 'iframe', '', { src: video.embed, title: it.caption || t( 'Video' ), allow: 'autoplay; fullscreen; picture-in-picture; encrypted-media', referrerPolicy: 'strict-origin-when-cross-origin' } );
					frame.setAttribute( 'allowfullscreen', '' );
					box.append( frame );
				} else {
					box.append( el( 'video', '', { src: it.src, poster: it.poster || '', controls: true, autoplay: true, playsInline: true } ) );
				}
			} else if ( it.type === 'audio' ) {
				// An audio file: its cover, if it has one, and the controls of the browser under it.
				const box = el( 'div', 'tsl-lightbox__audio' );
				if ( it.poster ) {
					box.append( el( 'img', '', { src: it.poster, alt: '' } ) );
				} else {
					const note = el( 'span', 'tsl-lightbox__note' );
					note.innerHTML = '<svg viewBox="0 0 24 24" width="96" height="96" aria-hidden="true"><path d="M9 18V6l10-2v12M9 18a3 3 0 1 1-3-3 3 3 0 0 1 3 3zm10-2a3 3 0 1 1-3-3 3 3 0 0 1 3 3z"/></svg>';
					box.append( note );
				}
				const audio = el( 'audio', '', { src: it.src, controls: true, autoplay: true } );
				audio.setAttribute( 'aria-label', it.caption || t( 'Audio' ) );
				box.append( audio );
				stage.append( box );
			} else {
				const width = fit( it ).width;
				const img = picture( it, it.alt, width );
				current = adds.reduce( ( done, x ) => done || ( x.photo && x.photo( v, it, img, width ) ) || null, null );
				if ( current ) {
					held = {}; // It has no zoom.
				} else {
					current = img;
					img.classList.add( 'tsl-lightbox__photo' );
				}
				if ( it.filter ) {
					// Its own filter: on the photo, so the one before keeps its own while it goes.
					const own = /^tsl-fx-\d+$/.test( it.filter );
					current.dataset.fx = own ? 'own' : it.filter;
					if ( own ) {
						current.style.setProperty( '--fx', 'url(#' + it.filter + ')' );
					}
				}
				const shown = current;
				// While the photo is on its way its small picture, out of focus, holds its place: the stage is never empty.
				const small = shown === img && ! ghost && ! dialog.classList.contains( 'is-hold' ) && ( it.thumb || ( it.tile && ( it.tile.currentSrc || it.tile.src ) ) );
				let wait = 0;
				let veil = null;
				if ( small ) {
					wait = setTimeout( () => {
						if ( shown === current && ! shown.classList.contains( 'is-in' ) ) {
							veil = el( 'div', 'tsl-lightbox__wait' );
							veil.setAttribute( 'aria-hidden', 'true' );
							Object.assign( veil.style, { width: shown.style.width, height: shown.style.height, backgroundImage: 'url(' + JSON.stringify( String( small ) ) + ')' } );
							stage.prepend( veil );
						}
					}, 150 ); // a photo already here comes before
				}
				// It goes once the photo has faded in over it.
				const unveil = ( after ) => {
					const old = veil;
					clearTimeout( wait );
					veil = null;
					if ( old ) {
						setTimeout( () => old.remove(), after );
					}
				};
				// A photo that does not come: said in its place and to a screen reader. The slideshow goes on.
				img.addEventListener( 'error', () => {
					unveil( 0 );
					if ( shown !== img || shown !== current || ! shown.isConnected ) {
						return;
					}
					settle();
					const sorry = el( 'p', 'tsl-lightbox__sorry', { textContent: t( 'This photo could not be loaded' ) } );
					shown.replaceWith( sorry );
					current = null;
					zoomBtn.classList.add( 'is-off' );
					status.textContent = [ count.textContent, sorry.textContent ].filter( Boolean ).join( '. ' );
				}, { once: true } );
				const reveal = () => {
					unveil( 300 );
					if ( shown === current ) {
						size();
					}
					if ( dialog.classList.contains( 'is-hold' ) ) {
						shown.style.transition = 'none';
						shown.classList.add( 'is-in' );
						shown.getBoundingClientRect();
						shown.style.transition = '';
						unhold();
					}
					shown.classList.add( 'is-in' );
					if ( way && ! still && o.change === 'slide' && shown.animate && shown === current ) {
						shown.animate( [ { transform: 'translateX(' + way * 90 + 'px)' }, { transform: 'none' } ], { duration: 280, easing: 'cubic-bezier(0.2, 0.7, 0.2, 1)' } );
					}
				};
				stage.append( current );
				size();
				if ( img.decode ) {
					ready = img.decode().then( reveal, reveal );
				} else {
					reveal();
				}
			}

			zoomBtn.classList.toggle( 'is-off', it.type !== 'image' || !! held );
			const back = it.thumb || it.poster || ( it.type === 'image' ? it.src : '' );
			ambient.style.backgroundImage = back ? 'url(' + JSON.stringify( String( back ) ) + ')' : '';
			caption.textContent = o.captions && ! ( held && held.captioned ) ? it.caption || '' : '';
			if ( o.info && it.info ) {
				caption.append( el( 'span', 'tsl-lightbox__info', { textContent: it.info } ) );
			}
			if ( it.button && it.button.url ) {
				const go = el( 'a', 'tsl-lightbox__go', { href: it.button.url, textContent: it.button.text } );
				if ( it.button.new ) {
					go.target = '_blank';
					go.rel = 'noopener';
				}
				caption.append( go );
			}
			count.textContent = many ? t( '%1$d of %2$d', index + 1, total() ) : '';
			status.textContent = [ count.textContent, it.caption || it.alt ].filter( Boolean ).join( '. ' );
			toast.hidden = true;
			if ( many ) {
				[ ...strip.children ].forEach( ( b, k ) => ( k === index ? b.setAttribute( 'aria-current', 'true' ) : b.removeAttribute( 'aria-current' ) ) );
				centre();
				[ 1, -1 ].forEach( ( step ) => {
					const near = items[ ( index + step + items.length ) % items.length ];
					if ( near.type === 'image' ) {
						picture( near, '', fit( near ).width );
					}
				} );
			}
			address( it );
			if ( index > items.length - 4 ) {
				more();
			}
		}

		/* Slideshow ------------------------------------------------------------------ */
		let timer = 0;
		function stop() {
			clearInterval( timer );
			timer = 0;
			playBtn.classList.remove( 'is-on' );
			playBtn.setAttribute( 'aria-label', t( 'Play slideshow' ) );
			playBtn.title = playBtn.getAttribute( 'aria-label' );
			status.removeAttribute( 'aria-live' );
		}
		function play() {
			setScale( 1 );
			// A video plays to its end before the next one. One that cannot say when it ends (a YouTube or
			// Vimeo frame), that fails or that the browser does not let start moves on after a while.
			let on = -1;
			let waited = 0;
			timer = setInterval( () => {
				if ( document.hidden ) {
					return;
				}
				waited = on === index ? waited + 1 : 1;
				on = index;
				if ( items[ index ].type === 'image' ) {
					show( index + 1 );
					return;
				}
				const m = stage.querySelector( 'video, audio' ) || stage.querySelector( '.tsl-player' )?.taselo?.media;
				const knows = m && typeof m.ended === 'boolean';
				const stuck = knows ? Boolean( m.error ) || ( m.paused && ! m.currentTime && waited > 2 ) : waited > 6;
				if ( ( knows && m.ended ) || stuck ) {
					show( index + 1 );
				}
			}, Math.max( 2, o.seconds ) * 1000 );
			playBtn.classList.add( 'is-on' );
			playBtn.setAttribute( 'aria-label', t( 'Pause slideshow' ) );
			playBtn.title = playBtn.getAttribute( 'aria-label' );
			status.setAttribute( 'aria-live', 'off' ); // a screen reader is not interrupted at every photo
		}
		const go = ( step ) => {
			stop();
			show( index + step );
		};

		/* Address: the photo's own link while it is open; Back closes the lightbox -------- */
		let pushed = false;
		let left = false;
		const direct = !! items[ index ].hash && location.hash === '#' + items[ index ].hash; // opened by its link
		const clean = () => location.href.split( '#' )[ 0 ];
		function address( it ) {
			if ( quiet ) {
				return;
			}
			try {
				if ( o.share && it.hash && ! left ) {
					if ( pushed || direct ) {
						history.replaceState( history.state, '', '#' + it.hash );
					} else {
						// What other scripts keep there stays: without its own mark WordPress reloads the page on Back.
						history.pushState( Object.assign( {}, history.state, { taselo: 1 } ), '', '#' + it.hash );
						pushed = true;
					}
				} else if ( o.share && ! left && items.some( ( x ) => x.hash && '#' + x.hash === location.hash ) ) {
					history.replaceState( history.state, '', clean() ); // a video has no address of its own
				}
			} catch ( e ) {} // not allowed in some embedded pages
		}
		const onPop = () => {
			left = true;
			close();
		};

		async function share() {
			const link = clean() + '#' + items[ index ].hash;
			let done = false;
			if ( sheet ) {
				try {
					await navigator.share( { title: items[ index ].caption || items[ index ].alt || document.title, url: link } );
					return;
				} catch ( e ) {
					if ( e.name === 'AbortError' ) {
						return; // closed without sharing
					}
				}
			}
			try {
				await navigator.clipboard.writeText( link );
				done = true;
			} catch ( e ) {
				// Older browsers and pages without https.
				const field = el( 'input', '', { value: link } );
				dialog.append( field );
				field.select();
				try {
					done = document.execCommand( 'copy' );
				} catch ( err ) {}
				field.remove();
				shareBtn.focus();
			}
			toast.textContent = done ? t( 'Link copied' ) : link;
			toast.hidden = false;
			status.textContent = toast.textContent;
			clearTimeout( toast.timer );
			toast.timer = setTimeout( () => ( toast.hidden = true ), done ? 2500 : 8000 );
		}

		/* The share menu: a list of links, right after its button. --------------------- */
		const menuItems = () => [ ...menu.querySelectorAll( 'a, button' ) ];
		function closeMenu() {
			if ( ! menu || menu.hidden ) {
				return;
			}
			const inside = menu.contains( document.activeElement );
			menu.hidden = true;
			bar.classList.remove( 'is-sharing' );
			shareBtn.setAttribute( 'aria-expanded', 'false' );
			if ( inside ) {
				shareBtn.focus();
			}
		}
		// Under the button, and always inside the window.
		function placeMenu() {
			if ( ! menu || menu.hidden ) {
				return;
			}
			const box = dialog.getBoundingClientRect();
			const at = shareBtn.getBoundingClientRect();
			const side = rtl < 0 ? at.left - box.left : box.right - at.right;
			menu.style.top = at.bottom - box.top + 8 + 'px';
			menu.style.maxHeight = box.bottom - at.bottom - 16 + 'px';
			menu.style.insetInlineEnd = Math.max( 8, Math.min( side, box.width - menu.offsetWidth - 8 ) ) + 'px';
		}
		function openMenu() {
			const it = items[ index ];
			const values = [ clean() + '#' + it.hash, it.caption || it.alt || document.title, new URL( it.src, document.baseURI ).href ].map( encodeURIComponent );
			stop();
			menu.querySelectorAll( 'a' ).forEach( ( a ) => ( a.href = NETWORKS[ a.dataset.network ][ 1 ]( ...values ) ) );
			toast.hidden = true;
			menu.hidden = false;
			bar.classList.add( 'is-sharing' );
			shareBtn.setAttribute( 'aria-expanded', 'true' );
			placeMenu();
			menuItems()[ 0 ].focus();
		}
		let dismissed = false; // this click only closes the menu
		if ( menu ) {
			const line = ( node, mark, name ) => {
				const sign = el( 'span', 'tsl-lightbox__sign' );
				sign.setAttribute( 'aria-hidden', 'true' );
				sign.innerHTML = ICONS[ mark ] ? '<svg viewBox="0 0 24 24" focusable="false">' + ICONS[ mark ] + '</svg>' : name[ 0 ];
				node.append( sign, el( 'span', '', { textContent: name } ) );
				const li = el( 'li' );
				li.append( node );
				return li;
			};
			const list = el( 'ul' );
			const copy = el( 'button', 'tsl-lightbox__network', { type: 'button' } );
			list.setAttribute( 'role', 'list' ); // some browsers forget it is one without its dots
			list.append( line( copy, 'share', t( 'Copy the link' ) ) );
			networks.forEach( ( n ) => {
				const mail = n === 'email';
				const a = el( 'a', 'tsl-lightbox__network', mail ? {} : { target: '_blank', rel: 'noopener noreferrer' } );
				a.dataset.network = n;
				list.append( line( a, n, mail ? t( 'Email' ) : NETWORKS[ n ][ 0 ] ) );
				if ( ! mail ) {
					a.append( el( 'span', 'tsl-lightbox__status', { textContent: ' ' + t( '(opens in a new tab)' ) } ) );
				}
				a.addEventListener( 'click', closeMenu );
			} );
			menu.append( list );
			menu.setAttribute( 'role', 'group' );
			menu.setAttribute( 'aria-label', t( 'Share this photo' ) );
			shareBtn.setAttribute( 'aria-expanded', 'false' );
			shareBtn.setAttribute( 'aria-controls', menu.id );
			copy.addEventListener( 'click', () => {
				closeMenu();
				share();
			} );
			// Tab goes on to the next button and closes it.
			menu.addEventListener( 'focusout', ( e ) => e.relatedTarget && e.relatedTarget !== shareBtn && ! menu.contains( e.relatedTarget ) && closeMenu() );
			shareBtn.addEventListener( 'focusout', ( e ) => e.relatedTarget && ! menu.contains( e.relatedTarget ) && closeMenu() );
			dialog.addEventListener( 'pointerdown', ( e ) => {
				dismissed = ! menu.hidden && ! menu.contains( e.target ) && ! shareBtn.contains( e.target );
				if ( dismissed ) {
					closeMenu();
				}
			}, true );
		}

		/* Events ---------------------------------------------------------------------- */
		prevBtn.addEventListener( 'click', () => go( -1 ) );
		nextBtn.addEventListener( 'click', () => go( 1 ) );
		zoomBtn.addEventListener( 'click', () => toggleZoom() );
		// The page goes full screen, with the lightbox over it (a dialog cannot by itself). Escape leaves it; the next one closes.
		let filled = false; // full screen by this button: closing leaves it
		const unfill = () => ( document.fullscreenElement ? document.exitFullscreen().catch( () => {} ) : Promise.resolve() );
		const onFull = () => {
			const on = !! document.fullscreenElement;
			filled = filled && on;
			fullBtn.classList.toggle( 'is-on', on );
			fullBtn.setAttribute( 'aria-label', on ? t( 'Exit full screen' ) : t( 'Full screen' ) );
			fullBtn.title = fullBtn.getAttribute( 'aria-label' );
			// Safari puts the full screen page over the dialog: opened again at once, the dialog is on top.
			const top = on && document.elementFromPoint( innerWidth / 2, innerHeight / 2 );
			if ( top && dialog.open && ! dialog.contains( top ) ) {
				const focused = stage.contains( document.activeElement ) ? document.activeElement : fullBtn;
				const { scrollLeft, scrollTop } = stage;
				dialog.style.animation = 'none';
				dialog.close();
				dialog.showModal();
				stage.scrollTo( { left: scrollLeft, top: scrollTop, behavior: 'instant' } );
				focused.focus( { preventScroll: true } );
			}
		};
		onFull();
		document.addEventListener( 'fullscreenchange', onFull );
		fullBtn.addEventListener( 'click', () => {
			if ( document.fullscreenElement ) {
				unfill();
				return;
			}
			filled = true;
			document.documentElement.requestFullscreen().catch( () => ( filled = false ) );
		} );
		playBtn.addEventListener( 'click', () => ( timer ? stop() : play() ) );
		// A link pressed for the visitor: it saves the file, or opens it in a new tab.
		const follow = ( props ) => {
			const a = el( 'a', '', props );
			( dialog.isConnected ? dialog : document.body ).append( a );
			a.click();
			a.remove();
		};
		let saving = false; // one download at a time: a second press while the file comes does nothing
		saveBtn.addEventListener( 'click', () => {
			const it = items[ index ];
			let url = null;
			try {
				url = new URL( it.src, location.href );
			} catch ( e ) {}
			// A file of this site, or anything that is not a photo (a video can be very big): the browser saves it by itself.
			if ( ! url || url.origin === location.origin || it.type !== 'image' || ! window.fetch ) {
				follow( { href: it.src, download: '' } );
				return;
			}
			if ( saving ) {
				return;
			}
			// A file of another site (a CDN): there the browser does not listen to "download" and would open the photo.
			// So it is read first and saved from here, with its own name. Not from the cache: a copy kept from
			// the page may have come without the permission to be read, though the other site gives it.
			saving = true;
			let name = 'photo';
			try {
				name = decodeURIComponent( url.pathname.split( '/' ).pop() ) || name;
			} catch ( e ) {}
			fetch( url.href, { mode: 'cors', credentials: 'omit', cache: 'no-store' } )
				.then( ( r ) => ( r.ok ? r.blob() : Promise.reject() ) )
				.then( ( blob ) => {
					const href = URL.createObjectURL( blob );
					follow( { href, download: name } );
					setTimeout( () => URL.revokeObjectURL( href ), 10000 ); // the browser needs a moment to start saving
				} )
				// The other site does not let it be read: the photo opens in a new tab, to be saved from there.
				.catch( () => follow( { href: url.href, target: '_blank', rel: 'noopener' } ) )
				.then( () => {
					saving = false;
				} );
		} );
		shareBtn.addEventListener( 'click', () => ( ! menu ? share() : menu.hidden ? openMenu() : closeMenu() ) );
		closeBtn.addEventListener( 'click', close );
		const onPic = ( e ) => e.target === current;
		// Safari on a phone sends no dblclick: two quick taps of a finger are counted here, for every browser.
		let tap = null;
		let touched = -1e4;
		stage.addEventListener( 'dblclick', ( e ) => e.timeStamp - touched > 700 && onPic( e ) && toggleZoom( e.clientX, e.clientY ) );
		dialog.addEventListener( 'keydown', ( e ) => {
			const k = e.key;
			if ( menu && ! menu.hidden && ! e.altKey && ! e.ctrlKey && ! e.metaKey ) {
				const all = menuItems();
				const at = all.indexOf( document.activeElement );
				if ( k === 'Escape' ) {
					// Only the menu: the next Escape closes the lightbox.
					e.preventDefault();
					closeMenu();
					return;
				}
				if ( at > -1 || k === 'ArrowDown' ) {
					const to = { ArrowDown: at + 1, ArrowUp: at - 1 + all.length, Home: 0, End: all.length - 1 }[ k ];
					if ( to !== undefined ) {
						all[ to % all.length ].focus();
					}
					if ( to !== undefined || k === 'ArrowLeft' || k === 'ArrowRight' ) {
						e.preventDefault();
					}
					return;
				}
			}
			if ( e.altKey || e.ctrlKey || e.metaKey || ! [ 'ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End' ].includes( k ) ) {
				return;
			}
			// Players, sliders and the like use the arrow keys themselves.
			if ( e.target.closest( '.tsl-player, video, audio, input, [data-keys]' ) ) {
				return;
			}
			const side = { ArrowLeft: -1, ArrowRight: 1 }[ k ] || 0;
			if ( scale > 1 ) {
				const down = { ArrowUp: -1, ArrowDown: 1 }[ k ] || 0;
				stage.scrollBy( { left: side * 80, top: down * 80 } );
			} else if ( many && side ) {
				go( side * rtl );
			} else if ( many && ( k === 'Home' || k === 'End' ) ) {
				go( ( k === 'Home' ? 0 : items.length - 1 ) - index );
			} else {
				return;
			}
			e.preventDefault();
		} );

		// Mouse: drag to look around a zoomed photo, click beside the photo to close.
		// Touch: swipe to move between photos.
		let from = null;
		let moved = false;
		stage.addEventListener( 'pointerdown', ( e ) => {
			moved = false;
			from = e.target.closest( 'input, video, audio, iframe, [data-drag], .tsl-player' ) || e.button ? null : { x: e.clientX, y: e.clientY, left: stage.scrollLeft, top: stage.scrollTop, mouse: e.pointerType === 'mouse' };
		} );
		stage.addEventListener( 'pointermove', ( e ) => {
			if ( ! from || ! e.buttons ) {
				return;
			}
			moved = moved || Math.hypot( e.clientX - from.x, e.clientY - from.y ) > 6;
			if ( from.mouse && scale > 1 ) {
				stage.scrollLeft = from.left - ( e.clientX - from.x );
				stage.scrollTop = from.top - ( e.clientY - from.y );
			}
		} );
		stage.addEventListener( 'pointerup', ( e ) => {
			if ( from && ! from.mouse && many && scale === 1 && ! pinch ) {
				const dx = e.clientX - from.x;
				if ( Math.abs( dx ) > 50 && Math.abs( dx ) > Math.abs( e.clientY - from.y ) ) {
					moved = true;
					go( ( dx < 0 ? 1 : -1 ) * rtl );
				}
			}
			if ( from && ! from.mouse ) {
				touched = e.timeStamp;
				const twice = tap && ! moved && ! pinch && e.timeStamp - tap.t < 320 && Math.hypot( e.clientX - tap.x, e.clientY - tap.y ) < 30;
				if ( twice && onPic( e ) ) {
					toggleZoom( e.clientX, e.clientY );
				}
				tap = twice || moved || pinch ? null : { t: e.timeStamp, x: e.clientX, y: e.clientY };
			}
			from = null;
		} );
		stage.addEventListener( 'pointercancel', () => ( from = null ) );
		stage.addEventListener( 'click', ( e ) => {
			// The second click of a double click on the page, or a click on the photo that is still
			// growing (it lands on the stage), is not a click beside the photo.
			const g = ghost && ghost.getBoundingClientRect();
			const onPhoto = g && e.clientX >= g.left && e.clientX <= g.right && e.clientY >= g.top && e.clientY <= g.bottom;
			if ( e.target === stage && ! moved && scale === 1 && ! dismissed && ! onPhoto && e.detail < 2 ) {
				close();
			}
		} );

		// Two fingers: pinch.
		let pinch = null;
		const gap = ( e ) => Math.hypot( e.touches[ 0 ].clientX - e.touches[ 1 ].clientX, e.touches[ 0 ].clientY - e.touches[ 1 ].clientY );
		stage.addEventListener( 'touchstart', ( e ) => {
			if ( e.touches.length === 2 ) {
				stop();
				pinch = { gap: gap( e ), scale };
			}
		}, { passive: true } );
		stage.addEventListener( 'touchmove', ( e ) => {
			if ( pinch && e.touches.length === 2 ) {
				e.preventDefault();
				setScale( pinch.scale * gap( e ) / pinch.gap, ( e.touches[ 0 ].clientX + e.touches[ 1 ].clientX ) / 2, ( e.touches[ 0 ].clientY + e.touches[ 1 ].clientY ) / 2 );
			}
		}, { passive: false } );
		stage.addEventListener( 'touchend', ( e ) => ! e.touches.length && setTimeout( () => ( pinch = null ) ) );

		const watch = window.ResizeObserver ? new ResizeObserver( () => size() ) : null;
		const overflow = document.documentElement.style.overflow;
		let closed = false;
		function close() {
			if ( closed ) {
				return;
			}
			if ( filled ) {
				// The page as it was first, then the photo goes back to its place in it.
				filled = false;
				unfill().then( () => requestAnimationFrame( () => requestAnimationFrame( close ) ) );
				return;
			}
			closed = true;
			document.removeEventListener( 'fullscreenchange', onFull );
			// The gallery behind may want to be where the last photo seen is.
			if ( items[ index ] && typeof items[ index ].back === 'function' ) {
				items[ index ].back();
			}
			// From the photo, or from where its small picture is while it still grows.
			const pic = o.open === 'grow' && scale === 1 && current && items[ index ].tile ? ( ghost ? ghost.firstChild : current.matches( 'img' ) ? current : current.querySelector( 'img' ) ) : null;
			const r = ! quiet && pic && pic.complete && pic.naturalWidth ? pic.getBoundingClientRect() : null;
			const box = r && r.width ? { left: r.left, top: r.top, width: r.width, height: r.height, filter: getComputedStyle( ! ghost && current.matches( '.tsl-lightbox__photo' ) ? current : pic ).filter, back: getComputedStyle( dialog ).backgroundColor } : null;
			// When it cannot go back there, the photo as it is seen now (zoomed too) fades with the lightbox:
			// not one the browser has already closed by itself, there is nothing left on screen to fade.
			const seen = ! box && ! quiet && current && current.matches( 'img.is-in' ) ? current : null;
			const sr = seen ? seen.getBoundingClientRect() : null;
			const last = quiet || ! dialog.open ? null : box || Object.assign( { back: getComputedStyle( dialog ).backgroundColor }, seen ? { left: sr.left, top: sr.top, width: sr.width, height: sr.height, filter: getComputedStyle( seen ).filter } : {} );
			if ( dialog.open ) {
				dialog.close();
			}
			stop();
			clearTimeout( toast.timer );
			if ( watch ) {
				watch.disconnect();
			}
			window.removeEventListener( 'popstate', onPop );
			window.removeEventListener( 'resize', onResize );
			letGo();
			stage.replaceChildren(); // stops any video
			// The page scrolls again: in the panel's preview too, where the lightbox was only shown.
			document.documentElement.style.overflow = quiet && 'hidden' === overflow ? '' : overflow;
			dialog.remove();
			if ( ! ( box && shrink( pic, box ) ) && last ) {
				fade( box ? pic : seen, last );
			}
			if ( ! quiet && opener && opener.isConnected && opener.focus ) {
				opener.focus( { preventScroll: true } );
			}
			try {
				if ( ! left && pushed ) {
					left = true;
					history.back();
				} else if ( ! left && location.hash && items.some( ( it ) => it.hash && '#' + it.hash === location.hash ) ) {
					history.replaceState( history.state, '', clean() );
				}
			} catch ( e ) {}
		}
		// Escape. While the dialog is still on screen, so that the photo can go back to its place.
		dialog.addEventListener( 'cancel', ( e ) => {
			if ( e.target !== dialog ) {
				return;
			}
			e.preventDefault();
			if ( menu && ! menu.hidden ) {
				closeMenu();
			} else {
				close();
			}
		} );
		dialog.addEventListener( 'close', () => ! dialog.open && close() ); // closed by the browser itself
		// Some browsers close it without saying so (a gesture, a script): the page must scroll again all the same.
		new MutationObserver( () => ! dialog.open && dialog.isConnected && close() ).observe( dialog, { attributes: true, attributeFilter: [ 'open' ] } );
		const onResize = () => {
			settle(); // a window turned or resized: the small picture would be in the wrong place
			placeMenu();
		};

		const place = o.open === 'grow' ? placeOf( o.from ) : null; // before the page stops scrolling
		address( items[ index ] );
		document.documentElement.style.overflow = 'hidden';
		// Opened by the keyboard, the opener has a visible focus: the close button shows its ring too. Opened by a tap or a
		// click, its ring waits for the first key, so nothing is drawn around it that the visitor did not ask for.
		const keyed = !! document.activeElement && document.activeElement !== document.body && document.activeElement.matches( ':focus-visible' );
		if ( ! keyed ) {
			dialog.classList.add( 'is-pointed' );
			dialog.addEventListener( 'keydown', () => dialog.classList.remove( 'is-pointed' ), { once: true, capture: true } );
		}
		dialog.showModal();
		show( index );
		if ( quiet ) {
			setTimeout( unhold, current ? 1500 : 0 ); // a video, or a photo that does not come
		} else {
			grow( place );
		}
		if ( watch ) {
			watch.observe( stage );
		}
		window.addEventListener( 'popstate', onPop );
		window.addEventListener( 'resize', onResize );
		closeBtn.focus();
	}

	window.TaseloLightbox = { open, parseVideo };
} )();
