<?php
/**
 * The options of a product (its settings), declared once in config()['options'] and
 * used in three places:
 *
 *  1. block attributes (one per control, no default = "use the collection's setting"),
 *  2. the editor sidebar (generic UI in tsl-block-editor.js),
 *  3. the front end: resolve() merges block settings over collection data over defaults.
 *
 * A control:
 *   [ 'key' => 'columns', 'type' => 'range', 'label' => 'Columns', 'panel' => 'Layout',
 *     'min' => 1, 'max' => 6, 'default' => 3, 'help' => '…', 'show_if' => [ 'layout', [ 'grid' ] ] ]
 * 'show_if' hides an option that would do nothing: [ key, [ values ] ], [ key, [ '!value' ] ] for
 * every other value, or [ 'all' | 'any', [ rules ] ]. Keys that start with _ are facts of the
 * product (how many videos, for example), given by its own scripts.
 * Types: select, segmented (few choices), range, toggle, color, text, url,
 * media (a URL picked from the media library; 'media_types' => [ 'video', 'audio', 'image' ]).
 * 'presets' => [ value => [ other key => value ] ]: choosing that value in a block also
 * sets the other options, unless the block sets them itself.
 * 'nullable' => true: a range may be empty, which means "automatic".
 * 'ui': how a product's own panel draws it, when not by type.
 * 'off_if' => [ value => [ key, [ values ] ] ]: choices that cannot be made while another option has one
 * of those values. 'reset_if' => [ key, [ values ] ]: the same for the whole option, which goes back to its default.
 * 'still_if' => [ key, [ values ] ], with 'still_help': the option stays in the panel, grey, while the rule holds.
 * 'builder' => how the block and the page builders draw an option that has a control of its own in the panel:
 * 'panel' (only there: a button that opens it), 'ticks' (a list of its choices, kept as a,b,c), 'lines' (one on
 * each line, kept as a|b|c).
 * 'label_by' => [ layout => words ]: its name in those layouts (the pages of a Book, the slides of a Presentation).
 * 'part' => words: the option opens a group of the panel, with those words over it as its name.
 * 'nearest' => [ value => other value ]: what a value that is no longer (or not yet) there stands for.
 * 'becomes' => [ value => [ key => value ] ]: what a value of before is now, as choices of this option and of others.
 *
 * @package Taselo\Gallery\Framework
 */

namespace Taselo\Gallery\Framework;

defined( 'ABSPATH' ) || exit;

final class Options {

	/**
	 * @param array<int, array<string, mixed>> $options
	 * @return array<int, array<string, mixed>>
	 */
	public static function normalize( array $options ): array {
		$out = array();
		foreach ( $options as $c ) {
			if ( empty( $c['key'] ) || empty( $c['type'] ) ) {
				continue;
			}
			$out[] = array_replace(
				array(
					'label'   => $c['key'],
					'panel'   => __( 'Settings', 'taselo-gallery' ),
					'default' => null,
					'help'    => '',
					'choices' => array(),
					'min'     => 0,
					'max'     => 100,
					'step'    => 1,
					'unit'    => '',
					'show_if' => null,
					'media_types' => array(),
					'placeholder' => '',
					'presets' => array(),
					'off_if'  => array(),
					'becomes' => array(),
					'reset_if' => null,
					'nullable' => false,
					'ui'      => '',
					'still_if' => null,
					'label_by' => null,
					'builder'  => '',
					'still_help' => '',
					'part'    => '',
				),
				$c
			);
		}
		return $out;
	}

	/**
	 * Block attribute schema (no defaults: an unset attribute means "inherit").
	 *
	 * @param array<int, array<string, mixed>> $options
	 * @return array<string, array<string, string>>
	 */
	public static function attributes( array $options ): array {
		$attrs = array( 'collection' => array( 'type' => 'string' ) );
		foreach ( $options as $c ) {
			$attrs[ $c['key'] ] = array(
				'type' => match ( $c['type'] ) {
					'range'  => 'number',
					'toggle' => 'boolean',
					default  => 'string',
				},
			);
		}
		return $attrs;
	}

