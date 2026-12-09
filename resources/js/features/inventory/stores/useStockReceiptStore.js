import { createDocumentStore } from './create_document_store';
import { inventoryApi } from '../api/inventoryApi';
import { OFFLINE_TX_TYPES } from '@/shared/offline/useOfflineSyncStore';

export const useStockReceiptStore = createDocumentStore('stockReceipt', {
    collectionKey: 'receipts',
    currentKey: 'currentReceipt',
    offlineCreate: {
        type: OFFLINE_TX_TYPES.STOCK_RECEIPT,
        label: 'Draft Penerimaan Stok',
        url: '/stock-receipts',
        routePath: '/inventory/receipts/create',
    },
    api: {
        list: (params) => inventoryApi.getReceipts(params),
        byId: (id) => inventoryApi.getReceiptById(id),
        create: (data) => inventoryApi.createReceipt(data),
        update: (id, data) => inventoryApi.updateReceipt(id, data),
        post: (id) => inventoryApi.postReceipt(id),
        cancel: (id) => inventoryApi.cancelReceipt(id),
        delete: (id) => inventoryApi.deleteReceipt(id),
    },
    messages: {
        listError: 'Gagal memuat daftar dokumen penerimaan',
        detailError: 'Gagal memuat detail dokumen',
        createError: 'Gagal membuat draft penerimaan',
        updateError: 'Gagal mengubah draft penerimaan',
        postError: 'Gagal memposting dokumen',
        cancelError: 'Gagal membatalkan dokumen',
        deleteError: 'Gagal menghapus dokumen penerimaan',
    },
});