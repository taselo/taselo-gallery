/**
 * The Taselo player: our own buttons under a video. Also exposes window.TaseloPlayer for the shared lightbox.
 * YouTube and Vimeo can have these same controls, under the video: they are told what to do with messages to
 * their own frame, and no script of theirs is loaded. When the frame does not answer, its own controls stay.
 *
 * Without JavaScript every player still works (native controls, links).
 * Keyboard (when the player has focus): Space/K play-pause, ←/→ 5 s, ↑/↓ volume,
 * M mute, F fills the screen, C subtitles, 0–9 jump to 0–90 %.
 */
( function () {
	'use strict';

	/* Text in the site's language (added by the plugin), or English. */
	const t = ( text ) => ( window.taseloI18n || {} )[ text ] || text;

	const SPEEDS = [ 1, 1.25, 1.5, 1.75, 2, 0.75 ];
	const ICONS = {
		play: '<path d="M8 5.5v13l11-6.5z" fill="currentColor"/>',
		pause: '<path d="M7 5h3.5v14H7zM13.5 5H17v14h-3.5z" fill="currentColor"/>',
		volume: '<path d="M4 9.5h3.5L12 5.5v13l-4.5-4H4z" fill="currentColor"/><path d="M15.5 9a4 4 0 0 1 0 6M18 6.5a7.5 7.5 0 0 1 0 11" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>',
		muted: '<path d="M4 9.5h3.5L12 5.5v13l-4.5-4H4z" fill="currentColor"/><path d="m16 9.5 5 5m0-5-5 5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>',
		full: '<path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>',
		pip: '<rect x="3" y="5" width="18" height="14" rx="2" fill="none" stroke="currentColor" stroke-width="1.8"/><rect x="12" y="11" width="7" height="6" rx="1" fill="currentColor"/>',
		cc: '<rect x="3" y="5" width="18" height="14" rx="3" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M10.5 10.2a2.3 2.3 0 1 0 0 3.6M17 10.2a2.3 2.3 0 1 0 0 3.6" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>',
		download: '<path d="M12 4v11m0 0-4.5-4.5M12 15l4.5-4.5M5 20h14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>',
		prev: '<path d="M6 5h2v14H6zM19 5v14L9 12z" fill="currentColor"/>',
		next: '<path d="M16 5h2v14h-2zM5 5v14l10-7z" fill="currentColor"/>',
	};
	const svg = ( name ) => '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true">' + ICONS[ name ] + '</svg>';
	const time = ( s ) => {
		if ( ! isFinite( s ) ) {
			return '0:00';
		}
		s = Math.max( 0, Math.floor( s ) );
		const h = Math.floor( s / 3600 );
		const m = Math.floor( ( s % 3600 ) / 60 );
		const sec = String( s % 60 ).padStart( 2, '0' );
		return h ? h + ':' + String( m ).padStart( 2, '0' ) + ':' + sec : m + ':' + sec;
	};

	/** Adds custom controls to a .tsl-player element containing <video> or <audio>, or to a Remote. */
	function enhance( player, remote ) {
		if ( ! player || player.dataset.enhanced ) {
			return;
		}
		const media = remote || player.querySelector( '.tsl-player__media' );
		if ( ! media || media.dataset.ambient ) {
			return; // background videos stay without controls
		}
		player.dataset.enhanced = '1';
		const isVideo = player.dataset.kind === 'video';
		media.removeAttribute( 'controls' );
		player.tabIndex = 0;
		player.setAttribute( 'role', 'region' );
		if ( ! player.getAttribute( 'aria-label' ) ) {
			player.setAttribute( 'aria-label', t( isVideo ? 'Video player' : 'Audio player' ) );
		}

		const speed = player.dataset.speed === '1';
		const download = player.dataset.download === '1';
		const hasTrack = !! media.querySelector( 'track' );
		const canPip = isVideo && ! remote && document.pictureInPictureEnabled;
		const canFull = isVideo && ( player.requestFullscreen || player.webkitRequestFullscreen );

		const bar = document.createElement( 'div' );
		bar.className = 'tsl-player__bar';
		bar.innerHTML =
			( player.dataset.playlist ? `<button type="button" class="tsl-player__btn" data-act="prev" aria-label="${ t( 'Previous track' ) }">${ svg( 'prev' ) }</button>` : '' ) +
			`<button type="button" class="tsl-player__btn tsl-player__toggle" data-act="toggle" aria-label="${ t( 'Play' ) }">${ svg( 'play' ) }</button>` +
			( player.dataset.playlist ? `<button type="button" class="tsl-player__btn" data-act="next" aria-label="${ t( 'Next track' ) }">${ svg( 'next' ) }</button>` : '' ) +
			'<span class="tsl-player__time" data-cur>0:00</span>' +
			`<span class="tsl-player__track"><span class="tsl-player__buffer"></span><input class="tsl-player__seek" type="range" min="0" max="1000" step="1" value="0" aria-label="${ t( 'Seek' ) }"></span>` +
			'<span class="tsl-player__time" data-dur>0:00</span>' +
			( speed ? `<button type="button" class="tsl-player__btn tsl-player__speed" data-act="speed" aria-label="${ t( 'Playback speed' ) }">1×</button>` : '' ) +
			`<button type="button" class="tsl-player__btn" data-act="mute" aria-label="${ t( 'Mute' ) }">${ svg( 'volume' ) }</button>` +
			`<input class="tsl-player__vol" type="range" min="0" max="1" step="0.05" value="1" aria-label="${ t( 'Volume' ) }">` +
			( hasTrack ? `<button type="button" class="tsl-player__btn" data-act="cc" aria-pressed="true" aria-label="${ t( 'Subtitles' ) }">${ svg( 'cc' ) }</button>` : '' ) +
			( download ? `<a class="tsl-player__btn" data-dl href="${ media.currentSrc || media.src }" download aria-label="${ t( 'Download' ) }">${ svg( 'download' ) }</a>` : '' ) +
			( canPip ? `<button type="button" class="tsl-player__btn" data-act="pip" aria-label="${ t( 'Picture in picture' ) }">${ svg( 'pip' ) }</button>` : '' ) +
			( canFull ? `<button type="button" class="tsl-player__btn" data-act="full" aria-label="${ t( 'Fill the screen' ) }">${ svg( 'full' ) }</button>` : '' );

		if ( remote ) {
			player.appendChild( bar );
		} else if ( isVideo ) {
			const big = document.createElement( 'button' );
			big.type = 'button';
			big.className = 'tsl-player__big';
			big.setAttribute( 'aria-label', t( 'Play' ) );
			big.innerHTML = svg( 'play' );
			big.addEventListener( 'click', () => media.play() );
			player.appendChild( big );
			player.appendChild( bar );
		} else {
			player.querySelector( '.tsl-player__body' ).appendChild( bar );
		}

		const toggleBtn = bar.querySelector( '[data-act="toggle"]' );
		const seek = bar.querySelector( '.tsl-player__seek' );
		const buffer = bar.querySelector( '.tsl-player__buffer' );
		const cur = bar.querySelector( '[data-cur]' );
		const dur = bar.querySelector( '[data-dur]' );
		const vol = bar.querySelector( '.tsl-player__vol' );
		const muteBtn = bar.querySelector( '[data-act="mute"]' );
		let seeking = false;

		const play = () => {
			// Pause every other Taselo player on the page.
			document.querySelectorAll( '.tsl-player__media' ).forEach( ( m ) => m !== media && ! m.dataset.ambient && m.pause() );
			return media.play();
		};
		const toggle = () => ( media.paused ? play() : media.pause() );
		const setFill = () => seek.style.setProperty( '--p', seek.value / 10 + '%' );
		const update = () => {
			if ( ! seeking && media.duration ) {
				seek.value = Math.round( ( media.currentTime / media.duration ) * 1000 );
				setFill();
			}
			cur.textContent = time( media.currentTime );
		};
		const playing = () => {
			const on = ! media.paused;
			player.classList.toggle( 'is-playing', on );
			toggleBtn.innerHTML = svg( on ? 'pause' : 'play' );
			toggleBtn.setAttribute( 'aria-label', t( on ? 'Pause' : 'Play' ) );
		};

		media.addEventListener( 'loadedmetadata', () => {
			dur.textContent = time( media.duration );
			const start = Number( player.dataset.start || 0 );
			if ( start && media.currentTime < 1 ) {
				media.currentTime = start;
			}
		} );
		media.addEventListener( 'timeupdate', update );
		media.addEventListener( 'play', playing );
		media.addEventListener( 'pause', playing );
		media.addEventListener( 'ended', () => {
			playing();
			player.dispatchEvent( new CustomEvent( 'tsl:ended', { bubbles: true } ) );
		} );
		media.addEventListener( 'progress', () => {
			if ( media.buffered.length && media.duration ) {
				buffer.style.width = ( media.buffered.end( media.buffered.length - 1 ) / media.duration ) * 100 + '%';
			}
		} );
		media.addEventListener( 'volumechange', () => {
			vol.value = media.muted ? 0 : media.volume;
			vol.style.setProperty( '--p', vol.value * 100 + '%' );
			muteBtn.innerHTML = svg( media.muted || media.volume === 0 ? 'muted' : 'volume' );
			muteBtn.setAttribute( 'aria-label', t( media.muted ? 'Unmute' : 'Mute' ) );
		} );
		media.addEventListener( 'click', toggle );
		media.addEventListener( 'dblclick', () => bar.querySelector( '[data-act="full"]' ) && bar.querySelector( '[data-act="full"]' ).click() );

		seek.addEventListener( 'input', () => {
			seeking = true;
			setFill();
			if ( media.duration ) {
				cur.textContent = time( ( seek.value / 1000 ) * media.duration );
			}
		} );
		seek.addEventListener( 'change', () => {
			if ( media.duration ) {
				media.currentTime = ( seek.value / 1000 ) * media.duration;
			}
			seeking = false;
		} );
		vol.addEventListener( 'input', () => {
			media.volume = Number( vol.value );
			media.muted = media.volume === 0;
		} );

		bar.addEventListener( 'click', ( e ) => {
			const b = e.target.closest( '[data-act]' );
			if ( ! b ) {
				return;
			}
			const act = b.dataset.act;
			if ( act === 'toggle' ) {
				toggle();
			} else if ( act === 'mute' ) {
				media.muted = ! media.muted;
			} else if ( act === 'speed' ) {
				const i = ( SPEEDS.indexOf( media.playbackRate ) + 1 ) % SPEEDS.length;
				media.playbackRate = SPEEDS[ i ];
				b.textContent = SPEEDS[ i ] + '×';
			} else if ( act === 'cc' ) {
				const t = media.textTracks[ 0 ];
				if ( t ) {
					t.mode = t.mode === 'showing' ? 'hidden' : 'showing';
					b.setAttribute( 'aria-pressed', String( t.mode === 'showing' ) );
				}
			} else if ( act === 'pip' ) {
				document.pictureInPictureElement ? document.exitPictureInPicture() : media.requestPictureInPicture();
			} else if ( act === 'full' ) {
				if ( document.fullscreenElement ) {
					document.exitFullscreen();
				} else {
					( player.requestFullscreen || player.webkitRequestFullscreen ).call( player );
				}
			} else if ( act === 'prev' || act === 'next' ) {
				player.dispatchEvent( new CustomEvent( 'tsl:' + act, { bubbles: true } ) );
			}
		} );

		player.addEventListener( 'keydown', ( e ) => {
			if ( e.target.matches( 'input[type=range]' ) && ( e.key === 'ArrowLeft' || e.key === 'ArrowRight' || e.key === 'ArrowUp' || e.key === 'ArrowDown' ) ) {
				return;
			}
			const k = e.key.toLowerCase();
			if ( k === ' ' || k === 'k' ) {
				if ( e.target.closest( 'button, a' ) && k === ' ' ) {
					return;
				}
				e.preventDefault();
				toggle();
			} else if ( k === 'arrowleft' || k === 'arrowright' ) {
				e.preventDefault();
				media.currentTime = Math.max( 0, media.currentTime + ( k === 'arrowleft' ? -5 : 5 ) );
			} else if ( k === 'arrowup' || k === 'arrowdown' ) {
				e.preventDefault();
				media.muted = false;
				media.volume = Math.min( 1, Math.max( 0, media.volume + ( k === 'arrowup' ? 0.1 : -0.1 ) ) );
			} else if ( k === 'm' ) {
				media.muted = ! media.muted;
			} else if ( k === 'f' ) {
				const f = bar.querySelector( '[data-act="full"]' );
				if ( f ) {
					f.click();
				}
			} else if ( k === 'c' ) {
				const c = bar.querySelector( '[data-act="cc"]' );
				if ( c ) {
					c.click();
				}
			} else if ( /^[0-9]$/.test( k ) && media.duration ) {
				media.currentTime = ( Number( k ) / 10 ) * media.duration;
			}
		} );

		// Video: hide the controls while playing and the mouse is still.
		if ( isVideo && ! remote ) {
			let idle;
			const wake = () => {
				player.classList.remove( 'is-idle' );
				clearTimeout( idle );
				idle = setTimeout( () => ! media.paused && player.classList.add( 'is-idle' ), 2500 );
			};
			[ 'mousemove', 'touchstart', 'keydown', 'focusin' ].forEach( ( ev ) => player.addEventListener( ev, wake, { passive: true } ) );
			media.addEventListener( 'pause', () => player.classList.remove( 'is-idle' ) );
		}

		player.taseloLoad = ( src, autoplay ) => {
			media.src = src;
			const dl = bar.querySelector( '[data-dl]' );
			if ( dl ) {
				dl.href = src;
			}
			seek.value = 0;
			setFill();
			buffer.style.width = '0';
			cur.textContent = '0:00';
			if ( autoplay ) {
				play();
			}
		};
		player.taselo = { play, toggle, media };
	}

	/** A YouTube or Vimeo frame that behaves like a <video>: same properties, same events. */
	class Remote extends EventTarget {
		constructor( frame, provider ) {
			super();
			Object.assign( this, { frame, provider, dataset: {}, textTracks: [], paused: true, ended: false, duration: NaN, linked: false, loaded: 0 } );
			Object.assign( this, { _time: 0, _volume: 1, _muted: false, _rate: 1 } );
			this.home = provider === 'youtube' ? 'https://www.youtube-nocookie.com' : 'https://player.vimeo.com';
			this.hear = ( e ) => {
				if ( e.source !== frame.contentWindow || e.origin !== this.home ) {
					return;
				}
				if ( ! frame.isConnected ) {
					this.leave();
					return;
				}
				let m = e.data;
				try {
					m = typeof m === 'string' ? JSON.parse( m ) : m;
				} catch ( x ) {
					return;
				}
				if ( m && typeof m === 'object' ) {
					this[ provider ]( m );
				}
			};
			window.addEventListener( 'message', this.hear );
			// Says hello until it is answered.
			let left = 40;
			this.hello = setInterval( () => {
				if ( this.linked || ! frame.isConnected || ! left-- ) {
					clearInterval( this.hello );
					if ( ! this.linked ) {
						this.leave();
						this.tell( 'tsl:alone' );
					}
					return;
				}
				this.send( provider === 'youtube' ? { event: 'listening', id: 1, channel: 'widget' } : { method: 'ping' } );
			}, 250 );
		}
		leave() {
			clearInterval( this.hello );
			window.removeEventListener( 'message', this.hear );
		}
		tell( name ) {
			this.dispatchEvent( new Event( name ) );
		}
		send( m ) {
			if ( this.frame.contentWindow ) {
				this.frame.contentWindow.postMessage( JSON.stringify( m ), this.home );
			}
		}
		ask( youtube, vimeo, value ) {
			if ( this.provider === 'youtube' ) {
				this.send( { event: 'command', func: youtube, args: value === undefined ? [] : [].concat( value ), id: 1, channel: 'widget' } );
			} else {
				this.send( Object.assign( { method: vimeo }, value === undefined ? {} : { value: [].concat( value )[ 0 ] } ) );
			}
		}
		link() {
			if ( ! this.linked ) {
				this.linked = true;
				clearInterval( this.hello );
				this.tell( 'tsl:linked' );
			}
		}
		length( seconds ) {
			if ( seconds > 0 && seconds !== this.duration ) {
				this.duration = seconds;
				this.tell( 'loadedmetadata' );
			}
		}
		state( playing, ended ) {
			const was = this.paused;
			this.paused = ! playing;
			this.ended = !! ended;
			if ( was === playing ) {
				this.tell( playing ? 'play' : 'pause' );
			}
			if ( ended ) {
				this.tell( 'ended' );
			}
		}
		youtube( m ) {
			const i = m.info;
			if ( m.event === 'onReady' || m.event === 'initialDelivery' || m.event === 'infoDelivery' ) {
				this.link();
			}
			if ( ! i || typeof i !== 'object' ) {
				return;
			}
			this.length( i.duration );
			if ( typeof i.currentTime === 'number' ) {
				this._time = i.currentTime;
				this.tell( 'timeupdate' );
			}
			if ( typeof i.videoLoadedFraction === 'number' ) {
				this.loaded = i.videoLoadedFraction;
				this.tell( 'progress' );
			}
			if ( typeof i.volume === 'number' || typeof i.muted === 'boolean' ) {
				this._volume = typeof i.volume === 'number' ? i.volume / 100 : this._volume;
				this._muted = typeof i.muted === 'boolean' ? i.muted : this._muted;
				this.tell( 'volumechange' );
			}
			if ( i.playbackRate ) {
				this._rate = i.playbackRate;
				this.tell( 'ratechange' );
			}
			if ( [ 0, 1, 2, 5 ].includes( i.playerState ) ) {
				this.state( i.playerState === 1, i.playerState === 0 && ! this.ended );
			}
		}
		vimeo( m ) {
			const d = m.data || {};
			m.event = { playProgress: 'timeupdate', loadProgress: 'progress', finish: 'ended' }[ m.event ] || m.event; // Vimeo still uses the names of before
			if ( ! this.linked && ( m.event === 'ready' || m.method === 'ping' ) ) {
				this.link();
				[ 'play', 'pause', 'ended', 'timeupdate', 'progress', 'volumechange', 'playbackratechange' ].forEach( ( value ) => this.send( { method: 'addEventListener', value } ) );
				[ 'getDuration', 'getVolume', 'getPaused', 'getMuted' ].forEach( ( method ) => this.send( { method } ) );
			}
			if ( m.method === 'getDuration' ) {
				this.length( m.value );
			} else if ( m.method === 'getPaused' && typeof m.value === 'boolean' ) {
				this.state( ! m.value );
			} else if ( m.method === 'getMuted' && typeof m.value === 'boolean' ) {
				this._muted = m.value;
				this.tell( 'volumechange' );
			} else if ( ( m.method === 'getVolume' && typeof m.value === 'number' ) || ( m.event === 'volumechange' && typeof d.volume === 'number' ) ) {
				this._volume = m.method ? m.value : d.volume;
				this._muted = typeof d.muted === 'boolean' ? d.muted : this._muted && ! this._volume;
				this.tell( 'volumechange' );
			} else if ( m.event === 'timeupdate' ) {
				this.length( d.duration );
				this._time = d.seconds || 0;
				this.tell( 'timeupdate' );
			} else if ( m.event === 'progress' ) {
				this.loaded = d.percent || 0;
				this.tell( 'progress' );
			} else if ( m.event === 'playbackratechange' ) {
				this._rate = d.playbackRate || 1;
				this.tell( 'ratechange' );
			} else if ( m.event === 'play' || m.event === 'pause' || m.event === 'ended' ) {
				this.state( m.event === 'play', m.event === 'ended' );
			}
		}
		/* As a <video> does it. */
		play() {
			this.ask( 'playVideo', 'play' );
			return Promise.resolve();
		}
		pause() {
			this.ask( 'pauseVideo', 'pause' );
		}
		get currentTime() {
			return this._time;
		}
		set currentTime( s ) {
			this._time = s;
			this.ask( 'seekTo', 'setCurrentTime', this.provider === 'youtube' ? [ s, true ] : s );
			this.tell( 'timeupdate' );
		}
		get volume() {
			return this._volume;
		}
		set volume( v ) {
			this._volume = v;
			this.ask( 'setVolume', 'setVolume', this.provider === 'youtube' ? Math.round( v * 100 ) : v );
			this.tell( 'volumechange' );
		}
		get muted() {
			return this._muted;
		}
		set muted( on ) {
			if ( on === this._muted ) {
				return;
			}
			this._muted = on;
			if ( this.provider === 'youtube' ) {
				this.ask( on ? 'mute' : 'unMute' );
			} else {
				this.ask( '', 'setMuted', on );
			}
			this.tell( 'volumechange' );
		}
		get playbackRate() {
			return this._rate;
		}
		set playbackRate( r ) {
			this._rate = r;
			this.ask( 'setPlaybackRate', 'setPlaybackRate', r );
		}
		get buffered() {
			return { length: this.loaded && this.duration ? 1 : 0, end: () => this.loaded * this.duration };
		}
		removeAttribute() {}
		querySelector() {
			return null;
		}
	}

	/** A YouTube or Vimeo video with these controls under it. opts: { provider, embed, title } */
	function mountRemote( container, opts ) {
		const play = document.createElement( 'div' );
		play.className = 'tsl-av tsl-av--remote tsl-av--dark';
		const player = document.createElement( 'div' );
		player.className = 'tsl-player';
		Object.assign( player.dataset, { kind: 'video', speed: '1' } );
		const view = document.createElement( 'div' );
		view.className = 'tsl-player__view';
		const frame = document.createElement( 'iframe' );
		const plain = opts.embed;
		frame.title = opts.title || t( 'Video' );
		frame.allow = 'autoplay; fullscreen; picture-in-picture; encrypted-media';
		frame.allowFullscreen = true;
		frame.referrerPolicy = 'strict-origin-when-cross-origin';
		// Vimeo's own controls go away, where the account of the video allows it. YouTube's always stay.
		frame.src = plain + ( opts.provider === 'youtube' ? '&enablejsapi=1&origin=' + encodeURIComponent( window.location.origin ) : '&controls=0' );
		view.append( frame );
		player.append( view );
		play.append( player );
		container.replaceChildren( play );
		const media = new Remote( frame, opts.provider );
		enhance( player, media );
		media.addEventListener( 'tsl:linked', () => player.classList.add( 'is-linked' ) );
		media.addEventListener( 'ratechange', () => {
			const b = player.querySelector( '[data-act="speed"]' );
			if ( b ) {
				b.textContent = media.playbackRate + '×';
			}
		} );
		media.addEventListener( 'tsl:alone', () => {
			// No answer: the video as it comes, with its own controls.
			player.querySelector( '.tsl-player__bar' ).remove();
			player.removeAttribute( 'tabindex' );
			if ( opts.provider === 'vimeo' ) {
				frame.src = plain;
			}
		} );
		player.focus();
		return media;
	}

	window.TaseloPlayer = Object.assign( window.TaseloPlayer || {}, { enhance, mountRemote } );

} )();
