<?php
/**
 * What an AI assistant may do with the galleries, written in the register of abilities of WordPress
 * (Abilities API, WordPress 6.9 and later). One connector for the whole site (such as the MCP Adapter
 * plugin) shows them to Claude, ChatGPT or Cursor, together with those of the other plugins.
 *
 * The rules of the panel hold here too: the assistant can do only what the person it works for can do,
 * every change goes in the draft (the site changes with Publish), nothing is deleted for good.
 *
 * @package Taselo\Gallery
 */

declare(strict_types=1);

namespace Taselo\Gallery;

use WP_Error;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

final class Abilities {

	private const NS = 'taselo-gallery/';

	private Editor $editor;

	public function __construct( private Plugin $plugin ) {
		$this->editor = new Editor( $plugin );
	}

	public function register(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return; // WordPress before 6.9
		}
		add_action( 'wp_abilities_api_categories_init', array( $this, 'category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'abilities' ) );
	}

	public function category(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		wp_register_ability_category(
			'taselo-gallery',
			array(
				'label'       => __( 'Taselo Gallery', 'taselo-gallery' ),
				'description' => __( 'Photo galleries: make them, fill them, change how they look, publish them.', 'taselo-gallery' ),
			)
		);
	}

	public function abilities(): void {
		$id     = array( 'type' => 'string', 'description' => __( 'The id of the gallery, as List galleries gives it.', 'taselo-gallery' ) );
		$photos = array(
			'type'        => 'array',
			'items'       => array( 'type' => 'integer' ),
			'description' => __( 'Ids of images in the media library, as Find photos gives them.', 'taselo-gallery' ),
		);
		$only   = static fn( array $props, array $required = array() ) => array_filter(
			array(
				'type'                 => 'object',
				'properties'           => $props,
				'required'             => $required,
				'additionalProperties' => false,
			),
			static fn( $v ) => array() !== $v
		) + ( $required ? array() : array( 'default' => array() ) ); // nothing asked: it can be called with no input
		$read   = array( 'readonly' => true, 'destructive' => false, 'idempotent' => true );
		$write  = array( 'readonly' => false, 'destructive' => false, 'idempotent' => false );
		$same   = array( 'readonly' => false, 'destructive' => false, 'idempotent' => true );

		$list = array(
			// Reading: nothing changes.
			'list-galleries'      => array( __( 'List galleries', 'taselo-gallery' ), __( 'All the galleries: id, name, what is in them, the pages that show them, and whether they have changes not published yet.', 'taselo-gallery' ), $only( array() ), 'list_galleries', $read ),
			'get-gallery'         => array( __( 'Open a gallery', 'taselo-gallery' ), __( 'One gallery as it is in its draft: its photos in order with their texts, hidden ones and categories, its layout and the options changed from the defaults.', 'taselo-gallery' ), $only( array( 'id' => $id ), array( 'id' ) ), 'get_gallery', $read ),
			'list-options'        => array( __( 'Layouts and options', 'taselo-gallery' ), __( 'The layouts, and the options that can be set for one of them: type, choices, limits and default. Values that do not suit that layout are named.', 'taselo-gallery' ), $only( array( 'layout' => array( 'type' => 'string', 'description' => __( 'A layout, such as grid or masonry. Without it, the layouts only.', 'taselo-gallery' ) ) ) ), 'list_options', $read ),
			'list-styles'         => array( __( 'List My styles', 'taselo-gallery' ), __( 'The designs saved with a name in My styles, to give to a gallery with Use a style.', 'taselo-gallery' ), $only( array() ), 'list_styles', $read ),
			'find-photos'         => array( __( 'Find photos', 'taselo-gallery' ), __( 'Images of the media library, newest first: by words in their name or texts, or by the date they were uploaded. Gives the ids that the other abilities take.', 'taselo-gallery' ), $only( array( 'search' => array( 'type' => 'string' ), 'after' => array( 'type' => 'string', 'description' => 'YYYY-MM-DD' ), 'before' => array( 'type' => 'string', 'description' => 'YYYY-MM-DD' ), 'page' => array( 'type' => 'integer', 'minimum' => 1 ) ) ), 'find_photos', $read ),
			'photos-without-description' => array( __( 'Photos without a description', 'taselo-gallery' ), __( 'The photos of a gallery with no alt text, with the address of each one, so their descriptions can be written.', 'taselo-gallery' ), $only( array( 'id' => $id ), array( 'id' ) ), 'without_description', $read ),
			// Making and filling: in the draft.
			'create-gallery'      => array( __( 'Create a gallery', 'taselo-gallery' ), __( 'A new gallery with a name, photos from the media library and a layout.', 'taselo-gallery' ), $only( array( 'name' => array( 'type' => 'string' ), 'photos' => $photos, 'layout' => array( 'type' => 'string' ) ), array( 'name' ) ), 'create_gallery', $write ),
			'add-photos'          => array( __( 'Add photos', 'taselo-gallery' ), __( 'Photos of the media library go in a gallery: at the end, or before a photo of it. Those in it already are not added twice.', 'taselo-gallery' ), $only( array( 'id' => $id, 'photos' => $photos, 'before' => array( 'type' => 'integer', 'description' => __( 'A photo of the gallery: the new ones go before it.', 'taselo-gallery' ) ) ), array( 'id', 'photos' ) ), 'add_photos', $same ),
			'remove-photos'       => array( __( 'Remove photos', 'taselo-gallery' ), __( 'Photos leave the gallery. They stay in the media library.', 'taselo-gallery' ), $only( array( 'id' => $id, 'photos' => $photos ), array( 'id', 'photos' ) ), 'remove_photos', $same ),
			'reorder-photos'      => array( __( 'Put the photos in order', 'taselo-gallery' ), __( 'The photos in the order given; those not named keep their order after them.', 'taselo-gallery' ), $only( array( 'id' => $id, 'photos' => $photos ), array( 'id', 'photos' ) ), 'reorder_photos', $same ),
			'set-photo-texts'     => array( __( 'Texts of photos', 'taselo-gallery' ), __( 'Alt text, caption, description and link of one or more photos of a gallery. Only what is given changes.', 'taselo-gallery' ), $only( array( 'id' => $id, 'photos' => array( 'type' => 'array', 'items' => $only( array( 'photo' => array( 'type' => 'integer' ), 'alt' => array( 'type' => 'string' ), 'caption' => array( 'type' => 'string' ), 'description' => array( 'type' => 'string' ), 'link' => array( 'type' => 'string', 'description' => __( 'An address that a click on the photo opens instead of the lightbox; empty to take it away.', 'taselo-gallery' ) ) ), array( 'photo' ) ) ) ), array( 'id', 'photos' ) ), 'set_texts', $same ),
			'hide-photos'         => array( __( 'Hide or show photos', 'taselo-gallery' ), __( 'A hidden photo stays in the gallery, with its texts and place, but the site does not show it.', 'taselo-gallery' ), $only( array( 'id' => $id, 'photos' => $photos, 'hidden' => array( 'type' => 'boolean' ) ), array( 'id', 'photos', 'hidden' ) ), 'hide_photos', $same ),
			'set-category'        => array( __( 'Put photos in a category', 'taselo-gallery' ), __( 'Visitors choose a category to see its photos. The category is made when it is not there yet; with remove, the photos leave it.', 'taselo-gallery' ), $only( array( 'id' => $id, 'category' => array( 'type' => 'string' ), 'photos' => $photos, 'remove' => array( 'type' => 'boolean' ) ), array( 'id', 'category', 'photos' ) ), 'set_category', $same ),
			// How it looks: in the draft.
			'set-layout'          => array( __( 'Change the layout', 'taselo-gallery' ), __( 'Another layout. Each layout remembers its own options.', 'taselo-gallery' ), $only( array( 'id' => $id, 'layout' => array( 'type' => 'string' ) ), array( 'id', 'layout' ) ), 'set_layout', $same ),
			'set-options'         => array( __( 'Change options', 'taselo-gallery' ), __( 'Options of a gallery by their key, as Layouts and options names them: columns, spaces, colours, effects and the others. Values out of their limits are brought within them.', 'taselo-gallery' ), $only( array( 'id' => $id, 'options' => array( 'type' => 'object' ) ), array( 'id', 'options' ) ), 'set_options', $same ),
			'use-style'           => array( __( 'Use a style', 'taselo-gallery' ), __( 'A design saved in My styles, given to a gallery.', 'taselo-gallery' ), $only( array( 'id' => $id, 'style' => array( 'type' => 'string', 'description' => __( 'Its id or its name.', 'taselo-gallery' ) ) ), array( 'id', 'style' ) ), 'use_style', $same ),
			// On the site.
			'publish'             => array( __( 'Publish', 'taselo-gallery' ), __( 'The draft of a gallery goes on the site. Only when the person asks for it.', 'taselo-gallery' ), $only( array( 'id' => $id ), array( 'id' ) ), 'publish', $same ),
			'discard-draft'       => array( __( 'Discard the draft', 'taselo-gallery' ), __( 'The changes not published yet go away; the gallery is again as the site shows it.', 'taselo-gallery' ), $only( array( 'id' => $id ), array( 'id' ) ), 'discard', $same ),
			'create-page'         => array( __( 'Create a page with the gallery', 'taselo-gallery' ), __( 'A draft page that shows the gallery, to open in the page editor. It shows what is published of the gallery.', 'taselo-gallery' ), $only( array( 'id' => $id, 'title' => array( 'type' => 'string' ) ), array( 'id' ) ), 'create_page', $write ),
			'rename-gallery'      => array( __( 'Rename a gallery', 'taselo-gallery' ), __( 'A new name for a gallery.', 'taselo-gallery' ), $only( array( 'id' => $id, 'name' => array( 'type' => 'string' ) ), array( 'id', 'name' ) ), 'rename', $same ),
			'duplicate-gallery'   => array( __( 'Duplicate a gallery', 'taselo-gallery' ), __( 'A copy of a gallery, with its draft.', 'taselo-gallery' ), $only( array( 'id' => $id ), array( 'id' ) ), 'duplicate', $write ),
			'trash-gallery'       => array( __( 'Move a gallery to the trash', 'taselo-gallery' ), __( 'It can be brought back from the trash in the panel. Pages that show it show nothing in its place meanwhile.', 'taselo-gallery' ), $only( array( 'id' => $id ), array( 'id' ) ), 'trash', array( 'readonly' => false, 'destructive' => true, 'idempotent' => true ) ),
		);
		$allowed = fn(): bool => current_user_can( $this->plugin->capability() );
		foreach ( $list as $name => [ $label, $about, $input, $method, $marks ] ) {
			wp_register_ability(
				self::NS . $name,
				array(
					'label'               => $label,
					'description'         => $about,
					'category'            => 'taselo-gallery',
					'input_schema'        => $input,
					'execute_callback'    => fn( $input = array() ) => $this->$method( is_array( $input ) ? $input : array() ),
					'permission_callback' => $allowed,
					'meta'                => array(
						'public'      => true,
						'annotations' => $marks,
					),
				)
			);
		}
	}

	/* Reading ---------------------------------------------------------------------------------------- */

	public function list_galleries(): array {
		return array(
			'galleries' => array_map(
				fn( array $g ) => array(
					'id'        => $g['id'],
					'name'      => $g['name'],
					'kind'      => 'album' === $g['kind'] ? 'folder' : 'gallery',
					'holds'     => $g['parts'] ?? array(),
					'pages'     => array_map( static fn( $p ) => array( 'title' => $p['title'] ?? '', 'edit' => $p['edit'] ?? '' ), (array) ( $g['pages'] ?? array() ) ),
					'unpublished_changes' => null !== $this->editor->record( $g['id'] )['data'],
					'fills_itself' => ! empty( $g['auto'] ),
					'panel'     => admin_url( 'admin.php?page=taselo-gallery&collection=' . rawurlencode( $g['id'] ) ),
				),
				array_values( array_filter( $this->editor->galleries(), static fn( array $g ) => empty( $g['blank'] ) || 'album' === $g['kind'] ) )
			),
		);
	}

	public function get_gallery( array $in ): array|WP_Error {
		$id = $this->id( $in );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$record   = $this->editor->record( $id );
		$data     = $this->data( $id );
		$cats     = array_column( $data['categories'], 'name', 'id' );
		$defaults = Framework\Options::resolve( $this->plugin->options(), array(), array() );
		$photos   = array();
		foreach ( Items::of( $data ) as $item ) {
			$key = Items::key( $item );
			if ( 'photo' !== $item['kind'] ) {
				$photos[] = array( 'key' => $key, 'kind' => $item['kind'] );
				continue;
			}
			$photo    = (int) substr( $key, 1 );
			$photos[] = array_merge(
				array( 'photo' => $photo ),
				$this->texts( $photo, $record['meta'] ),
				array(
					'link'       => $data['links'][ $photo ]['url'] ?? '',
					'hidden'     => in_array( $key, (array) ( $data['hidden'] ?? array() ), true ),
					'categories' => array_values( array_intersect_key( $cats, array_flip( (array) ( $data['tagged'][ $key ] ?? array() ) ) ) ),
				)
			);
		}
		$changed = array();
		foreach ( $this->plugin->options() as $c ) {
			$key = $c['key'];
			if ( 'layout' !== $key && array_key_exists( $key, $data ) && $data[ $key ] !== ( $defaults[ $key ] ?? null ) && ( ! isset( $c['ui'] ) || 'layouts' !== $c['ui'] ) ) {
				$changed[ $key ] = $data[ $key ];
			}
		}
		return array(
			'id'                  => $id,
			'name'                => $this->plugin->store()->name( $id ),
			'layout'              => $this->plugin->become( $data )['layout'] ?? 'grid',
			'unpublished_changes' => null !== $record['data'] || (bool) $record['meta'],
			'photos'              => $photos,
			'categories'          => array_values( $cats ),
			'options_changed'     => $changed,
		);
	}

	public function list_options( array $in ): array {
		$options = $this->plugin->options();
		$layout   = sanitize_key( (string) ( $in['layout'] ?? '' ) );
		$layouts  = array();
		foreach ( $options as $c ) {
			if ( 'layout' === $c['key'] ) {
				$layouts = (array) $c['choices'];
			}
		}
		if ( '' === $layout ) {
			return array( 'layouts' => $layouts );
		}
		if ( ! isset( $layouts[ $layout ] ) ) {
			return array(
				'layouts' => $layouts,
				'note'    => __( 'This layout is not one of these.', 'taselo-gallery' ),
			);
		}
		$off  = Plugin::off();
		$list = array();
		foreach ( $options as $c ) {
			if ( 'layout' === $c['key'] || in_array( $c['type'], array( 'layouts', 'hidden' ), true ) || ! self::for_layout( $c['show_if'] ?? null, $layout ) ) {
				continue;
			}
			$one = array_filter(
				array(
					'key'     => $c['key'],
					'label'   => $c['label'] ?? '',
					'group'   => $c['panel'] ?? '',
					'type'    => $c['type'],
					'choices' => $c['choices'] ?? null,
					'min'     => $c['min'] ?? null,
					'max'     => $c['max'] ?? null,
					'step'    => $c['step'] ?? null,
					'unit'    => $c['unit'] ?? null,
					'default' => $c['default'] ?? null,
					'help'    => $c['help'] ?? null,
					'only_when' => self::others( $c['show_if'] ?? null ),
					'not_for_this_layout' => $off[ $c['key'] ][ $layout ] ?? null,
				),
				static fn( $v ) => null !== $v && '' !== $v && array() !== $v
			);
			$list[] = $one;
		}
		return array(
			'layout'  => $layout,
			'options' => $list,
		);
	}

	public function list_styles(): array {
		return array( 'styles' => array_map( static fn( array $s ) => array( 'id' => $s['id'], 'name' => $s['name'] ), $this->editor->styles() ) );
	}

	public function find_photos( array $in ): array {
		$args = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => 'image',
			'posts_per_page' => 50,
			'paged'          => max( 1, (int) ( $in['page'] ?? 1 ) ),
			'orderby'        => 'date',
			'order'          => 'DESC',
		);
		if ( '' !== (string) ( $in['search'] ?? '' ) ) {
			$args['s'] = sanitize_text_field( (string) $in['search'] );
		}
		$when = array_filter(
			array(
				'after'     => self::day( $in['after'] ?? '' ),
				'before'    => self::day( $in['before'] ?? '' ),
				'inclusive' => true,
			)
		);
		if ( count( $when ) > 1 ) {
			$args['date_query'] = array( $when );
		}
		$query = new \WP_Query( $args );
		return array(
			'photos' => array_map(
				fn( \WP_Post $p ) => array_merge(
					array(
						'photo'    => $p->ID,
						'title'    => $p->post_title,
						'file'     => wp_basename( (string) get_attached_file( $p->ID ) ),
						'uploaded' => get_the_date( 'Y-m-d', $p ),
					),
					$this->texts( $p->ID, array() )
				),
				$query->posts
			),
			'pages'  => (int) $query->max_num_pages,
		);
	}

