import { createRouter, createWebHistory } from 'vue-router';
import MainLayout from '../layouts/MainLayout.vue';
import LoginView from '../views/auth/LoginView.vue';
import ForgotPasswordView from '../views/auth/ForgotPasswordView.vue';
import ResetPasswordView from '../views/auth/ResetPasswordView.vue';
import DashboardView from '../views/DashboardView.vue';

const routes = [
    {
        path: '/login',
        name: 'login',
        component: LoginView,
        meta: { guestOnly: true },
    },
    {
        path: '/forgot-password',
        name: 'forgot-password',
        component: ForgotPasswordView,
        meta: { guestOnly: true },
    },
    {
        path: '/reset-password',
        name: 'reset-password',
        component: ResetPasswordView,
        meta: { guestOnly: true },
    },
    {
        path: '/',
        component: MainLayout,
        meta: { requiresAuth: true },
        children: [
            { path: '', redirect: '/dashboard' },
            {
                path: 'dashboard',
                name: 'dashboard',
                component: DashboardView,
                meta: { requiresAuth: true },
            },
            {
                path: 'master/products',
                name: 'master-products',
                component: () => import('../views/master/ProductListView.vue'),
                meta: { requiresAuth: true },
            },
            {
                path: 'master/suppliers',
                name: 'master-suppliers',
                component: () => import('../views/master/SupplierListView.vue'),
                meta: { requiresAuth: true },
            },
            {
                path: 'stock-movements',
                name: 'stock-movements',
                component: () => import('../views/StockMovementListView.vue'),
                meta: { requiresAuth: true },
            },
            {
                path: 'restock-pipeline',
                name: 'restock-pipeline',
                component: () => import('../views/RestockPipelineView.vue'),
                meta: { requiresAuth: true },
            },
            {
                path: 'weekly-recap',
                name: 'weekly-recap',
                component: () => import('../views/WeeklyRecapView.vue'),
                meta: { requiresAuth: true },
            },
        ],
    },
    {
        path: '/:pathMatch(.*)*',
        redirect: '/dashboard',
    },
];

const router = createRouter({
    history: createWebHistory(),
    routes,
});

router.beforeEach((to, from, next) => {
    const isAuthenticated = !!localStorage.getItem('token');
    const requiresAuth = to.matched.some((record) => record.meta?.requiresAuth);
    const guestOnly = to.matched.some((record) => record.meta?.guestOnly);

    if (requiresAuth && !isAuthenticated) {
        next({ name: 'login' });
    } else if (guestOnly && isAuthenticated) {
        next({ name: 'dashboard' });
    } else {
        next();
    }
});

export default router;