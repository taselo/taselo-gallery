/**
 * taselo.gallery in the block editor: choose or upload photos without leaving the page,
 * start a new gallery, and turn a WordPress gallery into a Taselo one.
 */
( function ( wp ) {
	'use strict';

	if ( ! window.TaseloBlockEditor || ! window.TaseloBlockEditor.extend ) {
		return;
	}
	const el = wp.element.createElement;
	const { useState, useEffect, useRef } = wp.element;
	const BE = wp.blockEditor;
	const C = wp.components;
	const api = wp.apiFetch;
	const PATH = '/taselo/v1/gallery';

	window.TaseloBlockEditor.extend( 'taselo/gallery', {
		transforms( data ) {
			const make = ( ids ) => wp.blocks.createBlock( 'taselo/gallery', { from: ids.join( ',' ) } );
			if ( ! data.canEdit ) {
				return {};
			}
			return {
				from: [
					{
						type: 'block',
						blocks: [ 'core/gallery' ],
						transform( attributes, inner ) {
							const ids = ( inner || [] ).map( ( b ) => b.attributes.id ).filter( Boolean );
							return make( ids.length ? ids : ( attributes.ids || [] ) );
						},
					},
					{
						type: 'block',
						isMultiBlock: true,
						blocks: [ 'core/image' ],
						transform: ( list ) => make( [].concat( list ).map( ( a ) => a.id ).filter( Boolean ) ),
					},
				],
			};
		},

		facts( { data, collection } ) {
			const here = ( ( data.extra || {} ).galleries || {} )[ collection ] || { photos: [] };
			const own = Object.fromEntries( Object.entries( here ).filter( ( [ key ] ) => key[ 0 ] === '_' ) );
			return Object.assign( {
				_kind: here.kind || 'photos',
				_videos: here.videos || 0,
				_categories: here.categories || 0,
				_many: here.photos.length + ( here.videos || 0 ) > 200,
				_tones: 0,
			}, own );
		},

		// "Order and amount": what each option does now.
		control( c, { data, valueOf, facts } ) {
			const t = ( text ) => ( ( data.extra || {} ).text || {} )[ text ] || text;
			let help = window.taseloGalleryHelp ? window.taseloGalleryHelp( c, { t, valueOf, facts } ) : null;
			if ( typeof help !== 'string' ) {
				help = c.help;
				const numbers = valueOf( 'paging' ) === 'numbers';
				if ( c.key === 'limit' && Number( valueOf( 'limit' ) ) ) {
					help = t( numbers ? 'Photos on each page.' : 'The first photos, and how many each click adds.' );
				} else if ( c.key === 'limit' && facts._many ) {
					help = t( numbers ? 'With 0, each page has 60 photos.' : 'With 0, the photos are loaded 60 at a time.' );
				}
			}
			const more = { help };
			if ( c.key === 'layout' && ( data.extra || {} ).families ) {
				more.groups = data.extra.families;
			} else if ( c.ui === 'sides' ) {
				// Four boxes, for a computer; what tablets and phones have ("computer / tablet / phone") stays.
				more.draw = ( { value, set, common } ) => {
					const screens = String( value || '' ).split( '/' );
					const has = screens[ 0 ].trim().split( /[\s,]+/ ).filter( Boolean ).map( Number );
					const now = [ 0, 1, 2, 3 ].map( ( i ) => ( has.length ? has[ Math.min( i, has.length - 1 ) ] || 0 : 0 ) );
					return el( C.BaseControl, { key: c.key, id: 'tsl-' + c.key, help: common.help, __nextHasNoMarginBottom: true },
						el( 'fieldset', null,
							el( C.BaseControl.VisualLabel, { as: 'legend' }, c.label ),
							el( 'div', { style: { display: 'grid', gridTemplateColumns: 'repeat(4, minmax(0, 1fr))', gap: '8px' } }, [ 'Top', 'Right', 'Bottom', 'Left' ].map( ( side, i ) => el( C.TextControl, {
								key: side,
								type: 'number',
								label: t( side ),
								value: String( now[ i ] ),
								min: -200,
								max: 400,
								onChange: ( v ) => {
									const next = now.map( ( x, k ) => ( k === i ? Math.max( -200, Math.min( 400, Math.round( Number( v ) || 0 ) ) ) : x ) ).join( ' ' );
									set( [ next ].concat( screens.slice( 1 ).map( ( s ) => s.trim() ) ).join( ' / ' ) );
								},
								__nextHasNoMarginBottom: true,
								__next40pxDefaultSize: true,
							} ) ) )
						)
					);
				};
			}
			return Object.assign( {}, c, more );
		},

		edit( { props, data, collection, attributes, setAttributes } ) {
			const x = data.extra || {};
			const t = ( text ) => ( x.text || {} )[ text ] || text;
			const galleries = x.galleries || ( x.galleries = {} );
			const [ refresh, setRefresh ] = useState( 0 );
			const [ busy, setBusy ] = useState( false );
			const asked = useRef( '' ); // what is being saved: the media library may say the same choice twice
			// The first-use screen: only for a block just added, until something is chosen.
			const [ fresh, setFresh ] = useState( () => ! attributes.collection && ! attributes.from && !! wp.data.select( 'core/block-editor' ).wasBlockJustInserted( props.clientId ) );
			const error = () => wp.data.dispatch( 'core/notices' ).createErrorNotice( t( 'The gallery could not be saved.' ), { type: 'snackbar' } );

			const create = ( ids ) => {
				if ( ! ids.length || asked.current === 'new' ) {
					return;
				}
				asked.current = 'new';
				setBusy( true );
				const post = wp.data.select( 'core/editor' );
				const name = ( post && post.getEditedPostAttribute && post.getEditedPostAttribute( 'title' ) ) || '';
				return api( { path: PATH + '/create', method: 'POST', data: { name: typeof name === 'string' ? name : '', photos: ids } } )
					.then( ( r ) => {
						galleries[ r.id ] = { kind: 'photos', photos: r.photos };
						data.collections.push( { value: r.id, label: r.name } );
						data.inherit[ r.id ] = Object.assign( {}, data.fallback );
						setAttributes( { collection: r.id, from: undefined } );
						setFresh( false );
					} )
					.catch( error )
					.finally( () => {
						asked.current = '';
						setBusy( false );
					} );
			};
			// Photos sent from the computer: one gallery, when all of them are there. WordPress says more than once how
			// far each file is (from 7.1 the browser may make the sizes itself), so it is asked file by file.
			const upload = async ( files ) => {
				const send = wp.data.select( 'core/block-editor' ).getSettings().mediaUpload;
				if ( ! send ) {
					return;
				}
				setBusy( true );
				const ids = await Promise.all( files.map( ( file ) => new Promise( ( resolve ) => send( {
					filesList: [ file ],
					allowedTypes: [ 'image' ],
					onFileChange: ( [ m ] ) => m && m.id && resolve( m.id ),
					onError: ( e ) => {
						wp.data.dispatch( 'core/notices' ).createErrorNotice( ( e && e.message ) || String( e ), { type: 'snackbar' } );
						resolve( 0 );
					},
				} ) ) ) );
				const queue = wp.data.select( 'core/upload-media' ); // the sizes still on their way
				for ( let n = 0; n < 240 && queue && queue.isUploading && queue.isUploading(); n++ ) {
					await new Promise( ( r ) => setTimeout( r, 500 ) );
				}
				const there = ids.filter( Boolean );
				return there.length ? create( there ) : setBusy( false );
			};
			// The gallery is one thing, the same on every page that shows it: the change is on the site at once,
			// whether this page is saved or not. So it is said, with a way back to the photos of before.
			const change = ( ids, back ) => {
				const before = ( galleries[ collection ] || {} ).photos || [];
				if ( asked.current === ids.join() ) {
					return;
				}
				asked.current = ids.join();
				setBusy( true );
				api( { path: PATH + '/photos', method: 'POST', data: { collection, photos: ids } } )
					.then( ( r ) => {
						galleries[ collection ] = Object.assign( {}, galleries[ collection ], { kind: 'photos', photos: r.photos } );
						setRefresh( ( n ) => n + 1 );
						if ( ! back ) {
							wp.data.dispatch( 'core/notices' ).createSuccessNotice( t( 'The gallery now shows these photos on every page it is in.' ), {
								type: 'snackbar',
								explicitDismiss: true,
								actions: [ { label: t( 'Undo' ), onClick: () => change( before, true ) } ],
							} );
						}
					} )
					.catch( error )
					.finally( () => {
						asked.current = '';
						setBusy( false );
					} );
			};

			// A WordPress gallery being converted.
			useEffect( () => {
				if ( attributes.from && data.canEdit ) {
					create( attributes.from.split( ',' ).map( Number ).filter( Boolean ) );
				}
			}, [] );

			const here = galleries[ collection ] || { kind: 'photos', photos: [] };
			const toolbar = data.canEdit && BE.BlockControls && here.kind === 'photos' && ! fresh
				? el( BE.BlockControls, { group: 'other' },
					el( BE.MediaUpload, {
						allowedTypes: [ 'image' ],
						multiple: true,
						gallery: true,
						addToGallery: ! here.photos.length,
						value: here.photos,
						onSelect: ( list ) => change( list.map( ( m ) => m.id ) ),
						render: ( { open } ) => el( C.ToolbarButton, { onClick: open, disabled: busy }, t( 'Choose photos' ) ),
					} ),
					el( C.ToolbarButton, { href: data.manage + '&collection=' + encodeURIComponent( collection ), target: '_blank' }, t( 'Edit the gallery' ) )
				)
				: null;

			let replace = null;
			if ( busy && ( fresh || attributes.from ) ) {
				replace = el( C.Placeholder, { icon: 'format-gallery', label: 'Taselo Gallery' }, el( C.Spinner ) );
			} else if ( fresh && data.canEdit ) {
				const others = data.collections.filter( ( c ) => ! galleries[ c.value ] || galleries[ c.value ].kind === 'album' || galleries[ c.value ].photos.length );
				replace = el( BE.MediaPlaceholder, {
					icon: 'format-gallery',
					labels: { title: 'Taselo Gallery', instructions: t( 'Choose the photos of a new gallery, or use one you already have.' ) },
					accept: 'image/*',
					allowedTypes: [ 'image' ],
					multiple: true,
					handleUpload: false, // files come here as they are: see upload()
					onSelect: ( list ) => {
						const all = Array.from( list );
						if ( all[ 0 ] && all[ 0 ].arrayBuffer ) { // a file (of the editor's frame: no instanceof)
							upload( all );
						} else if ( all.length ) {
							create( all.map( ( m ) => m.id ).filter( Boolean ) );
						}
					},
				}, others.length ? ( () => {
					// The galleries one has, as pictures with their names: six at once, the others from the list under them.
					const use = ( v ) => {
						if ( v ) {
							setAttributes( { collection: v } );
							setFresh( false );
						}
					};
					const first = others.slice( 0, 6 );
					// Styled here: the block's editor runs in a frame of its own, with no stylesheet of ours.
					const pic = { display: 'block', width: '100%', aspectRatio: '4 / 3', objectFit: 'cover', borderRadius: '6px', background: '#f0f0f0' };
					return el( 'div', { className: 'tsl-block-have', style: { width: '100%', marginTop: '20px', paddingTop: '16px', borderTop: '1px solid #e0e0e0' } },
						el( 'p', { style: { margin: '0 0 10px', fontWeight: 600 } }, t( 'Or show a gallery you already have' ) ),
						el( 'div', { style: { display: 'grid', gridTemplateColumns: 'repeat(3, minmax(0, 1fr))', gap: '10px', marginBottom: '12px' } }, first.map( ( c ) => {
							const g = galleries[ c.value ] || {};
							return el( 'button', { type: 'button', key: c.value, className: 'tsl-block-have__one', onClick: () => use( c.value ), style: { display: 'grid', gap: '6px', padding: '6px', border: '1px solid #ddd', borderRadius: '8px', background: '#fff', cursor: 'pointer', textAlign: 'start', font: 'inherit', color: 'inherit' } },
								g.thumb ? el( 'img', { src: g.thumb, alt: '', style: pic } ) : el( 'span', { 'aria-hidden': 'true', style: pic } ),
								el( 'span', { style: { fontSize: '13px', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' } }, c.label )
							);
						} ) ),
						others.length > first.length ? el( C.SelectControl, {
							label: t( 'All your galleries' ),
							value: '',
							options: [ { value: '', label: t( 'Choose a gallery' ) } ].concat( others ),
							onChange: use,
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
						} ) : null
					);
				} )() : null );
			}
			return { toolbar, replace, refresh: refresh || 0 };
		},
	} );
} )( window.wp );