	public function without_description( array $in ): array|WP_Error {
		$id = $this->id( $in );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$meta = $this->editor->record( $id )['meta'];
		$out  = array();
		foreach ( Items::photos( $this->data( $id ) ) as $photo ) {
			$texts = $this->texts( (int) $photo, $meta );
			if ( '' === trim( $texts['alt'] ) ) {
				$out[] = array(
					'photo' => (int) $photo,
					'file'  => wp_basename( (string) get_attached_file( (int) $photo ) ),
					'url'   => $texts['url'],
				);
			}
		}
		return array( 'photos' => $out );
	}

	/* Making and filling ----------------------------------------------------------------------------- */

	public function create_gallery( array $in ): array|WP_Error {
		$made = $this->call( 'create', array( 'name' => (string) ( $in['name'] ?? '' ), 'photos' => self::ids( $in['photos'] ?? array() ) ) );
		if ( is_wp_error( $made ) ) {
			return $made;
		}
		$id = (string) $made['id'];
		if ( '' !== (string) ( $in['layout'] ?? '' ) ) {
			$done = $this->set_layout( array( 'id' => $id, 'layout' => $in['layout'] ) );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
		}
		return array(
			'id'     => $id,
			'name'   => (string) $made['name'],
			'photos' => count( (array) $made['photos'] ),
			'panel'  => admin_url( 'admin.php?page=taselo-gallery&collection=' . rawurlencode( $id ) ),
			'note'   => __( 'Made with its photos. Publish it, then Create a page, to show it on the site.', 'taselo-gallery' ),
		);
	}

