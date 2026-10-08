import { defineStore } from 'pinia';
import { reportingApi } from '../api/reportingApi';
import { normalizeApiError } from '@/shared/api/api_client';

let latestRequestId = 0;

export const useStoreAllocationReportStore = defineStore('storeAllocationReport', {
    state: () => ({
        data: [],
        meta: null,
        summary: null,
        topProducts: [],
        topStores: [],
        trend: [],
        pagination: null,
        loading: false,
        error: null,
        status: null,
        validationErrors: {},
    }),

    actions: {
        async fetchReport(filters = {}) {
            const requestId = ++latestRequestId;
            this.loading = true;
            this.error = null;
            this.status = null;
            this.validationErrors = {};

            try {
                const response = await reportingApi.getStoreAllocations(filters);
                if (requestId !== latestRequestId) return;

                const payload = response.data;
                this.data = payload.data;
                this.meta = payload.meta;
                this.summary = payload.meta?.summary ?? null;
                this.topProducts = payload.meta?.top_products ?? [];
                this.topStores = payload.meta?.top_stores ?? [];
                this.trend = payload.meta?.trend ?? [];
                this.pagination = payload.pagination;
                this.status = response.status;
            } catch (err) {
                if (requestId !== latestRequestId) return;

                const normalized = normalizeApiError(err);
                this.status = normalized.status;
                this.validationErrors = normalized.errors || {};
                this.error = normalized.status === 422
                    ? null
                    : (normalized.message || 'Gagal memuat laporan alokasi toko');
            } finally {
                if (requestId === latestRequestId) {
                    this.loading = false;
                }
            }
        },

        reset() {
            latestRequestId++;
            this.data = [];
            this.meta = null;
            this.summary = null;
            this.topProducts = [];
            this.topStores = [];
            this.trend = [];
            this.pagination = null;
            this.loading = false;
            this.error = null;
            this.status = null;
            this.validationErrors = {};
        },
    },
});
