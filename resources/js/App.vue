<script setup>
import { computed, onMounted, onUnmounted, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AppHeader from './components/AppHeader.vue';
import AuthModal from './components/AuthModal.vue';
import CustomSelect from './components/CustomSelect.vue';
import { useSessionStore } from './stores/session';

const session = useSessionStore();
const route = useRoute();
const router = useRouter();
const countryOptions = computed(() => session.countries.map((item) => ({
    value: item.code || item.country_code,
    label: item.name || item.title || item.code,
})));

// A private site shows guests only the pages needed to sign in.
const locked = computed(() => session.isPrivate && !session.authenticated);
const pageOpen = computed(() => !locked.value || ['account', 'privacy', 'reset-password'].includes(route.name));
watch(locked, (value) => {
    if (!value) session.loadCountries();
}, { immediate: true });

function spatialKeydown(event) {
    if (event.key === 'Escape') {
        if (session.authOpen) session.authOpen = false;
        else if (route.name !== 'home') router.back();
        return;
    }
    if (!['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(event.key)) return;
    const active = document.activeElement;
    if (!active || ['TEXTAREA', 'VIDEO'].includes(active.tagName)) return;
    // Left and right move the caret; up and down leave a text field unless it used them itself.
    if (active.tagName === 'INPUT' && (event.defaultPrevented || !['ArrowUp', 'ArrowDown'].includes(event.key) || ['number', 'range'].includes(active.type))) return;
    const elements = [...document.querySelectorAll('.focusable:not([disabled])')].filter((node) => node.offsetParent !== null);
    // A remote has no pointer: the first press picks where to start.
    if (active === document.body) {
        const first = elements.find((node) => node.closest('.auth-dialog') || node.closest('main')) || elements[0];
        if (first) {
            event.preventDefault();
            first.focus();
        }
        return;
    }
    const current = active.getBoundingClientRect();
    const direction = event.key.replace('Arrow', '').toLowerCase();
    const candidates = elements.filter((node) => {
        if (node === active) return false;
        const rect = node.getBoundingClientRect();
        if (direction === 'left') return rect.right <= current.left + 10;
        if (direction === 'right') return rect.left >= current.right - 10;
        if (direction === 'up') return rect.bottom <= current.top + 10;
        return rect.top >= current.bottom - 10;
    });
    const target = candidates.sort((a, b) => {
        const ar = a.getBoundingClientRect(), br = b.getBoundingClientRect();
        const distance = (rect) => Math.hypot(rect.left + rect.width / 2 - current.left - current.width / 2, rect.top + rect.height / 2 - current.top - current.height / 2);
        return distance(ar) - distance(br);
    })[0];
    if (target) {
        event.preventDefault();
        target.focus();
    }
}

onMounted(() => {
    session.hydrate();
    window.addEventListener('session-expired', session.clear);
    window.addEventListener('keydown', spatialKeydown);
});
onUnmounted(() => {
    window.removeEventListener('keydown', spatialKeydown);
    window.removeEventListener('session-expired', session.clear);
});
</script>

<template>
    <a class="skip-link" href="#main-content">К содержимому</a>
    <AppHeader v-if="!locked" />
    <main id="main-content">
        <RouterView v-if="pageOpen" />
        <section v-else-if="session.ready" class="account-gate shell">
            <img src="/brand/kadriva-logo.svg" alt="Kadriva" width="192" height="48" />
            <h1>Личный кинотеатр</h1>
            <p>Каталог доступен после входа.</p>
            <button class="button button-primary focusable" @click="session.requestAuth()">Войти</button>
        </section>
    </main>
    <footer class="site-footer">
        <div class="shell"><RouterLink to="/" class="brand-small focusable" aria-label="Kadriva — на главную"><img src="/brand/kadriva-logo.svg" alt="Kadriva" width="144" height="36" /></RouterLink><span>Кино, которое хочется смотреть</span><span>© {{ new Date().getFullYear() }}</span></div>
        <p class="shell tmdb-notice"><RouterLink class="focusable" to="/privacy">Политика конфиденциальности</RouterLink></p>
        <p class="shell tmdb-notice">О данных. Описания, рейтинги и изображения: <a class="focusable" href="https://www.themoviedb.org/" target="_blank" rel="noopener">TMDB</a>. <span lang="en">This product uses the TMDB API but is not endorsed or certified by TMDB.</span></p>
    </footer>
    <div v-if="session.countryPrompt && !locked" class="notice-banner country-banner" role="dialog" aria-label="Подтверждение страны">
        <p>Похоже, вы в стране <strong>{{ session.countryPrompt.code }}</strong>. Подтвердите, чтобы показать доступные источники.</p>
        <div class="button-row">
            <button class="button button-primary focusable" @click="session.confirmCountry(session.countryPrompt.code)">Это верно</button>
            <CustomSelect :model-value="session.country" :options="countryOptions" aria-label="Выбрать другую страну" @update:model-value="session.confirmCountry" />
        </div>
    </div>
    <div v-if="!session.cookieAccepted" class="notice-banner cookie-banner" role="dialog" aria-label="Уведомление о cookie">
        <p>Мы используем необходимые cookie для входа и сохранения страны просмотра. Рекламные трекеры не подключаются. <RouterLink class="focusable" to="/privacy">Подробнее</RouterLink></p>
        <button class="button button-primary focusable" @click="session.acceptCookies()">Понятно</button>
    </div>
    <AuthModal />
</template>
