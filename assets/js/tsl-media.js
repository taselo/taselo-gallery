/**
 * Add to Taselo Gallery, in Media of WordPress (the grid): next to the button that deletes the files chosen
 * with Bulk select, the same way. It goes to the galleries, where the gallery is chosen, or a new one is made.
 * And a choice among the filters: all files, or only the Taselo photos.
 */
( function () {
	const media = window.wp && window.wp.media;
	const D = window.taseloGalleryMedia;
	if ( ! media || ! media.view || ! media.view.AttachmentsBrowser || ! D ) {
		return;
	}
	const Button = media.view.Button.extend( {
		initialize() {
			media.view.Button.prototype.initialize.apply( this, arguments );
			this.controller.on( 'selection:toggle select:activate', this.toggleDisabled, this );
		},
		toggleDisabled() {
			this.model.set( 'disabled', ! this.controller.state().get( 'selection' ).length );
		},
		render() {
			this.model.set( 'size', '', { silent: true } );
			media.view.Button.prototype.render.apply( this, arguments );
			// The class of the delete button: WordPress shows and hides it with Bulk select.
			this.$el.addClass( 'delete-selected-button tsl-media-add' + ( this.controller.isModeActive( 'select' ) ? '' : ' hidden' ) );
			this.toggleDisabled();
			return this;
		},
	} );
	// "Only Taselo Gallery files": those uploaded from the panel and those in a gallery (Yours.php).
	const Only = media.view.AttachmentFilters.extend( {
		id: 'taselo-only',
		createFilters() {
			this.filters = {
				all: { text: D.all, props: { taselo: '' }, priority: 10 },
				only: { text: D.only, props: { taselo: '1' }, priority: 20 },
			};
		},
	} );
	const make = media.view.AttachmentsBrowser.prototype.createToolbar;
	media.view.AttachmentsBrowser.prototype.createToolbar = function () {
		make.apply( this, arguments );
		if ( ! this.controller.isModeActive || ! this.controller.isModeActive( 'grid' ) ) {
			return;
		}
		this.toolbar.set( 'taseloOnlyLabel', new media.view.Label( { value: D.only, attributes: { for: 'taselo-only' }, priority: -74 } ).render() );
		this.toolbar.set( 'taseloOnly', new Only( { controller: this.controller, model: this.collection.props, priority: -74 } ).render() );
		this.toolbar.set( 'taseloGallery', new Button( {
			style: 'primary',
			disabled: true,
			text: D.label,
			controller: this.controller,
			priority: -75,
			click() {
				const ids = this.controller.state().get( 'selection' ).pluck( 'id' ).slice( 0, 500 );
				if ( ids.length ) {
					window.location.href = D.to + '&add=' + ids.join( ',' );
				}
			},
		} ).render() );
	};
}() );
