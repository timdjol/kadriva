<script setup>
import { ref } from 'vue';
import PosterImage from './PosterImage.vue';
import { posterOf, ratingOf, titleName, titlePath, yearOf } from '../utils/media';

defineProps({ item: { type: Object, required: true }, progress: { type: Number, default: 0 } });
const failed = ref(false);
</script>

<template>
    <RouterLink class="media-card focusable" :to="titlePath(item)" :aria-label="`${titleName(item)}, ${yearOf(item)}`">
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
</template>
