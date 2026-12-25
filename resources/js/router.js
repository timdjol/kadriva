import { createRouter, createWebHistory } from 'vue-router';
import { takeCatalogTop } from './utils/catalogSnapshot';

const router = createRouter({
    history: createWebHistory(),
    scrollBehavior: (to) => (to.name === 'catalog' ? { top: takeCatalogTop(), behavior: 'instant' } : { top: 0 }),
    routes: [
        { path: '/', name: 'home', component: () => import('./views/HomeView.vue') },
        { path: '/catalog', name: 'catalog', component: () => import('./views/CatalogView.vue') },
        { path: '/search', name: 'search', component: () => import('./views/SearchView.vue') },
        { path: '/titles/:id', name: 'title', component: () => import('./views/TitleView.vue') },
        { path: '/movies/:slugId', name: 'movie', component: () => import('./views/TitleView.vue') },
        { path: '/series/:slugId', name: 'series', component: () => import('./views/TitleView.vue') },
        { path: '/favorites', name: 'favorites', component: () => import('./views/FavoritesView.vue') },
        { path: '/account', name: 'account', component: () => import('./views/AccountView.vue') },
        { path: '/privacy', name: 'privacy', component: () => import('./views/PrivacyView.vue') },
        { path: '/reset-password/:token', name: 'reset-password', component: () => import('./views/ResetPasswordView.vue') },
        { path: '/:pathMatch(.*)*', name: 'not-found', component: () => import('./views/NotFoundView.vue') },
    ],
});

router.afterEach((to) => {
    const labels = { home: 'Главная', catalog: 'Каталог', search: 'Поиск', title: 'Просмотр', movie: 'Фильм', series: 'Сериал', favorites: 'Избранное', account: 'Мой профиль', 'reset-password': 'Сброс пароля', 'not-found': 'Страница не найдена', privacy: 'Политика конфиденциальности' };
    document.title = `${labels[to.name] || 'Кино'} — Kadriva`;
});

export default router;
