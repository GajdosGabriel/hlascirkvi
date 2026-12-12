/*
 * Vlastný ľahký obal nad YouTube IFrame Player API (controls=0).
 * Odstraňuje spodnú lištu s odkazmi na YouTube a po pozastavení či skončení
 * drží diváka na tomto webe.
 */

let apiPromise = null;

function loadYtApi() {
    if (window.YT && window.YT.Player) {
        return Promise.resolve(window.YT);
    }
    if (apiPromise) {
        return apiPromise;
    }
    apiPromise = new Promise((resolve, reject) => {
        const prevReady = window.onYouTubeIframeAPIReady;
        window.onYouTubeIframeAPIReady = () => {
            if (typeof prevReady === 'function') prevReady();
            resolve(window.YT);
        };
        const script = document.createElement('script');
        script.src = 'https://www.youtube.com/iframe_api';
        script.async = true;
        script.onerror = () => {
            apiPromise = null;
            reject(new Error('YouTube API failed to load'));
        };
        document.head.appendChild(script);
    });
    return apiPromise;
}

function formatTime(sec) {
    sec = Math.max(0, Math.floor(sec || 0));
    const h = Math.floor(sec / 3600);
    const m = Math.floor((sec % 3600) / 60);
    const s = sec % 60;
    const mm = h > 0 ? String(m).padStart(2, '0') : String(m);
    const ss = String(s).padStart(2, '0');
    return h > 0 ? `${h}:${mm}:${ss}` : `${mm}:${ss}`;
}

function fallbackIframe(target, videoId, label) {
    const iframe = document.createElement('iframe');
    iframe.src =
        'https://www.youtube-nocookie.com/embed/' +
        encodeURIComponent(videoId) +
        '?autoplay=1&rel=0&playsinline=1&iv_load_policy=3';
    iframe.title = label || 'Video';
    iframe.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share';
    iframe.allowFullscreen = true;
    target.replaceWith(iframe);
    iframe.focus();
}

