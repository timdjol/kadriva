<script setup>
defineProps({ page: { type: Number, required: true }, lastPage: { type: Number, default: 1 }, label: { type: String, required: true } });
defineEmits(['change']);
</script>

<template>
    <nav v-if="lastPage > 1" class="pagination" :aria-label="label">
        <button class="focusable" aria-label="Предыдущая страница" :disabled="page <= 1" @click="$emit('change', page - 1)">←</button>
        <span>Страница {{ page }} из {{ lastPage }}</span>
        <button class="focusable" aria-label="Следующая страница" :disabled="page >= lastPage" @click="$emit('change', page + 1)">→</button>
    </nav>
</template>
