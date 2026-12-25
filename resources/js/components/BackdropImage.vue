<script setup>
import { computed } from 'vue';
import { backdropOf, imageUrl } from '../utils/media';

const props = defineProps({ title: { type: Object, required: true } });
const url = computed(() => backdropOf(props.title));
const srcset = computed(() => `${imageUrl(url.value, 'w780')} 780w, ${imageUrl(url.value, 'w1280')} 1280w`);
</script>

<template>
    <!-- On phones the picture is dimmed and cropped, so a smaller file than the exact pixel density asks for is enough. -->
    <img v-if="url" class="backdrop-image" sizes="(max-width: 720px) 60vw, 100vw" :srcset="srcset" :src="url" alt="" fetchpriority="high" />
</template>
