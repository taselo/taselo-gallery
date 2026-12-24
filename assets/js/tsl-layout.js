/**
 * The same layout as Layout.php, for any group of tiles: used when visitors filter a gallery.
 * Keep the two in step: tools/check-layout.php compares them.
 *
 *   TaseloLayout.build( recipe, ratios, options, sizes?, words? ) → { s, m, l, xl }, each { height, tiles }
 *   A length is [ part of the width, pixels ].
 */
( function ( root ) {
	'use strict';

	const SIZES = { s: 380, m: 740, l: 1080, xl: 1500 };
	const NARROW = { s: 280, m: 600, l: 900, xl: 1280 };
	const LETTERS = [ 2, 1.7, 1.45, 1.25, 1.1, 1, 0.92 ];
	const PAD = 40;
	const READ = 620;
	const FREE = {
		s: [ [ 1, 0, 0.8 ], [ 0, 0, 0.54 ], [ 1, 0.05, 0.6 ], [ 0, 0.06, 0.8 ] ],
		m: [ [ 1, 0.05, 0.5 ], [ 0, 0, 0.46 ], [ 1, 0, 0.36 ], [ 0, 0.12, 0.44 ], [ 1, 0.12, 0.42 ] ],
	};
	const MAX_ROW = 12;
	const LOW_ROW = { s: 80, m: 80, l: 120, xl: 138 };
	const add = ( ...l ) => [ l.reduce( ( n, x ) => n + x[ 0 ], 0 ), l.reduce( ( n, x ) => n + x[ 1 ], 0 ) ];
	const times = ( l, by ) => [ l[ 0 ] * by, l[ 1 ] * by ];
	const tile = ( x, y, w, h ) => ( { x, y, w, h } );
	const isSet = ( v ) => v !== null && v !== undefined;
	/* The space and the row of a screen of this size, as Layout::gap_of() and Layout::row_of(). */
	const gapOf = ( o, size ) => Number( ( { s: [ 'gap_mobile', 'gap_tablet', 'gap' ], m: [ 'gap_tablet', 'gap' ] }[ size ] || [ 'gap' ] ).map( ( k ) => o[ k ] ).find( isSet ) || 0 );
	const rowOf = ( o, size ) => {
		const own = { s: o.row_height_mobile, m: o.row_height_tablet }[ size ];
		return isSet( own ) ? Number( own ) : Number( o.row_height ) * { s: 0.68, m: 0.85, l: 1, xl: 1.15 }[ size ];
	};

	/* recipe: the layout's own (its layout.php): { place: grid | columns | rows | free, lead: { three, one }, pattern, overlap }. */
	function build( plan, ratios, o, asked, words ) {
		plan = Object.assign( { place: 'rows', lead: {}, pattern: [] }, plan );
		asked = asked || [];
		words = words || [];
		ratios = ratios.map( ( r ) => Math.max( 0.5, Math.min( 3, Number( r ) ) ) );
		const out = {};
		if ( plan.pattern.length ) {
			asked = pattern( ratios, asked, plan.pattern );
			o = Object.assign( {}, o, o.ratio === 'original' ? { ratio: '1' } : {} );
		}
		Object.keys( SIZES ).forEach( ( size ) => {
			const columns = Math.trunc( size === 's' ? o.columns_mobile : size === 'm' ? o.columns_tablet : o.columns );
			out[ size ] = words.some( Boolean )
				? withWords( plan, ratios, size, SIZES[ size ], Math.max( 1, columns ), o, asked, words )
				: one( plan, ratios, size, SIZES[ size ], Math.max( 1, columns ), o, asked );
		} );
		return out;
	}

	function pattern( ratios, asked, list ) {
		return ratios.map( ( r, i ) => {
			const size = list[ i % list.length ];
			return asked[ i ] || ( size === 'wide' && r < 0.85 ? 'tall' : size === 'tall' && r > 1.35 ? 'wide' : size );
		} );
	}

	/* Texts between the photos, as Layout::with_words(). */
	function need( w, wide, k, loose ) {
		const inside = wide - PAD;
		if ( inside < 60 || ( ! loose && inside < w[ 2 ] * k ) ) {
			return Infinity;
		}
		return PAD + w[ 3 ] + k * w[ 1 ] + k * k * w[ 0 ] / Math.min( inside, READ * k );
	}
	function withWords( plan, ratios, size, width, columns, o, asked, words ) {
		const low = NARROW[ size ];
		const least = LETTERS[ LETTERS.length - 1 ];
		const gap = gapOf( o, size );
		const row = rowOf( o, size ) * low / width;
		columns = plan.place === 'free' ? 2 : columns;
		const free = plan.place === 'free' || plan.place === 'columns' || ( plan.place === 'grid' && o.ratio === 'original' );
		const cell = ( low - gap * ( columns - 1 ) ) / columns;
		const band = {};
		const tries = {};
		const texts = words.map( ( w, i ) => [ w, i ] ).filter( ( x ) => x[ 0 ] );
		ratios = ratios.slice();
		asked = ratios.map( ( r, i ) => asked[ i ] || '' );
		texts.forEach( ( [ w, i ] ) => {
			tries[ i ] = 0;
			if ( free ) {
				let wide = columns > 1 && [ 'wide', 'big' ].includes( asked[ i ] );
				if ( ! wide && columns > 1 && need( w, cell, least ) > 1.8 * cell ) {
					wide = true;
					asked[ i ] = 'wide';
				}
				const tw = wide ? 2 * cell + gap : cell;
				const th = Math.min( need( w, tw, 1 ), 2 * tw );
				ratios[ i ] = Math.max( 0.5, Math.min( 1.6, tw / ( th * 1.04 ) ) );
			} else if ( plan.place === 'grid' ) {
				const th = cell / shape( o.ratio );
				const min = span( asked[ i ], columns );
				const fit = ( columns > 1 ? [ '', 'wide', 'tall', 'big' ] : [ '', 'tall' ] ).find( ( name ) => {
					const [ sw, sh ] = span( name, columns );
					return sw >= min[ 0 ] && sh >= min[ 1 ] && need( w, sw * cell + ( sw - 1 ) * gap, least ) <= sh * th + ( sh - 1 ) * gap;
				} );
				const [ fw, fh ] = fit === undefined ? [ 0, 0 ] : span( fit, columns );
				// Grown across the whole width and taller than one row (on a phone, 2 × 2): a band as tall as its words.
				if ( fit === undefined || ( fw === columns && fh > 1 && fw * fh > min[ 0 ] * min[ 1 ] ) ) {
					band[ i ] = true;
				} else {
					asked[ i ] = fit;
				}
			} else {
				ratios[ i ] = [ 0.75, 1, 1.25, 1.5, 1.8, 2.1, 2.5 ].find( ( r ) => need( w, r * row, 0.92 ) <= row * 0.95 ) || 3;
			}
		} );
		let out;
		for ( let again = true; again; ) {
			again = false;
			out = parts( plan, ratios, size, width, columns, o, asked, words, band, gap );
			texts.forEach( ( [ w, i ] ) => {
				const t = out.tiles[ i ];
				if ( band[ i ] || need( w, t.w[ 0 ] * low + t.w[ 1 ], least ) <= t.h[ 0 ] * low + t.h[ 1 ] ) {
					return;
				}
				again = true;
				if ( ++tries[ i ] > 3 || ( ! free && plan.place === 'grid' ) ) {
					band[ i ] = true;
				} else {
					ratios[ i ] = free ? Math.max( 0.5, ratios[ i ] * 0.82 ) : Math.min( 3, ratios[ i ] * 1.2 );
				}
			} );
		}
		out.k = {};
		texts.forEach( ( [ w, i ] ) => {
			const t = out.tiles[ i ];
			out.k[ i ] = ( ! band[ i ] && LETTERS.find( ( k ) => need( w, t.w[ 0 ] * low + t.w[ 1 ], k ) <= t.h[ 0 ] * low + t.h[ 1 ] ) ) || 1;
		} );
		return out;
	}
	function parts( plan, ratios, size, width, columns, o, asked, words, band, gap ) {
		const count = ratios.length;
		const tiles = [];
		let y = [ 0, 0 ];
		let from = 0;
		let first = true;
		for ( let i = 0; i <= count; i++ ) {
			if ( i < count && ! band[ i ] ) {
				continue;
			}
			if ( i > from ) {
				let list = ratios.slice( from, i );
				list = list.length === 1 && columns > 1 && Object.keys( band ).length ? [ Math.max( 1.2, list[ 0 ] ) ] : list;
				const part = one( first ? plan : Object.assign( {}, plan, { lead: {} } ), list, size, width, columns, o, asked.slice( from, i ) );
				y = tiles.length ? add( y, [ 0, gap ] ) : y;
				part.tiles.forEach( ( t ) => tiles.push( tile( t.x, add( t.y, y ), t.w, t.h ) ) );
				y = add( y, part.height );
				first = false;
			}
			if ( i < count ) {
				y = tiles.length ? add( y, [ 0, gap ] ) : y;
				const h = [ 0, Math.max( 120, Math.ceil( need( words[ i ], NARROW[ size ], 1, true ) ) ) ];
				tiles.push( tile( [ 0, 0 ], y, [ 1, 0 ], h ) );
				y = add( y, h );
			}
			from = i + 1;
		}
		return { height: y, tiles };
	}

	function one( plan, ratios, size, width, columns, o, asked ) {
		const gap = gapOf( o, size );
		const row = rowOf( o, size );
		const count = ratios.length;
		if ( ! count ) {
			return { height: [ 0, 0 ], tiles: [] };
		}
		if ( plan.place === 'free' ) {
			return freely( ratios, size, o[ plan.overlap ] || 'little' );
		}
		if ( plan.place === 'columns' || ( plan.place === 'grid' && o.ratio === 'original' ) ) {
			const wide = ratios.map( ( r, i ) => asked[ i ] === 'wide' || asked[ i ] === 'big' );
			return ( columns > 1 && count > 1 && wide.includes( true ) && lanes( ratios, wide, columns, width, gap ) ) || masonry( ratios, columns, width, gap );
		}
		if ( plan.place === 'grid' ) {
			const spans = ratios.map( ( r, i ) => span( asked[ i ], columns ) );
			return count > 1 && spans.some( ( x ) => x[ 0 ] + x[ 1 ] > 2 ) ? mosaic( spans, columns, shape( o.ratio ), gap ) : grid( count, columns, shape( o.ratio ), gap );
		}
		const soft = ratios.map( ( r ) => Math.max( 0.75, Math.min( 1.9, r ) ) );
		let tiles = [];
		let y = [ 0, 0 ];
		let rest = 0;
		const three = plan.lead.three || {};
		const first = plan.lead.one || {};
		if ( size in three && count >= 3 ) {
			const h = [ Number( three[ size ] ), 0 ];
			const left = [ 0.6, -0.6 * gap ];
			const right = [ 0.4, -0.4 * gap ];
			const half = [ h[ 0 ] / 2, -gap / 2 ];
			const x = add( left, [ 0, gap ] );
			tiles = [ tile( [ 0, 0 ], [ 0, 0 ], left, h ), tile( x, [ 0, 0 ], right, half ), tile( x, add( half, [ 0, gap ] ), right, half ) ];
			rest = 3;
			y = h;
		} else if ( size in first && ( ! ( size in three ) || count === 1 ) ) {
			const h = [ Number( first[ size ] ), 0 ];
			tiles = [ tile( [ 0, 0 ], [ 0, 0 ], [ 1, 0 ], h ) ];
			rest = 1;
			y = h;
		}
		if ( rest < count ) {
			if ( rest ) {
				y = add( y, [ 0, gap ] );
			}
			y = rows( ( rest ? soft : ratios ).slice( rest ), width, gap, row, y, tiles );
		}
		return { height: y, tiles };
	}

	/* Photos laid by hand, as Layout::free(). */
	function freely( ratios, size, overlap ) {
		const places = FREE[ size === 's' ? 's' : 'm' ];
		const cover = { none: -0.03, lot: 0.24 }[ overlap ] || 0.12;
		const space = overlap === 'none' ? 0.025 : 0;
		const boxes = [];
		let tall = 0;
		const high = ( x, w, h ) => boxes.slice( -6 ).reduce( ( y, [ bx, by, bw, bh ] ) => {
			const both = Math.min( x + w, bx + bw ) - Math.max( x, bx );
			if ( both <= -space ) {
				return Math.max( y, by + 0.18 * bh );
			}
			return Math.max( y, overlap !== 'none' && both < 0.3 * Math.min( w, bw ) ? by + ( overlap === 'lot' ? 0.42 : 0.55 ) * bh : by + bh - cover * Math.min( h, bh ) );
		}, 0 );
		ratios.forEach( ( r, i ) => {
			const [ side, from, part ] = places[ i % places.length ];
			const end = Math.floor( i / places.length ) % 2 ? 1 - side : side;
			const alone = ratios.length === 1;
			let w = alone ? Math.min( 0.8, 0.62 * Math.sqrt( r ) ) : Math.min( 1 - from, part * Math.max( 0.76, Math.min( 1.24, Math.sqrt( r / 1.2 ) ) ) );
			let x = alone ? ( 1 - w ) / 2 : end ? 1 - from - w : from;
			let h = w / r;
			let y = high( x, w, h );
			if ( ! alone && high( 1 - x - w, w, h ) < y - 0.12 ) {
				x = 1 - x - w;
				y = high( x, w, h );
			}
			( overlap === 'none' ? [] : boxes.slice( -6 ) ).forEach( ( [ bx, by, bw, bh ] ) => {
				const both = Math.min( x + w, bx + bw ) - Math.max( x, bx );
				if ( Math.abs( both ) < 0.025 && y < by + bh && y + h > by ) {
					x += bx < x ? 0.025 + both : 0;
					w -= 0.025 + both;
					h = w / r;
				}
			} );
			( overlap === 'none' ? [] : boxes.slice( -6 ) ).forEach( ( [ bx, by, bw, bh ] ) => {
				if ( Math.min( x + w, bx + bw ) > Math.max( x, bx ) && Math.abs( y - by - bh ) < 0.02 ) {
					y = by + bh + 0.025;
				}
			} );
			boxes.push( [ x, y, w, h ] );
			tall = Math.max( tall, y + h );
		} );
		return { height: [ tall, 0 ], tiles: boxes.map( ( b ) => tile( [ b[ 0 ], 0 ], [ b[ 1 ], 0 ], [ b[ 2 ], 0 ], [ b[ 3 ], 0 ] ) ) };
	}

	function rows( ratios, width, gap, target, y, tiles ) {
		const count = ratios.length;
		const sum = [ 0 ];
		ratios.forEach( ( r, i ) => ( sum[ i + 1 ] = sum[ i ] + r ) );
		const small = target / LOW_ROW[ Object.keys( SIZES ).find( ( k ) => SIZES[ k ] === width ) ];
		const most = small < 1 ? 40 : MAX_ROW;
		const narrow = small < 1 ? Math.max( 0, 80 * ( 1.4 * small - 0.4 ) ) : 80;
		const cost = [ 0 ];
		const from = [ 0 ];
		for ( let j = 1; j <= count; j++ ) {
			cost[ j ] = Infinity;
			for ( let i = Math.max( 0, j - most ); i < j; i++ ) {
				const h = Math.max( 1, ( width - gap * ( j - i - 1 ) ) / ( sum[ j ] - sum[ i ] ) );
				// A photo narrower than a finger is not a photo any more (80 here is about 60 on a phone, inside a frame): such a row is the last choice.
				const c = cost[ i ] + Math.log( h / target ) ** 2 + ( h * Math.min( ...ratios.slice( i, j ) ) < narrow ? 4 : 0 );
				if ( c < cost[ j ] - 1e-9 ) {
					cost[ j ] = c;
					from[ j ] = i;
				}
			}
		}
		const breaks = [];
		for ( let j = count; j > 0; j = from[ j ] ) {
			breaks.unshift( [ from[ j ], j ] );
		}
		breaks.forEach( ( [ i, j ], n ) => {
			const total = sum[ j ] - sum[ i ];
			const gaps = gap * ( j - i - 1 );
			let h = [ 1 / total, -gaps / total ];
			const limit = target * 1.9;
			if ( ( width - gaps ) / total > limit ) {
				h = [ limit / width, 0 ];
			}
			if ( n ) {
				y = add( y, [ 0, gap ] );
			}
			let x = [ 0, 0 ];
			for ( let k = i; k < j; k++ ) {
				const part = ratios[ k ] / total;
				const w = [ part, -gaps * part ];
				tiles.push( tile( x, y, w, h ) );
				x = add( x, w, [ 0, gap ] );
			}
			y = add( y, h );
		} );
		return y;
	}

	function grid( count, columns, ratio, gap ) {
		columns = Math.min( columns, count );
		const lines = Math.ceil( count / columns );
		const holes = lines * columns - count;
		const tiles = [];
		let y = [ 0, 0 ];
		for ( let r = 0; r < lines; r++ ) {
			if ( r ) {
				y = add( y, [ 0, gap ] );
			}
			let spans;
			if ( holes <= lines ) {
				spans = Array( columns ).fill( 1 );
				if ( r < holes ) {
					spans.pop();
					spans[ r % 2 ? spans.length - 1 : 0 ] = columns > 1 ? 2 : 1;
				}
			} else {
				spans = Array( Math.floor( count / lines ) + ( r < count % lines ? 1 : 0 ) ).fill( 1 );
			}
			const cols = spans.reduce( ( n, v ) => n + v, 0 );
			const w = [ 1 / cols, -gap * ( cols - 1 ) / cols ];
			const tall = cols === 1 && columns > 1 ? Math.max( 1.6, ratio ) : count === 1 ? Math.max( 1.5, ratio ) : ratio;
			const h = times( w, 1 / tall );
			let x = [ 0, 0 ];
			spans.forEach( ( span ) => {
				const wide = add( times( w, span ), [ 0, gap * ( span - 1 ) ] );
				tiles.push( tile( x, y, wide, h ) );
				x = add( x, wide, [ 0, gap ] );
			} );
			y = add( y, h );
		}
		return { height: y, tiles };
	}

	function span( asked, columns ) {
		if ( asked === 'tall' ) {
			return [ 1, 2 ];
		}
		// Big with two columns would be a square as wide as the gallery: it is wide instead (as Layout.php).
		if ( asked === 'big' ) {
			return columns > 2 ? [ 2, 2 ] : columns > 1 ? [ 2, 1 ] : [ 1, 1 ];
		}
		return columns > 1 && asked === 'wide' ? [ 2, 1 ] : [ 1, 1 ];
	}

	function mosaic( spans, columns, ratio, gap ) {
		const count = spans.length;
		columns = Math.min( columns, spans.reduce( ( n, x ) => n + x[ 0 ], 0 ) );
		const cost = [ 0 ];
		const from = [ 0 ];
		const bands = [ null ];
		for ( let j = 1; j <= count; j++ ) {
			cost[ j ] = Infinity;
			let cells = 0;
			let lines = 1;
			for ( let i = j - 1; i >= 0; i-- ) {
				cells += spans[ i ][ 0 ] * spans[ i ][ 1 ];
				lines = Math.max( lines, spans[ i ][ 1 ] );
				if ( cells > 2 * columns ) {
					break;
				}
				if ( cells > lines * columns || cost[ i ] >= cost[ j ] - 1e-9 ) {
					continue;
				}
				const b = band( spans.slice( i, j ), cells, columns, lines, i );
				if ( b && cost[ i ] + b.cost < cost[ j ] - 1e-9 ) {
					cost[ j ] = cost[ i ] + b.cost;
					from[ j ] = i;
					bands[ j ] = Object.assign( { rows: lines }, b );
				}
			}
		}
		const list = [];
		for ( let j = count; j > 0; j = from[ j ] ) {
			list.unshift( bands[ j ] );
		}
		const tiles = [];
		let y = [ 0, 0 ];
		list.forEach( ( b, n ) => {
			if ( n ) {
				y = add( y, [ 0, gap ] );
			}
			const k = b.columns;
			const w = [ 1 / k, -gap * ( k - 1 ) / k ];
			const h = times( [ 1 / columns, -gap * ( columns - 1 ) / columns ], Math.min( columns / k, 1.6 ) / ratio );
			b.tiles.forEach( ( [ tx, ty, tw, th ] ) => tiles.push( tile(
				times( add( w, [ 0, gap ] ), tx ),
				add( y, times( add( h, [ 0, gap ] ), ty ) ),
				add( times( w, tw ), [ 0, gap * ( tw - 1 ) ] ),
				add( times( h, th ), [ 0, gap * ( th - 1 ) ] )
			) ) );
			y = add( y, times( h, b.rows ), [ 0, gap * ( b.rows - 1 ) ] );
		} );
		return { height: y, tiles };
	}

	function band( list, cells, columns, lines, at ) {
		const order = list.map( ( x, i ) => i );
		if ( at % 2 === 0 ) {
			order.reverse();
		}
		let best = null;
		const least = Math.ceil( cells / lines );
		const last = Math.min( columns, least + ( lines === 1 ? columns : 1 ) );
		for ( let k = least; k <= last; k++ ) {
			const miss = lines * k - cells;
			// One photo alone in a band of two rows, in wider columns, would be higher than a window.
			const cost = Math.log( columns / k ) ** 2 + 0.12 * miss + ( list.length === 1 && lines > 1 && k < columns ? 0.6 : 0 );
			if ( best && cost >= best.cost - 1e-9 ) {
				continue;
			}
			for ( const t of grown( list, order, miss, lines ) ) {
				const tiles = pack( t, k, lines );
				if ( tiles ) {
					best = { columns: k, cost, tiles };
					break;
				}
			}
		}
		return best;
	}

	function grown( list, order, miss, lines ) {
		const make = ( which, size ) => list.map( ( x, i ) => ( which.includes( i ) ? size : x ) );
		if ( ! miss ) {
			return [ list ];
		}
		const small = order.filter( ( i ) => list[ i ][ 0 ] + list[ i ][ 1 ] === 2 );
		if ( lines === 1 ) {
			return miss > small.length ? [] : [ make( small.slice( 0, miss ), [ 2, 1 ] ) ];
		}
		const out = [];
		if ( miss === 1 ) {
			small.forEach( ( i ) => out.push( make( [ i ], [ 2, 1 ] ), make( [ i ], [ 1, 2 ] ) ) );
		} else if ( miss === 2 ) {
			order.forEach( ( i ) => {
				if ( list[ i ][ 0 ] + list[ i ][ 1 ] === 3 ) {
					out.push( make( [ i ], [ 2, 2 ] ) );
				}
			} );
			for ( let n = 1; n < small.length; n++ ) {
				const two = [ small[ n - 1 ], small[ n ] ];
				out.push( make( two, [ 2, 1 ] ), make( two, [ 1, 2 ] ) );
			}
		}
		return out;
	}

	function pack( list, columns, lines ) {
		ways: for ( const way of [ 'across', 'down', 'large' ] ) {
			const order = list.map( ( x, i ) => i );
			if ( way === 'large' ) {
				order.sort( ( a, b ) => list[ b ][ 1 ] * 2 + list[ b ][ 0 ] - list[ a ][ 1 ] * 2 - list[ a ][ 0 ] || a - b );
			}
			const used = {};
			const out = [];
			for ( const i of order ) {
				const [ w, h ] = list[ i ];
				for ( let n = 0; n < columns * lines && ! out[ i ]; n++ ) {
					const x = way === 'down' ? Math.floor( n / lines ) : n % columns;
					const y = way === 'down' ? n % lines : Math.floor( n / columns );
					if ( x + w > columns || y + h > lines ) {
						continue;
					}
					const cells = [];
					for ( let c = 0; c < w * h; c++ ) {
						cells.push( ( y + Math.floor( c / w ) ) * columns + x + c % w );
					}
					if ( cells.every( ( c ) => ! used[ c ] ) ) {
						cells.forEach( ( c ) => ( used[ c ] = true ) );
						out[ i ] = [ x, y, w, h ];
					}
				}
				if ( ! out[ i ] ) {
					continue ways;
				}
			}
			return out;
		}
		return null;
	}

	function lanes( ratios, wide, columns, width, gap ) {
		let best = null;
		[ '111', '110', '10', '100' ].forEach( ( keep ) => {
			let n = 0;
			let lost = 0;
			const some = wide.map( ( is ) => {
				const stays = is && keep[ n++ % keep.length ] === '1';
				lost += is && ! stays ? 1 : 0;
				return stays;
			} );
			const many = Math.min( columns, ratios.length + some.filter( Boolean ).length );
			( keep !== '111' && ! lost ? [] : [ 0, 1, 2, 4, 8 ] ).forEach( ( early ) => ( many % 2 ? [ 0, 1 ] : [ 0 ] ).forEach( ( side ) => {
				const t = lane( ratios, some, many, width, gap, early, side );
				if ( t && ( ! best || t.cost + 0.3 * lost < best.cost - 1e-9 ) ) {
					best = Object.assign( t, { cost: t.cost + 0.3 * lost } );
				}
			} ) );
		} );
		return best && { height: best.height, tiles: best.tiles };
	}

	function lane( ratios, wide, columns, width, gap, early, side ) {
		const w = [ 1 / columns, -gap * ( columns - 1 ) / columns ];
		const double = add( times( w, 2 ), [ 0, gap ] );
		const px = ( l ) => l[ 0 ] * width + l[ 1 ];
		const all = [];
		for ( let c = 0; c < columns; c += all[ all.length - 1 ].many ) {
			const many = c + 1 === columns || ( side && c === 0 ) ? 1 : 2;
			all.push( { at: c, many, nodes: [], open: Array.from( { length: many }, () => [] ), ends: Array( many ).fill( 0 ), base: 0 } );
		}
		const close = ( l ) => {
			const full = l.open.filter( ( x ) => x.length );
			if ( ! full.length ) {
				return;
			}
			if ( full.length < l.many ) {
				full[ 0 ].forEach( ( i ) => {
					l.base += px( double ) / ratios[ i ] + gap;
					l.nodes.push( { one: i } );
				} );
			} else {
				l.base = l.ends.reduce( ( n, v ) => n + v, 0 ) / l.many;
				l.nodes.push( { columns: l.open } );
			}
			l.open = Array.from( { length: l.many }, () => [] );
			l.ends = Array( l.many ).fill( l.base );
		};
		const place = ( i ) => i - ( wide[ i ] ? early : 0 );
		const order = ratios.map( ( r, i ) => i ).sort( ( a, b ) => place( a ) - place( b ) || wide[ b ] - wide[ a ] || a - b );
		order.forEach( ( i ) => {
			let to = null;
			let low = Infinity;
			let slot = 0;
			all.forEach( ( l ) => {
				if ( wide[ i ] ) {
					const far = 2 * Math.max( ...l.ends ) - Math.min( ...l.ends );
					if ( l.many === 2 && far < low - 1e-9 ) {
						to = l;
						low = far;
					}
					return;
				}
				l.ends.forEach( ( end, s ) => {
					if ( end < low - 1e-9 ) {
						to = l;
						slot = s;
						low = end;
					}
				} );
			} );
			if ( wide[ i ] ) {
				close( to );
				to.nodes.push( { one: i } );
				to.base += px( double ) / ratios[ i ] + gap;
				to.ends = [ to.base, to.base ];
			} else {
				to.open[ slot ].push( i );
				to.ends[ slot ] += px( w ) / ratios[ i ] + gap;
			}
		} );

		let height = [ 0, 0 ];
		for ( const l of all ) {
			close( l );
			if ( ! l.nodes.length ) {
				return null;
			}
			let sum = [ 0, gap * ( l.nodes.length - 1 ) ];
			l.nodes.forEach( ( node ) => {
				let own = [ 0, 0 ];
				if ( isSet( node.one ) ) {
					own = times( double, 1 / ratios[ node.one ] );
				} else {
					node.units = node.columns.map( ( list ) => {
						const units = list.reduce( ( n, i ) => n + 1 / ratios[ i ], 0 );
						own = add( own, times( add( times( w, units ), [ 0, gap * ( list.length - 1 ) ] ), 1 / l.many ) );
						return units;
					} );
				}
				node.own = px( own );
				sum = add( sum, own );
			} );
			l.sum = l.nodes.reduce( ( n, node ) => n + node.own, 0 );
			height = add( height, times( sum, l.many / columns ) );
		}

		const tiles = [];
		let cost = 0.02 * early;
		all.forEach( ( l ) => {
			const x = times( add( w, [ 0, gap ] ), l.at );
			const space = add( height, [ 0, -gap * ( l.nodes.length - 1 ) ] );
			let y = [ 0, 0 ];
			l.nodes.forEach( ( node ) => {
				const h = times( space, node.own / l.sum );
				if ( isSet( node.one ) ) {
					tiles[ node.one ] = tile( x, y, double, h );
					cost += wide[ node.one ] ? 0 : 0.5;
				} else {
					node.columns.forEach( ( list, s ) => {
						const sx = add( x, times( add( w, [ 0, gap ] ), s ) );
						const room = add( h, [ 0, -gap * ( list.length - 1 ) ] );
						let sy = y;
						list.forEach( ( i ) => {
							const sh = times( room, 1 / ratios[ i ] / node.units[ s ] );
							tiles[ i ] = tile( sx, sy, w, sh );
							sy = add( sy, sh, [ 0, gap ] );
						} );
					} );
				}
				y = add( y, h, [ 0, gap ] );
			} );
		} );
		for ( let i = 0; i < tiles.length; i++ ) {
			const high = px( tiles[ i ].h );
			if ( high < 1 ) {
				return null;
			}
			cost += Math.log( high * ratios[ i ] / px( tiles[ i ].w ) ) ** 2;
		}
		return { cost, height, tiles };
	}

	function masonry( ratios, columns, width, gap ) {
		columns = Math.min( columns, ratios.length );
		const w = [ 1 / columns, -gap * ( columns - 1 ) / columns ];
		const px = w[ 0 ] * width + w[ 1 ];
		const cols = Array.from( { length: columns }, () => [] );
		const ends = Array( columns ).fill( 0 );
		ratios.forEach( ( r, i ) => {
			const c = ends.indexOf( Math.min( ...ends ) );
			cols[ c ].push( i );
			ends[ c ] += px / r + gap;
		} );
		let height = [ 0, 0 ];
		const units = cols.map( ( list ) => {
			const u = list.reduce( ( n, i ) => n + 1 / ratios[ i ], 0 );
			height = add( height, times( add( times( w, u ), [ 0, gap * ( list.length - 1 ) ] ), 1 / columns ) );
			return u;
		} );
		const tiles = [];
		cols.forEach( ( list, c ) => {
			const x = times( add( w, [ 0, gap ] ), c );
			const space = add( height, [ 0, -gap * ( list.length - 1 ) ] );
			let y = [ 0, 0 ];
			list.forEach( ( i ) => {
				const h = times( space, 1 / ratios[ i ] / units[ c ] );
				tiles[ i ] = tile( x, y, w, h );
				y = add( y, h, [ 0, gap ] );
			} );
		} );
		return { height, tiles };
	}

	function shape( ratio ) {
		const p = String( ratio ).split( '/' ).map( parseFloat );
		return p[ 0 ] > 0 ? p[ 0 ] / ( p[ 1 ] || 1 ) : 1;
	}

	const css = ( l ) => 'calc(' + ( l[ 0 ] * 100 ).toFixed( 4 ) + 'cqi + ' + l[ 1 ].toFixed( 3 ) + 'px)';

	/** Custom properties of one tile, as Layout::tile_css(). */
	function tileCss( layout, index ) {
		return Object.keys( SIZES ).map( ( size ) => {
			const data = layout[ size ];
			const t = data.tiles[ index ];
			const end = add( [ 1, 0 ], times( add( t.x, t.w ), -1 ) );
			const low = add( data.height, times( add( t.y, t.h ), -1 ) );
			return '--' + size + '-b:' + css( t.y ) + ' ' + css( low ) + ';--' + size + '-i:' + css( t.x ) + ' ' + css( end ) + ( data.k && data.k[ index ] ? ';--' + size + '-k:' + data.k[ index ] : '' );
		} ).join( ';' );
	}
	const listCss = ( layout ) => Object.keys( SIZES ).map( ( size ) => '--' + size + '-h:' + css( layout[ size ].height ) ).join( ';' );

	root.TaseloLayout = { build, tileCss, listCss };
} )( typeof window === 'undefined' ? globalThis : window );
