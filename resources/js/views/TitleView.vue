<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { api, listFrom } from '../services/api';
import { backdropOf, durationLabel, posterOf, ratingOf, titleName, yearOf } from '../utils/media';
import { useSessionStore } from '../stores/session';
import BackdropImage from '../components/BackdropImage.vue';
import CustomSelect from '../components/CustomSelect.vue';
import PosterImage from '../components/PosterImage.vue';
import StatePanel from '../components/StatePanel.vue';
import VideoPlayer from '../components/VideoPlayer.vue';
import NotFoundView from './NotFoundView.vue';

const route = useRoute();
const session = useSessionStore();
const title = ref(null);
const seasons = ref([]);
const watchOptions = ref([]);
const selectedSeason = ref(null);
const selectedEpisode = ref(null);
const selectedOption = ref(null);
const loading = ref(true);
const error = ref('');
const notFound = ref(false);
const favoriteBusy = ref(false);
const player = ref(null);
const titleId = computed(() => {
    if (route.params.id) return route.params.id;
    return String(route.params.slugId || '').match(/-(\d+)$/)?.[1] || route.params.slugId;
});

const genres = computed(() => (title.value?.genres || []).map((item) => typeof item === 'string' ? item : item.name).filter(Boolean));
const episodes = computed(() => selectedSeason.value?.episodes || []);
const seasonOptions = computed(() => seasons.value.map((season) => ({
    value: season.id,
    label: season.name || `Сезон ${season.number || season.season_number}`,
})));
const isFavorite = computed(() => session.favoriteIds.has(Number(titleId.value)));
const status = computed(() => String(selectedOption.value?.mode || selectedOption.value?.type || selectedOption.value?.status || '').toUpperCase());
const versionLabel = computed(() => ({ TRAILER: 'Трейлер', UNAVAILABLE: '' }[status.value] ?? 'Полная версия'));
const statusLabel = computed(() => {
    if (status.value === 'TRAILER' && watchOptions.value.some((option) => option.mode !== 'TRAILER')) return 'Трейлер';
    return { DIRECT: 'Доступно', HLS: 'Доступно', EMBED: 'Встроенный плеер', EXTERNAL: 'Внешний сервис', TRAILER: 'Только трейлер', UNAVAILABLE: 'Недоступно' }[status.value] || 'Проверяем';
});

const languages = computed(() => [
    ['Озвучка', selectedOption.value?.audio_languages],
    ['Субтитры', selectedOption.value?.subtitle_languages],
].filter(([, list]) => list?.length).map(([label, list]) => ({ label, names: list.map((item) => item.name).join(', ') })));

let watchRequest = 0;
let loadRequest = 0;

async function loadWatch() {
    const request = ++watchRequest;
    try {
        const response = await api.watchOptions(titleId.value, { country: session.country, episode_id: selectedEpisode.value?.id || undefined });
        if (request !== watchRequest) return;
        watchOptions.value = listFrom(response.data?.options || response.data);
        selectedOption.value = response.data?.current || watchOptions.value[0] || (response.data?.mode ? response.data : null);
    } catch (exception) {
        if (request !== watchRequest) return;
        watchOptions.value = [];
        selectedOption.value = { type: 'UNAVAILABLE', message: exception.userMessage };
    }
}

async function load() {
    const request = ++loadRequest;
    loading.value = true;
    error.value = '';
    notFound.value = false;
    seasons.value = [];
    selectedSeason.value = null;
    selectedEpisode.value = null;
    watchOptions.value = [];
    selectedOption.value = null;
    try {
        const response = await api.title(titleId.value);
        if (request !== loadRequest) return;
        title.value = response.data?.title || response.data;
        document.title = `${titleName(title.value)} — Kadriva`;
        if (title.value?.type === 'series') {
            const seasonsResponse = await api.seasons(titleId.value);
            if (request !== loadRequest) return;
            seasons.value = listFrom(seasonsResponse.data?.seasons || seasonsResponse.data);
            selectedSeason.value = seasons.value[0] || null;
            selectedEpisode.value = selectedSeason.value?.episodes?.[0] || null;
        }
        if (session.authenticated) await session.loadFavorites();
        if (request !== loadRequest) return;
        await loadWatch();
    } catch (exception) {
        if (request !== loadRequest) return;
        notFound.value = exception.response?.status === 404;
        if (notFound.value) document.title = 'Страница не найдена — Kadriva';
        else error.value = exception.userMessage;
    } finally {
        if (request === loadRequest) loading.value = false;
    }
}

function chooseSeason(id) {
    selectedSeason.value = seasons.value.find((item) => String(item.id) === String(id)) || seasons.value[0];
    selectedEpisode.value = selectedSeason.value?.episodes?.[0] || null;
}
const nextEpisode = computed(() => {
    const index = episodes.value.findIndex((item) => item.id === selectedEpisode.value?.id);
    return index < 0 ? null : episodes.value[index + 1] || null;
});
const playerTitle = computed(() => titleName(title.value));

