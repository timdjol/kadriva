<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';

// Controls for a remote, a keyboard, a mouse and touch. `root` is the box that goes fullscreen and receives the keys.
const props = defineProps({
    video: { type: Object, required: true },
    root: { type: Object, required: true },
    title: { type: String, default: '' },
    hasNext: { type: Boolean, default: false },
});
const emit = defineEmits(['next']);

const RATES = [1, 1.25, 1.5, 2, 0.75];
const HIDE_AFTER = 4000;

const playing = ref(false);
const ended = ref(false);
const waiting = ref(false);
const current = ref(0);
const duration = ref(0);
const buffered = ref(0);
const pending = ref(null);
const muted = ref(false);
const volume = ref(1);
const rate = ref(1);
const visible = ref(true);
const fullscreen = ref(false);
const timeline = ref(null);
const buttons = ref(null);
const playButton = ref(null);

const listeners = new AbortController();
let hideTimer;
let seekTimer;
let streak = { direction: 0, count: 0, at: 0 };
let mediaKeyAt = 0;

const shown = computed(() => pending.value ?? current.value);
const percent = (value) => (duration.value ? `${Math.min(100, (value / duration.value) * 100)}%` : '0%');
const bigLabel = computed(() => {
    if (ended.value) return 'Смотреть ещё раз';
    return current.value > 5 ? `Продолжить с ${clock(current.value)}` : 'Смотреть';
});

function clock(value) {
    const total = Math.max(0, Math.floor(value || 0));
    const pad = (number) => String(number).padStart(2, '0');
    const hours = Math.floor(total / 3600);
    const minutes = Math.floor(total / 60) % 60;
    return hours ? `${hours}:${pad(minutes)}:${pad(total % 60)}` : `${minutes}:${pad(total % 60)}`;
}

function show() {
    visible.value = true;
    clearTimeout(hideTimer);
    hideTimer = setTimeout(hide, HIDE_AFTER);
}

function hide() {
    if (!playing.value || pending.value !== null) return;
    // A hidden button cannot keep the focus, and the next key press must still reach the player.
    if (props.root.contains(document.activeElement)) props.root.focus({ preventScroll: true });
    visible.value = false;
}

function play() {
    // The browser may refuse to start without a click; the big button stays on screen then.
    return props.video.play()?.catch(() => {});
}

function toggle() {
    if (props.video.paused) play();
    else props.video.pause();
    show();
}

function seekTo(value, delay = 0) {
    if (!duration.value) return;
    pending.value = Math.min(Math.max(0, value), Math.max(0, duration.value - 1));
    show();
    clearTimeout(seekTimer);
    seekTimer = setTimeout(commitSeek, delay);
}

function commitSeek() {
    if (pending.value === null) return;
    current.value = pending.value;
    props.video.currentTime = pending.value;
    pending.value = null;
    show();
}

/** Holding the arrow speeds up: 10, then 30, then 60 seconds a step. The film jumps once, after the last press. */
function step(direction) {
    const now = Date.now();
    const same = streak.direction === direction && now - streak.at < 450;
    streak = { direction, count: same ? streak.count + 1 : 1, at: now };
    const seconds = streak.count > 20 ? 60 : (streak.count > 6 ? 30 : 10);
    seekTo(shown.value + direction * seconds, 400);
}

function restart() {
    seekTo(0);
    play();
}

function nextRate() {
    rate.value = RATES[(RATES.indexOf(rate.value) + 1) % RATES.length];
    applyRate();
    show();
}

function applyRate() {
    props.video.playbackRate = rate.value;
}

function toggleMute() {
    props.video.muted = !props.video.muted;
    show();
}

function setVolume(event) {
    props.video.volume = Number(event.target.value);
    props.video.muted = props.video.volume === 0;
    show();
}

const nativeFullscreen = () => document.fullscreenElement || document.webkitFullscreenElement;

