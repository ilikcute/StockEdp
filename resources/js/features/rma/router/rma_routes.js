export const rmaRoutes = [
    {
        path: '/inventory/vendor-rmas',
        name: 'inventory.vendor-rmas',
        component: () => import('../pages/VendorRmaListPage.vue'),
        meta: {
            requiresAuth: true,
            permission: 'vendor_rmas.view',
            title: 'Klaim Vendor RMA',
        },
    },
    {
        path: '/inventory/vendor-rmas/create',
        name: 'inventory.vendor-rmas.create',
        component: () => import('../pages/VendorRmaFormPage.vue'),
        meta: {
            requiresAuth: true,
            permission: 'vendor_rmas.manage',
            title: 'Buat Draft Vendor RMA',
        },
    },
    {
        path: '/inventory/vendor-rmas/:id',
        name: 'inventory.vendor-rmas.detail',
        component: () => import('../pages/VendorRmaDetailPage.vue'),
        meta: {
            requiresAuth: true,
            permission: 'vendor_rmas.view',
            title: 'Detail Vendor RMA',
        },
    },
];