	public function add_photos( array $in ): array|WP_Error {
		$new = array_values( array_filter( self::ids( $in['photos'] ?? array() ), 'wp_attachment_is_image' ) );
		if ( ! $new ) {
			return new WP_Error( 'taselo_no_photos', __( 'None of these is an image of the media library.', 'taselo-gallery' ) );
		}
		$before = 'i' . absint( $in['before'] ?? 0 );
		return $this->change(
			$in,
			static function ( array $data ) use ( $new, $before ): array {
				$added = Items::of_photos( array_diff( $new, Items::photos( $data ) ) );
				$at    = array_search( $before, Items::keys( $data ), true );
				array_splice( $data['items'], false === $at ? count( $data['items'] ) : $at, 0, $added );
				return $data;
			},
			true
		);
	}

	public function remove_photos( array $in ): array|WP_Error {
		$gone = array_map( static fn( $p ) => 'i' . $p, self::ids( $in['photos'] ?? array() ) );
		return $this->change(
			$in,
			static function ( array $data ) use ( $gone ): array {
				return Items::only( $data, static fn( string $key ): bool => ! in_array( $key, $gone, true ) );
			},
			true
		);
	}

	public function reorder_photos( array $in ): array|WP_Error {
		$first = array_map( static fn( $p ) => 'i' . $p, self::ids( $in['photos'] ?? array() ) );
		return $this->change(
			$in,
			static function ( array $data ) use ( $first ): array {
				return Items::in_order( $data, $first );
			},
			true
		);
	}