function watchNow(event) {
    // Other sources only need the page scrolled to them.
    if (!player.value?.playable) return;
    event.preventDefault();
    player.value.start();
}

async function toggleFavorite() {
    favoriteBusy.value = true;
    try { await session.toggleFavorite(titleId.value); } finally { favoriteBusy.value = false; }
}
watch(selectedEpisode, loadWatch);
watch(() => session.country, loadWatch);
// The component is reused when navigating between titles; the id is empty when leaving the page.
watch(titleId, (id) => { if (id) load(); });
onMounted(load);
</script>

<template>
    <div>
        <NotFoundView v-if="notFound" />
        <StatePanel v-else-if="loading || error" :loading="loading" :error="error" @retry="load" />
        <template v-else-if="title">
            <section class="detail-hero" :class="{ 'has-backdrop': backdropOf(title) }">
                <BackdropImage :title="title" />
                <div class="shell detail-layout">
                    <div class="detail-poster">
                        <PosterImage v-if="posterOf(title)" :title="title" sizes="250px" />
                        <div v-else class="poster-placeholder"><span>K</span></div>
                    </div>
                    <div class="detail-copy">
                        <span class="eyebrow">{{ title.type === 'series' ? 'Сериал' : 'Фильм' }}</span>
                        <h1>{{ titleName(title) }}</h1>
                        <p v-if="title.original_title || title.original_name" class="original-title">{{ title.original_title || title.original_name }}</p>
                        <div class="hero-meta"><span v-if="ratingOf(title) !== '—'" class="rating-inline">★ {{ ratingOf(title) }} {{ title.rating_source || 'TMDB' }}</span><span v-if="yearOf(title) !== '—'">{{ yearOf(title) }}</span><span v-if="durationLabel(title.runtime_minutes || title.duration || title.runtime)">{{ durationLabel(title.runtime_minutes || title.duration || title.runtime) }}</span><span v-if="title.country_code">{{ title.country_code }}</span><span v-if="title.age_rating">{{ title.age_rating }}</span></div>
                        <div class="chips"><span v-for="genre in genres" :key="genre">{{ genre }}</span></div>
                        <p class="overview">{{ title.overview || title.description || 'Описание скоро появится.' }}</p>
                        <p v-if="title.actors?.length" class="actors">В ролях: {{ title.actors.map((actor) => actor.name).join(', ') }}</p>
                        <div class="button-row">
                            <a class="button button-primary focusable" href="#player" @click="watchNow"><span aria-hidden="true">▶</span> Смотреть</a>
                            <button class="button button-secondary focusable" :disabled="favoriteBusy" @click="toggleFavorite">
                                <span aria-hidden="true">{{ isFavorite ? '♥' : '♡' }}</span> {{ isFavorite ? 'В избранном' : 'В избранное' }}
                            </button>
                        </div>
                    </div>
                </div>
            </section>
            <div class="shell detail-content">
                <section v-if="seasons.length" class="episode-picker">
                    <div class="section-heading"><h2>Сезоны и серии</h2></div>
                    <label>Сезон
                        <CustomSelect :model-value="selectedSeason?.id" :options="seasonOptions" @update:model-value="chooseSeason" />
                    </label>
                    <div class="episode-list">
                        <button v-for="episode in episodes" :key="episode.id" class="episode focusable" :class="{ active: selectedEpisode?.id === episode.id }" @click="selectedEpisode = episode">
                            <span class="episode-number">{{ episode.number || episode.episode_number }}</span>
                            <span><strong>{{ episode.name || episode.title || `Серия ${episode.number}` }}</strong><small>{{ [durationLabel(episode.runtime_minutes || episode.duration), episode.description].filter(Boolean).join(' · ') }}</small></span>
                        </button>
                    </div>
                </section>
                <section id="player" class="watch-section">
                    <div class="section-heading">
                        <div><h2>Смотреть</h2><p class="muted">{{ selectedEpisode?.name || selectedEpisode?.title || versionLabel }}</p></div>
                        <span class="availability">{{ statusLabel }} · {{ session.country }}</span>
                    </div>
                    <div v-if="watchOptions.length > 1" class="option-tabs" role="tablist">
                        <button v-for="(option, index) in watchOptions" :key="option.id || index" class="focusable" :class="{ active: selectedOption === option }" @click="selectedOption = option">{{ option.label || option.provider || `Источник ${index + 1}` }}</button>
                    </div>
                    <dl v-if="languages.length" class="source-languages">
                        <div v-for="item in languages" :key="item.label"><dt>{{ item.label }}:</dt><dd>{{ item.names }}</dd></div>
                    </dl>
                    <VideoPlayer ref="player" :title-id="titleId" :episode-id="selectedEpisode?.id" :option="selectedOption" :title="playerTitle" :has-next="Boolean(nextEpisode)" @next="selectedEpisode = nextEpisode" />
                </section>
            </div>
        </template>
    </div>
</template>
