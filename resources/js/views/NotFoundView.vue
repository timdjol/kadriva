<script setup>
import { RouterLink } from 'vue-router';
</script>

<template>
    <div class="shell page">
        <div class="state-panel">
            <span class="eyebrow">Ошибка 404</span>
            <h1>Страница не найдена</h1>
            <p class="muted">Возможно, её удалили или в адресе ошибка.</p>
            <div class="button-row">
                <RouterLink class="button button-primary focusable" to="/">На главную</RouterLink>
                <RouterLink class="button button-secondary focusable" to="/catalog">В каталог</RouterLink>
            </div>
        </div>
    </div>
</template>