	public function set_texts( array $in ): array|WP_Error {
		$meta  = array();
		$links = array();
		foreach ( (array) ( $in['photos'] ?? array() ) as $one ) {
			$photo = absint( $one['photo'] ?? 0 );
			if ( ! $photo ) {
				continue;
			}
			$texts = array_filter(
				array(
					'alt'     => $one['alt'] ?? null,
					'caption' => $one['caption'] ?? null,
					'text'    => $one['description'] ?? null,
				),
				'is_string'
			);
			if ( $texts ) {
				$meta[ $photo ] = $texts;
			}
			if ( isset( $one['link'] ) && is_string( $one['link'] ) ) {
				$links[ $photo ] = $one['link'];
			}
		}
		return $this->change(
			$in,
			static function ( array $data ) use ( $links ): array {
				foreach ( $links as $photo => $url ) {
					if ( '' === trim( $url ) ) {
						unset( $data['links'][ $photo ] );
					} else {
						$data['links'][ $photo ] = array(
							'url' => $url,
							'new' => (bool) ( $data['links'][ $photo ]['new'] ?? false ),
						);
					}
				}
				return $data;
			},
			true,
			$meta
		);
	}

	public function hide_photos( array $in ): array|WP_Error {
		$keys = array_map( static fn( $p ) => 'i' . $p, self::ids( $in['photos'] ?? array() ) );
		$off  = ! empty( $in['hidden'] );
		return $this->change(
			$in,
			static function ( array $data ) use ( $keys, $off ): array {
				$now            = (array) ( $data['hidden'] ?? array() );
				$now            = $off ? array_merge( $now, $keys ) : array_diff( $now, $keys );
				$data['hidden'] = array_values( array_intersect( Items::keys( $data ), $now ) );
				return $data;
			},
			true
		);
	}

