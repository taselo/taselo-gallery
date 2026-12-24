<?php
/**
 * Works out where every photo goes, so a gallery never has an empty gap.
 *
 * The result is plain CSS: each tile gets its edges as calc( X cqi + Y px ), where
 * cqi is 1% of the gallery's width. The layout is exact at any width, needs no
 * JavaScript and does not move while the page loads.
 *
 * A length is a pair [ part of the width, pixels ]: [ 0.5, -6 ] is half the width
 * minus 6 px. Sums and fixed multiples of such pairs stay exact, which is why the
 * number of rows and columns is decided once per screen size and the rest follows.
 *
 * @package Taselo\Gallery
 */

namespace Taselo\Gallery;

defined( 'ABSPATH' ) || exit;

final class Layout {

	/** Screen sizes: the gallery width each one is designed for. They match tsl-gallery.css. */
	public const SIZES = array(
		's'  => 380,
		'm'  => 740,
		'l'  => 1080,
		'xl' => 1500,
	);

	/** The narrowest gallery of each screen size: a text that fits there fits at every width. */
	private const NARROW = array(
		's'  => 280,
		'm'  => 600,
		'l'  => 900,
		'xl' => 1280,
	);

	/** Sizes of the letters of a text tile, from the largest: 1 is 16 px. The spaces match tsl-gallery.css. */
	private const LETTERS = array( 2.0, 1.7, 1.45, 1.25, 1.1, 1.0, 0.92 );
	private const PAD     = 40;
	private const READ    = 620;

	/**
	 * Free places, for a recipe that asks for them (free), on phones and on wider screens: each photo's side (1 the end,
	 * 0 the start), how far from it and how wide, in parts of the width. They come again from the first, the other way round.
	 */
	private const FREE = array(
		's' => array( array( 1, 0.0, 0.8 ), array( 0, 0.0, 0.54 ), array( 1, 0.05, 0.6 ), array( 0, 0.06, 0.8 ) ),
		'm' => array( array( 1, 0.05, 0.5 ), array( 0, 0.0, 0.46 ), array( 1, 0.0, 0.36 ), array( 0, 0.12, 0.44 ), array( 1, 0.12, 0.42 ) ),
	);

	/** Longest row considered, so long galleries stay quick to lay out. */
	private const MAX_ROW = 12;

	/** Rows lower than these are for many small photos: they hold more of them, and narrower ones. */
	private const LOW_ROW = array(
		's'  => 80,
		'm'  => 80,
		'l'  => 120,
		'xl' => 138,
	);

	/**
	 * Tiles for every screen size.
	 *
	 * @param array<string,mixed> $plan   The layout's recipe (its layout.php: recipe): place grid, columns, rows or free
	 *                                    (overlap: the option that says how much its photos cover one another); lead,
	 *                                    the first photos larger (three: one large and two beside it; one: across the
	 *                                    full width), by screen size; pattern, sizes the photos take in turn in a grid.
	 * @param float[]             $ratios Width divided by height, one per photo.
	 * @param array<string,mixed> $opts   columns, columns_tablet, columns_mobile, gap, gap_mobile, row_height, row_height_mobile, ratio.
	 * @param string[]            $asked  Size of each photo: wide, tall, big or nothing. For grid and masonry.
	 * @param array<int, ?array>  $words  For the tiles that are a text, the room it needs: see words().
	 * @return array<string, array{height: float[], tiles: array<int, array<string, float[]>>, k?: array<int, float>}>
	 */
	public static function build( array $plan, array $ratios, array $opts, array $asked = array(), array $words = array() ): array {
		$plan += array( 'place' => 'rows', 'lead' => array(), 'pattern' => array() );
		$asked  = array_values( $asked );
		$words  = array_filter( array_values( $words ) );
		$ratios = array_map( static fn( $r ) => max( 0.5, min( 3.0, (float) $r ) ), array_values( $ratios ) );
		$out    = array();
		if ( $plan['pattern'] ) {
			// Sizes in turn, as the Bento: its cells need a shape, so "original" is square.
			$asked = self::pattern( $ratios, $asked, (array) $plan['pattern'] );
			$opts  = array( 'ratio' => 'original' === $opts['ratio'] ? '1' : $opts['ratio'] ) + $opts;
		}
		foreach ( self::SIZES as $size => $width ) {
			$columns      = (int) ( 's' === $size ? $opts['columns_mobile'] : ( 'm' === $size ? $opts['columns_tablet'] : $opts['columns'] ) );
			$out[ $size ] = $words
				? self::with_words( $plan, $ratios, $size, $width, max( 1, $columns ), $opts, $asked, $words )
				: self::size( $plan, $ratios, $size, $width, max( 1, $columns ), $opts, $asked );
		}
		return $out;
	}

	/**
	 * The room a text needs, whatever the font: more than most fonts take.
	 *
	 * @return float[] Area of the words, height of what does not depend on the width, longest word, height of the button.
	 */
	public static function words( string $title, string $text, string $button ): array {
		$em   = static function ( string $s ): float {
			$all  = (int) preg_match_all( '/./u', $s );
			$full = (int) preg_match_all( '/[\x{1100}-\x{11FF}\x{2E80}-\x{A4CF}\x{AC00}-\x{D7AF}\x{F900}-\x{FAFF}\x{FF00}-\x{FF60}\x{1F000}-\x{1FAFF}]/u', $s );
			$wide = (int) preg_match_all( '/[\p{Lu}mw@%]/u', $s );
			return 1.04 * $full + 0.72 * $wide + 0.53 * ( $all - $full - $wide );
		};
		$long = static fn( string $s ): float => $s ? max( array_map( $em, (array) preg_split( '/[\s\x{2E80}-\x{A4CF}\x{AC00}-\x{D7AF}]+/u', $s ) ) ) : 0.0;
		$area = 0.0;
		$flat = 0.0;
		$word = 0.0;
		if ( '' !== $title ) {
			$area += $em( $title ) * 20.8 * 1.07 * 25 * 1.1;
			$flat += 25;
			$word  = $long( $title ) * 20.8 * 1.07;
		}
		if ( '' !== $text ) {
			foreach ( explode( "\n", $text ) as $line ) {
				$area += $em( $line ) * 16 * 23.2 * 1.1;
				$flat += 23.2;
			}
			$flat += '' !== $title ? 8 : 0;
			$word  = max( $word, $long( $text ) * 16 );
		}
		if ( '' !== $button ) {
			$area += $em( $button ) * 16 * 1.07 * 22;
			$flat += 16;
			$word  = max( $word, $long( $button ) * 16 * 1.07 + 46 );
		}
		return array( round( $area ), round( $flat ), round( min( 230, $word ) ), '' !== $button ? 46.0 : 0.0 );
	}

