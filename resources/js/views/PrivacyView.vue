<script setup>
import html from '../../legal/privacy.html?raw';
</script>

<template>
    <!-- Our own static file, shared with the server-rendered page. -->
    <article class="shell page legal-text" v-html="html"></article>
</template>
