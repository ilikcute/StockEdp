export const masterNavLinks = [
    {
        to: '/products',
        label: 'Produk, Kategori & Satuan',
        permission: 'products.view|categories.view|units.view',
        matchPaths: ['/products', '/categories', '/units'],
        resolveTo: (authStore) => {
            if (authStore.hasPermission('products.view')) return '/products';
            if (authStore.hasPermission('categories.view')) return '/categories';
            return '/units';
        },
    },
    { to: '/suppliers', label: 'Supplier', permission: 'suppliers.view' },
    { to: '/locations', label: 'Lokasi', permission: 'locations.view' },
    { to: '/stores', label: 'Toko', permission: 'stores.view' },
    { to: '/departments', label: 'Departemen', permission: 'departments.view' },
];

export const inventoryNavLinks = [
    { to: '/inventory/receipts', label: 'Penerimaan Stok', permission: 'stock_receipts.view' },
    { to: '/inventory/issues', label: 'Pengeluaran Stok', permission: 'stock_issues.view' },
    { to: '/inventory/transfers', label: 'Transfer Antar Gudang', permission: 'stock_transfers.view' },
    { to: '/inventory/store-allocations', label: 'Alokasi & Tarik Unit Toko', permission: 'store_allocations.view' },
    { to: '/inventory/adjustments', label: 'Penyesuaian Stok', permission: 'stock_adjustments.view' },
    { to: '/inventory/opnames', label: 'Stock Opname', permission: 'stock_opnames.view' },
    { to: '/inventory/vendor-rmas', label: 'Klaim Vendor RMA', permission: 'vendor_rmas.view' },
    { to: '/inventory/replenishment', label: 'Rekomendasi Reorder', permission: 'replenishment.view' },
    { to: '/inventory/movements', label: 'Riwayat Mutasi Stok', permission: 'inventory.movements.view' },
    { to: '/inventory/product-serials', label: 'Pelacakan Serial Number', permission: 'product_serials.view' },
];

export const inventoryReportNavLinks = [
    {
        to: '/reports/inventory-balances',
        label: 'Saldo Stok & Teknisi',
        permission: 'reports.inventory_balance.view|reports.field_balances.view',
        matchPaths: ['/reports/inventory-balances', '/reports/field-balances'],
        resolveTo: (authStore) => {
            if (authStore.hasPermission('reports.inventory_balance.view')) return '/reports/inventory-balances';
            return '/reports/field-balances';
        },
    },
    { to: '/reports/low-stock', label: 'Lap. Stok Minimum', permission: 'reports.low_stock.view' },
    { to: '/reports/inventory-movement', label: 'Analisis Slow & Fast Moving', permission: 'reports.inventory_movement.view' },
    { to: '/reports/stock-card', label: 'Kartu Stok (Stock Card)', permission: 'reports.stock_card.view' },
];

export const transactionReportNavLinks = [
    { to: '/reports/stock-receipts', label: 'Lap. Penerimaan Stok', permission: 'reports.stock_receipts.view' },
    { to: '/reports/stock-issues', label: 'Lap. Pengeluaran Stok', permission: 'reports.stock_issues.view' },
    { to: '/reports/stock-transfers', label: 'Lap. Transfer Stok', permission: 'reports.stock_transfers.view' },
    { to: '/reports/stock-adjustments', label: 'Lap. Adjustment Stok', permission: 'reports.stock_adjustments.view' },
    { to: '/reports/stock-opnames', label: 'Lap. Hasil Stock Opname', permission: 'reports.stock_opnames.view' },
    { to: '/reports/store-allocations', label: 'Lap. Alokasi & Kerusakan Toko', permission: 'reports.store_allocations.view' },
];

export const adminNavLinks = [
    { to: '/inventory/reconciliation', label: 'Rekonsiliasi Saldo Stok', permission: 'inventory.reconcile' },
    { to: '/inventory/daily-reconciliation', label: 'Rekonsiliasi Harian', permission: 'daily_reconciliation.view' },
    { to: '/inventory/month-end', label: 'Tutup Buku Bulanan', permission: 'month_end.view' },
    { to: '/users', label: 'Pengguna & Peran', permission: 'users.manage' },
    { to: '/audit-logs', label: 'Audit Log Sistem', permission: 'audit_logs.view' },
];

export const adminPaths = adminNavLinks.map((item) => item.to);
export const masterPaths = ['/products', '/categories', '/units', '/suppliers', '/locations', '/stores', '/departments'];

export const masterPermissions = masterNavLinks.map((item) => item.permission);
export const inventoryPermissions = inventoryNavLinks.map((item) => item.permission);
export const inventoryReportPermissions = inventoryReportNavLinks.map((item) => item.permission);
export const transactionReportPermissions = transactionReportNavLinks.map((item) => item.permission);
export const adminPermissions = adminNavLinks.map((item) => item.permission);

export const reportPermissions = [
    ...inventoryReportPermissions,
    ...transactionReportPermissions,
];

export function resolveNavTarget(authStore, item) {
    return typeof item.resolveTo === 'function' ? item.resolveTo(authStore) : item.to;
}

export const masterHubTabs = [
    { label: 'Produk', to: '/products', permission: 'products.view' },
    { label: 'Kategori', to: '/categories', permission: 'categories.view' },
    { label: 'Satuan', to: '/units', permission: 'units.view' },
];