async function enterFullscreen() {
    const request = props.root.requestFullscreen || props.root.webkitRequestFullscreen;
    try {
        // Some browsers never answer, so do not wait for long.
        await Promise.race([request?.call(props.root), new Promise((resolve) => { setTimeout(resolve, request ? 1000 : 0); })]);
    } catch {
        // Refused: the fallback below does the job.
    }
    // No fullscreen here: stretch the player over the page instead.
    if (!nativeFullscreen() && !listeners.signal.aborted) props.root.classList.add('player-expanded');
    syncFullscreen();
}

function exitFullscreen() {
    props.root.classList.remove('player-expanded');
    if (nativeFullscreen()) (document.exitFullscreen || document.webkitExitFullscreen).call(document);
    syncFullscreen();
}

function syncFullscreen() {
    if (nativeFullscreen()) props.root.classList.remove('player-expanded');
    fullscreen.value = nativeFullscreen() === props.root || props.root.classList.contains('player-expanded');
}

function toggleFullscreen() {
    if (fullscreen.value) exitFullscreen();
    else enterFullscreen();
    show();
}

async function focusOn(element) {
    show();
    await nextTick();
    element?.focus({ preventScroll: true });
}

function moveInButtons(direction) {
    const list = [...buttons.value.querySelectorAll('button')].filter((button) => button.offsetParent !== null);
    focusOn(list[Math.min(list.length - 1, Math.max(0, list.indexOf(document.activeElement) + direction))]);
}

/** Returns false when the key is not for the player and the page may use it. */
function handleKey(event) {
    const { key, code, keyCode } = event;
    // 461 and 10009 are the Back buttons of LG and Samsung remotes.
    if (['Escape', 'GoBack', 'BrowserBack'].includes(key) || [461, 10009].includes(keyCode)) {
        if (!fullscreen.value) return false;
        exitFullscreen();
        return true;
    }
    if (code === 'KeyF') return toggleFullscreen(), true;
    if (code === 'KeyM') return toggleMute(), true;
    if (code === 'KeyK') return toggle(), true;

    const active = document.activeElement;
    const onButton = visible.value && buttons.value.contains(active);
    if (key === 'Enter' || key === ' ') {
        if (onButton || active?.classList.contains('player-big')) {
            // The button handles the press itself.
            event.stopPropagation();
            show();
            return null;
        }
        // Holding OK must not start and stop the film over and over.
        if (!event.repeat) toggle();
        focusOn(playButton.value);
        return true;
    }
    if (key === 'ArrowLeft' || key === 'ArrowRight') {
        const direction = key === 'ArrowRight' ? 1 : -1;
        if (onButton) {
            moveInButtons(direction);
        } else {
            step(direction);
            focusOn(timeline.value);
        }
        return true;
    }
    if (key === 'ArrowUp' || key === 'ArrowDown') {
        if (!visible.value) {
            focusOn(playButton.value);
            return true;
        }
        if (key === 'ArrowDown' && !onButton) {
            focusOn(playButton.value);
            return true;
        }
        if (key === 'ArrowUp' && onButton) {
            focusOn(timeline.value);
            return true;
        }
        // At the edge the page takes over, unless the player fills the screen.
        show();
        return fullscreen.value;
    }
    return false;
}

function onKeydown(event) {
    if (event.ctrlKey || event.altKey || event.metaKey || event.target.tagName === 'INPUT') return;
    if (handleKey(event)) {
        event.preventDefault();
        event.stopPropagation();
    }
}

/** Play and rewind keys of a remote work wherever the focus is. A TV may report one press twice, as a key and as a media action. */
function mediaAction(action) {
    const now = Date.now();
    if (action === 'toggle' || action === 'play' || action === 'pause') {
        if (now - mediaKeyAt < 300) return;
        mediaKeyAt = now;
    }
    if (action === 'play') play();
    else if (action === 'pause') props.video.pause();
    else if (action === 'toggle') toggle();
    else if (action === 'forward') step(1);
    else if (action === 'back') step(-1);
    else if (action === 'next' && props.hasNext) emit('next');
    show();
}

