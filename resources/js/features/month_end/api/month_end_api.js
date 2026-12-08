import apiClient from '@/shared/api/api_client';

export const monthEndApi = {
    /**
     * Mengambil daftar seluruh periode tutup buku
     */
    getPeriods: () => apiClient.get('/month-end/periods'),

    /**
     * Mengambil ringkasan periode & deteksi transaksi draft (pre-closing check)
     * @param {{ year?: number, month?: number }} params
     */
    getSummary: (params = {}) => apiClient.get('/month-end/summary', { params }),

    /**
     * Mengambil peringatan H-3 periode aktif mendekati batas penutupan buku
     */
    getApproachingAlert: () => apiClient.get('/month-end/approaching-alert'),

    /**
     * Mengambil rincian snapshot saldo per produk & lokasi
     * @param {number|string} periodId
     * @param {{ location_id?: number|string, condition?: string, category_id?: number|string, search?: string, per_page?: number, page?: number, for_print?: number|boolean }} params
     */
    getSnapshots: (periodId, params = {}) => apiClient.get(`/month-end/periods/${periodId}/snapshots`, { params }),

    /**
     * Mengekspor snapshot saldo periode ke Excel (.xlsx) atau CSV sesuai filter aktif
     * @param {number|string} periodId
     * @param {{ location_id?: number|string, condition?: string, category_id?: number|string, search?: string, format?: 'xlsx'|'csv' }} params
     */
    exportSnapshots: (periodId, params = {}) => apiClient.get(`/month-end/periods/${periodId}/export`, {
        params,
        responseType: 'blob',
    }),

    /**
     * Eksekusi penutupan buku periode bulanan
     * @param {{ year: number, month: number, notes?: string, force?: boolean }} data
     */
    closePeriod: (data) => apiClient.post('/month-end/periods/close', data),

    /**
     * Eksekusi pembukaan kembali (re-open) periode yang telah dikunci
     * @param {number|string} periodId
     * @param {{ reopen_reason: string }} data
     */
    reopenPeriod: (periodId, data) => apiClient.post(`/month-end/periods/${periodId}/reopen`, data),

    /**
     * Daftar riwayat rekonsiliasi PDF BR Cabang pada periode tutup buku
     * @param {number|string} periodId
     */
    getReconciliations: (periodId) => apiClient.get(`/month-end/periods/${periodId}/reconciliations`),

    /**
     * Unggah PDF BR Cabang dan jalankan rekonsiliasi terhadap snapshot CLOSED (GOOD)
     * @param {number|string} periodId
     * @param {FormData} formData
     */
    reconcilePdf: (periodId, formData) => apiClient.post(`/month-end/periods/${periodId}/reconcile-pdf`, formData, {
        headers: { 'Content-Type': 'multipart/form-data' },
        timeout: 60000,
    }),

    /**
     * Detail hasil & daftar item rekonsiliasi BR Cabang
     * @param {number|string} reconciliationId
     * @param {{ match_status?: string, search?: string, only_discrepancies?: boolean|number, per_page?: number, page?: number }} params
     */
    getReconciliationDetail: (reconciliationId, params = {}) =>
        apiClient.get(`/month-end/reconciliations/${reconciliationId}`, { params }),

    /**
     * Ekspor workbook Excel 3 sheet dari riwayat rekonsiliasi BR Cabang
     * @param {number|string} reconciliationId
     */
    exportReconciliation: (reconciliationId) => apiClient.get(`/month-end/reconciliations/${reconciliationId}/export`, {
        responseType: 'blob',
        timeout: 60000,
    }),

    /**
     * Sinkronkan harga satuan (unit_price) produk dari harga rata-rata PDF BR Cabang
     * @param {number|string} reconciliationId
     * @param {number[]} itemIds
     */
    syncReconciliationPrices: (reconciliationId, itemIds) =>
        apiClient.post(`/month-end/reconciliations/${reconciliationId}/sync-prices`, { item_ids: itemIds }),

    /**
     * Lacak histori lintas bulan, breakdown lokasi/kondisi, dan mutasi satu item rekonsiliasi
     * @param {number|string} reconciliationId
     * @param {number|string} itemId
     */
    traceReconciliationItem: (reconciliationId, itemId) =>
        apiClient.get(`/month-end/reconciliations/${reconciliationId}/items/${itemId}/trace`),
};

export const dailyReconciliationApi = {
    getProvisionalLpp: (params = {}) =>
        apiClient.get('/daily-reconciliations/provisional-lpp', { params }),

    exportProvisionalLpp: (params = {}) =>
        apiClient.get('/daily-reconciliations/provisional-lpp/export', {
            params,
            responseType: 'blob',
            timeout: 60000,
        }),

    getReconciliations: () =>
        apiClient.get('/daily-reconciliations'),

    reconcilePdf: (formData) =>
        apiClient.post('/daily-reconciliations/reconcile-pdf', formData, {
            headers: { 'Content-Type': 'multipart/form-data' },
            timeout: 60000,
        }),

    getReconciliationDetail: (reconciliationId, params = {}) =>
        apiClient.get(`/daily-reconciliations/${reconciliationId}`, { params }),

    exportReconciliation: (reconciliationId) =>
        apiClient.get(`/daily-reconciliations/${reconciliationId}/export`, {
            responseType: 'blob',
            timeout: 60000,
        }),

    syncReconciliationPrices: (reconciliationId, itemIds) =>
        apiClient.post(`/daily-reconciliations/${reconciliationId}/sync-prices`, { item_ids: itemIds }),

    traceReconciliationItem: (reconciliationId, itemId) =>
        apiClient.get(`/daily-reconciliations/${reconciliationId}/items/${itemId}/trace`),
};