	/**
	 * Final display options: block attribute → collection data → control default.
	 *
	 * @param array<int, array<string, mixed>> $options
	 * @param array<string, mixed>             $attrs Block attributes.
	 * @param array<string, mixed>             $data  Collection data (saved, not exported).
	 * @return array<string, mixed>
	 */
	public static function resolve( array $options, array $attrs, array $data ): array {
		foreach ( $options as $c ) {
			if ( $c['becomes'] ) {
				// Another value on this page: the one saved no longer says anything about the other options.
				$data  = '' === (string) ( $attrs[ $c['key'] ] ?? '' ) ? self::become( $c, $data ) : $data;
				$attrs = self::become( $c, $attrs );
			}
		}
		foreach ( $options as $c ) {
			$chosen = $c['presets'] ? (string) ( $attrs[ $c['key'] ] ?? '' ) : '';
			if ( '' !== $chosen && isset( $c['presets'][ $chosen ] ) ) {
				$data = array_replace( $data, $c['presets'][ $chosen ] );
			}
		}
		$out = array();
		foreach ( $options as $c ) {
			$key   = $c['key'];
			$value = $attrs[ $key ] ?? null;
			if ( null === $value || '' === $value ) {
				$value = $data[ $key ] ?? $c['default'];
			}
			$out[ $key ] = self::clean( $c, $value );
		}
		// What does not go with the other choices.
		foreach ( $options as $c ) {
			$key = $c['key'];
			if ( $c['reset_if'] && self::is( $c['reset_if'], $out ) ) {
				$out[ $key ] = self::clean( $c, $c['default'] );
			}
			$rule = is_scalar( $out[ $key ] ) ? $c['off_if'][ (string) $out[ $key ] ] ?? null : null;
			if ( $rule && self::is( $rule, $out ) ) {
				$left        = array_filter( array_keys( (array) $c['choices'] ), static fn( $value ) => ! isset( $c['off_if'][ $value ] ) || ! self::is( $c['off_if'][ $value ], $out ) );
				$out[ $key ] = (string) ( in_array( 'none', $left, true ) ? 'none' : ( reset( $left ) ?: $c['default'] ) );
			}
		}
		return $out;
	}

	/** @param array{0: string, 1: string[]} $rule */
	/** A value of before (becomes), as the choices it is now; what was chosen since stays. */
	public static function become( array $c, array $values ): array {
		$now = is_scalar( $values[ $c['key'] ] ?? null ) ? $c['becomes'][ (string) $values[ $c['key'] ] ] ?? null : null;
		return $now ? array( $c['key'] => $now[ $c['key'] ] ) + $values + $now : $values;
	}

	private static function is( array $rule, array $values ): bool {
		return in_array( (string) ( $values[ $rule[0] ] ?? '' ), $rule[1], true );
	}

	/** @param array<string, mixed> $c */
	private static function clean( array $c, mixed $value ): mixed {
		if ( $c['nullable'] && ( null === $value || '' === $value ) ) {
			return null;
		}
		switch ( $c['type'] ) {
			case 'range':
				$n = is_numeric( $value ) ? (float) $value : (float) $c['default'];
				$n = max( (float) $c['min'], min( (float) $c['max'], $n ) );
				return floor( $n ) === $n ? (int) $n : $n;
			case 'toggle':
				return (bool) $value;
			case 'color':
				return sanitize_hex_color( (string) $value ) ?: (string) $c['default'];
			case 'url':
			case 'media':
				$value = trim( (string) $value );
				return '' === $value ? (string) $c['default'] : (string) esc_url_raw( $value );
			case 'text':
				return sanitize_text_field( (string) $value );
			case 'date':
				$value = (string) $value;
				return preg_match( '~^\d{4}-\d{2}-\d{2}$~', $value ) ? $value : (string) $c['default'];
			default:
				$value = (string) $value;
				if ( ! array_key_exists( $value, (array) $c['choices'] ) ) {
					$value = (string) ( $c['nearest'][ $value ] ?? $value );
				}
				return array_key_exists( $value, (array) $c['choices'] ) ? $value : (string) $c['default'];
		}
	}

	/**
	 * Data for the editor script: options with labels, current defaults, and the
	 * collections to choose from.
	 *
	 * @param array<int, array<string, mixed>> $options
	 * @param array<string, mixed>             $defaults Values used when a block attribute is not set.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_editor( array $options, array $defaults ): array {
		$out = array();
		foreach ( $options as $c ) {
			$choices = array();
			foreach ( (array) $c['choices'] as $value => $label ) {
				$choices[] = array(
					'value' => (string) $value,
					'label' => (string) $label,
				);
			}
			$out[] = array(
				'key'      => $c['key'],
				'type'     => $c['type'],
				'label'    => $c['label'],
				'panel'    => $c['panel'],
				'help'     => $c['help'],
				'choices'  => $choices,
				'min'      => $c['min'],
				'max'      => $c['max'],
				'step'     => $c['step'],
				'unit'     => $c['unit'],
				'inherit'  => $defaults[ $c['key'] ] ?? $c['default'],
				'show_if'  => $c['show_if'],
				'media_types' => $c['media_types'],
				'placeholder' => $c['placeholder'],
				'presets'  => (object) $c['presets'],
				'off_if'   => (object) $c['off_if'],
				'nullable' => $c['nullable'],
				'ui'       => $c['ui'],
			) + ( null !== $c['still_if'] ? array( 'still_if' => $c['still_if'], 'still_help' => $c['still_help'] ) : array() )
				+ ( $c['label_by'] ? array( 'label_by' => (object) $c['label_by'] ) : array() ) // its words in some layouts
				+ ( $c['becomes'] ? array( 'becomes' => $c['becomes'] ) : array() )
				+ ( '' !== $c['builder'] ? array( 'builder' => $c['builder'] ) : array() )
				+ ( '' !== $c['part'] ? array( 'part' => $c['part'] ) : array() ); // the name of the group it opens
		}
		return $out;
	}
}