export function getBalanceHubTabs(categoryId = '') {
    const query = categoryId ? { category_id: String(categoryId) } : undefined;
    return [
        {
            label: 'Saldo Global & Semua Lokasi',
            to: { path: '/reports/inventory-balances', query },
            matchPath: '/reports/inventory-balances',
            permission: 'reports.inventory_balance.view',
        },
        {
            label: 'Saldo Teknisi Lapangan',
            to: '/reports/field-balances',
            matchPath: '/reports/field-balances',
            permission: 'reports.field_balances.view',
        },
        {
            label: 'LPP Sementara & Rekon Harian',
            to: { path: '/inventory/daily-reconciliation', query },
            matchPath: '/inventory/daily-reconciliation',
            permission: 'daily_reconciliation.view',
        },
    ];
}

export const balanceHubTabs = getBalanceHubTabs();

export const movementHubTabs = [
    { label: 'Riwayat Semua Mutasi', to: '/inventory/movements', permission: 'inventory.movements.view' },
    { label: 'Kartu Stok (Per Produk & Lokasi)', to: '/reports/stock-card', permission: 'reports.stock_card.view' },
];

export function getReplenishmentHubTabs(locationId) {
    const query = locationId ? { location_id: String(locationId) } : undefined;
    return [
        {
            label: 'Rekomendasi Reorder',
            to: { path: '/inventory/replenishment', query },
            matchPath: '/inventory/replenishment',
            permission: 'replenishment.view',
        },
        {
            label: 'Lap. Stok Minimum & Ekspor',
            to: { path: '/reports/low-stock', query },
            matchPath: '/reports/low-stock',
            permission: 'reports.low_stock.view',
        },
    ];
}

function buildDocumentModeHubTabs({
    listPath,
    reportPath,
    listPerm,
    reportPerm,
    listLabel = 'Mode Dokumen (Input & Post)',
    reportLabel = 'Rincian Per Barang & Ekspor',
    filters = {},
}) {
    const query = {};
    if (filters.search) query.search = String(filters.search);
    if (filters.location_id) query.location_id = String(filters.location_id);
    if (filters.origin_location_id) query.origin_location_id = String(filters.origin_location_id);
    if (filters.destination_location_id) query.destination_location_id = String(filters.destination_location_id);
    if (filters.supplier_id) query.supplier_id = String(filters.supplier_id);
    if (filters.store_id) query.store_id = String(filters.store_id);
    if (filters.start_date && filters.end_date) {
        query.start_date = String(filters.start_date);
        query.end_date = String(filters.end_date);
    }
    const cleanQuery = Object.keys(query).length > 0 ? query : undefined;

    return [
        {
            label: listLabel,
            to: { path: listPath, query: cleanQuery },
            matchPath: listPath,
            permission: listPerm,
        },
        {
            label: reportLabel,
            to: { path: reportPath, query: cleanQuery },
            matchPath: reportPath,
            permission: reportPerm,
        },
    ];
}

export function getStockReceiptHubTabs(filters = {}) {
    return buildDocumentModeHubTabs({
        listPath: '/inventory/receipts',
        reportPath: '/reports/stock-receipts',
        listPerm: 'stock_receipts.view',
        reportPerm: 'reports.stock_receipts.view',
        filters,
    });
}

export function getStockIssueHubTabs(filters = {}) {
    return buildDocumentModeHubTabs({
        listPath: '/inventory/issues',
        reportPath: '/reports/stock-issues',
        listPerm: 'stock_issues.view',
        reportPerm: 'reports.stock_issues.view',
        filters,
    });
}

export function getStockTransferHubTabs(filters = {}) {
    return buildDocumentModeHubTabs({
        listPath: '/inventory/transfers',
        reportPath: '/reports/stock-transfers',
        listPerm: 'stock_transfers.view',
        reportPerm: 'reports.stock_transfers.view',
        listLabel: 'Mode Dokumen (Input, Kirim & Terima)',
        filters,
    });
}

export function getStoreAllocationHubTabs(filters = {}) {
    return buildDocumentModeHubTabs({
        listPath: '/inventory/store-allocations',
        reportPath: '/reports/store-allocations',
        listPerm: 'store_allocations.view',
        reportPerm: 'reports.store_allocations.view',
        listLabel: 'Mode Dokumen (Catat Alokasi)',
        reportLabel: 'Laporan, Tren & Ekspor',
        filters,
    });
}

export function hasAnyPermission(authStore, permissions) {
    return permissions.some((permission) => authStore.hasPermission(permission));
}

function pathMatchesPrefix(path, prefix) {
    return path === prefix || path.startsWith(`${prefix}/`);
}

export function resolveSidebarSection(path = '') {
    if (adminPaths.some((p) => pathMatchesPrefix(path, p))) return 'admin';
    if (pathMatchesPrefix(path, '/inventory')) return 'inventory';
    if (pathMatchesPrefix(path, '/reports')) return 'reports';
    if (masterPaths.some((p) => pathMatchesPrefix(path, p))) return 'master';
    return null;
}

export function resolveReportSubgroup(path = '') {
    const matchesItem = (item) => (item.matchPaths || [item.to]).some((p) => pathMatchesPrefix(path, p));
    if (inventoryReportNavLinks.some(matchesItem)) return 'inventory';
    if (transactionReportNavLinks.some(matchesItem)) return 'transaction';
    return null;
}
