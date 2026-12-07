import InventoryBalanceReportPage from '../pages/InventoryBalanceReportPage.vue';
import InventoryMovementReportPage from '../pages/InventoryMovementReportPage.vue';
import LowStockReportPage from '../pages/LowStockReportPage.vue';
import StockCardReportPage from '../pages/StockCardReportPage.vue';
import StockReceiptReportPage from '../pages/StockReceiptReportPage.vue';
import StockIssueReportPage from '../pages/StockIssueReportPage.vue';
import StockTransferReportPage from '../pages/StockTransferReportPage.vue';
import StockAdjustmentReportPage from '../pages/StockAdjustmentReportPage.vue';
import StockOpnameReportPage from '../pages/StockOpnameReportPage.vue';
import StoreAllocationReportPage from '../pages/StoreAllocationReportPage.vue';
import FieldBalanceReportPage from '../pages/FieldBalanceReportPage.vue';

export const reportingRoutes = [
    {
        path: '/reports/inventory-balances',
        name: 'reports.inventory-balances',
        component: InventoryBalanceReportPage,
        meta: {
            requiresAuth: true,
            permission: 'reports.inventory_balance.view',
            title: 'Laporan Saldo Persediaan',
        },
    },
    {
        path: '/reports/field-balances',
        name: 'reports.field-balances',
        component: FieldBalanceReportPage,
        meta: {
            requiresAuth: true,
            permission: 'reports.field_balances.view',
            title: 'Laporan Saldo Teknisi Lapangan',
        },
    },
    {
        path: '/reports/store-allocations',
        name: 'reports.store-allocations',
        component: StoreAllocationReportPage,
        meta: {
            requiresAuth: true,
            permission: 'reports.store_allocations.view',
            title: 'Laporan Alokasi & Penarikan Toko',
        },
    },
    {
        path: '/reports/low-stock',
        name: 'reports.low-stock',
        component: LowStockReportPage,
        meta: {
            requiresAuth: true,
            permission: 'reports.low_stock.view',
            title: 'Laporan Stok Minimum',
        },
    },
    {
        path: '/reports/inventory-movement',
        name: 'reports.inventory-movement',
        component: InventoryMovementReportPage,
        meta: {
            requiresAuth: true,
            permission: 'reports.inventory_movement.view',
            title: 'Analisis Pergerakan Stok (Slow & Fast Moving)',
        },
    },
    {
        path: '/reports/stock-card',
        name: 'reports.stock-card',
        component: StockCardReportPage,
        meta: {
            requiresAuth: true,
            permission: 'reports.stock_card.view',
            title: 'Kartu Stok (Stock Card)',
        },
    },
    {
        path: '/reports/stock-receipts',
        name: 'reports.stock-receipts',
        component: StockReceiptReportPage,
        meta: {
            requiresAuth: true,
            permission: 'reports.stock_receipts.view',
            title: 'Laporan Penerimaan Stok',
        },
    },
    {
        path: '/reports/stock-issues',
        name: 'reports.stock-issues',
        component: StockIssueReportPage,
        meta: {
            requiresAuth: true,
            permission: 'reports.stock_issues.view',
            title: 'Laporan Pengeluaran Stok',
        },
    },
    {
        path: '/reports/stock-transfers',
        name: 'reports.stock-transfers',
        component: StockTransferReportPage,
        meta: {
            requiresAuth: true,
            permission: 'reports.stock_transfers.view',
            title: 'Laporan Transfer Stok',
        },
    },
    {
        path: '/reports/stock-adjustments',
        name: 'reports.stock-adjustments',
        component: StockAdjustmentReportPage,
        meta: {
            requiresAuth: true,
            permission: 'reports.stock_adjustments.view',
            title: 'Laporan Penyesuaian Stok',
        },
    },
    {
        path: '/reports/stock-opnames',
        name: 'reports.stock-opnames',
        component: StockOpnameReportPage,
        meta: {
            requiresAuth: true,
            permission: 'reports.stock_opnames.view',
            title: 'Laporan Hasil Stock Opname',
        },
    },
];
