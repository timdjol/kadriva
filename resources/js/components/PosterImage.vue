<script setup>
import { computed } from 'vue';
import { imageUrl, posterOf, titleName } from '../utils/media';

const props = defineProps({
    title: { type: Object, required: true },
    sizes: { type: String, required: true },
});
const url = computed(() => posterOf(props.title));
const srcset = computed(() => [92, 185, 342, 500, 780].map((width) => `${imageUrl(url.value, `w${width}`)} ${width}w`).join(', '));
</script>

<template>
    <!-- loading comes first: the browser must know it before it sees the address. -->
    <img loading="lazy" :sizes="sizes" :srcset="srcset" :src="url" :alt="`Постер: ${titleName(title)}`" />
</template>
