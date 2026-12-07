import ReplenishmentPage from '../pages/ReplenishmentPage.vue';

export const replenishmentRoutes = [
    {
        path: '/inventory/replenishment',
        name: 'inventory.replenishment',
        component: ReplenishmentPage,
        meta: {
            requiresAuth: true,
            permission: 'replenishment.view',
            title: 'Rekomendasi Reorder & Replenishment',
        },
    },
];

export default replenishmentRoutes;