	public function set_category( array $in ): array|WP_Error {
		$name = mb_substr( sanitize_text_field( (string) ( $in['category'] ?? '' ) ), 0, 60 );
		if ( '' === $name ) {
			return new WP_Error( 'taselo_no_name', __( 'The category needs a name.', 'taselo-gallery' ) );
		}
		$keys   = array_map( static fn( $p ) => 'i' . $p, self::ids( $in['photos'] ?? array() ) );
		$remove = ! empty( $in['remove'] );
		return $this->change(
			$in,
			static function ( array $data ) use ( $name, $keys, $remove ): array {
				$cat = '';
				foreach ( $data['categories'] as $c ) {
					if ( 0 === strcasecmp( (string) $c['name'], $name ) ) {
						$cat = (string) $c['id'];
					}
				}
				if ( '' === $cat ) {
					if ( $remove ) {
						return $data;
					}
					$cat                  = 'c' . base_convert( (string) ( (int) ( microtime( true ) * 1000 ) ), 10, 36 );
					$data['categories'][] = array( 'id' => $cat, 'name' => $name );
				}
				foreach ( array_intersect( $keys, Items::keys( $data ) ) as $key ) {
					$now                    = (array) ( $data['tagged'][ $key ] ?? array() );
					$data['tagged'][ $key ] = $remove ? array_values( array_diff( $now, array( $cat ) ) ) : array_values( array_unique( array_merge( $now, array( $cat ) ) ) );
					if ( ! $data['tagged'][ $key ] ) {
						unset( $data['tagged'][ $key ] );
					}
				}
				return $data;
			},
			true
		);
	}

