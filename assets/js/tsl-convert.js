/**
 * In the gallery panel: files of phones become files that every browser shows. All on this computer, with
 * the decoders and encoders of the browser itself (WebCodecs): nothing is loaded, nothing is sent elsewhere.
 *
 *   TaseloConvert.heic( file, most )   → Promise of a JPEG File, or null when this browser cannot
 *                                        most: the longest side of the result, in pixels
 */
( function () {
	'use strict';

	if ( window.TaseloConvert ) {
		return;
	}

	const LIMIT = 60 * 1048576; // bytes of a file, at most

	/* Boxes: the files are made of them ------------------------------------------------- */
	const type4 = ( d, at ) => String.fromCharCode( d.getUint8( at ), d.getUint8( at + 1 ), d.getUint8( at + 2 ), d.getUint8( at + 3 ) );
	function boxes( d, from, to ) {
		const out = [];
		for ( let at = from; at + 8 <= to; ) {
			let size = d.getUint32( at );
			let head = 8;
			if ( size === 1 ) {
				size = Number( d.getBigUint64( at + 8 ) );
				head = 16;
			} else if ( size === 0 ) {
				size = to - at;
			}
			if ( size < head || at + size > to ) {
				break;
			}
			out.push( { type: type4( d, at + 4 ), at, from: at + head, to: at + size } );
			at += size;
		}
		return out;
	}
	const child = ( d, box, name, skip = 0 ) => ( box ? boxes( d, box.from + skip, box.to ).find( ( b ) => b.type === name ) : undefined );
	const bytes = ( d, from, to ) => new Uint8Array( d.buffer.slice( d.byteOffset + from, d.byteOffset + to ) );

	/** The name of the codec, from what the file says of itself. */
	function codecName( conf ) {
		const view = new DataView( conf.buffer, conf.byteOffset );
		let flags = view.getUint32( 2 );
		let back = 0;
		for ( let i = 0; i < 32; i++ ) {
			back = ( back << 1 ) | ( flags & 1 );
			flags >>>= 1;
		}
		const limits = [ ...conf.slice( 6, 12 ) ];
		while ( limits.length && ! limits[ limits.length - 1 ] ) {
			limits.pop();
		}
		return 'hvc1.' + [ '', 'A', 'B', 'C' ][ conf[ 1 ] >> 6 ] + ( conf[ 1 ] & 31 ) + '.' + ( back >>> 0 ).toString( 16 ) +
			'.' + ( conf[ 1 ] & 32 ? 'H' : 'L' ) + conf[ 12 ] + limits.map( ( x ) => '.' + x.toString( 16 ).toUpperCase() ).join( '' );
	}

	/** Some browsers play what they do not let decode: the film is watched, one picture at a time. */
	async function watch( film, each ) {
		const v = document.createElement( 'video' );
		const url = URL.createObjectURL( film.blob );
		const once = ( name ) => new Promise( ( yes, no ) => {
			const timer = setTimeout( () => no( new Error( 'time' ) ), 8000 );
			v.addEventListener( name, () => {
				clearTimeout( timer );
				yes();
			}, { once: true } );
			v.addEventListener( 'error', () => {
				clearTimeout( timer );
				no( new Error( 'video' ) );
			}, { once: true } );
		} );
		try {
			v.muted = true;
			v.playsInline = true;
			v.preload = 'auto';
			const ready = once( 'loadeddata' );
			v.src = url;
			await ready;
			if ( ! v.videoWidth ) {
				throw new Error( 'video' );
			}
			for ( const time of film.times ) {
				const at = ( time + film.into ) / 1e6;
				if ( Math.abs( v.currentTime - at ) > 0.0005 ) {
					const there = once( 'seeked' );
					v.currentTime = at;
					await there;
				}
				await each( v, time, true );
			}
		} finally {
			v.removeAttribute( 'src' );
			v.load();
			URL.revokeObjectURL( url );
		}
	}

	/** Decodes a list of { data, time, key }; each( picture, time, turned ) is called in order. film(): the same, to be watched. */
	async function decode( config, samples, each, film ) {
		const ok = window.VideoDecoder && await VideoDecoder.isConfigSupported( config ).catch( () => null );
		if ( ! ok || ! ok.supported ) {
			return watch( film(), each );
		}
		let wrong = null;
		const frames = [];
		const decoder = new VideoDecoder( { output: ( f ) => frames.push( f ), error: ( e ) => ( wrong = e ) } );
		const take = async () => {
			while ( frames.length ) {
				const f = frames.shift();
				try {
					await each( f, f.timestamp, false );
				} finally {
					f.close();
				}
			}
		};
		try {
			decoder.configure( config );
			for ( const s of samples ) {
				if ( wrong ) {
					throw wrong;
				}
				decoder.decode( new EncodedVideoChunk( { type: s.key ? 'key' : 'delta', timestamp: s.time, data: s.data } ) );
				while ( decoder.decodeQueueSize > 8 && ! wrong ) {
					await new Promise( ( done ) => setTimeout( done, 2 ) );
				}
				await take();
			}
			await decoder.flush();
			await take();
			if ( wrong ) {
				throw wrong;
			}
		} finally {
			frames.forEach( ( f ) => f.close() );
			if ( decoder.state !== 'closed' ) {
				decoder.close();
			}
		}
	}
	const canvasOf = ( w, h ) => Object.assign( document.createElement( 'canvas' ), { width: w, height: h } );

	/** From the wide colours of phones (Display P3) to those of the web, where the browser has not done it. */
	function narrow( canvas ) {
		const ctx = canvas.getContext( '2d' );
		const image = ctx.getImageData( 0, 0, canvas.width, canvas.height );
		const px = image.data;
		const light = Float32Array.from( { length: 256 }, ( x, i ) => ( i <= 10.31475 ? i / 255 / 12.92 : ( ( i / 255 + 0.055 ) / 1.055 ) ** 2.4 ) );
		const back = Uint8ClampedArray.from( { length: 4097 }, ( x, i ) => 255 * ( i / 4096 <= 0.0031308 ? ( i / 4096 ) * 12.92 : 1.055 * ( i / 4096 ) ** ( 1 / 2.4 ) - 0.055 ) );
		const put = ( n ) => back[ n <= 0 ? 0 : n >= 1 ? 4096 : Math.round( n * 4096 ) ];
		for ( let i = 0; i < px.length; i += 4 ) {
			const r = light[ px[ i ] ];
			const g = light[ px[ i + 1 ] ];
			const b = light[ px[ i + 2 ] ];
			px[ i ] = put( 1.2249402 * r - 0.2249402 * g );
			px[ i + 1 ] = put( -0.0420570 * r + 1.0420570 * g );
			px[ i + 2 ] = put( -0.0196376 * r - 0.0786361 * g + 1.0982735 * b );
		}
		ctx.putImageData( image, 0, 0 );
	}

	/* HEIC photos --------------------------------------------------------------------------------- */
	function readHeic( d ) {
		const meta = boxes( d, 0, d.byteLength ).find( ( b ) => b.type === 'meta' );
		const part = ( name ) => child( d, meta, name, 4 );
		const pitm = part( 'pitm' );
		const main = d.getUint8( pitm.from ) ? d.getUint32( pitm.from + 4 ) : d.getUint16( pitm.from + 4 );

		// What each item is.
		const kinds = {};
		const iinf = part( 'iinf' );
		boxes( d, iinf.from + ( d.getUint8( iinf.from ) ? 8 : 6 ), iinf.to ).forEach( ( b ) => {
			const v = d.getUint8( b.from );
			if ( v >= 2 ) {
				const id = v === 2 ? d.getUint16( b.from + 4 ) : d.getUint32( b.from + 4 );
				kinds[ id ] = type4( d, b.from + ( v === 2 ? 8 : 10 ) );
			}
		} );

		// Where each item is.
		const places = {};
		const iloc = part( 'iloc' );
		const version = d.getUint8( iloc.from );
		let at = iloc.from + 4;
		const num = ( size ) => {
			const n = size === 8 ? Number( d.getBigUint64( at ) ) : size === 4 ? d.getUint32( at ) : size === 2 ? d.getUint16( at ) : 0;
			at += size;
			return n;
		};
		const sizes = num( 2 );
		const [ offSize, lenSize, baseSize, idxSize ] = [ sizes >> 12, ( sizes >> 8 ) & 15, ( sizes >> 4 ) & 15, version ? sizes & 15 : 0 ];
		const items = num( version < 2 ? 2 : 4 );
		for ( let i = 0; i < items; i++ ) {
			const id = num( version < 2 ? 2 : 4 );
			const method = version ? num( 2 ) & 15 : 0;
			at += 2;
			const base = num( baseSize );
			const extents = [];
			for ( let k = num( 2 ); k > 0; k-- ) {
				num( idxSize );
				const off = base + num( offSize );
				extents.push( [ off, num( lenSize ) ] );
			}
			places[ id ] = { method, extents };
		}
		const idat = part( 'idat' );
		const data = ( id ) => {
			const { method, extents } = places[ id ];
			const start = method === 1 ? idat.from : 0;
			const parts = extents.map( ( [ off, len ] ) => bytes( d, start + off, start + off + len ) );
			const all = new Uint8Array( parts.reduce( ( n, p ) => n + p.length, 0 ) );
			parts.reduce( ( n, p ) => ( all.set( p, n ), n + p.length ), 0 );
			return all;
		};

		// The pieces that make each item.
		const made = {};
		const iref = part( 'iref' );
		if ( iref ) {
			const wide = d.getUint8( iref.from ) ? 4 : 2;
			const id = ( p ) => ( wide === 4 ? d.getUint32( p ) : d.getUint16( p ) );
			boxes( d, iref.from + 4, iref.to ).filter( ( b ) => b.type === 'dimg' ).forEach( ( b ) => {
				const n = d.getUint16( b.from + wide );
				made[ id( b.from ) ] = Array.from( { length: n }, ( x, i ) => id( b.from + wide + 2 + i * wide ) );
			} );
		}

		// What is known of each item.
		const iprp = part( 'iprp' );
		const list = boxes( d, child( d, iprp, 'ipco' ).from, child( d, iprp, 'ipco' ).to );
		const props = {};
		boxes( d, iprp.from, iprp.to ).filter( ( b ) => b.type === 'ipma' ).forEach( ( b ) => {
			const v = d.getUint8( b.from );
			const big = d.getUint8( b.from + 3 ) & 1;
			let p = b.from + 8;
			for ( let n = d.getUint32( b.from + 4 ); n > 0; n-- ) {
				const id = v ? d.getUint32( p ) : d.getUint16( p );
				p += v ? 4 : 2;
				props[ id ] = [];
				for ( let k = d.getUint8( p++ ); k > 0; k-- ) {
					props[ id ].push( list[ ( big ? d.getUint16( p ) & 0x7fff : d.getUint8( p ) & 0x7f ) - 1 ] );
					p += big ? 2 : 1;
				}
			}
		} );
		return { main, kinds, data, made, props };
	}

	async function heic( file, most = 2560 ) {
		if ( file.size > LIMIT ) {
			return null;
		}
		try {
			const d = new DataView( await file.arrayBuffer() );
			const f = readHeic( d );
			const of = ( id, name ) => ( f.props[ id ] || [] ).find( ( p ) => p && p.type === name );
			let tiles = [ f.main ];
			let cols = 1;
			let width = 0;
			let height = 0;
			if ( f.kinds[ f.main ] === 'grid' ) {
				const g = f.data( f.main );
				const v = new DataView( g.buffer );
				cols = g[ 3 ] + 1;
				[ width, height ] = g[ 1 ] & 1 ? [ v.getUint32( 4 ), v.getUint32( 8 ) ] : [ v.getUint16( 4 ), v.getUint16( 6 ) ];
				tiles = f.made[ f.main ];
			}
			if ( ! tiles || ! tiles.every( ( id ) => f.kinds[ id ] === 'hvc1' ) ) {
				return null;
			}
			const ispe = of( tiles[ 0 ], 'ispe' );
			const [ tw, th ] = [ d.getUint32( ispe.from + 4 ), d.getUint32( ispe.from + 8 ) ];
			width = width || tw;
			height = height || th;
			const hvcc = of( tiles[ 0 ], 'hvcC' );
			const conf = bytes( d, hvcc.from, hvcc.to );
			const config = { codec: codecName( conf ), description: conf, codedWidth: tw, codedHeight: th };
			// The colours of the photo. Phones write a profile: Display P3, or else sRGB.
			const colr = of( f.main, 'colr' ) || of( tiles[ 0 ], 'colr' );
			const words = colr ? String.fromCharCode( ...bytes( d, colr.from, Math.min( colr.to, colr.from + 4096 ) ) ).replace( /\0/g, '' ) : '';
			const p3 = /Display P3/.test( words ) || ( /^nclx/.test( words ) && d.getUint16( colr.from + 4 ) === 12 );
			config.colorSpace = { primaries: p3 ? 'smpte432' : 'bt709', transfer: 'iec61966-2-1', matrix: 'smpte170m', fullRange: true };

			const scale = Math.min( 1, most / Math.max( width, height ) );
			// Turned and mirrored as the file says, in its order.
			const turn = ( f.props[ f.main ] || [] ).filter( ( p ) => p && ( p.type === 'irot' || p.type === 'imir' ) );
			const whole = canvasOf( width, height );
			const paint = whole.getContext( '2d' );
			const seen = new Set();
			const pieces = tiles.map( ( id, i ) => ( { data: f.data( id ), time: i * 100000, key: true } ) );
			let watched = false;
			await decode( config, pieces, ( frame, time, turned ) => {
				watched = turned;
				const i = Math.round( time / 100000 );
				seen.add( i );
				paint.drawImage( frame, ( i % cols ) * tw, Math.floor( i / cols ) * th, tw, th );
			}, () => ( {
				blob: writeMp4( [ {
					video: true,
					scale: 1000,
					width: tw,
					height: th,
					entry: pictureEntry( 'hvc1', tw, th, box( 'hvcC', conf ), box( 'colr', 'nclx', u16( p3 ? 12 : 1, 13, 6 ), u8( 128 ) ) ),
					samples: pieces,
					end: pieces.length * 100000,
				} ] ),
				times: pieces.map( ( x ) => x.time ),
				into: 50000,
			} ) );
			if ( seen.size !== tiles.length ) {
				return null;
			}
			let canvas = canvasOf( Math.round( width * scale ), Math.round( height * scale ) );
			let ctx = canvas.getContext( '2d' );
			ctx.imageSmoothingQuality = 'high';
			ctx.drawImage( whole, 0, 0, canvas.width, canvas.height );
			whole.width = whole.height = 0;
			if ( watched && p3 && 'mozInnerScreenX' in window ) {
				narrow( canvas );
			}
			turn.forEach( ( p ) => {
				const n = d.getUint8( p.from );
				const quarter = p.type === 'irot' ? n & 3 : 0;
				const next = quarter % 2 ? canvasOf( canvas.height, canvas.width ) : canvasOf( canvas.width, canvas.height );
				ctx = next.getContext( '2d' );
				ctx.translate( next.width / 2, next.height / 2 );
				if ( p.type === 'irot' ) {
					ctx.rotate( -quarter * Math.PI / 2 );
				} else {
					ctx.scale( n & 1 ? -1 : 1, n & 1 ? 1 : -1 );
				}
				ctx.drawImage( canvas, -canvas.width / 2, -canvas.height / 2 );
				canvas = next;
			} );
			const blob = await new Promise( ( done ) => canvas.toBlob( done, 'image/jpeg', 0.9 ) );
			return blob ? new File( [ blob ], file.name.replace( /\.\w+$/, '' ) + '.jpg', { type: 'image/jpeg', lastModified: file.lastModified } ) : null;
		} catch ( e ) {
			return null;
		}
	}

	/* The photo as a film, for browsers that play it but do not decode it ------------------------ */
	const join = ( ...parts ) => {
		const list = parts.flat( Infinity ).map( ( p ) => ( typeof p === 'string' ? Uint8Array.from( p, ( c ) => c.charCodeAt( 0 ) ) : p ) );
		const all = new Uint8Array( list.reduce( ( n, p ) => n + p.length, 0 ) );
		list.reduce( ( n, p ) => ( all.set( p, n ), n + p.length ), 0 );
		return all;
	};
	const u8 = ( ...n ) => Uint8Array.from( n );
	const u16 = ( ...n ) => u8( ...n.flatMap( ( x ) => [ ( x >> 8 ) & 255, x & 255 ] ) );
	const u32 = ( ...n ) => u8( ...n.flatMap( ( x ) => [ ( x >>> 24 ) & 255, ( x >>> 16 ) & 255, ( x >>> 8 ) & 255, x & 255 ] ) );
	const list32 = ( n ) => {
		const v = new DataView( new ArrayBuffer( n.length * 4 ) );
		n.forEach( ( x, i ) => v.setUint32( i * 4, x ) );
		return new Uint8Array( v.buffer );
	};
	const box = ( name, ...parts ) => {
		const body = join( ...parts );
		return join( u32( body.length + 8 ), name, body );
	};
	const full = ( name, flags, ...parts ) => box( name, u32( flags ), ...parts );
	const MATRIX = u32( 65536, 0, 0, 0, 65536, 0, 0, 0, 1073741824 );

	/** tracks: { video, scale, width, height, entry, samples: [ { data, time (µs), key } ], end (µs) } */
	function writeMp4( tracks ) {
		tracks.forEach( ( t ) => {
			t.ticks = t.samples.map( ( s ) => Math.round( ( s.time * t.scale ) / 1e6 ) );
			const first = t.ticks[ 0 ];
			t.ticks = t.ticks.map( ( x ) => x - first );
			t.total = Math.max( Math.round( ( t.end * t.scale ) / 1e6 ), t.ticks[ t.ticks.length - 1 ] + 1 );
			t.steps = t.ticks.map( ( x, i ) => ( i + 1 < t.ticks.length ? t.ticks[ i + 1 ] : t.total ) - x );
		} );
		const ms = ( t ) => Math.round( ( t.total * 1000 ) / t.scale );
		const longest = Math.max( ...tracks.map( ms ) );
		const ftyp = box( 'ftyp', 'isom', u32( 512 ), 'isomiso2avc1mp41' );
		const head = ( offsets ) => box( 'moov',
			full( 'mvhd', 0, u32( 0, 0, 1000, longest, 65536 ), u16( 256 ), new Uint8Array( 10 ), MATRIX, new Uint8Array( 24 ), u32( tracks.length + 1 ) ),
			tracks.map( ( t, i ) => {
				const runs = [];
				t.steps.forEach( ( s ) => {
					const last = runs[ runs.length - 1 ];
					if ( last && last[ 1 ] === s ) {
						last[ 0 ]++;
					} else {
						runs.push( [ 1, s ] );
					}
				} );
				const keys = t.samples.flatMap( ( s, k ) => ( s.key ? [ k + 1 ] : [] ) );
				return box( 'trak',
					full( 'tkhd', 3, u32( 0, 0, i + 1, 0, ms( t ), 0, 0 ), u16( 0, 0, t.video ? 0 : 256, 0 ), MATRIX, u32( ( t.width || 0 ) * 65536, ( t.height || 0 ) * 65536 ) ),
					box( 'mdia',
						full( 'mdhd', 0, u32( 0, 0, t.scale, t.total ), u16( 0x55c4, 0 ) ),
						full( 'hdlr', 0, u32( 0 ), t.video ? 'vide' : 'soun', new Uint8Array( 12 ), u8( 0 ) ),
						box( 'minf',
							t.video ? full( 'vmhd', 1, new Uint8Array( 8 ) ) : full( 'smhd', 0, u32( 0 ) ),
							box( 'dinf', full( 'dref', 0, u32( 1 ), full( 'url ', 1 ) ) ),
							box( 'stbl',
								full( 'stsd', 0, u32( 1 ), t.entry ),
								full( 'stts', 0, u32( runs.length ), list32( runs.flat() ) ),
								t.video ? full( 'stss', 0, u32( keys.length ), list32( keys ) ) : [],
								full( 'stsc', 0, u32( 1, 1, t.samples.length, 1 ) ),
								full( 'stsz', 0, u32( 0, t.samples.length ), list32( t.samples.map( ( s ) => s.data.length ) ) ),
								full( 'stco', 0, u32( 1, offsets[ i ] ) )
							)
						)
					)
				);
			} )
		);
		const start = ftyp.length + head( tracks.map( () => 0 ) ).length + 8;
		let at = start;
		const offsets = tracks.map( ( t ) => {
			const here = at;
			at += t.samples.reduce( ( n, s ) => n + s.data.length, 0 );
			return here;
		} );
		return new Blob( [ ftyp, head( offsets ), u32( at - start + 8 ), Uint8Array.from( 'mdat', ( c ) => c.charCodeAt( 0 ) ), ...tracks.flatMap( ( t ) => t.samples.map( ( s ) => s.data ) ) ], { type: 'video/mp4' } );
	}
	const pictureEntry = ( name, w, h, ...more ) => box( name, new Uint8Array( 6 ), u16( 1 ), new Uint8Array( 16 ), u16( w, h ), u32( 0x480000, 0x480000, 0 ), u16( 1 ), new Uint8Array( 32 ), u16( 24, 65535 ), ...more );

	window.TaseloConvert = { heic };
}() );