export function mountYtPlayer(target, options = {}) {
    const videoId = options.videoId;
    if (!videoId) return null;

    const label = options.title || 'Video';
    const nextUrl = options.nextUrl || '';
    const nextTitle = options.nextTitle || '';
    const compact = Boolean(options.compact);

    const wrap = document.createElement('div');
    wrap.className = compact ? 'ar-yt ar-yt--compact' : 'ar-yt';
    wrap.tabIndex = 0;
    wrap.setAttribute('role', 'region');
    wrap.setAttribute('aria-label', label);

    const mountId = 'ar-yt-' + Math.random().toString(36).slice(2, 9);
    wrap.innerHTML =
        `<div class="ar-yt__frame"><div id="${mountId}"></div></div>` +
        '<button type="button" class="ar-yt__hit" aria-label="Prehrať alebo pozastaviť"></button>' +
        '<button type="button" class="ar-yt__center" hidden aria-label="Pokračovať v prehrávaní">' +
            '<span class="ar-yt__center-btn"><i class="ph-fill ph-play"></i></span>' +
        '</button>' +
        '<div class="ar-yt__end" hidden>' +
            '<div class="ar-yt__end-actions">' +
                '<button type="button" class="ar-yt__end-btn" data-yt-replay>' +
                    '<i class="ph ph-arrow-counter-clockwise"></i> Prehrať znova' +
                '</button>' +
            '</div>' +
        '</div>' +
        '<div class="ar-yt__controls">' +
            '<button type="button" class="ar-yt__btn" data-yt-toggle aria-label="Pozastaviť">' +
                '<i class="ph-fill ph-pause"></i>' +
            '</button>' +
            '<span class="ar-yt__time" data-yt-time>0:00 / 0:00</span>' +
            '<input type="range" class="ar-yt__seek" data-yt-seek min="0" max="1000" value="0" aria-label="Pozícia vo videu">' +
            '<button type="button" class="ar-yt__btn" data-yt-mute aria-label="Stlmiť">' +
                '<i class="ph ph-speaker-high"></i>' +
            '</button>' +
            '<button type="button" class="ar-yt__btn" data-yt-fs aria-label="Celá obrazovka">' +
                '<i class="ph ph-arrows-out"></i>' +
            '</button>' +
        '</div>';

    if (nextUrl) {
        const nextLink = document.createElement('a');
        nextLink.className = 'ar-yt__end-btn ar-yt__end-btn--primary';
        nextLink.href = nextUrl;
        nextLink.title = nextTitle;
        nextLink.innerHTML = 'Ďalšie video <i class="ph ph-arrow-right"></i>';
        wrap.querySelector('.ar-yt__end-actions').appendChild(nextLink);
    }

    if (options.replace === false) {
        target.replaceChildren(wrap);
    } else {
        target.replaceWith(wrap);
    }

    let player = null;
    let progressTimer = null;
    let idleTimer = null;

    const cleanup = () => {
        clearInterval(progressTimer);
        clearTimeout(idleTimer);
        if (player && typeof player.destroy === 'function') {
            try {
                player.destroy();
            } catch {
                // Ignorujeme, ak bol uzol už odpojený z DOM.
            }
        }
    };
    wrap._arYtCleanup = cleanup;

    loadYtApi()
        .then((YT) => {
            if (!wrap.isConnected) return;

            let seeking = false;
            const hit = wrap.querySelector('.ar-yt__hit');
            const center = wrap.querySelector('.ar-yt__center');
            const endScreen = wrap.querySelector('.ar-yt__end');
            const toggleBtn = wrap.querySelector('[data-yt-toggle]');
            const muteBtn = wrap.querySelector('[data-yt-mute]');
            const fsBtn = wrap.querySelector('[data-yt-fs]');
            const seek = wrap.querySelector('[data-yt-seek]');
            const timeEl = wrap.querySelector('[data-yt-time]');
            const replayBtn = wrap.querySelector('[data-yt-replay]');

            function bumpIdle() {
                wrap.classList.remove('is-idle');
                clearTimeout(idleTimer);
                if (wrap.classList.contains('is-playing')) {
                    idleTimer = setTimeout(() => {
                        wrap.classList.add('is-idle');
                    }, 2500);
                }
            }

            function syncProgress() {
                if (!wrap.isConnected) {
                    cleanup();
                    return;
                }
                if (!player || typeof player.getDuration !== 'function' || seeking) return;
                const dur = player.getDuration() || 0;
                const cur = player.getCurrentTime() || 0;
                const pct = dur > 0 ? (cur / dur) * 100 : 0;
                seek.value = dur > 0 ? Math.round((cur / dur) * 1000) : 0;
                seek.style.setProperty('--yt-pct', pct.toFixed(2) + '%');
                timeEl.textContent = dur > 0 ? `${formatTime(cur)} / ${formatTime(dur)}` : formatTime(cur);
            }

            function syncMute() {
                if (!player || typeof player.isMuted !== 'function') return;
                const muted = player.isMuted();
                muteBtn.innerHTML = muted
                    ? '<i class="ph ph-speaker-slash"></i>'
                    : '<i class="ph ph-speaker-high"></i>';
                muteBtn.setAttribute('aria-label', muted ? 'Zapnúť zvuk' : 'Stlmiť');
            }

            function togglePlay() {
                if (!player || typeof player.getPlayerState !== 'function') return;
                const st = player.getPlayerState();
                if (st === YT.PlayerState.PLAYING) {
                    player.pauseVideo();
                } else {
                    player.playVideo();
                }
            }

            function toggleFullscreen() {
                if (document.fullscreenElement === wrap) {
                    document.exitFullscreen();
                } else if (wrap.requestFullscreen) {
                    wrap.requestFullscreen();
                }
            }

            player = new YT.Player(mountId, {
                host: 'https://www.youtube-nocookie.com',
                videoId,
                playerVars: {
                    autoplay: 1,
                    controls: 0,
                    rel: 0,
                    playsinline: 1,
                    iv_load_policy: 3,
                    disablekb: 1,
                    origin: window.location.origin,
                },
                events: {
                    onReady(e) {
                        e.target.playVideo();
                        syncMute();
                        syncProgress();
                        progressTimer = setInterval(syncProgress, 250);
                    },
                    onStateChange(e) {
                        const st = e.data;
                        wrap.classList.toggle('is-playing', st === YT.PlayerState.PLAYING);
                        center.hidden = st !== YT.PlayerState.PAUSED;
                        endScreen.hidden = st !== YT.PlayerState.ENDED;

                        if (st === YT.PlayerState.PLAYING) {
                            toggleBtn.innerHTML = '<i class="ph-fill ph-pause"></i>';
                            toggleBtn.setAttribute('aria-label', 'Pozastaviť');
                            bumpIdle();
                        } else {
                            toggleBtn.innerHTML = '<i class="ph-fill ph-play"></i>';
                            toggleBtn.setAttribute('aria-label', 'Prehrať');
                            wrap.classList.remove('is-idle');
                            clearTimeout(idleTimer);
                        }
                        syncProgress();
                    },
                    onError() {
                        cleanup();
                        fallbackIframe(wrap, videoId, label);
                    },
                },
            });

            hit.addEventListener('click', togglePlay);
            hit.addEventListener('dblclick', toggleFullscreen);
            center.addEventListener('click', () => {
                if (player && player.playVideo) player.playVideo();
            });
            toggleBtn.addEventListener('click', togglePlay);
            replayBtn.addEventListener('click', () => {
                if (player && player.seekTo) {
                    endScreen.hidden = true;
                    player.seekTo(0, true);
                    player.playVideo();
                }
            });
            muteBtn.addEventListener('click', () => {
                if (!player) return;
                if (player.isMuted()) player.unMute();
                else player.mute();
                syncMute();
            });
            fsBtn.addEventListener('click', toggleFullscreen);

            seek.addEventListener('input', () => {
                seeking = true;
                const dur = player && player.getDuration ? player.getDuration() : 0;
                const pct = (Number(seek.value) / 1000) * 100;
                seek.style.setProperty('--yt-pct', pct.toFixed(2) + '%');
                if (dur > 0) {
                    timeEl.textContent = `${formatTime((Number(seek.value) / 1000) * dur)} / ${formatTime(dur)}`;
                }
            });
            seek.addEventListener('change', () => {
                const dur = player && player.getDuration ? player.getDuration() : 0;
                if (player && player.seekTo && dur > 0) {
                    player.seekTo((Number(seek.value) / 1000) * dur, true);
                }
                seeking = false;
            });

            wrap.addEventListener('mousemove', bumpIdle);
            wrap.addEventListener('pointerdown', bumpIdle);
            wrap.addEventListener('keydown', (e) => {
                bumpIdle();
                if (e.target === seek) return;
                if (e.key === ' ' || e.key === 'k' || e.key === 'K') {
                    e.preventDefault();
                    togglePlay();
                } else if (e.key === 'm' || e.key === 'M') {
                    muteBtn.click();
                } else if (e.key === 'f' || e.key === 'F') {
                    toggleFullscreen();
                } else if (e.key === 'ArrowLeft' && player && player.getCurrentTime) {
                    player.seekTo(Math.max(0, player.getCurrentTime() - 5), true);
                } else if (e.key === 'ArrowRight' && player && player.getCurrentTime) {
                    player.seekTo(player.getCurrentTime() + 5, true);
                }
            });

            document.addEventListener('fullscreenchange', () => {
                const isFs = document.fullscreenElement === wrap;
                fsBtn.innerHTML = isFs
                    ? '<i class="ph ph-arrows-in"></i>'
                    : '<i class="ph ph-arrows-out"></i>';
                fsBtn.setAttribute('aria-label', isFs ? 'Ukončiť celú obrazovku' : 'Celá obrazovka');
            });
        })
        .catch(() => {
            if (wrap.isConnected) {
                fallbackIframe(wrap, videoId, label);
            }
        });

    return wrap;
}

window.arMountYtPlayer = mountYtPlayer;