	/* How it looks ---------------------------------------------------------------------------------- */

	public function set_layout( array $in ): array|WP_Error {
		$layout  = sanitize_key( (string) ( $in['layout'] ?? '' ) );
		$asked   = $this->plugin->become( array( 'layout' => $layout ) ); // the name of before: its layout, with its style
		$layout  = $asked['layout'];
		$layouts = $this->list_options( array() )['layouts'];
		if ( ! isset( $layouts[ $layout ] ) ) {
			return new WP_Error( 'taselo_no_layout', __( 'This layout is not one of those that Layouts and options names.', 'taselo-gallery' ) );
		}
		$keys     = Plugin::layout_keys();
		$defaults = array_intersect_key( Framework\Options::resolve( $this->plugin->options(), array(), array() ), array_flip( $keys ) );
		// As the panel does: this layout keeps its options, that one finds its own again.
		return $this->change(
			$in,
			function ( array $data ) use ( $layout, $keys, $defaults, $asked ): array {
				$data = $this->plugin->become( $data );
				$now  = (string) ( $data['layout'] ?? 'grid' );
				if ( $now === $layout ) {
					return array_replace( $data, $asked );
				}
				$kept         = (array) ( $data['layouts'] ?? array() );
				$kept[ $now ] = array_intersect_key( $data, array_flip( $keys ) );
				$own          = array_replace( $defaults, (array) ( $kept[ $layout ] ?? array() ) );
				unset( $kept[ $layout ] );
				return array_replace( $data, $own, $asked, array( 'layouts' => $kept ) );
			}
		);
	}

	public function set_options( array $in ): array|WP_Error {
		$known = array();
		foreach ( $this->plugin->options() as $c ) {
			if ( 'layout' !== $c['key'] ) {
				$known[ $c['key'] ] = true;
			}
		}
		$given   = (array) ( $in['options'] ?? array() );
		$unknown = array_keys( array_diff_key( $given, $known ) );
		if ( isset( $given['own_css'] ) && ! current_user_can( 'edit_css' ) ) {
			$unknown[] = 'own_css';
		}
		$use = array_diff_key( array_intersect_key( $given, $known ), array_flip( $unknown ) );
		if ( ! $use ) {
			return new WP_Error( 'taselo_no_options', __( 'None of these is an option of the gallery. Layouts and options names them.', 'taselo-gallery' ) );
		}
		$done = $this->change( $in, static fn( array $data ): array => array_replace( $data, $use ) );
		if ( ! is_wp_error( $done ) && $unknown ) {
			/* translators: %s: option keys. */
			$done['not_changed'] = sprintf( __( 'Not options that can be changed here: %s', 'taselo-gallery' ), implode( ', ', $unknown ) );
		}
		return $done;
	}