	/** The space between the items on a screen of this size: the phone's, the tablet's, or the computer's, the first one set. */
	public static function gap_of( array $opts, string $size ): float {
		$chain = array( 's' => array( 'gap_mobile', 'gap_tablet', 'gap' ), 'm' => array( 'gap_tablet', 'gap' ) )[ $size ] ?? array( 'gap' );
		foreach ( $chain as $key ) {
			if ( isset( $opts[ $key ] ) ) {
				return (float) $opts[ $key ];
			}
		}
		return 0.0;
	}

	/** The height of a row on a screen of this size: the one set for phones or tablets, or the computer's made smaller or larger. */
	public static function row_of( array $opts, string $size ): float {
		$own = array( 's' => 'row_height_mobile', 'm' => 'row_height_tablet' )[ $size ] ?? '';
		if ( '' !== $own && isset( $opts[ $own ] ) ) {
			return (float) $opts[ $own ];
		}
		return (float) $opts['row_height'] * array( 's' => 0.68, 'm' => 0.85, 'l' => 1, 'xl' => 1.15 )[ $size ];
	}

	/**
	 * Where tiles flow, how many columns a text takes on a phone, a tablet and a computer: with
	 * one column, a long text would be much higher than the photos next to it.
	 *
	 * @param float[] $words
	 * @return array{s: int, m: int, l: int}
	 */
	public static function spans( array $words, array $opts ): array {
		$out = array();
		foreach ( array( 's' => $opts['columns_mobile'], 'm' => $opts['columns_tablet'], 'l' => $opts['columns'] ) as $size => $columns ) {
			$columns = max( 1, (int) $columns );
			$gap     = self::gap_of( $opts, $size );
			$cell    = max( 1, ( self::NARROW[ $size ] - $gap * ( $columns - 1 ) ) / $columns );
			$n       = 1;
			while ( $n < $columns && self::need( $words, $n * $cell + ( $n - 1 ) * $gap, 1.0 ) > max( 180, 1.25 * $cell ) ) {
				++$n;
			}
			$out[ $size ] = $n;
		}
		return $out;
	}

	/** How high a tile this wide must be for its text, with letters of this size. */
	private static function need( array $words, float $wide, float $k, bool $strict = true ): float {
		$in = $wide - self::PAD;
		if ( $in < 60 || ( $strict && $in < $words[2] * $k ) ) {
			return INF;
		}
		return self::PAD + $words[3] + $k * $words[1] + $k * $k * $words[0] / min( $in, self::READ * $k );
	}

