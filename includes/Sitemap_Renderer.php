<?php
/** The sitemaps of WordPress, with the images of each page. */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class Sitemap_Renderer extends \WP_Sitemaps_Renderer {

	public const KEY = 'taselo_images';

	private const SPACE = 'http://www.google.com/schemas/sitemap-image/1.1';

	/**
	 * @param array<int, array<string, mixed>> $url_list
	 * @return string|false
	 */
	public function get_sitemap_xml( $url_list ) {
		$images = array();
		foreach ( $url_list as $i => $entry ) {
			if ( isset( $entry[ self::KEY ] ) ) {
				$images[ $i ] = $entry[ self::KEY ];
				unset( $url_list[ $i ][ self::KEY ] );
			}
		}
		$xml = parent::get_sitemap_xml( $url_list );
		if ( ! $images || ! is_string( $xml ) ) {
			return $xml;
		}
		$map = simplexml_load_string( $xml );
		if ( false === $map ) {
			return $xml;
		}
		$order = array_keys( $url_list );
		$at    = 0;
		foreach ( $map->url as $url ) {
			foreach ( $images[ $order[ $at ] ?? -1 ] ?? array() as $src ) {
				$url->addChild( 'image:image', null, self::SPACE )->addChild( 'image:loc', esc_xml( $src ), self::SPACE );
			}
			++$at;
		}
		return $map->asXML();
	}
}