	public function use_style( array $in ): array|WP_Error {
		$asked = (string) ( $in['style'] ?? '' );
		foreach ( $this->editor->styles() as $style ) {
			if ( $style['id'] === $asked || 0 === strcasecmp( $style['name'], $asked ) ) {
				return $this->change( $in, static fn( array $data ): array => array_replace( $data, (array) $style['values'] ) );
			}
		}
		return new WP_Error( 'taselo_no_style', __( 'There is no style with this name in My styles.', 'taselo-gallery' ) );
	}

	/* On the site ----------------------------------------------------------------------------------- */

	public function publish( array $in ): array|WP_Error {
		$done = $this->change( $in, static fn( array $data ): array => $data, false, array(), true );
		if ( ! is_wp_error( $done ) ) {
			$done['note'] = __( 'Published: the site shows it now.', 'taselo-gallery' );
		}
		return $done;
	}

	public function discard( array $in ): array|WP_Error {
		$id = $this->id( $in );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$done = $this->call( 'discard', array( 'collection' => $id, 'rev' => $this->editor->record( $id )['rev'] ) );
		return is_wp_error( $done ) ? $done : array(
			'id'   => $id,
			'note' => __( 'The draft is gone: the gallery is as the site shows it.', 'taselo-gallery' ),
		);
	}

