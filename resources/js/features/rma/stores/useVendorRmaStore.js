import { defineStore } from 'pinia';
import { rmaApi } from '../api/rma_api';
import { normalizeApiError } from '@/shared/api/api_client';
import { OFFLINE_TX_TYPES, useOfflineSyncStore } from '@/shared/offline/useOfflineSyncStore';

export function getRmaStatusClass(status) {
    switch (status) {
    case 'DRAFT':
        return 'bg-amber-100 text-amber-800';
    case 'DISPATCHED':
        return 'bg-blue-100 text-blue-800';
    case 'COMPLETED':
        return 'bg-emerald-100 text-emerald-800';
    case 'CANCELLED':
        return 'bg-gray-100 text-gray-700';
    default:
        return 'bg-gray-100 text-gray-700';
    }
}

export function getRmaStatusLabel(status, fallback) {
    if (fallback) return fallback;
    const map = {
        DRAFT: 'Draft',
        DISPATCHED: 'Dikirim ke Vendor',
        COMPLETED: 'Selesai / Diterima Kembali',
        CANCELLED: 'Dibatalkan',
    };
    return map[status] || status;
}

export function extractCollection(res) {
    const raw = res?.data?.data;
    if (Array.isArray(raw)) return raw;
    if (Array.isArray(raw?.data)) return raw.data;
    return [];
}

export const useVendorRmaStore = defineStore('vendorRma', {
    state: () => ({
        rmas: {
            data: [],
            meta: {},
        },
        currentRma: null,
        loadingList: false,
        loadingDetail: false,
        loadingAction: false,
        error: null,
        validationErrors: {},
    }),

    actions: {
        async fetchRmas(params = {}) {
            this.loadingList = true;
            this.error = null;
            try {
                const response = await rmaApi.getAll(params);
                const payload = response.data || {};
                const data = Array.isArray(payload.data) ? payload.data : (payload.data?.data || []);
                const meta = payload.meta || payload.data?.meta || {};
                const page = Number(meta.current_page) || Number(params.page) || 1;
                const perPage = Number(meta.per_page) || Number(params.per_page) || 15;
                const total = Number(meta.total) || data.length;
                const from = meta.from ?? (total > 0 ? (page - 1) * perPage + 1 : null);
                const to = meta.to ?? (total > 0 ? Math.min(page * perPage, total) : null);

                this.rmas = {
                    data,
                    meta: { ...meta, current_page: page, per_page: perPage, total, from, to },
                };
            } catch (error) {
                const normalized = normalizeApiError(error);
                this.error = normalized.message;
                throw error;
            } finally {
                this.loadingList = false;
            }
        },

        async fetchRmaById(id) {
            this.loadingDetail = true;
            this.error = null;
            this.validationErrors = {};
            try {
                const response = await rmaApi.getById(id);
                this.currentRma = response.data?.data || null;
                return this.currentRma;
            } catch (error) {
                const normalized = normalizeApiError(error);
                this.error = normalized.message;
                throw error;
            } finally {
                this.loadingDetail = false;
            }
        },

        async runMutation(requestFn) {
            this.loadingAction = true;
            this.error = null;
            this.validationErrors = {};
            try {
                const response = await requestFn();
                if (response.data?.data) {
                    this.currentRma = response.data.data;
                }
                return response.data;
            } catch (error) {
                const normalized = normalizeApiError(error);
                this.error = normalized.message;
                this.validationErrors = normalized.validationErrors || {};
                throw error;
            } finally {
                this.loadingAction = false;
            }
        },

        async createRma(data, options = {}) {
            this.loadingAction = true;
            this.error = null;
            this.validationErrors = {};
            try {
                const syncStore = useOfflineSyncStore();
                const result = await syncStore.submitOrQueue({
                    type: OFFLINE_TX_TYPES.VENDOR_RMA,
                    label: 'Draft Klaim Vendor RMA',
                    method: 'POST',
                    url: '/vendor-rmas',
                    payload: data,
                    routePath: '/inventory/vendor-rmas/create',
                    meta: { summary: `${data?.items?.length || 0} item` },
                    replaceQueueId: options.replaceQueueId || null,
                });
                if (result.queued) {
                    return { queued: true, queueItem: result.queueItem };
                }
                if (result.response.data?.data) {
                    this.currentRma = result.response.data.data;
                }
                return result.response.data;
            } catch (error) {
                const normalized = normalizeApiError(error);
                this.error = normalized.message;
                this.validationErrors = normalized.errors || {};
                throw error;
            } finally {
                this.loadingAction = false;
            }
        },

        dispatchRma(id) {
            return this.runMutation(() => rmaApi.dispatch(id));
        },

        completeRma(id, data = {}) {
            return this.runMutation(() => rmaApi.complete(id, data));
        },

        cancelRma(id, data = {}) {
            return this.runMutation(() => rmaApi.cancel(id, data));
        },
    },
});