	/**
	 * Photos and texts. A text is a tile like the others where it fits with letters of a good
	 * size: where the tile would be too small, it grows or changes its shape. A text that no
	 * tile can hold goes from side to side, as high as it needs, between the photos before and
	 * those after it. Nothing is cut, and there are no gaps.
	 *
	 * @param array<int, float[]> $words
	 * @return array{height: float[], tiles: array<int, array<string, float[]>>, k: array<int, float>}
	 */
	private static function with_words( array $plan, array $ratios, string $size, int $width, int $columns, array $opts, array $asked, array $words ): array {
		$low   = self::NARROW[ $size ];
		$least = self::LETTERS[ count( self::LETTERS ) - 1 ];
		$gap   = self::gap_of( $opts, $size );
		$row   = self::row_of( $opts, $size ) * $low / $width;
		$free  = 'columns' === $plan['place'] || ( 'grid' === $plan['place'] && 'original' === $opts['ratio'] );
		if ( 'free' === $plan['place'] ) {
			$free    = true;
			$columns = 2;
		}
		$cell  = ( $low - $gap * ( $columns - 1 ) ) / $columns;
		$band  = array();
		$tries = array();
		for ( $i = 0; $i < count( $ratios ); $i++ ) {
			$asked[ $i ] = (string) ( $asked[ $i ] ?? '' );
		}
		foreach ( $words as $i => $one ) {
			$tries[ $i ] = 0;
			if ( $free ) {
				$wide = $columns > 1 && self::is_wide( $asked[ $i ] );
				if ( ! $wide && $columns > 1 && self::need( $one, $cell, $least ) > 1.8 * $cell ) {
					$wide        = true;
					$asked[ $i ] = 'wide';
				}
				$w            = $wide ? 2 * $cell + $gap : $cell;
				$h            = min( self::need( $one, $w, 1.0 ), 2 * $w );
				$ratios[ $i ] = max( 0.5, min( 1.6, $w / ( $h * 1.04 ) ) );
			} elseif ( 'grid' === $plan['place'] ) {
				$h   = $cell / self::shape( (string) $opts['ratio'] );
				$min = self::span( $asked[ $i ], $columns );
				$fit = false;
				foreach ( $columns > 1 ? array( '', 'wide', 'tall', 'big' ) : array( '', 'tall' ) as $try ) {
					[ $sw, $sh ] = self::span( $try, $columns );
					if ( $sw >= $min[0] && $sh >= $min[1] && self::need( $one, $sw * $cell + ( $sw - 1 ) * $gap, $least ) <= $sh * $h + ( $sh - 1 ) * $gap ) {
						// Grown across the whole width and taller than one row (on a phone, 2 × 2): a band as tall as its words is better.
						$fit = ! ( $sw === $columns && $sh > 1 && $sw * $sh > $min[0] * $min[1] );
						if ( $fit ) {
							$asked[ $i ] = $try;
						}
						break;
					}
				}
				if ( ! $fit ) {
					$band[ $i ] = true;
				}
			} else {
				$ratios[ $i ] = 3.0;
				foreach ( array( 0.75, 1.0, 1.25, 1.5, 1.8, 2.1, 2.5 ) as $r ) {
					if ( self::need( $one, $r * $row, 0.92 ) <= $row * 0.95 ) {
						$ratios[ $i ] = $r;
						break;
					}
				}
			}
		}
		$out = array();
		for ( $again = true; $again; ) {
			$again = false;
			$out   = self::parts( $plan, $ratios, $size, $width, $columns, $opts, $asked, $words, $band, $gap );
			foreach ( $words as $i => $one ) {
				$t = $out['tiles'][ $i ];
				if ( isset( $band[ $i ] ) || self::need( $one, $t['w'][0] * $low + $t['w'][1], $least ) <= $t['h'][0] * $low + $t['h'][1] ) {
					continue;
				}
				$again = true;
				if ( ++$tries[ $i ] > 3 || ( ! $free && 'grid' === $plan['place'] ) ) {
					$band[ $i ] = true;
				} else {
					$ratios[ $i ] = $free ? max( 0.5, $ratios[ $i ] * 0.82 ) : min( 3.0, $ratios[ $i ] * 1.2 );
				}
			}
		}
		$out['k'] = array();
		foreach ( $words as $i => $one ) {
			$t              = $out['tiles'][ $i ];
			$out['k'][ $i ] = 1.0;
			foreach ( isset( $band[ $i ] ) ? array() : self::LETTERS as $k ) {
				if ( self::need( $one, $t['w'][0] * $low + $t['w'][1], $k ) <= $t['h'][0] * $low + $t['h'][1] ) {
					$out['k'][ $i ] = $k;
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * The tiles between one text from side to side and the next, each part filled by itself.
	 *
	 * @param array<int, float[]> $words
	 * @param array<int, bool>    $band  Texts from side to side.
	 * @return array{height: float[], tiles: array<int, array<string, float[]>>}
	 */
	private static function parts( array $plan, array $ratios, string $size, int $width, int $columns, array $opts, array $asked, array $words, array $band, float $gap ): array {
		$count = count( $ratios );
		$tiles = array();
		$y     = array( 0.0, 0.0 );
		$from  = 0;
		$first = true;
		for ( $i = 0; $i <= $count; $i++ ) {
			if ( $i < $count && ! isset( $band[ $i ] ) ) {
				continue;
			}
			if ( $i > $from ) {
				$list = array_slice( $ratios, $from, $i - $from );
				// Alone between two texts, a photo is not higher than it is wide.
				$list = 1 === count( $list ) && $columns > 1 && $band ? array( max( 1.2, $list[0] ) ) : $list;
				$part = self::size( $first ? $plan : array( 'lead' => array() ) + $plan, $list, $size, $width, $columns, $opts, array_slice( $asked, $from, $i - $from ) ); // the larger first photos only at the very start
				$y    = $tiles ? self::add( $y, array( 0, $gap ) ) : $y;
				foreach ( $part['tiles'] as $t ) {
					$t['y']  = self::add( $t['y'], $y );
					$tiles[] = $t;
				}
				$y     = self::add( $y, $part['height'] );
				$first = false;
			}
			if ( $i < $count ) {
				$y       = $tiles ? self::add( $y, array( 0, $gap ) ) : $y;
				$h       = array( 0.0, (float) max( 120, ceil( self::need( $words[ $i ], self::NARROW[ $size ], 1.0, false ) ) ) );
				$tiles[] = self::tile( array( 0.0, 0.0 ), $y, array( 1.0, 0.0 ), $h );
				$y       = self::add( $y, $h );
			}
			$from = $i + 1;
		}
		return array( 'height' => $y, 'tiles' => $tiles );
	}

	/** @return array{height: float[], tiles: array<int, array<string, float[]>>} */
	private static function size( array $plan, array $ratios, string $size, int $width, int $columns, array $opts, array $asked ): array {
		$gap   = self::gap_of( $opts, $size );
		$row   = self::row_of( $opts, $size );
		$count = count( $ratios );
		$tiles = array();

		if ( ! $count ) {
			return array( 'height' => array( 0, 0 ), 'tiles' => array() );
		}
		if ( 'free' === $plan['place'] ) {
			return self::free( $ratios, $size, (string) ( $opts[ $plan['overlap'] ?? '' ] ?? 'little' ) );
		}
		if ( 'columns' === $plan['place'] || ( 'grid' === $plan['place'] && 'original' === $opts['ratio'] ) ) {
			$wide = array();
			foreach ( $ratios as $i => $r ) {
				$wide[] = self::is_wide( (string) ( $asked[ $i ] ?? '' ) );
			}
			return ( $columns > 1 && $count > 1 && in_array( true, $wide, true ) ? self::lanes( $ratios, $wide, $columns, $width, $gap ) : null )
				?? self::masonry( $ratios, $columns, $width, $gap );
		}
		if ( 'grid' === $plan['place'] ) {
			$spans = array();
			$sized = false;
			foreach ( $ratios as $i => $r ) {
				$spans[] = self::span( (string) ( $asked[ $i ] ?? '' ), $columns );
				$sized   = $sized || array( 1, 1 ) !== $spans[ $i ];
			}
			return $sized && $count > 1 ? self::mosaic( $spans, $columns, self::shape( (string) $opts['ratio'] ), $gap ) : self::grid( $count, $columns, self::shape( (string) $opts['ratio'] ), $gap );
		}

		// Softer proportions next to a large photo, so the rows below stay even.
		$soft = array_map( static fn( $r ) => max( 0.75, min( 1.9, $r ) ), $ratios );
		$y    = array( 0.0, 0.0 );
		$rest = 0;

		$three = (array) ( $plan['lead']['three'] ?? array() );
		$one   = (array) ( $plan['lead']['one'] ?? array() );
		if ( isset( $three[ $size ] ) && $count >= 3 ) {
			// One large photo with two beside it.
			$h     = array( (float) $three[ $size ], 0.0 );
			$left  = array( 0.6, -0.6 * $gap );
			$right = array( 0.4, -0.4 * $gap );
			$half  = array( $h[0] / 2, -$gap / 2 );
			$x     = self::add( $left, array( 0, $gap ) );
			$tiles = array(
				self::tile( array( 0, 0 ), array( 0, 0 ), $left, $h ),
				self::tile( $x, array( 0, 0 ), $right, $half ),
				self::tile( $x, self::add( $half, array( 0, $gap ) ), $right, $half ),
			);
			$rest  = 3;
			$y     = $h;
		} elseif ( isset( $one[ $size ] ) && ( ! isset( $three[ $size ] ) || 1 === $count ) ) {
			// The first photo across the full width.
			$h     = array( (float) $one[ $size ], 0.0 );
			$tiles = array( self::tile( array( 0, 0 ), array( 0, 0 ), array( 1, 0 ), $h ) );
			$rest  = 1;
			$y     = $h;
		}

		if ( $rest < $count ) {
			if ( $rest ) {
				$y = self::add( $y, array( 0, $gap ) );
			}
			$y = self::rows( array_slice( $rest ? $soft : $ratios, $rest ), $width, $gap, $row, $y, $tiles );
		}
		return array( 'height' => $y, 'tiles' => $tiles );
	}

	/**
	 * Photos in their own shape, of different sizes, laid by hand: each goes to its place across, and as high as the
	 * photos already there let it. One that stands beside another begins part of the way down it; one under another
	 * covers its edge a little (overlap: none, little, lot).
	 *
	 * @param float[] $ratios
	 * @return array{height: float[], tiles: array<int, array<string, float[]>>}
	 */
	private static function free( array $ratios, string $size, string $overlap ): array {
		$places = self::FREE[ 's' === $size ? 's' : 'm' ];
		$cover  = array( 'none' => -0.03, 'lot' => 0.24 )[ $overlap ] ?? 0.12;
		$space  = 'none' === $overlap ? 0.025 : 0.0;
		$count  = count( $ratios );
		$boxes  = array();
		$tall   = 0.0;
		$high   = static function ( float $x, float $w, float $h, array $boxes ) use ( $overlap, $cover, $space ): float {
			$y = 0.0;
			foreach ( array_slice( $boxes, -6 ) as [ $bx, $by, $bw, $bh ] ) {
				$both = min( $x + $w, $bx + $bw ) - max( $x, $bx );
				if ( $both <= -$space ) {
					$y = max( $y, $by + 0.18 * $bh ); // beside it: never above it
				} elseif ( 'none' !== $overlap && $both < 0.3 * min( $w, $bw ) ) {
					$y = max( $y, $by + ( 'lot' === $overlap ? 0.42 : 0.55 ) * $bh ); // over its corner
				} else {
					$y = max( $y, $by + $bh - $cover * min( $h, $bh ) );
				}
			}
			return $y;
		};
		foreach ( array_values( $ratios ) as $i => $r ) {
			[ $end, $from, $w ] = $places[ $i % count( $places ) ];
			$end = (int) floor( $i / count( $places ) ) % 2 ? 1 - $end : $end;
			// A tall photo is narrower and a wide one wider, so none is much larger than the others.
			$w = 1 === $count ? min( 0.8, 0.62 * sqrt( $r ) ) : min( 1 - $from, $w * max( 0.76, min( 1.24, sqrt( $r / 1.2 ) ) ) );
			$x = 1 === $count ? ( 1 - $w ) / 2 : ( $end ? 1 - $from - $w : $from );
			$h = $w / $r;
			$y = $high( $x, $w, $h, $boxes );
			// The other side is much emptier: there, so no side stays empty for long.
			if ( $count > 1 && $high( 1 - $x - $w, $w, $h, $boxes ) < $y - 0.12 ) {
				$x = 1 - $x - $w;
				$y = $high( $x, $w, $h, $boxes );
			}
			// Two photos cover one another or stand clearly apart: never a thin line between them.
			foreach ( 'none' === $overlap ? array() : array_slice( $boxes, -6 ) as [ $bx, $by, $bw, $bh ] ) {
				$both = min( $x + $w, $bx + $bw ) - max( $x, $bx );
				if ( abs( $both ) < 0.025 && $y < $by + $bh && $y + $h > $by ) {
					$x += $bx < $x ? 0.025 + $both : 0;
					$w -= 0.025 + $both;
					$h  = $w / $r;
				}
			}
			foreach ( 'none' === $overlap ? array() : array_slice( $boxes, -6 ) as [ $bx, $by, $bw, $bh ] ) {
				if ( min( $x + $w, $bx + $bw ) > max( $x, $bx ) && abs( $y - $by - $bh ) < 0.02 ) {
					$y = $by + $bh + 0.025;
				}
			}
			$boxes[] = array( $x, $y, $w, $h );
			$tall    = max( $tall, $y + $h );
		}
		return array(
			'height' => array( $tall, 0.0 ),
			'tiles'  => array_map( static fn( $b ) => self::tile( array( $b[0], 0.0 ), array( $b[1], 0.0 ), array( $b[2], 0.0 ), array( $b[3], 0.0 ) ), $boxes ),
		);
	}

	/**
	 * Rows filled edge to edge, split where their heights come out most even.
	 *
	 * @return float[] Where the last row ends.
	 */
	private static function rows( array $ratios, int $width, float $gap, float $target, array $y, array &$tiles ): array {
		$count = count( $ratios );
		$sum   = array( 0.0 );
		foreach ( $ratios as $i => $r ) {
			$sum[ $i + 1 ] = $sum[ $i ] + $r;
		}
		$small  = $target / self::LOW_ROW[ (string) array_search( $width, self::SIZES, true ) ];
		$most   = $small < 1 ? 40 : self::MAX_ROW;
		$narrow = $small < 1 ? max( 0.0, 80 * ( 1.4 * $small - 0.4 ) ) : 80;
		$cost   = array( 0.0 );
		$from   = array( 0 );
		for ( $j = 1; $j <= $count; $j++ ) {
			$cost[ $j ] = INF;
			for ( $i = max( 0, $j - $most ); $i < $j; $i++ ) {
				$h = max( 1.0, ( $width - $gap * ( $j - $i - 1 ) ) / ( $sum[ $j ] - $sum[ $i ] ) );
				// A photo narrower than a finger is not a photo any more (80 here is about 60 on a phone, inside a frame): such a row is the last choice.
				$c = $cost[ $i ] + log( $h / $target ) ** 2 + ( $h * min( array_slice( $ratios, $i, $j - $i ) ) < $narrow ? 4 : 0 );
				if ( $c < $cost[ $j ] - 1e-9 ) { // A tie is a tie in every language.
					$cost[ $j ] = $c;
					$from[ $j ] = $i;
				}
			}
		}
		$breaks = array();
		for ( $j = $count; $j > 0; $j = $from[ $j ] ) {
			array_unshift( $breaks, array( $from[ $j ], $j ) );
		}
		foreach ( $breaks as $n => [ $i, $j ] ) {
			$total = $sum[ $j ] - $sum[ $i ];
			$gaps  = $gap * ( $j - $i - 1 );
			$h     = array( 1 / $total, -$gaps / $total );
			// A lone photo would become huge: keep its row within reason, the focal point decides what stays.
			$limit = $target * 1.9;
			if ( ( $width - $gaps ) / $total > $limit ) {
				$h = array( $limit / $width, 0.0 );
			}
			if ( $n ) {
				$y = self::add( $y, array( 0, $gap ) );
			}
			$x = array( 0.0, 0.0 );
			for ( $k = $i; $k < $j; $k++ ) {
				$part    = $ratios[ $k ] / $total;
				$w       = array( $part, -$gaps * $part );
				$tiles[] = self::tile( $x, $y, $w, $h );
				$x       = self::add( $x, $w, array( 0, $gap ) );
			}
			$y = self::add( $y, $h );
		}
		return $y;
	}

	/**
	 * Equal tiles. When the photos do not fill every row, some tiles become two
	 * columns wide, one per row and alternating sides, so nothing is left empty.
	 *
	 * @return array{height: float[], tiles: array<int, array<string, float[]>>}
	 */
	private static function grid( int $count, int $columns, float $ratio, float $gap ): array {
		$columns = min( $columns, $count );
		$rows    = (int) ceil( $count / $columns );
		$holes   = $rows * $columns - $count;
		$tiles   = array();
		$y       = array( 0.0, 0.0 );

		for ( $r = 0; $r < $rows; $r++ ) {
			if ( $r ) {
				$y = self::add( $y, array( 0, $gap ) );
			}
			if ( $holes <= $rows ) {
				$spans = array_fill( 0, $columns, 1 );
				if ( $r < $holes ) {
					array_pop( $spans );
					$spans[ $r % 2 ? count( $spans ) - 1 : 0 ] = $columns > 1 ? 2 : 1;
				}
			} else {
				// Too few photos for that: share them out, the same number (or one more) in each row.
				$spans = array_fill( 0, intdiv( $count, $rows ) + ( $r < $count % $rows ? 1 : 0 ), 1 );
			}
			$cols = array_sum( $spans );
			$w    = array( 1 / $cols, -$gap * ( $cols - 1 ) / $cols );
			$tall = 1 === $cols && $columns > 1 ? max( 1.6, $ratio ) : ( 1 === $count ? max( 1.5, $ratio ) : $ratio );
			$h    = self::times( $w, 1 / $tall );
			$x    = array( 0.0, 0.0 );
			foreach ( $spans as $span ) {
				$wide    = self::add( self::times( $w, $span ), array( 0, $gap * ( $span - 1 ) ) );
				$tiles[] = self::tile( $x, $y, $wide, $h );
				$x       = self::add( $x, $wide, array( 0, $gap ) );
			}
			$y = self::add( $y, $h );
		}
		return array( 'height' => $y, 'tiles' => $tiles );
	}

	/** Columns and rows of one photo. Never wider than the columns there are. */
	private static function span( string $asked, int $columns ): array {
		if ( 'tall' === $asked ) {
			return array( 1, 2 );
		}
		// Columns × rows, up to 3 × 3, chosen by dragging a corner in the panel: never wider than the columns.
		if ( preg_match( '/^([1-3])x([1-3])$/', $asked, $m ) ) {
			return array( max( 1, min( (int) $m[1], $columns ) ), (int) $m[2] );
		}
		// Big with two columns would be a square as wide as the gallery, as tall as the screen: it is wide instead.
		if ( 'big' === $asked ) {
			return $columns > 2 ? array( 2, 2 ) : ( $columns > 1 ? array( 2, 1 ) : array( 1, 1 ) );
		}
		return $columns > 1 && 'wide' === $asked ? array( 2, 1 ) : array( 1, 1 );
	}

	/** A size that is wider than one column (the layouts that only know "wide" read it so). */
	public static function is_wide( string $asked ): bool {
		return in_array( $asked, array( 'wide', 'big' ), true ) || ( (bool) preg_match( '/^([2-3])x[1-3]$/', $asked ) );
	}

	/** The sizes a pattern gives, in turn, to each photo that has none of its own (the Bento's: 14 photos, then again). */

	/**
	 * A wide place never goes to a tall photo, nor a tall one to a wide photo: they need the same cells.
	 *
	 * @param float[]  $ratios
	 * @param string[] $asked
	 * @return string[]
	 */
	private static function pattern( array $ratios, array $asked, array $pattern ): array {
		$out = array();
		foreach ( $ratios as $i => $r ) {
			$own       = (string) ( $asked[ $i ] ?? '' );
			$size      = '' !== $own ? $own : (string) $pattern[ $i % count( $pattern ) ];
			$out[ $i ] = '' !== $own ? $own : ( 'wide' === $size && $r < 0.85 ? 'tall' : ( 'tall' === $size && $r > 1.35 ? 'wide' : $size ) );
		}
		return $out;
	}

	/**
	 * A grid with photos of different sizes: full-width bands of one or two rows, one after
	 * the other, each filled exactly. Where the photos of a band are too few, one of them grows
	 * or the band has fewer, wider columns. The order stays.
	 *
	 * @param array<int, int[]> $spans Columns and rows of each photo.
	 * @return array{height: float[], tiles: array<int, array<string, float[]>>}
	 */
	private static function mosaic( array $spans, int $columns, float $ratio, float $gap ): array {
		$count = count( $spans );
		$cost  = array( 0.0 );
		$from  = array( 0 );
		$bands = array( array() );
		// All of them in one row, at most.
		$columns = min( $columns, (int) array_sum( array_column( $spans, 0 ) ) );
		// A band is as deep as its tallest photo: two rows, or three with a photo of three rows.
		$deep = max( 2, (int) max( array_column( $spans, 1 ) ) );
		for ( $j = 1; $j <= $count; $j++ ) {
			$cost[ $j ] = INF;
			$cells      = 0;
			$rows       = 1;
			for ( $i = $j - 1; $i >= 0; $i-- ) {
				$cells += $spans[ $i ][0] * $spans[ $i ][1];
				$rows   = max( $rows, $spans[ $i ][1] );
				if ( $cells > $deep * $columns ) {
					break;
				}
				if ( $cells > $rows * $columns || $cost[ $i ] >= $cost[ $j ] - 1e-9 ) {
					continue;
				}
				$band = self::band( array_slice( $spans, $i, $j - $i ), $cells, $columns, $rows, $i );
				if ( $band && $cost[ $i ] + $band['cost'] < $cost[ $j ] - 1e-9 ) {
					$cost[ $j ]  = $cost[ $i ] + $band['cost'];
					$from[ $j ]  = $i;
					$bands[ $j ] = $band + array( 'rows' => $rows );
				}
			}
		}
		$list = array();
		for ( $j = $count; $j > 0; $j = $from[ $j ] ) {
			array_unshift( $list, $bands[ $j ] );
		}
		$tiles = array();
		$y     = array( 0.0, 0.0 );
		foreach ( $list as $n => $band ) {
			if ( $n ) {
				$y = self::add( $y, array( 0, $gap ) );
			}
			$k = $band['columns'];
			$w = array( 1 / $k, -$gap * ( $k - 1 ) / $k );
			// Wider columns are higher too, but never enormous.
			$h = self::times( array( 1 / $columns, -$gap * ( $columns - 1 ) / $columns ), min( $columns / $k, 1.6 ) / $ratio );
			foreach ( $band['tiles'] as [ $tx, $ty, $tw, $th ] ) {
				$tiles[] = self::tile(
					self::times( self::add( $w, array( 0, $gap ) ), $tx ),
					self::add( $y, self::times( self::add( $h, array( 0, $gap ) ), $ty ) ),
					self::add( self::times( $w, $tw ), array( 0, $gap * ( $tw - 1 ) ) ),
					self::add( self::times( $h, $th ), array( 0, $gap * ( $th - 1 ) ) )
				);
			}
			$y = self::add( $y, self::times( $h, $band['rows'] ), array( 0, $gap * ( $band['rows'] - 1 ) ) );
		}
		return array( 'height' => $y, 'tiles' => $tiles );
	}

	/**
	 * The best way to fill one band with these photos, in this order, or null.
	 *
	 * @param array<int, int[]> $list  Columns and rows of each photo.
	 * @param int               $cells Their cells, all together.
	 * @param int               $at    Where the list begins: which side grows first changes from band to band.
	 * @return array{columns: int, cost: float, tiles: array<int, int[]>}|null
	 */
	private static function band( array $list, int $cells, int $columns, int $rows, int $at ): ?array {
		$order = array_keys( $list );
		if ( 0 === $at % 2 ) {
			$order = array_reverse( $order );
		}
		$best = null;
		$last = min( $columns, (int) ceil( $cells / $rows ) + ( 1 === $rows ? $columns : 1 ) );
		for ( $k = (int) ceil( $cells / $rows ); $k <= $last; $k++ ) {
			$miss = $rows * $k - $cells;
			$cost = log( $columns / $k ) ** 2 + 0.12 * $miss;
			// One photo alone in a band of two rows, in wider columns, would be higher than a window.
			if ( 1 === count( $list ) && $rows > 1 && $k < $columns ) {
				$cost += 0.6;
			}
			if ( $best && $cost >= $best['cost'] - 1e-9 ) {
				continue;
			}
			foreach ( self::grown( $list, $order, $miss, $rows ) as $try ) {
				$tiles = self::pack( $try, $k, $rows );
				if ( $tiles ) {
					$best = array(
						'columns' => $k,
						'cost'    => $cost,
						'tiles'   => $tiles,
					);
					break;
				}
			}
		}
		return $best;
	}

	/**
	 * Ways to fill the missing cells by making some photos larger.
	 *
	 * @param array<int, int[]> $list
	 * @param int[]             $order Which photos grow first.
	 * @return array<int, array<int, int[]>>
	 */
	private static function grown( array $list, array $order, int $miss, int $rows ): array {
		if ( ! $miss ) {
			return array( $list );
		}
		$small = array_values( array_filter( $order, static fn( $i ) => array( 1, 1 ) === $list[ $i ] ) );
		if ( 1 === $rows ) {
			return $miss > count( $small ) ? array() : array( array_replace( $list, array_fill_keys( array_slice( $small, 0, $miss ), array( 2, 1 ) ) ) );
		}
		$out = array();
		if ( 1 === $miss ) {
			foreach ( $small as $i ) {
				$out[] = array_replace( $list, array( $i => array( 2, 1 ) ) );
				$out[] = array_replace( $list, array( $i => array( 1, 2 ) ) );
			}
		} elseif ( 2 === $miss ) {
			foreach ( $order as $i ) {
				if ( 3 === array_sum( $list[ $i ] ) ) {
					$out[] = array_replace( $list, array( $i => array( 2, 2 ) ) );
				}
			}
			for ( $n = 1; $n < count( $small ); $n++ ) {
				$out[] = array_replace( $list, array_fill_keys( array( $small[ $n - 1 ], $small[ $n ] ), array( 2, 1 ) ) );
				$out[] = array_replace( $list, array_fill_keys( array( $small[ $n - 1 ], $small[ $n ] ), array( 1, 2 ) ) );
			}
		}
		return $out;
	}

	/**
	 * Puts the photos of one band in place: across, else down, else the largest first.
	 *
	 * @param array<int, int[]> $list
	 * @return array<int, int[]>|null Column, row, columns and rows of each photo.
	 */
	private static function pack( array $list, int $columns, int $rows ): ?array {
		foreach ( array( 'across', 'down', 'large' ) as $way ) {
			$order = array_keys( $list );
			if ( 'large' === $way ) {
				usort( $order, static fn( $a, $b ) => ( $list[ $b ][1] * 2 + $list[ $b ][0] ) <=> ( $list[ $a ][1] * 2 + $list[ $a ][0] ) ?: $a <=> $b );
			}
			$used = array();
			$out  = array();
			foreach ( $order as $i ) {
				[ $w, $h ] = $list[ $i ];
				for ( $n = 0; $n < $columns * $rows; $n++ ) {
					$x = 'down' === $way ? intdiv( $n, $rows ) : $n % $columns;
					$y = 'down' === $way ? $n % $rows : intdiv( $n, $columns );
					if ( $x + $w > $columns || $y + $h > $rows ) {
						continue;
					}
					$cells = array();
					for ( $c = 0; $c < $w * $h; $c++ ) {
						$cells[] = ( $y + intdiv( $c, $w ) ) * $columns + $x + $c % $w;
					}
					foreach ( $cells as $c ) {
						if ( isset( $used[ $c ] ) ) {
							continue 2;
						}
					}
					foreach ( $cells as $c ) {
						$used[ $c ] = true;
					}
					$out[ $i ] = array( $x, $y, $w, $h );
					break;
				}
				if ( ! isset( $out[ $i ] ) ) {
					continue 2;
				}
			}
			ksort( $out );
			return $out;
		}
		return null;
	}

	/**
	 * Masonry where some photos are two columns wide. Columns go two by two: a wide photo takes
	 * both, and what is above it ends at the same height. Of a few ways, the one that changes the
	 * shape of the photos the least: with too many wide photos, some stay as the others.
	 *
	 * @param bool[] $wide
	 * @return array{height: float[], tiles: array<int, array<string, float[]>>}|null
	 */
	private static function lanes( array $ratios, array $wide, int $columns, int $width, float $gap ): ?array {
		$best = null;
		// Every wide photo, two of three, one of two, one of three.
		foreach ( array( '111', '110', '10', '100' ) as $keep ) {
			$n    = 0;
			$lost = 0;
			$some = $wide;
			foreach ( $wide as $i => $is ) {
				if ( $is && '0' === $keep[ $n++ % strlen( $keep ) ] ) {
					$some[ $i ] = false;
					++$lost;
				}
			}
			$many = min( $columns, count( $ratios ) + count( array_filter( $some ) ) );
			foreach ( '111' !== $keep && ! $lost ? array() : array( 0, 1, 2, 4, 8 ) as $early ) {
				foreach ( $many % 2 ? array( 0, 1 ) : array( 0 ) as $side ) {
					$try = self::lane( $ratios, $some, $many, $width, $gap, $early, $side );
					if ( $try && ( ! $best || $try['cost'] + 0.3 * $lost < $best['cost'] - 1e-9 ) ) {
						$best = array_replace( $try, array( 'cost' => $try['cost'] + 0.3 * $lost ) );
					}
				}
			}
		}
		return $best ? array( 'height' => $best['height'], 'tiles' => $best['tiles'] ) : null;
	}

	/**
	 * @param bool[] $wide
	 * @param int    $early How many places earlier the wide photos may come.
	 * @param int    $side  With an odd number of columns, where the single one is: 0 at the end, 1 at the start.
	 * @return array{cost: float, height: float[], tiles: array<int, array<string, float[]>>}|null
	 */
	private static function lane( array $ratios, array $wide, int $columns, int $width, float $gap, int $early, int $side ): ?array {
		$w      = array( 1 / $columns, -$gap * ( $columns - 1 ) / $columns );
		$double = self::add( self::times( $w, 2 ), array( 0, $gap ) );
		$px     = static fn( array $l ) => $l[0] * $width + $l[1];
		$lanes  = array();
		for ( $c = 0; $c < $columns; $c += $lanes[ count( $lanes ) - 1 ]['many'] ) {
			$many    = $c + 1 === $columns || ( $side && 0 === $c ) ? 1 : 2;
			$lanes[] = array(
				'at'    => $c,
				'many'  => $many,
				'nodes' => array(),
				'open'  => array_fill( 0, $many, array() ),
				'ends'  => array_fill( 0, $many, 0.0 ),
				'base'  => 0.0,
			);
		}
		// What is open in a lane ends at one height. A photo alone there takes the whole lane.
		$close = static function ( array $lane ) use ( $ratios, $px, $w, $double, $gap ): array {
			$full = array_values( array_filter( $lane['open'] ) );
			if ( ! $full ) {
				return $lane;
			}
			if ( count( $full ) < $lane['many'] ) {
				foreach ( $full[0] as $i ) {
					$lane['base']   += $px( $double ) / $ratios[ $i ] + $gap;
					$lane['nodes'][] = array( 'one' => $i );
				}
			} else {
				$lane['base']    = array_sum( $lane['ends'] ) / $lane['many'];
				$lane['nodes'][] = array( 'columns' => $lane['open'] );
			}
			$lane['open'] = array_fill( 0, $lane['many'], array() );
			$lane['ends'] = array_fill( 0, $lane['many'], $lane['base'] );
			return $lane;
		};
		$order = array_keys( $ratios );
		$place = static fn( int $i ) => $i - ( $wide[ $i ] ? $early : 0 );
		usort( $order, static fn( $a, $b ) => $place( $a ) <=> $place( $b ) ?: $wide[ $b ] <=> $wide[ $a ] ?: $a <=> $b );
		foreach ( $order as $i ) {
			$to   = null;
			$low  = INF;
			$slot = 0;
			foreach ( $lanes as $l => $lane ) {
				if ( $wide[ $i ] ) {
					$far = 2 * max( $lane['ends'] ) - min( $lane['ends'] );
					if ( 2 === $lane['many'] && $far < $low - 1e-9 ) {
						$to  = $l;
						$low = $far;
					}
					continue;
				}
				foreach ( $lane['ends'] as $s => $end ) {
					if ( $end < $low - 1e-9 ) {
						$to   = $l;
						$slot = $s;
						$low  = $end;
					}
				}
			}
			if ( $wide[ $i ] ) {
				$lanes[ $to ]            = $close( $lanes[ $to ] );
				$lanes[ $to ]['nodes'][] = array( 'one' => $i );
				$lanes[ $to ]['base']   += $px( $double ) / $ratios[ $i ] + $gap;
				$lanes[ $to ]['ends']    = array_fill( 0, 2, $lanes[ $to ]['base'] );
			} else {
				$lanes[ $to ]['open'][ $slot ][] = $i;
				$lanes[ $to ]['ends'][ $slot ]  += $px( $w ) / $ratios[ $i ] + $gap;
			}
		}

		// How high each lane would be, then one height for all of them.
		$height = array( 0.0, 0.0 );
		foreach ( $lanes as $l => $lane ) {
			$lane = $close( $lane );
			if ( ! $lane['nodes'] ) {
				return null;
			}
			$all = array( 0.0, $gap * ( count( $lane['nodes'] ) - 1 ) );
			foreach ( $lane['nodes'] as $n => $node ) {
				$own = array( 0.0, 0.0 );
				if ( isset( $node['one'] ) ) {
					$own = self::times( $double, 1 / $ratios[ $node['one'] ] );
				} else {
					foreach ( $node['columns'] as $s => $list ) {
						$units = 0.0;
						foreach ( $list as $i ) {
							$units += 1 / $ratios[ $i ];
						}
						$lane['nodes'][ $n ]['units'][ $s ] = $units;
						$own = self::add( $own, self::times( self::add( self::times( $w, $units ), array( 0, $gap * ( count( $list ) - 1 ) ) ), 1 / $lane['many'] ) );
					}
				}
				$lane['nodes'][ $n ]['own'] = $px( $own );
				$all                        = self::add( $all, $own );
			}
			$lane['sum']  = array_sum( array_column( $lane['nodes'], 'own' ) );
			$lanes[ $l ]  = $lane;
			$height       = self::add( $height, self::times( $all, $lane['many'] / $columns ) );
		}

		$tiles = array();
		$cost  = 0.02 * $early;
		foreach ( $lanes as $lane ) {
			$x     = self::times( self::add( $w, array( 0, $gap ) ), $lane['at'] );
			$space = self::add( $height, array( 0, -$gap * ( count( $lane['nodes'] ) - 1 ) ) );
			$y     = array( 0.0, 0.0 );
			foreach ( $lane['nodes'] as $node ) {
				$h = self::times( $space, $node['own'] / $lane['sum'] );
				if ( isset( $node['one'] ) ) {
					$tiles[ $node['one'] ] = self::tile( $x, $y, $double, $h );
					$cost                 += $wide[ $node['one'] ] ? 0 : 0.5;
				} else {
					foreach ( $node['columns'] as $s => $list ) {
						$sx   = self::add( $x, self::times( self::add( $w, array( 0, $gap ) ), $s ) );
						$sy   = $y;
						$room = self::add( $h, array( 0, -$gap * ( count( $list ) - 1 ) ) );
						foreach ( $list as $i ) {
							$sh          = self::times( $room, 1 / $ratios[ $i ] / $node['units'][ $s ] );
							$tiles[ $i ] = self::tile( $sx, $sy, $w, $sh );
							$sy          = self::add( $sy, $sh, array( 0, $gap ) );
						}
					}
				}
				$y = self::add( $y, $h, array( 0, $gap ) );
			}
		}
		ksort( $tiles );
		foreach ( $tiles as $i => $t ) {
			$high = $px( $t['h'] );
			if ( $high < 1 ) {
				return null;
			}
			$cost += log( $high * $ratios[ $i ] / $px( $t['w'] ) ) ** 2;
		}
		return array( 'cost' => $cost, 'height' => $height, 'tiles' => $tiles );
	}

	/**
	 * Columns that all end at the same height. Photos go to the shortest column, so
	 * the order reads across, not down.
	 *
	 * @return array{height: float[], tiles: array<int, array<string, float[]>>}
	 */
	private static function masonry( array $ratios, int $columns, int $width, float $gap ): array {
		$count   = count( $ratios );
		$columns = min( $columns, $count );
		$w       = array( 1 / $columns, -$gap * ( $columns - 1 ) / $columns );
		$px      = $w[0] * $width + $w[1];
		$cols    = array_fill( 0, $columns, array() );
		$ends    = array_fill( 0, $columns, 0.0 );

		foreach ( $ratios as $i => $r ) {
			$c            = (int) array_search( min( $ends ), $ends, true );
			$cols[ $c ][] = $i;
			$ends[ $c ]  += $px / $r + $gap;
		}

		// A shared height: the average of the columns.
		$height = array( 0.0, 0.0 );
		$units  = array();
		foreach ( $cols as $c => $list ) {
			$units[ $c ] = array_sum( array_map( static fn( $i ) => 1 / $ratios[ $i ], $list ) );
			$height      = self::add( $height, self::times( self::add( self::times( $w, $units[ $c ] ), array( 0, $gap * ( count( $list ) - 1 ) ) ), 1 / $columns ) );
		}

		$tiles = array();
		foreach ( $cols as $c => $list ) {
			$x     = self::times( self::add( $w, array( 0, $gap ) ), $c );
			$space = self::add( $height, array( 0, -$gap * ( count( $list ) - 1 ) ) );
			$y     = array( 0.0, 0.0 );
			foreach ( $list as $i ) {
				$h           = self::times( $space, 1 / $ratios[ $i ] / $units[ $c ] );
				$tiles[ $i ] = self::tile( $x, $y, $w, $h );
				$y           = self::add( $y, $h, array( 0, $gap ) );
			}
		}
		ksort( $tiles );
		return array( 'height' => $height, 'tiles' => $tiles );
	}

	/** "4/3" → 1.333… */
	private static function shape( string $ratio ): float {
		$parts = array_map( 'floatval', explode( '/', $ratio ) );
		return $parts[0] > 0 ? $parts[0] / ( empty( $parts[1] ) ? 1 : $parts[1] ) : 1.0;
	}

	/** @return array<string, float[]> */
	private static function tile( array $x, array $y, array $w, array $h ): array {
		return array(
			'x' => $x,
			'y' => $y,
			'w' => $w,
			'h' => $h,
		);
	}

	/** @return float[] */
	private static function add( array ...$lengths ): array {
		return array( array_sum( array_column( $lengths, 0 ) ), array_sum( array_column( $lengths, 1 ) ) );
	}

	/** @return float[] */
	private static function times( array $length, float $by ): array {
		return array( $length[0] * $by, $length[1] * $by );
	}

	/** A length as CSS. Numbers never use the site's decimal comma or exponents. */
	private static function css( array $length ): string {
		$n  = static fn( float $v, int $d ) => rtrim( rtrim( number_format( $v, $d, '.', '' ), '0' ), '.' ) ?: '0';
		$c  = $n( $length[0] * 100, 4 );
		$px = $n( $length[1], 3 );
		$c  = '-0' === $c ? '0' : $c;
		$px = '-0' === $px ? '0' : $px;
		if ( '0' === $px ) {
			return '0' === $c ? '0px' : $c . 'cqi';
		}
		return '0' === $c ? $px . 'px' : 'calc(' . $c . 'cqi ' . ( '-' === $px[0] ? '- ' . substr( $px, 1 ) : '+ ' . $px ) . 'px)';
	}

	/**
	 * Custom properties for one tile: --s-b (top and bottom) and --s-i (start and end) for
	 * each screen size, and --s-k (size of the letters) for a text. "Start" follows the reading direction, so right-to-left sites mirror.
	 *
	 * @param array<string, array<string, mixed>> $layout From build().
	 */
	public static function tile_css( array $layout, int $index ): string {
		$out  = '';
		$last = '';
		foreach ( $layout as $size => $data ) {
			$t   = $data['tiles'][ $index ];
			$end = self::add( array( 1, 0 ), self::times( self::add( $t['x'], $t['w'] ), -1 ) );
			$low = self::add( $data['height'], self::times( self::add( $t['y'], $t['h'] ), -1 ) );
			$k   = isset( $data['k'][ $index ] ) ? rtrim( rtrim( number_format( $data['k'][ $index ], 2, '.', '' ), '0' ), '.' ) : '';
			$css = self::css( $t['y'] ) . ' ' . self::css( $low ) . '|' . self::css( $t['x'] ) . ' ' . self::css( $end ) . '|' . $k;
			if ( $css !== $last ) {
				[ $block, $inline ] = explode( '|', $css );
				$out               .= "--$size-b:$block;--$size-i:$inline;" . ( '' !== $k ? "--$size-k:$k;" : '' );
				$last               = $css;
			}
		}
		return rtrim( $out, ';' );
	}

	/**
	 * How wide a gallery of a few photos may be so that it all fits the screen (nine tenths of it):
	 * with one or two photos a tile would otherwise be taller than the screen.
	 * Empty when the photos are small enough anyway.
	 *
	 * @param array<string, array<string, mixed>> $layout From build().
	 */
	public static function widest( array $layout, string $height = '' ): string {
		$tall = array( 0.0, 0.0 );
		// The whole gallery, a few photos: it fits the screen as one piece. The tablet layout counts too: a narrower gallery may be laid out as on a tablet.
		foreach ( array( 'm', 'l', 'xl' ) as $size ) {
			$h = (array) ( $layout[ $size ]['height'] ?? array( 0, 0 ) );
			if ( (float) $h[0] > $tall[0] ) {
				$tall = array( (float) $h[0], (float) $h[1] );
			}
		}
		// A tile of a third of the width or less fits any screen wider than tall. A height chosen by hand counts always.
		if ( $tall[0] <= ( '' === $height ? 0.34 : 0 ) ) {
			return '';
		}
		$n = static fn( float $v, int $d ) => rtrim( rtrim( number_format( $v, $d, '.', '' ), '0' ), '.' ) ?: '0';
		return 'calc((' . ( '' === $height ? 'var(--tsl-screen, 100svh) * 0.9' : $height ) . ' - ' . $n( max( 0, $tall[1] ), 2 ) . 'px) / ' . $n( $tall[0], 4 ) . ')';
	}

	/** The height of the whole gallery, one custom property per screen size. */
	public static function list_css( array $layout ): string {
		$out = '';
		foreach ( $layout as $size => $data ) {
			$out .= "--$size-h:" . self::css( $data['height'] ) . ';';
		}
		return rtrim( $out, ';' );
	}

	/**
	 * The `sizes` attribute for one photo. A cropped photo is drawn larger than its
	 * tile, so this is the width it needs to stay sharp. A whole photo may be smaller than its tile.
	 */
	public static function img_sizes( array $layout, int $index, float $ratio, bool $whole = false ): string {
		$need = array();
		foreach ( $layout as $size => $data ) {
			$t             = $data['tiles'][ $index ];
			$w             = $t['w'][0] * self::SIZES[ $size ] + $t['w'][1];
			$h             = $t['h'][0] * self::SIZES[ $size ] + $t['h'][1];
			$need[ $size ] = (int) min( 200, ceil( 100 * ( $whole ? min( $w, $h * $ratio ) : max( $w, $h * $ratio ) ) / self::SIZES[ $size ] ) );
		}
		return sprintf( '(max-width: 600px) %1$dvw, (max-width: 900px) %2$dvw, (max-width: 1280px) %3$dvw, %4$dvw', $need['s'], $need['m'], $need['l'], $need['xl'] );
	}
}
