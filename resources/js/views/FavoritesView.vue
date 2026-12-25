<script setup>
import { computed, ref, watch } from 'vue';
import { api, listFrom } from '../services/api';
import { useSessionStore } from '../stores/session';
import MediaCard from '../components/MediaCard.vue';
import StatePanel from '../components/StatePanel.vue';

const session = useSessionStore();
const items = ref([]);
const loading = ref(false);
const error = ref('');
// A heart taken off here removes the card at once.
const favorites = computed(() => items.value.filter((item) => session.favoriteIds.has(Number(item.id))));

async function load() {
    loading.value = true;
    error.value = '';
    try {
        items.value = listFrom((await api.favorites()).data);
        session.favoriteIds = new Set(items.value.map((item) => Number(item.id)));
    } catch (exception) {
        error.value = exception.userMessage;
    } finally {
        loading.value = false;
    }
}

watch(() => session.authenticated, (authenticated) => {
    if (authenticated) load();
}, { immediate: true });
</script>

<template>
    <div class="shell page">
        <section v-if="!session.authenticated" class="account-gate">
            <span class="account-gate-icon" aria-hidden="true">♡</span>
            <h1>Избранное</h1>
            <p>Войдите, чтобы сохранять фильмы и возвращаться к ним.</p>
            <button class="button button-primary focusable" @click="session.requestAuth('login')">Войти</button>
        </section>
        <template v-else>
            <header class="page-heading">
                <h1>Избранное</h1>
                <p v-if="favorites.length">Всего: {{ favorites.length }}</p>
            </header>
            <StatePanel v-if="loading || error" :loading="loading" :error="error" @retry="load" />
            <div v-else-if="favorites.length" class="media-grid"><MediaCard v-for="item in favorites" :key="item.id" :item="item" /></div>
            <div v-else class="state-panel">
                <span class="state-icon" aria-hidden="true">♡</span><strong>Здесь пока пусто</strong>
                <p class="muted">Нажмите на сердечко на карточке или «В избранное» на странице фильма.</p>
                <RouterLink class="button button-primary focusable" to="/catalog">Открыть каталог</RouterLink>
            </div>
        </template>
    </div>
</template>
