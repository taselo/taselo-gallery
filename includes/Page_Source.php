<?php
/**
 * A gallery plugin whose galleries are also made straight in the pages, as blocks that hold their photos.
 *
 * Such a gallery has no number of its own: here it is a sum of what the block holds, so the same block has it also
 * while the page is shown.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- pages with blocks of a plugin that may be off, read while importing.

abstract class Page_Source extends Library_Source {

	/** Where the numbers of the galleries in the pages begin: above those of any post. */
	protected const IN_PAGE = 1000000000000;

	/** How the blocks begin in a page. */
	protected const IN_PAGES = '';

	/** @var array<int, array{post: \WP_Post, block: array<string, mixed>, name: string}>|null */
	private ?array $pages = null;

	/** @return array<int, array<string, mixed>> The galleries in a content, also inside columns and groups. Each has images: its photos. */
	abstract protected static function inside_of( array $blocks ): array;

	/** A number for a gallery made in a page: the same photos shown in another way are another gallery. */
	abstract protected static function sum( array $block ): int;

	/** Whether its photos are looked for each time, and not kept in the block. */
	abstract protected static function is_live( array $block ): bool;

	public function found(): bool {
		return parent::found() || (bool) $this->pages();
	}

	/** A gallery made in a page shows where its block is: who sees the page sees it. */
	public function open( int $id ): bool {
		return $id >= self::IN_PAGE || parent::open( $id );
	}

	/** @return array<string, mixed> The block of a gallery made in a page. */
	protected function in_page( int $id ): array {
		return $this->pages()[ $id ]['block'];
	}

	/** @return array<int, array{post: \WP_Post, block: array<string, mixed>, name: string}> The galleries in the pages that the one who imports may change. */
	private function pages(): array {
		global $wpdb;
		if ( null !== $this->pages ) {
			return $this->pages;
		}
		$this->pages = array();
		$ids         = array_map(
			'intval',
			$wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_status IN ('publish','private','draft','pending','future') AND post_type NOT IN ( %s, 'revision', 'attachment', 'customize_changeset' ) AND post_content LIKE %s ORDER BY post_status = 'publish' DESC, ID",
					static::TYPE,
					'%' . $wpdb->esc_like( static::IN_PAGES ) . '%'
				)
			)
		);
		_prime_post_caches( $ids, false, true );
		foreach ( $ids as $id ) {
			$page = get_post( $id );
			if ( ! $page || ! self::may( (int) $page->post_author, $id ) ) {
				continue;
			}
			$all   = array_values( array_filter( static::inside_of( parse_blocks( (string) $page->post_content ) ), static fn( $b ) => $b['images'] || static::is_live( $b ) ) );
			$title = self::plain( $page->post_title ) ?: sprintf( /* translators: %d: number of a page that has no title. */ __( 'Page %d', 'taselo-gallery' ), $id );
			foreach ( $all as $n => $block ) {
				// The same gallery in two pages comes once. The public page counts first.
				$this->pages[ static::sum( $block ) + ( $block['images'] ? 0 : $id * 100 + $n ) ] ??= array(
					'post'  => $page,
					'block' => $block,
					/* translators: 1: title of a page, 2: number of a gallery in that page. */
					'name'  => count( $all ) > 1 ? sprintf( __( '%1$s, gallery %2$d', 'taselo-gallery' ), $title, $n + 1 ) : $title,
				);
			}
		}
		return $this->pages;
	}

	protected function posts( string $type ): array {
		$posts = parent::posts( $type );
		foreach ( static::TYPE === $type ? array_keys( $this->pages() ) : array() as $id ) {
			$posts[] = $this->as_post( $id );
		}
		return $posts;
	}

	protected function post( int $id, string $type ): ?\WP_Post {
		if ( $id < self::IN_PAGE ) {
			return parent::post( $id, $type );
		}
		return isset( $this->pages()[ $id ] ) ? $this->as_post( $id ) : null;
	}

	/** A gallery in a page, as if it were a post: with the state of its page. */
	private function as_post( int $id ): \WP_Post {
		$one = $this->pages()[ $id ];
		return new \WP_Post(
			(object) array(
				'ID'            => $id,
				'post_title'    => $one['name'],
				'post_status'   => $one['post']->post_status,
				'post_password' => $one['post']->post_password,
				'post_author'   => $one['post']->post_author,
				'post_type'     => static::TYPE,
				'post_name'     => '',
			)
		);
	}
}
