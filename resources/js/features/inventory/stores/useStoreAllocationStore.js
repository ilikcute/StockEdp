import { defineStore } from 'pinia';
import { ref } from 'vue';
import { storeAllocationApi } from '../api/store_allocation_api';
import { OFFLINE_TX_TYPES, useOfflineSyncStore } from '@/shared/offline/useOfflineSyncStore';

export const useStoreAllocationStore = defineStore('storeAllocation', () => {
    const allocations = ref({ data: [], meta: {} });
    const currentAllocation = ref(null);
    const loading = ref(false);
    const error = ref(null);

    async function fetchAllocations(params = {}) {
        loading.value = true;
        error.value = null;
        try {
            const response = await storeAllocationApi.getAll(params);
            allocations.value = response.data;
            return response.data;
        } catch (err) {
            error.value = err.response?.data?.message || 'Gagal memuat daftar alokasi toko';
            throw err;
        } finally {
            loading.value = false;
        }
    }

    async function fetchAllocationById(id) {
        loading.value = true;
        error.value = null;
        try {
            const response = await storeAllocationApi.getById(id);
            currentAllocation.value = response.data.data;
            return response.data.data;
        } catch (err) {
            error.value = err.response?.data?.message || 'Gagal memuat detail alokasi toko';
            throw err;
        } finally {
            loading.value = false;
        }
    }

    async function createAllocation(data, options = {}) {
        loading.value = true;
        error.value = null;
        try {
            const syncStore = useOfflineSyncStore();
            const result = await syncStore.submitOrQueue({
                type: OFFLINE_TX_TYPES.STORE_ALLOCATION,
                label: 'Alokasi & Tarik Unit Toko',
                method: 'POST',
                url: '/store-allocations',
                payload: data,
                routePath: '/inventory/store-allocations/create',
                meta: {
                    summary: `${data?.items?.length || 0} item`,
                    storeLabel: options.storeLabel || '',
                },
                replaceQueueId: options.replaceQueueId || null,
            });
            if (result.queued) {
                return { queued: true, queueItem: result.queueItem };
            }
            return result.response.data;
        } catch (err) {
            error.value = err.response?.data?.message || 'Gagal membuat alokasi toko';
            throw err;
        } finally {
            loading.value = false;
        }
    }

    async function deleteAllocation(id) {
        loading.value = true;
        error.value = null;
        try {
            const response = await storeAllocationApi.delete(id);
            return response.data;
        } catch (err) {
            error.value = err.response?.data?.message || 'Gagal menghapus alokasi toko';
            throw err;
        } finally {
            loading.value = false;
        }
    }

    return {
        allocations,
        currentAllocation,
        loading,
        error,
        fetchAllocations,
        fetchAllocationById,
        createAllocation,
        deleteAllocation,
    };
});
