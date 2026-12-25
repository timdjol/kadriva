<script setup>
import { computed, ref } from 'vue';
import PosterImage from './PosterImage.vue';
import { useSessionStore } from '../stores/session';
import { posterOf, ratingOf, titleName, titlePath, yearOf } from '../utils/media';

const props = defineProps({ item: { type: Object, required: true }, progress: { type: Number, default: 0 } });
const session = useSessionStore();
const failed = ref(false);
const favoriteBusy = ref(false);
const isFavorite = computed(() => session.favoriteIds.has(Number(props.item.id)));

async function toggleFavorite() {
    if (favoriteBusy.value) return;
    favoriteBusy.value = true;
    try { await session.toggleFavorite(props.item.id); } finally { favoriteBusy.value = false; }
}
</script>

<template>
    <div class="media-card">
        <RouterLink class="media-card-link focusable" :to="titlePath(item)" :aria-label="`${titleName(item)}, ${yearOf(item)}`">
            <div class="poster">
                <PosterImage v-if="posterOf(item) && !failed" :title="item" sizes="(max-width: 720px) 46vw, (max-width: 1100px) 25vw, (min-width: 1800px) 265px, 230px" @error="failed = true" />
                <div v-else class="poster-placeholder" aria-hidden="true"><span>K</span></div>
                <span v-if="ratingOf(item) !== '—'" class="rating">★ {{ ratingOf(item) }}</span>
                <div v-if="progress > 0" class="progress-track" aria-label="Прогресс просмотра">
                    <span :style="{ width: `${Math.min(progress, 100)}%` }"></span>
                </div>
            </div>
            <h3>{{ titleName(item) }}</h3>
            <p>{{ yearOf(item) }} · {{ item.type === 'series' ? 'Сериал' : 'Фильм' }}</p>
        </RouterLink>
        <!-- Not .focusable: a TV remote would land on hearts between posters. It has the button on the film page. -->
        <button
            type="button"
            class="card-favorite"
            :class="{ active: isFavorite }"
            :aria-pressed="isFavorite"
            :aria-label="`${titleName(item)}: ${isFavorite ? 'убрать из избранного' : 'добавить в избранное'}`"
            :title="isFavorite ? 'Убрать из избранного' : 'В избранное'"
            @click="toggleFavorite"
        ><span aria-hidden="true">{{ isFavorite ? '♥' : '♡' }}</span></button>
    </div>
</template>
