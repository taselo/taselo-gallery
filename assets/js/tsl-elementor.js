/**
 * taselo.gallery in the Elementor editor: create a gallery, change its photos and open its
 * panel from the options of the widget.
 */
( function () {
	'use strict';

	const D = window.taseloElementor;
	if ( ! D || ! window.elementor || ! window.wp || ! window.wp.apiFetch || ! window.wp.media ) {
		return;
	}
	const PATH = '/taselo/v1/gallery/';
	const t = ( text ) => D.text[ text ] || text;
	const post = ( path, data ) => window.wp.apiFetch( { path: PATH + path, method: 'POST', data } );
	const failed = () => window.elementor.notifications.showToast( { message: t( 'The gallery could not be saved.' ) } );
	const render = ( container ) => container.model.renderRemoteServer ? container.model.renderRemoteServer() : container.render();

	/** The media library, to choose several photos. */
	function photos( button, done ) {
		const frame = window.wp.media( { title: t( 'Choose the photos' ), button: { text: button }, library: { type: 'image' }, multiple: 'add' } );
		frame.on( 'select', () => {
			const ids = frame.state().get( 'selection' ).map( ( a ) => a.id );
			if ( ids.length ) {
				done( ids );
			}
		} );
		frame.on( 'open', () => frame.content.mode( 'browse' ) );
		frame.open();
	}

	/** The title of the page, as in the block editor; the server makes it unique. */
	function title() {
		const page = window.elementor.documents && window.elementor.documents.getCurrent();
		const name = page && page.container ? String( page.container.settings.get( 'post_title' ) || '' ).trim() : '';
		return name && ! /^Elementor #/.test( name ) ? name : t( 'New gallery' );
	}

	/* A widget saved with a value of before (the layout Wide first): its controls show the choices it is now. The page is the same. */
	window.elementor.hooks.addAction( 'panel/open_editor/widget/taselo-gallery', ( panel, model ) => {
		const settings = model.get( 'settings' );
		const own = ( key ) => settings.get( 'g_' + key );
		const next = {};
		Object.entries( D.becomes || {} ).forEach( ( [ key, by ] ) => Object.entries( by[ own( key ) ] || {} ).forEach( ( [ k, v ] ) => {
			if ( k === key || ! own( k ) ) {
				next[ 'g_' + k ] = v;
			}
		} ) );
		if ( Object.keys( next ).length ) {
			settings.set( next );
		}
	} );

	function on( name, fn ) {
		window.elementor.channels.editor.on( 'taselo:gallery:' + name, ( view ) => {
			const container = view && ( view.container || ( view.options && view.options.container ) );
			if ( container ) {
				fn( container, container.settings.get( 'collection' ), view );
			}
		} );
	}

	on( 'new', ( container, now, view ) => photos( t( 'Create the gallery' ), async ( ids ) => {
		try {
			const r = await post( 'create', { name: title(), photos: ids } );
			D.galleries[ r.id ] = { kind: 'photos', photos: r.photos };
			// The lists already on screen do not know it yet.
			const lists = [ container.controls, container.settings.controls, ( window.elementor.widgetsCache[ 'taselo-gallery' ] || {} ).controls ].filter( ( c ) => c && c.collection ).map( ( c ) => c.collection.options );
			const row = view._parent && view._parent.collection && view._parent.collection.findWhere( { name: 'collection' } );
			[ ...lists, row && row.get( 'options' ) ].filter( Boolean ).forEach( ( list ) => ( list[ r.id ] = r.name ) );
			window.$e.run( 'document/elements/settings', { container, settings: { collection: r.id } } );
			const shown = row && view._parent.children && view._parent.children.findByModel( row );
			if ( shown && ! shown.isDestroyed ) {
				shown.render();
			}
		} catch ( e ) {
			failed();
		}
	} ) );

	on( 'photos', ( container, id ) => {
		const now = ( D.galleries[ id ] || {} ).photos || [];
		const save = async ( ids ) => {
			try {
				D.galleries[ id ] = Object.assign( {}, D.galleries[ id ], { photos: ( await post( 'photos', { collection: id, photos: ids } ) ).photos } );
				render( container );
			} catch ( e ) {
				failed();
			}
		};
		if ( ! now.length ) {
			photos( t( 'Add photos' ), save );
			return;
		}
		// WordPress' own window to add, remove and order the photos.
		window.wp.media.gallery.edit( '[gallery ids="' + now.join( ',' ) + '"]' ).state( 'gallery-edit' ).on( 'update', ( list ) => save( list.map( ( a ) => a.id ) ) );
	} );

	/* A gallery widget of Elementor becomes a Taselo Gallery: same photos, same place. */
	const SOURCES = {
		'image-gallery': ( s ) => ( { photos: s.wp_gallery, layout: '', columns: s.gallery_columns, captions: 'none' !== s.gallery_display_caption, open: 'none' !== s.gallery_link } ),
		'image-carousel': ( s ) => ( { photos: s.carousel, layout: 'carousel', columns: '' } ),
		gallery: ( s ) => ( { photos: s.gallery, layout: 'masonry' === s.gallery_layout ? 'masonry' : 'justified' === s.gallery_layout ? 'justified' : '', columns: s.columns } ),
	};
	function ask( done ) {
		window.elementorCommon.dialogsManager.createWidget( 'confirm', {
			headerMessage: t( 'Turn this gallery into a Taselo Gallery?' ),
			message: t( 'The same photos, in the same place, in a new Taselo gallery. Ctrl+Z (Cmd+Z on a Mac) brings the old widget back.' ),
			strings: { confirm: t( 'Turn into Taselo Gallery' ), cancel: t( 'Cancel' ) },
			onConfirm: done,
		} ).show();
	}
	window.elementor.channels.editor.on( 'taselo:gallery:turn', ( view ) => {
		const seen = view && ( view.container || ( view.options && view.options.container ) );
		// The container of the editor can be an older copy: the page's own is looked up by its id.
		const container = seen && ( window.elementor.getContainer( seen.id ) || seen );
		const read = container && SOURCES[ container.model.get( 'widgetType' ) ];
		if ( ! read ) {
			return;
		}
		const from = read( container.settings.toJSON() );
		const ids = ( Array.isArray( from.photos ) ? from.photos : [] ).map( ( i ) => Number( i.id ) ).filter( Boolean );
		if ( ! ids.length ) {
			window.elementor.notifications.showToast( { message: t( 'This gallery has no photos yet.' ) } );
			return;
		}
		ask( async () => {
			let r;
			try {
				r = await post( 'create', { name: title(), photos: ids } );
			} catch ( e ) {
				failed();
				return;
			}
			D.galleries[ r.id ] = { kind: 'photos', photos: r.photos };
			const cache = ( window.elementor.widgetsCache[ 'taselo-gallery' ] || {} ).controls;
			if ( cache && cache.collection ) {
				cache.collection.options[ r.id ] = r.name;
			}
			const settings = { collection: r.id };
			if ( from.layout ) {
				settings.g_layout = from.layout;
			}
			if ( from.columns && Number( from.columns ) > 0 ) {
				settings.g_columns = String( from.columns );
			}
			if ( from.captions ) {
				settings.g_captions = 'below'; // as the gallery of Elementor showed them
			}
			if ( false === from.open ) {
				settings.g_lightbox = 'no'; // its photos did not open
			}
			const here = window.elementor.getContainer( container.id ) || container;
			const parent = here.parent;
			const at = Math.max( 0, parent.children.findIndex( ( c ) => c.id === here.id ) );
			// One step back undoes both: the old widget comes back.
			const log = window.$e.internal( 'document/history/start-log', { type: 'add', title: t( 'Turn into Taselo Gallery' ) } );
			const made = window.$e.run( 'document/elements/create', { container: parent, model: { elType: 'widget', widgetType: 'taselo-gallery', settings }, options: { at } } );
			window.$e.run( 'document/elements/delete', { container: here } );
			window.$e.internal( 'document/history/end-log', { id: log } );
			if ( made ) {
				window.$e.run( 'document/elements/select', { container: made } );
			}
		} );
	} );

	// The panel opens in another tab: back here, the gallery is drawn again.
	let away = null;
	on( 'panel', ( container, id ) => {
		away = container;
		window.open( D.panel + encodeURIComponent( id ), '_blank' );
	} );
	window.addEventListener( 'focus', async () => {
		if ( away ) {
			const container = away;
			away = null;
			render( container );
		}
	} );
} )();
