export const monthEndRoutes = [
    {
        path: '/inventory/month-end',
        name: 'inventory.month-end',
        component: () => import('../pages/MonthEndClosingPage.vue'),
        meta: {
            title: 'Tutup Buku Bulanan',
            requiresAuth: true,
            permission: 'month_end.view',
        },
    },
    {
        path: '/inventory/daily-reconciliation',
        name: 'inventory.daily-reconciliation',
        component: () => import('../pages/DailyReconciliationPage.vue'),
        meta: {
            title: 'Rekonsiliasi Harian & LPP Sementara',
            requiresAuth: true,
            permission: 'daily_reconciliation.view',
        },
    },
];
