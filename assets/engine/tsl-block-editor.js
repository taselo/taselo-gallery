/**
 * Editor side of every Taselo block. No build step: plain JS on the WordPress globals.
 *
 * - The preview is rendered by the server (always identical to the site). Not chosen, it is wrapped in
 *   <Disabled>, so a click chooses the block; chosen, it works as on the site, except links that would
 *   navigate the editor canvas away.
 * - The sidebar is generated from the product's options (PHP: Options::for_editor):
 *   which collection to show, then panels of selects, segmented buttons, sliders,
 *   toggles and colour pickers. An unset control means "use the collection's setting",
 *   shown as the default value, with a reset button for each panel.
 * - Native WordPress tools (colours, typography, spacing, border) come from block.json
 *   "supports" and appear in their usual places.
 *
 * Each plugin calls TaseloBlockEditor.register( 'taselo/<short>', data ).
 */
( function ( wp ) {
	'use strict';

	if ( window.TaseloBlockEditor ) {
		return;
	}

	const el = wp.element.createElement;
	const Fragment = wp.element.Fragment;
	const C = wp.components;
	const { sprintf } = wp.i18n;
	// Sidebar strings are translated in PHP (each plugin's own text domain) and sent
	// with the block data, because this script is shared by every Taselo plugin. Each block
	// has its own: a table's sidebar says "table", a gallery's "gallery", whichever loads last.
	let STRINGS = {};
	const __ = ( text ) => STRINGS[ text ] || wp.i18n.__( text );
	const BE = wp.blockEditor;
	const ToggleGroup = C.ToggleGroupControl || C.__experimentalToggleGroupControl;
	const ToggleGroupOption = C.ToggleGroupControlOption || C.__experimentalToggleGroupControlOption;

	/** Mosaico logo: eight dark tiles and the coloured "missing piece". */
	function icon( color ) {
		const tiles = [];
		for ( let r = 0; r < 3; r++ ) {
			for ( let c = 0; c < 3; c++ ) {
				if ( r === 0 && c === 2 ) {
					continue;
				}
				tiles.push( el( 'rect', { key: r + '-' + c, x: 10 + c * 27, y: 12 + r * 27, width: 23, height: 23, rx: 6, fill: 'currentColor' } ) );
			}
		}
		tiles.push( el( 'rect', { key: 'piece', x: 64, y: 10, width: 23, height: 23, rx: 6, fill: color || '#3B82F6', transform: 'rotate(14 75.5 21.5)' } ) );
		return el( 'svg', { viewBox: '0 0 100 100', xmlns: 'http://www.w3.org/2000/svg' }, tiles );
	}

	function labelOf( control, value ) {
		if ( value === null || value === undefined || value === '' ) {
			return __( 'Automatic' );
		}
		if ( control.type === 'toggle' ) {
			return value ? __( 'On' ) : __( 'Off' );
		}
		const option = ( control.choices || [] ).find( ( o ) => o.value === String( value ) );
		return option ? option.label : String( value ) + ( control.unit || '' );
	}

	function controlUI( control, value, inherit, set ) {
		const isSet = value !== undefined && value !== null && value !== '';
		const current = isSet ? value : inherit;
		const help = control.help; // What is used when nothing is chosen shows in the control itself.
		const common = { key: control.key, label: control.label, help, __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };

		if ( control.draw ) { // drawn by the product
			return control.draw( { value: isSet ? value : inherit, isSet, set, common } );
		}
		if ( control.builder === 'panel' ) { // made with the photos in front of one: only in the plugin's own panel
			return el( C.BaseControl, { key: control.key, id: 'tsl-' + control.key, __nextHasNoMarginBottom: true },
				el( C.BaseControl.VisualLabel, null, control.label ),
				el( C.Button, { variant: 'secondary', size: 'compact', href: control.manage, target: '_blank', rel: 'noopener', style: { display: 'flex', width: 'fit-content' }, 'aria-label': control.label + ': ' + __( 'Edit the gallery' ) + ' ' + __( '(opens in a new tab)' ) }, __( 'Edit the gallery' ) )
			);
		}
		if ( control.builder === 'ticks' ) {
			const on = String( current || '' ).split( ',' ).filter( Boolean );
			return el( C.BaseControl, { key: control.key, id: 'tsl-' + control.key, help, __nextHasNoMarginBottom: true },
				el( 'fieldset', null,
					el( C.BaseControl.VisualLabel, { as: 'legend' }, control.label ),
					el( 'div', { style: { display: 'grid', gap: '8px' } }, control.choices.map( ( o ) => el( C.CheckboxControl, {
						key: o.value,
						label: o.label,
						checked: on.includes( o.value ),
						disabled: on.length === 1 && on[ 0 ] === o.value, // the last one stays
						onChange: ( v ) => set( control.choices.map( ( x ) => x.value ).filter( ( x ) => ( x === o.value ? v : on.includes( x ) ) ).join( ',' ) ),
						__nextHasNoMarginBottom: true,
					} ) ) )
				)
			);
		}
		if ( control.builder === 'lines' ) {
			const lines = ( v ) => String( v || '' ).split( '|' ).join( '\n' );
			return el( C.TextareaControl, { key: control.key, label: control.label, help, rows: 4, value: isSet ? lines( value ) : '', placeholder: lines( inherit ) || control.placeholder, onChange: ( v ) => set( v === '' ? undefined : v.replace( /\|/g, ' ' ).replace( /\r?\n/g, '|' ) ), __nextHasNoMarginBottom: true } );
		}

		switch ( control.type ) {
			case 'range':
				return el( C.RangeControl, Object.assign( {}, common, {
					value: isSet ? Number( value ) : undefined,
					initialPosition: Number( inherit ),
					min: Number( control.min ),
					max: Number( control.max ),
					step: Number( control.step ),
					allowReset: true,
					resetFallbackValue: undefined,
					onChange: ( v ) => set( v === undefined || v === null ? undefined : v ),
				} ) );
			case 'toggle':
				// Not the 40px of the others: a switch has one size, and WordPress warns about it.
				return el( C.ToggleControl, { key: common.key, label: common.label, help, __nextHasNoMarginBottom: true, checked: !! current, onChange: ( v ) => set( v ) } );
			case 'color':
				return el(
					C.BaseControl,
					Object.assign( {}, common, { id: 'tsl-' + control.key } ),
					el( C.ColorPalette, {
						colors: window.TaseloBlockEditor.palette || [],
						value: isSet ? value : undefined,
						clearable: true,
						onChange: ( v ) => set( v || undefined ),
					} )
				);
			case 'text':
			case 'url':
				return el( C.TextControl, Object.assign( {}, common, {
					type: control.type === 'url' ? 'url' : 'text',
					value: isSet ? String( value ) : '',
					placeholder: control.placeholder || ( inherit ? String( inherit ) : '' ),
					onChange: ( v ) => set( v === '' ? undefined : v ),
				} ) );
			case 'media':
				return el(
					'div',
					{ key: control.key, className: 'tsl-media-control' },
					el( C.TextControl, Object.assign( {}, common, {
						type: 'url',
						value: isSet ? String( value ) : '',
						placeholder: control.placeholder || 'https://',
						onChange: ( v ) => set( v === '' ? undefined : v ),
					} ) ),
					BE.MediaUpload
						? ( ( choose ) => el( BE.MediaUploadCheck || Fragment, null, el( BE.MediaUpload, {
							allowedTypes: control.media_types && control.media_types.length ? control.media_types : undefined,
							onSelect: ( media ) => set( media && media.url ? media.url : undefined ),
							render: ( p ) => el( C.Button, { variant: 'secondary', onClick: p.open, style: { marginTop: '8px' } }, choose ),
						} ) ) )( __( 'Choose from media library' ) ) // read now: the button draws later
						: null
				);
			case 'segmented':
				if ( ToggleGroup && ToggleGroupOption && control.choices.length <= 5 ) {
					return el(
						ToggleGroup,
						Object.assign( {}, common, {
							value: String( current ),
							isBlock: true,
							onChange: ( v ) => set( v ),
						} ),
						control.choices.map( ( o ) => el( ToggleGroupOption, { key: o.value, value: o.value, label: o.label, disabled: !! o.disabled } ) )
					);
				}
			// falls through
			default:
			{
				const first = { value: '', label: sprintf( __( 'As in the gallery: %s' ), labelOf( control, inherit ) ) };
				const option = ( o ) => el( 'option', { key: o.value, value: o.value, disabled: !! o.disabled }, o.label );
				return el( C.SelectControl, Object.assign( {}, common, {
					value: isSet ? String( value ) : '',
					options: control.groups ? undefined : [ first ].concat( control.choices ),
					onChange: ( v ) => set( v === '' ? undefined : v ),
				} ), control.groups ? [ option( first ) ].concat( control.groups.map( ( [ name, keys ] ) => el( 'optgroup', { key: 'g-' + name, label: name }, control.choices.filter( ( o ) => keys.includes( o.value ) ).map( option ) ) ) ) : undefined );
			}
		}
	}

	function makeEdit( name, data ) {
		const words = data.i18n || {};
		return function Edit( props ) {
			STRINGS = words; // this block's words while it draws its sidebar
			let attributes = props.attributes;
			// A value of before, read as the choices it is now.
			( data.options || [] ).forEach( ( c ) => {
				const now = c.becomes && c.becomes[ attributes[ c.key ] ];
				attributes = now ? Object.assign( {}, now, attributes, { [ c.key ]: now[ c.key ] } ) : attributes;
			} );
			const setAttributes = props.setAttributes;
			const palette = BE.useSettings ? BE.useSettings( 'color.palette' )[ 0 ] : BE.useSetting ? BE.useSetting( 'color.palette' ) : [];
			window.TaseloBlockEditor.palette = palette || [];

			const collection = attributes.collection || data.default;
			// A chosen preset (for example a look) changes the starting value of other options.
			const inherit = Object.assign( {}, data.inherit && data.inherit[ collection ] );
			( data.options || [] ).forEach( ( c ) => Object.assign( inherit, c.presets && c.presets[ attributes[ c.key ] ] ) );
			const change = ( c, v ) => {
				const next = { [ c.key ]: v };
				// Choosing a preset starts fresh: options it sets are no longer overridden.
				Object.keys( ( c.presets && c.presets[ v ] ) || {} ).forEach( ( key ) => ( next[ key ] = undefined ) );
				setAttributes( next );
			};
			const valueOf = ( key ) => ( attributes[ key ] !== undefined && attributes[ key ] !== null && attributes[ key ] !== '' ? attributes[ key ] : inherit[ key ] );
			const product = window.TaseloBlockEditor.extras[ name ] || {};
			const facts = product.facts ? product.facts( { data, collection } ) : {};
			const shows = ( rule ) => {
				if ( ! rule ) {
					return true;
				}
				if ( rule[ 0 ] === 'all' || rule[ 0 ] === 'any' ) {
					return rule[ 0 ] === 'all' ? rule[ 1 ].every( shows ) : rule[ 1 ].some( shows );
				}
				const value = rule[ 0 ].charAt( 0 ) === '_' ? facts[ rule[ 0 ] ] : valueOf( rule[ 0 ] );
				const now = String( value === undefined || value === null ? '' : value );
				return rule[ 1 ][ 0 ].charAt( 0 ) === '!' ? ! rule[ 1 ].includes( '!' + now ) : rule[ 1 ].includes( now );
			};
			const visible = ( c ) => shows( c.show_if );

			// A product can explain an option better in its present state.
			const own = product.control;

			// Group the options by panel, keeping their order.
			const panels = [];
			( data.options || [] ).forEach( ( c ) => {
				let panel = panels.find( ( p ) => p.title === c.panel );
				if ( ! panel ) {
					panel = { title: c.panel, options: [] };
					panels.push( panel );
				}
				panel.options.push( c );
			} );

			const sidebar = [];
			// The first panel is the one most people need; the others wait behind one button,
			// unless something in them was changed on this page.
			const [ more, setMore ] = wp.element.useState( false );
			const changedLater = panels.slice( 1 ).some( ( p ) => p.options.some( ( c ) => attributes[ c.key ] !== undefined ) );
			const showAll = more || changedLater || panels.length < 3;

			if ( data.collections && data.collections.length ) {
				sidebar.push(
					el(
						C.PanelBody,
						{ key: 'content', title: __( 'Content' ), initialOpen: true },
						el( C.SelectControl, {
							label: data.singular ? data.singular.charAt( 0 ).toUpperCase() + data.singular.slice( 1 ) : __( 'Content' ),
							value: collection,
							options: data.collections,
							onChange: ( v ) => setAttributes( { collection: v } ),
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
						} ),
						el( C.Button, {
							variant: 'secondary',
							href: data.manage + '&collection=' + encodeURIComponent( collection ),
							target: '_blank',
							rel: 'noopener',
							__next40pxDefaultSize: true,
							style: { width: '100%', justifyContent: 'center', marginTop: '16px' },
						}, __( 'Edit the gallery' ), C.VisuallyHidden ? el( C.VisuallyHidden, null, ' ' + __( '(opens in a new tab)' ) ) : null ),
						panels.length ? el( 'p', { className: 'components-base-control__help', style: { marginTop: '12px', marginBottom: 0 } }, __( 'What you change below is for this page only.' ) ) : null
					)
				);
			}

			panels.forEach( ( panel, i ) => {
				if ( i === 1 && ! showAll ) {
					sidebar.push( el( 'div', { key: 'more', style: { padding: '16px' } }, el( C.Button, {
						variant: 'secondary',
						__next40pxDefaultSize: true,
						style: { width: '100%', justifyContent: 'center' },
						'aria-expanded': 'false',
						onClick: () => setMore( true ),
					}, __( 'More settings' ) ) ) );
				}
				if ( i > 0 && ! showAll ) {
					return;
				}
				const shown = panel.options.filter( visible ).map( ( c ) => ( Object.keys( c.off_if || {} ).length ? Object.assign( {}, c, { choices: c.choices.map( ( o ) => ( c.off_if[ o.value ] && shows( c.off_if[ o.value ] ) ? Object.assign( {}, o, { disabled: true } ) : o ) ) } ) : c ) ).map( ( c ) => {
					// Its words in this layout, and where its own control is.
					const words = c.label_by && c.label_by[ valueOf( 'layout' ) ];
					return words || c.builder === 'panel' ? Object.assign( {}, c, { label: words || c.label, manage: data.manage + '&collection=' + encodeURIComponent( collection ) } ) : c;
				} ).map( ( c ) => ( own ? own( c, { valueOf, facts, data } ) : c ) );
				if ( ! shown.length ) {
					return;
				}
				const changed = shown.some( ( c ) => attributes[ c.key ] !== undefined );
				sidebar.push(
					el(
						C.PanelBody,
						{ key: 'p' + i, title: panel.title, initialOpen: i === 0 },
						el(
							'div',
							{ style: { display: 'grid', gap: '16px' } },
							// The first option of a group has the group's name over it, as in the gallery's own panel; hidden, its name goes with it.
							shown.reduce( ( list, c ) => list.concat(
								c.part ? [ el( 'h3', { key: 'part-' + c.key, style: { margin: list.length ? '8px 0 -4px' : '0 0 -4px', fontSize: '13px', fontWeight: 600, lineHeight: 1.4 } }, c.part ) ] : [],
								[ controlUI( c, attributes[ c.key ], inherit[ c.key ], ( v ) => change( c, v ) ) ]
							), [] )
						),
						changed
							? el(
								C.Button,
								{
									variant: 'tertiary',
									style: { marginTop: '12px' },
									onClick: () => {
										const reset = {};
										shown.forEach( ( c ) => ( reset[ c.key ] = undefined ) );
										setAttributes( reset );
									},
								},
								__( 'Back to the gallery settings' )
							)
							: null
					)
				);
			} );

			// A product can add a toolbar, a first-use screen and block transforms.
			const extra = window.TaseloBlockEditor.extras[ name ];
			const add = extra && extra.edit ? extra.edit( { props, data, collection, attributes, setAttributes } ) : {};

			const preview = add.replace || el( wp.serverSideRender, {
				block: name,
				attributes,
				skipBlockSupportAttributes: true,
				urlQueryArgs: add.refresh ? { tsl: add.refresh } : undefined,
			} );

			return el(
				Fragment,
				null,
				el( BE.InspectorControls, null, sidebar ),
				add.toolbar || null,
				el( 'div', BE.useBlockProps(), add.replace || ! C.Disabled ? preview
					// Chosen, the preview works as on the site (pages turn, sound plays, photos open in the lightbox):
					// only a link that would leave the editor is held back. Not chosen, a click chooses the block.
					// The same element both times: with another, the preview would be asked for again at each choice.
					: el( 'div', { onClickCapture: hold, ref: ( box ) => box && box.toggleAttribute( 'inert', ! props.isSelected ) }, preview ) )
			);
		};
	}

	/** A link in a working preview: the gallery's own (they open in the lightbox) work, those that would leave the editor do not. */
	function hold( e ) {
		const a = e.target.closest && e.target.closest( 'a[href]' );
		if ( a && ! a.matches( '.tsl-gal__link, .tsl-gal__open, .tsl-gal__cover, .tsl-album__back, .tsl-gal__page' ) ) {
			e.preventDefault();
		}
	}

	window.TaseloBlockEditor = {
		palette: [],
		extras: {},
		/** extend( 'taselo/gallery', { edit( context ), facts( context ), control( control, context ), transforms( data ) } ), before register(). */
		extend( name, extra ) {
			this.extras[ name ] = extra;
		},
		register( name, data ) {
			data = data || {};
			const existing = wp.blocks.getBlockType( name );
			if ( existing && existing.edit && existing.edit.taselo ) {
				return;
			}
			const extra = this.extras[ name ];
			const edit = makeEdit( name, data );
			edit.taselo = true;
			wp.blocks.registerBlockType( name, {
				icon: icon( data.color ),
				transforms: extra && extra.transforms ? extra.transforms( data ) : undefined,
				edit,
				save() {
					return null;
				},
			} );
		},
	};
} )( window.wp );