const MEDIA_KEYS = {
    MediaPlayPause: 'toggle', MediaPlay: 'play', MediaPause: 'pause', MediaStop: 'pause',
    MediaFastForward: 'forward', MediaRewind: 'back', MediaTrackNext: 'next',
};
const MEDIA_CODES = { 179: 'toggle', 10252: 'toggle', 415: 'play', 19: 'pause', 413: 'pause', 417: 'forward', 412: 'back' };

function onMediaKey(event) {
    const action = MEDIA_KEYS[event.key] || MEDIA_CODES[event.keyCode];
    if (!action) return;
    event.preventDefault();
    mediaAction(action);
}

function onSurfaceClick(event) {
    props.root.focus({ preventScroll: true });
    // The first tap on a touch screen only brings the controls back.
    if (event.pointerType === 'touch' && !visible.value) show();
    else toggle();
}

function pointerTime(event) {
    const box = timeline.value.getBoundingClientRect();
    return Math.min(1, Math.max(0, (event.clientX - box.left) / box.width)) * duration.value;
}

function onDrag(event) {
    if (event.type === 'pointerdown') timeline.value.setPointerCapture(event.pointerId);
    else if (!timeline.value.hasPointerCapture(event.pointerId)) return;
    seekTo(pointerTime(event), 60000);
}

function onDrop() {
    clearTimeout(seekTimer);
    commitSeek();
}

function sync() {
    const { video } = props;
    playing.value = !video.paused && !video.ended;
    ended.value = video.ended;
    current.value = video.currentTime;
    duration.value = Number.isFinite(video.duration) ? video.duration : 0;
    muted.value = video.muted;
    volume.value = video.volume;
    for (let index = 0; index < video.buffered.length; index++) {
        if (video.buffered.start(index) <= video.currentTime + 1) buffered.value = video.buffered.end(index);
    }
}

function setupMediaSession(on) {
    if (!('mediaSession' in navigator)) return;
    navigator.mediaSession.metadata = on && window.MediaMetadata ? new window.MediaMetadata({ title: props.title, artist: 'Kadriva' }) : null;
    const actions = { play: 'play', pause: 'pause', seekforward: 'forward', seekbackward: 'back', nexttrack: 'next' };
    for (const [name, action] of Object.entries(actions)) {
        try {
            navigator.mediaSession.setActionHandler(name, on ? () => mediaAction(action) : null);
        } catch {
            // An older browser does not know this action.
        }
    }
}

onMounted(() => {
    const { video, root } = props;
    const options = { signal: listeners.signal };
    const saved = Number(localStorage.getItem('cinema-volume') ?? 1);
    if (saved >= 0 && saved <= 1) video.volume = saved;
    for (const name of ['timeupdate', 'durationchange', 'progress', 'seeked', 'play', 'pause', 'ended', 'loadedmetadata', 'volumechange']) {
        video.addEventListener(name, sync, options);
    }
    video.addEventListener('waiting', () => { waiting.value = true; }, options);
    for (const name of ['playing', 'canplay', 'seeked', 'pause', 'error']) video.addEventListener(name, () => { waiting.value = false; }, options);
    for (const name of ['play', 'pause', 'ended']) video.addEventListener(name, show, options);
    video.addEventListener('loadedmetadata', applyRate, options);
    video.addEventListener('volumechange', () => localStorage.setItem('cinema-volume', String(video.volume)), options);
    root.addEventListener('keydown', onKeydown, options);
    root.addEventListener('pointermove', show, options);
    window.addEventListener('keydown', onMediaKey, options);
    for (const name of ['fullscreenchange', 'webkitfullscreenchange']) document.addEventListener(name, syncFullscreen, options);
    setupMediaSession(true);
    sync();
});

onBeforeUnmount(() => {
    listeners.abort();
    clearTimeout(hideTimer);
    clearTimeout(seekTimer);
    setupMediaSession(false);
    if (fullscreen.value) exitFullscreen();
});

defineExpose({ play, enterFullscreen, focus: () => focusOn(playButton.value) });
</script>

