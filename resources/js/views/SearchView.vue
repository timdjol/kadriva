<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api, listFrom } from '../services/api';
import MediaCard from '../components/MediaCard.vue';
import PaginationNav from '../components/PaginationNav.vue';
import StatePanel from '../components/StatePanel.vue';

// The address holds the search state, so Back, reload and shared links open the same page of results.
const route = useRoute();
const router = useRouter();
const routeQuery = computed(() => String(route.query.q || '').trim());
const page = computed(() => Math.max(1, Math.trunc(Number(route.query.page)) || 1));
const query = ref(routeQuery.value);
const items = ref([]);
const meta = ref({});
const loading = ref(false);
const error = ref('');
let applied = routeQuery.value;
let timer;
let controller;

async function search() {
    controller?.abort();
    error.value = '';
    if (routeQuery.value.length < 2) {
        items.value = [];
        meta.value = {};
        loading.value = false;
        return;
    }
    const current = controller = new AbortController();
    loading.value = true;
    try {
        const response = await api.search(routeQuery.value, page.value, current.signal);
        if (current !== controller) return;
        const lastPage = Number(response.meta.last_page || 1);
        if (page.value > lastPage) {
            router.replace({ query: pageQuery(lastPage) });
            return;
        }
        items.value = listFrom(response.data);
        meta.value = response.meta;
    } catch (exception) {
        if (current === controller && exception.code !== 'ERR_CANCELED') error.value = exception.userMessage;
    } finally {
        if (current === controller) loading.value = false;
    }
}

function pageQuery(number) {
    return number > 1 ? { q: routeQuery.value, page: number } : { q: routeQuery.value };
}

watch(query, (value) => {
    clearTimeout(timer);
    timer = setTimeout(() => {
        const q = value.trim().length >= 2 ? value.trim() : '';
        if (q === routeQuery.value) return;
        applied = q;
        router.replace({ query: q ? { q } : {} });
    }, 400);
});
watch([routeQuery, page], ([q]) => {
    if (route.name !== 'search') return;
    // Changed from outside (header search, Back): show it in the field. Otherwise keep what is being typed.
    if (q !== applied) query.value = q;
    applied = q;
    search();
}, { immediate: true });
onBeforeUnmount(() => { clearTimeout(timer); controller?.abort(); controller = null; });
</script>

<template>
    <div class="shell page search-page">
        <header class="page-heading"><div><span class="eyebrow">Поиск</span><h1>Что будем смотреть?</h1></div></header>
        <label class="search-large">
            <span aria-hidden="true">⌕</span>
            <input v-model="query" class="focusable" type="search" minlength="2" maxlength="100" autofocus placeholder="Введите название фильма или сериала" aria-label="Поисковый запрос" />
        </label>
        <p v-if="query.length && query.trim().length < 2" class="search-hint">Введите минимум 2 символа</p>
        <StatePanel :loading="loading" :error="error" :empty="routeQuery.length >= 2 && !loading && !error && !items.length" empty-text="По вашему запросу ничего не найдено" @retry="search" />
        <div v-if="!loading && !error && items.length" class="search-results">
            <p class="muted">Результаты по запросу «{{ routeQuery }}»: {{ meta.total }}</p>
            <div class="media-grid"><MediaCard v-for="item in items" :key="item.id" :item="item" /></div>
            <PaginationNav :page="page" :last-page="Number(meta.last_page || 1)" label="Страницы результатов поиска" @change="(number) => router.push({ query: pageQuery(number) })" />
        </div>
    </div>
</template>