	public function create_page( array $in ): array|WP_Error {
		$id = $this->id( $in );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$title = sanitize_text_field( (string) ( $in['title'] ?? '' ) );
		$page  = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => '' !== $title ? $title : $this->plugin->store()->name( $id ),
				'post_content' => '<!-- wp:taselo/gallery {"collection":"' . $id . '"} /-->',
			),
			true
		);
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		return array(
			'page' => $page,
			'edit' => (string) get_edit_post_link( $page, 'raw' ),
			'note' => null !== $this->editor->record( $id )['data']
				? __( 'A draft page. The gallery has changes not published yet: the page shows them after Publish.', 'taselo-gallery' )
				: __( 'A draft page: publish it in the page editor.', 'taselo-gallery' ),
		);
	}

	public function rename( array $in ): array|WP_Error {
		$id = $this->id( $in );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$done = $this->call( 'rename', array( 'id' => $id, 'name' => (string) ( $in['name'] ?? '' ) ) );
		return is_wp_error( $done ) ? $done : array(
			'id'   => $id,
			'name' => $this->plugin->store()->name( $id ),
		);
	}

	public function duplicate( array $in ): array|WP_Error {
		$id = $this->id( $in );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$done = $this->call( 'copy', array( 'id' => $id ) );
		return is_wp_error( $done ) ? $done : array(
			'id'   => (string) $done['id'],
			'name' => (string) $done['name'],
		);
	}

	public function trash( array $in ): array|WP_Error {
		$id = $this->id( $in );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$done = $this->call( 'trash', array( 'id' => $id, 'action' => 'move' ) );
		return is_wp_error( $done ) ? $done : array(
			'id'   => $id,
			'note' => __( 'In the trash. It can be brought back from the panel, in Galleries.', 'taselo-gallery' ),
		);
	}

	/* What they share -------------------------------------------------------------------------------- */

	/** The gallery asked for: it must be there, and be a gallery of photos for what changes its photos. */
	private function id( array $in, bool $photos = false ): string|WP_Error {
		$asked = (string) ( $in['id'] ?? '' );
		$id    = '' === $asked ? null : $this->editor->asked( $asked );
		if ( null === $id ) {
			return new WP_Error( 'taselo_no_gallery', __( 'There is no gallery with this id. List galleries gives them.', 'taselo-gallery' ) );
		}
		if ( $photos ) {
			$data = $this->data( $id );
			if ( 'album' === $data['kind'] ) {
				return new WP_Error( 'taselo_folder', __( 'This is an album of galleries: photos go in one of its galleries.', 'taselo-gallery' ) );
			}
			if ( Plugin::fills_itself( $data ) ) {
				return new WP_Error( 'taselo_fills_itself', __( 'The photos of this gallery are not chosen by hand.', 'taselo-gallery' ) );
			}
		}
		return $id;
	}

	/** The gallery as its draft has it, or as the site shows it when there is no draft. */
	private function data( string $id ): array {
		return $this->plugin->clean( $this->editor->record( $id )['data'] ?? $this->plugin->store()->data( $id ) );
	}

	/**
	 * A change, saved in the draft as the panel saves it (or published, when asked): the same cleaning,
	 * the same rules about the gallery's own CSS. Photos' texts go with it.
	 */
	private function change( array $in, callable $how, bool $photos = false, array $meta = array(), bool $publish = false ): array|WP_Error {
		$id = $this->id( $in, $photos );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$data = $how( $this->data( $id ) );
		$done = $this->call(
			'draft',
			array(
				'collection' => $id,
				'rev'        => $this->editor->record( $id )['rev'],
				'data'       => $data,
				'meta'       => $meta,
				'publish'    => $publish,
			)
		);
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		$after = $this->data( $id );
		return array(
			'id'                  => $id,
			'photos'              => count( Items::photos( $after ) ),
			'unpublished_changes' => ! empty( $done['draft'] ),
			'note'                => empty( $done['draft'] ) ? __( 'Saved. Nothing is left to publish.', 'taselo-gallery' ) : __( 'Saved in the draft. The site shows it after Publish.', 'taselo-gallery' ),
		);
	}

	/** One of the panel's own actions, with what it is given. */
	private function call( string $action, array $body ): array|WP_Error {
		$request = new WP_REST_Request( 'POST', '/taselo/v1/gallery/' . $action );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body ) );
		$request->set_body_params( $body );
		$response = $this->editor->$action( $request );
		$out      = (array) $response->get_data();
		if ( $response->get_status() >= 400 ) {
			return new WP_Error( (string) ( $out['code'] ?? 'taselo_failed' ), (string) ( $out['message'] ?? __( 'It did not work. Try again.', 'taselo-gallery' ) ) );
		}
		return $out;
	}

	/** @return array{alt: string, caption: string, description: string, url: string} */
	private function texts( int $photo, array $meta ): array {
		$post = get_post( $photo );
		$own  = (array) ( $meta[ $photo ] ?? array() );
		return array(
			'alt'         => (string) ( $own['alt'] ?? get_post_meta( $photo, '_wp_attachment_image_alt', true ) ),
			'caption'     => (string) ( $own['caption'] ?? ( $post->post_excerpt ?? '' ) ),
			'description' => (string) ( $own['text'] ?? ( $post->post_content ?? '' ) ),
			'url'         => (string) wp_get_attachment_image_url( $photo, 'large' ),
		);
	}

	/** @return int[] */
	private static function ids( mixed $list ): array {
		return array_values( array_unique( array_filter( array_map( 'absint', is_array( $list ) ? $list : array() ) ) ) );
	}

	private static function day( mixed $text ): string {
		return is_string( $text ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $text ) ? $text : '';
	}

	/** Whether an option is there for a layout: its rule about the layout, if it has one. */
	private static function for_layout( mixed $rule, string $layout ): bool {
		if ( ! is_array( $rule ) || ! $rule ) {
			return true;
		}
		if ( 'all' === $rule[0] ) {
			foreach ( (array) $rule[1] as $one ) {
				if ( ! self::for_layout( $one, $layout ) ) {
					return false;
				}
			}
			return true;
		}
		if ( 'any' === $rule[0] ) {
			foreach ( (array) $rule[1] as $one ) {
				if ( self::for_layout( $one, $layout ) ) {
					return true;
				}
			}
			return false;
		}
		if ( 'layout' !== $rule[0] ) {
			return true; // another option decides: named in only_when
		}
		$values = (array) $rule[1];
		$not    = isset( $values[0] ) && '!' === substr( (string) $values[0], 0, 1 );
		return $not ? ! in_array( '!' . $layout, $values, true ) : in_array( $layout, $values, true );
	}

	/** The rules about other options than the layout, as words: key is one of these values. */
	private static function others( mixed $rule ): array {
		if ( ! is_array( $rule ) || ! $rule ) {
			return array();
		}
		if ( 'all' === $rule[0] || 'any' === $rule[0] ) {
			$out = array();
			foreach ( (array) $rule[1] as $one ) {
				$out = array_merge( $out, self::others( $one ) );
			}
			return $out;
		}
		if ( 'layout' === $rule[0] || '_' === substr( (string) $rule[0], 0, 1 ) ) {
			return array();
		}
		return array( (string) $rule[0] . ' = ' . implode( ' / ', array_map( 'strval', (array) $rule[1] ) ) );
	}
}
