<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import PlayerControls from './PlayerControls.vue';
import { api } from '../services/api';
import { useSessionStore } from '../stores/session';

const props = defineProps({
    titleId: { type: [Number, String], required: true },
    option: { type: Object, default: null },
    episodeId: { type: [Number, String], default: null },
    title: { type: String, default: '' },
    hasNext: { type: Boolean, default: false },
});
const emit = defineEmits(['next']);

const session = useSessionStore();
const video = ref(null);
const root = ref(null);
const controls = ref(null);
const error = ref('');
let hls;
let mountRequest = 0;
let lastSavedAt = 0;
// Set while the next episode is on its way: the address that has finished playing.
let playAfter = null;
const kind = computed(() => String(props.option?.mode || props.option?.type || props.option?.status || props.option?.kind || '').toUpperCase());
const source = computed(() => props.option?.url || props.option?.src || props.option?.source_url || '');
// The YouTube player loads only after a click: until then YouTube learns nothing about the visitor.
const trailerUrl = computed(() => (kind.value === 'TRAILER' && props.option?.embed_url) || '');
const trailerStarted = ref(false);
const canPlayDirect = computed(() => ['DIRECT', 'HLS'].includes(kind.value) && source.value);

async function save(force = false) {
    if (!session.authenticated || !video.value?.duration) return;
    const now = Math.floor(video.value.currentTime);
    if (!force && Math.abs(now - lastSavedAt) < 20) return;
    lastSavedAt = now;
    try {
        await api.saveProgress(props.titleId, {
            episode_id: props.episodeId ? Number(props.episodeId) : null,
            position_seconds: now,
            duration_seconds: Math.max(1, Math.floor(video.value.duration)),
        });
    } catch {
        // Playback must not be interrupted by a background progress request.
    }
}

async function restore() {
    if (!session.authenticated || !video.value) return;
    const episodeId = props.episodeId;
    try {
        const response = await api.progress(props.titleId, episodeId);
        if (episodeId !== props.episodeId || !video.value) return;
        const progress = Array.isArray(response.data) ? response.data[0] : response.data;
        const position = Number(progress?.position_seconds || 0);
        if (position > 0 && position < Number(progress?.duration_seconds || Infinity) - 15) video.value.currentTime = position;
    } catch {
        // A missing progress record is normal.
    }
}

async function mountSource() {
    const request = ++mountRequest;
    error.value = '';
    lastSavedAt = 0;
    hls?.destroy();
    hls = null;
    await nextTick();
    if (request !== mountRequest || !video.value || !canPlayDirect.value) return;
    const url = source.value;
    if (/\.m3u8($|\?)/i.test(url) && !video.value.canPlayType('application/vnd.apple.mpegurl')) {
        // The previous source must not keep playing while the library loads.
        video.value.removeAttribute('src');
        video.value.load();
        // The library is large and only streams need it; browsers with built-in HLS skip it.
        let Hls;
        try {
            ({ default: Hls } = await import('hls.js/dist/hls.light.min.js'));
        } catch {
            if (request === mountRequest) error.value = 'Не удалось загрузить плеер. Проверьте соединение и обновите страницу.';
            return;
        }
        // The visitor may have chosen another source or left the page meanwhile.
        if (request !== mountRequest || !video.value) return;
        if (!Hls.isSupported()) {
            error.value = 'Этот браузер не поддерживает HLS-видео.';
            return;
        }
        hls = new Hls();
        hls.loadSource(url);
        hls.attachMedia(video.value);
        hls.on(Hls.Events.ERROR, (_, data) => {
            if (data.fatal) error.value = 'Не удалось воспроизвести поток. Выберите другой вариант.';
        });
    } else {
        video.value.src = url;
    }
}

async function onLoaded() {
    await restore();
    if (playAfter !== null && source.value !== playAfter) {
        playAfter = null;
        controls.value?.play();
    }
}

function next() {
    playAfter = source.value;
    emit('next');
}

/** Starts the film on the whole screen, as the "Watch" button promises. */
function start() {
    root.value.scrollIntoView({ block: 'center' });
    controls.value.enterFullscreen();
    controls.value.play();
    controls.value.focus();
}

defineExpose({ start, playable: canPlayDirect });

function onVideoError() {
    if (canPlayDirect.value) error.value = 'Видео временно недоступно.';
}

watch(() => [props.option, props.episodeId], () => { trailerStarted.value = false; });
watch(() => [props.option, props.episodeId], mountSource, { immediate: true, deep: true });
onBeforeUnmount(() => { mountRequest++; hls?.destroy(); save(true); });
</script>

<template>
    <section ref="root" class="player-shell" :class="{ focusable: canPlayDirect }" :tabindex="canPlayDirect ? 0 : undefined" aria-label="Видеоплеер">
        <video v-if="canPlayDirect" ref="video" playsinline preload="metadata" :poster="option?.poster_url || ''"
            @loadedmetadata="onLoaded" @timeupdate="save(false)" @pause="save(true)" @ended="save(true)" @error="onVideoError" />
        <PlayerControls v-if="canPlayDirect && video && root" ref="controls" :key="title" :video="video" :root="root" :title="title" :has-next="hasNext" @next="next" />
        <iframe v-else-if="kind === 'EMBED' && source" :src="source" title="Встроенный видеоплеер" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe>
        <iframe v-else-if="trailerUrl && trailerStarted" :src="`${trailerUrl}?autoplay=1&rel=0`" title="Трейлер на YouTube" allow="autoplay; encrypted-media; fullscreen; picture-in-picture" allowfullscreen></iframe>
        <div v-else-if="trailerUrl" class="player-message">
            <span class="player-icon" aria-hidden="true">▶</span>
            <h3>Доступен трейлер</h3>
            <p>Его показывает YouTube: при запуске действуют правила этого сервиса.</p>
            <button class="button button-primary focusable" @click="trailerStarted = true">Смотреть трейлер</button>
        </div>
        <div v-else class="player-message">
            <span class="player-icon" aria-hidden="true">▶</span>
            <h3>{{ kind === 'UNAVAILABLE' || !option ? 'Просмотр пока недоступен' : 'Доступен внешний источник' }}</h3>
            <p>{{ option?.message || (source ? 'Просмотр откроется на сайте владельца в новой вкладке.' : 'Мы уже работаем над добавлением легального источника для вашей страны.') }}</p>
            <a v-if="source" class="button button-primary focusable" :href="source" target="_blank" rel="noopener">
                {{ kind === 'TRAILER' ? 'Смотреть трейлер' : 'Перейти к просмотру' }}
            </a>
        </div>
        <div v-if="error" class="player-error" role="alert"><strong>Ошибка воспроизведения</strong><span>{{ error }}</span><button v-if="canPlayDirect" class="button button-secondary focusable" @click="mountSource">Повторить</button></div>
    </section>
    <p v-if="trailerUrl && trailerStarted" class="player-note">Трейлер не запускается? <a class="focusable" :href="source" target="_blank" rel="noopener">Откройте его на YouTube</a>.</p>
</template>
