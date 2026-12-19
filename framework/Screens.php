<?php
/**
 * The layout of an item on the three screens, the same in every Taselo plugin. Its keys: layout (the computer),
 * layout_tablet, layout_phone, and per_screen (the switch "A different layout on each screen").
 *
 * Off (the usual): one layout for every screen, each layout fitting itself to the screen; a plugin that can leave
 * an item out of a screen keeps 'none' there. On: each screen has its own layout, chosen in the panel.
 * An item saved before the switch, with different layouts, has it on: it looks as it did.
 *
 * @package Taselo\Gallery\Framework
 */

namespace Taselo\Gallery\Framework;

defined( 'ABSPATH' ) || exit;

final class Screens {

	public const KEYS = array(
		'computer' => 'layout',
		'tablet'   => 'layout_tablet',
		'phone'    => 'layout_phone',
	);

	/** Whether the screens that show an item have different layouts. */
	public static function differ( array $o ): bool {
		$shown = array();
		foreach ( self::KEYS as $key ) {
			$value = (string) ( $o[ $key ] ?? '' );
			if ( '' !== $value && 'none' !== $value ) {
				$shown[ $value ] = true;
			}
		}
		return count( $shown ) > 1;
	}

	/**
	 * The data of an item as it comes (before Options::resolve): saved before the switch, it keeps its layouts (on
	 * when they differ, off when they are one). A new item, with no layout yet, takes the plugin's defaults.
	 */
	public static function before( array $data ): array {
		if ( ! array_key_exists( 'per_screen', $data ) && array_key_exists( 'layout', $data ) ) {
			$data['per_screen'] = self::differ( $data );
		}
		return $data;
	}

	/**
	 * The layout of each key, as visitors see it.
	 *
	 * @param array<string, mixed> $known The layouts there are, by key.
	 * @param string               $usual The layout when none is known.
	 * @param bool                 $hide  Whether a screen can leave the item out ('none').
	 */
	public static function apply( array $o, array $known, string $usual, bool $hide = false ): array {
		$per = array_key_exists( 'per_screen', $o ) ? (bool) $o['per_screen'] : self::differ( $o );
		$one = $usual;
		foreach ( self::KEYS as $key ) {
			if ( isset( $known[ (string) ( $o[ $key ] ?? '' ) ] ) ) {
				$one = (string) $o[ $key ];
				break;
			}
		}
		foreach ( self::KEYS as $key ) {
			$value = (string) ( $o[ $key ] ?? '' );
			if ( $hide && 'none' === $value ) {
				continue;
			}
			$o[ $key ] = $per && isset( $known[ $value ] ) ? $value : $one;
		}
		$o['per_screen'] = $per;
		return $o;
	}
}
