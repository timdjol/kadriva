<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router';
import { api, listFrom } from '../services/api';
import CustomSelect from '../components/CustomSelect.vue';
import MediaCard from '../components/MediaCard.vue';
import StatePanel from '../components/StatePanel.vue';
import { restoreCatalog, saveCatalog } from '../utils/catalogSnapshot';

const route = useRoute();
const router = useRouter();
const restored = restoreCatalog();
const position = window.history.state?.position;
const items = ref(restored?.items || []);
const page = ref(restored?.page || 1);
const lastPage = ref(restored?.lastPage || 1);
const total = ref(restored?.total || 0);
const genres = ref([]);
const loading = ref(false);
const error = ref('');
const loadingMore = ref(false);
const moreError = ref('');
const grid = ref(null);
const sentinel = ref(null);
const hasMore = computed(() => page.value < lastPage.value);
const filters = reactive({
    type: route.query.type || '',
    genre: route.query.genre || '',
    year: route.query.year || '',
    rating: route.query.rating || '',
    sort: route.query.sort || 'popular',
});

const typeOptions = [
    { value: '', label: 'Все' },
    { value: 'movie', label: 'Фильмы' },
    { value: 'series', label: 'Сериалы' },
];
const ratingOptions = [
    { value: '', label: 'Любой' },
    { value: '7', label: 'От 7' },
    { value: '8', label: 'От 8' },
    { value: '9', label: 'От 9' },
];
const sortOptions = [
    { value: 'popular', label: 'По популярности' },
    { value: 'rating', label: 'По рейтингу' },
    { value: 'release_date', label: 'По дате выхода' },
];
const genreOptions = computed(() => [
    { value: '', label: 'Все' },
    ...genres.value.map((genre) => ({ value: genre.id, label: genre.name })),
]);

let timer;
let controller;
let observer;
watch(() => [filters.type, filters.genre, filters.year, filters.rating, filters.sort], () => {
    clearTimeout(timer);
    // Pages of the old selection must not be added to the new one.
    controller?.abort();
    controller = null;
    loadingMore.value = false;
    loading.value = true;
    timer = setTimeout(load, 250);
});

function activeFilters() {
    return Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== ''));
}

function applyMeta(meta) {
    page.value = Number(meta.current_page || 1);
    lastPage.value = Number(meta.last_page || 1);
    total.value = Number(meta.total || 0);
}

/** Loads the list from the start. */
async function load() {
    controller?.abort();
    const current = controller = new AbortController();
    loading.value = true;
    loadingMore.value = false;
    error.value = '';
    moreError.value = '';
    items.value = [];
    const params = activeFilters();
    router.replace({ query: params }).catch(() => {});
    try {
        const response = await api.titles(params, current.signal);
        if (current !== controller) return;
        items.value = listFrom(response.data);
        applyMeta(response.meta);
    } catch (exception) {
        if (current === controller) error.value = exception.userMessage;
    } finally {
        if (current === controller) {
            loading.value = false;
            watchEnd();
        }
    }
}

/** Adds the next page to the end of the list. */
async function loadMore() {
    if (loading.value || loadingMore.value || !hasMore.value) return;
    const current = controller = new AbortController();
    loadingMore.value = true;
    try {
        const response = await api.titles({ ...activeFilters(), page: page.value + 1 }, current.signal);
        if (current !== controller) return;
        // A title published meanwhile shifts the pages, so the same one may come twice.
        const known = new Set(items.value.map((item) => item.id));
        items.value = [...items.value, ...listFrom(response.data).filter((item) => !known.has(item.id))];
        applyMeta(response.meta);
        moreError.value = '';
    } catch (exception) {
        if (current === controller) moreError.value = exception.userMessage;
    } finally {
        if (current === controller) {
            loadingMore.value = false;
            watchEnd();
        }
    }
}

/** Observing anew reports the current state, so a tall screen keeps loading until it is full. */
async function watchEnd() {
    observer?.disconnect();
    await nextTick();
    // After an error only the button tries again.
    if (observer && sentinel.value && hasMore.value && !moreError.value) observer.observe(sentinel.value);
}

async function retryMore() {
    const count = items.value.length;
    await loadMore();
    await nextTick();
    // The button is gone: keep the remote's place in the list.
    if (!moreError.value) grid.value?.querySelectorAll('.media-card-link')[count]?.focus();
}

function reset() {
    Object.assign(filters, { type: '', genre: '', year: '', rating: '', sort: 'popular' });
}
onBeforeRouteLeave(() => {
    if (loading.value || error.value || !items.value.length) return;
    saveCatalog({
        position,
        top: window.scrollY,
        items: items.value,
        page: page.value,
        lastPage: lastPage.value,
        total: total.value,
        focused: document.activeElement?.closest?.('.media-card-link')?.getAttribute('href'),
    });
});
onBeforeUnmount(() => {
    clearTimeout(timer);
    controller?.abort();
    controller = null;
    observer?.disconnect();
    observer = null;
});
onMounted(async () => {
    // The next page is requested about two rows before the end.
    observer = new IntersectionObserver((entries) => {
        if (entries.some((entry) => entry.isIntersecting)) loadMore();
    }, { rootMargin: '0px 0px 1000px 0px' });
    if (restored) {
        // Without this a remote would start again from the first element of the page.
        const links = [...grid.value.querySelectorAll('.media-card-link')];
        links.find((link) => link.getAttribute('href') === restored.focused)?.focus({ preventScroll: true });
        // Let the router scroll first, otherwise the end of the list is not where it will be.
        setTimeout(watchEnd);
    } else {
        load();
    }
    try {
        genres.value = listFrom((await api.genres()).data);
    } catch {
        genres.value = [];
    }
});
</script>

<template>
    <div class="shell page">
        <header class="page-heading"><div><span class="eyebrow">Библиотека</span><h1>Каталог</h1></div><p>Фильмы и сериалы на любой вечер</p></header>
        <section class="filters" aria-label="Фильтры каталога">
            <label>Тип<CustomSelect v-model="filters.type" :options="typeOptions" /></label>
            <label>Жанр<CustomSelect v-model="filters.genre" :options="genreOptions" /></label>
            <label>Год<input v-model="filters.year" class="focusable" type="number" min="1900" :max="new Date().getFullYear() + 1" placeholder="Любой" /></label>
            <label>Рейтинг<CustomSelect v-model="filters.rating" :options="ratingOptions" /></label>
            <label>Сортировка<CustomSelect v-model="filters.sort" :options="sortOptions" /></label>
            <button class="button button-ghost focusable filter-reset" @click="reset">Сбросить</button>
        </section>
        <StatePanel :loading="loading" :error="error" :empty="!loading && !error && !items.length" @retry="load" />
        <div v-if="!loading && items.length" ref="grid" class="media-grid">
            <MediaCard v-for="item in items" :key="item.id" :item="item" />
        </div>
        <div v-if="!loading && items.length" ref="sentinel" class="load-more">
            <template v-if="moreError">
                <p role="alert">{{ moreError }}</p>
                <button class="button button-secondary focusable" @click="retryMore">Загрузить ещё</button>
            </template>
            <span v-else-if="hasMore" class="spinner" role="status" aria-label="Загружаем ещё"></span>
            <p v-else>Показано всё: {{ total }}</p>
        </div>
    </div>
</template>