<template>
    <div class="player-ui" :class="{ 'is-hidden': !visible && playing, 'is-paused': !playing }">
        <div class="player-surface" @click="onSurfaceClick" @dblclick="toggleFullscreen"></div>
        <div v-if="waiting" class="player-spinner" role="status" aria-label="Загрузка"></div>
        <div v-if="!playing && !waiting && pending === null" class="player-center">
            <button type="button" class="player-big focusable" @click="toggle">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14l11-7z" /></svg><span>{{ bigLabel }}</span>
            </button>
            <button v-if="ended && hasNext" type="button" class="player-big player-big-next focusable" @click="emit('next')"><span>Следующая серия</span></button>
        </div>
        <div v-if="pending !== null" class="player-jump" aria-hidden="true">{{ clock(pending) }}</div>
        <p v-if="fullscreen" class="player-title">{{ title }}</p>
        <div class="player-bar">
            <div class="player-time">
                <span>{{ clock(shown) }}</span>
                <div
                    ref="timeline" class="player-timeline focusable" role="slider" tabindex="0" aria-label="Перемотка"
                    aria-valuemin="0" :aria-valuemax="Math.floor(duration)" :aria-valuenow="Math.floor(shown)" :aria-valuetext="`${clock(shown)} из ${clock(duration)}`"
                    @pointerdown="onDrag" @pointermove="onDrag" @pointerup="onDrop" @pointercancel="onDrop"
                >
                    <div class="player-track"><i class="player-buffered" :style="{ width: percent(buffered) }"></i><i class="player-played" :style="{ width: percent(shown) }"></i></div>
                    <b class="player-knob" :style="{ left: percent(shown) }"></b>
                </div>
                <span>{{ clock(duration) }}</span>
            </div>
            <div ref="buttons" class="player-buttons">
                <button type="button" class="focusable" aria-label="Смотреть с начала" title="С начала" @click="restart"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 5h2.5v14H6zM19 5v14l-9.5-7z" /></svg></button>
                <button type="button" class="focusable" aria-label="Назад на 10 секунд" @click="step(-1)">−10</button>
                <button ref="playButton" type="button" class="player-main focusable" :aria-label="playing ? 'Пауза' : 'Смотреть'" @click="toggle">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path :d="playing ? 'M6 5h4v14H6zM14 5h4v14h-4z' : 'M8 5v14l11-7z'" /></svg>
                </button>
                <button type="button" class="focusable" aria-label="Вперёд на 10 секунд" @click="step(1)">+10</button>
                <button v-if="hasNext" type="button" class="player-wide focusable" @click="emit('next')">Следующая серия</button>
                <span class="player-gap"></span>
                <button type="button" class="focusable" :aria-label="`Скорость ${rate}`" title="Скорость" @click="nextRate">{{ rate }}×</button>
                <button type="button" class="focusable" :aria-label="muted ? 'Включить звук' : 'Выключить звук'" title="Звук (M)" @click="toggleMute">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path :d="muted || volume === 0 ? 'M4 9v6h4l5 5V4L8 9zM16 9.4 17.4 8 19.5 10.1 21.6 8 23 9.4 20.9 11.5 23 13.6 21.6 15 19.5 12.9 17.4 15 16 13.6 18.1 11.5z' : 'M4 9v6h4l5 5V4L8 9zM15.5 8.2a5 5 0 0 1 0 7.6zM15.5 4.2a8.5 8.5 0 0 1 0 15.6v-2.2a6.5 6.5 0 0 0 0-11.2z'" /></svg>
                </button>
                <input class="player-volume" type="range" min="0" max="1" step="0.05" tabindex="-1" aria-label="Громкость" :value="muted ? 0 : volume" @input="setVolume" />
                <button type="button" class="focusable" :aria-label="fullscreen ? 'Выйти из полного экрана' : 'На весь экран'" title="На весь экран (F)" @click="toggleFullscreen">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path :d="fullscreen ? 'M9 4h2v7H4V9h5zM13 4h2v5h5v2h-7zM4 13h7v7H9v-5H4zM13 13h7v2h-5v5h-2z' : 'M4 4h7v2H6v5H4zM13 4h7v7h-2V6h-5zM4 13h2v5h5v2H4zM18 13h2v7h-7v-2h5z'" /></svg>
                </button>
            </div>
        </div>
    </div>
</template>
