<template>
  <div class="space-y-3">
    <!-- Top Header & Filter Toolbar (Compact) -->
    <div class="bg-white rounded-xl border border-gray-200 px-3.5 py-2.5 shadow-2xs space-y-2.5">
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
          <h1 class="text-base font-bold text-gray-900 leading-tight flex items-center gap-1.5">
            <svg
              class="w-4 h-4 text-indigo-600"
              fill="none"
              stroke="currentColor"
              viewBox="0 0 24 24"
            >
              <path
                stroke-linecap="round"
                stroke-linejoin="round"
                stroke-width="2"
                d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"
              />
            </svg>
            Daftar Penerimaan Stok (Goods Receipts)
          </h1>
          <p class="text-[11px] text-gray-500 mt-0.5">
            Pengelolaan arsip dokumen pencatatan barang masuk dari pengadaan atau retur servis.
          </p>
        </div>

        <!-- Actions, Filter & Search -->
        <div class="flex items-center gap-2 flex-wrap sm:flex-nowrap">
          <!-- Search Input -->
          <div class="w-full sm:w-52">
            <input
              id="search-receipts"
              v-model="searchQuery"
              type="text"
              placeholder="Cari No. Ref / SPB..."
              class="block w-full rounded-lg border border-gray-300 bg-white py-1.5 px-2.5 text-xs shadow-2xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
              @input="handleSearch"
            >
          </div>

          <select
            v-model="statusFilter"
            class="block rounded-lg border border-gray-300 bg-white py-1.5 pl-2.5 pr-8 text-xs shadow-2xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
          >
            <option value="">
              Semua Status
            </option>
            <option value="DRAFT">
              Draft
            </option>
            <option value="POSTED">
              Posted
            </option>
            <option value="CANCELED">
              Canceled
            </option>
          </select>

          <button
            v-if="hasActiveFilters"
            type="button"
            class="rounded-lg border border-gray-300 bg-white px-2 py-1.5 text-xs font-medium text-gray-500 hover:text-gray-800 hover:bg-gray-50 shadow-2xs cursor-pointer whitespace-nowrap"
            title="Reset Filter"
            @click="resetFilters"
          >
            Reset
          </button>

          <router-link
            v-if="hasPermission('reports.stock_receipts.view')"
            to="/reports/stock-receipts"
            class="inline-flex items-center gap-1 rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 shadow-2xs transition-colors whitespace-nowrap"
          >
            <span>Lap. &amp; Ekspor ↗</span>
          </router-link>

          <router-link
            v-if="hasPermission('stock_receipts.create')"
            to="/inventory/receipts/create"
            class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white shadow-xs hover:bg-indigo-700 transition-colors cursor-pointer whitespace-nowrap"
          >
            <svg
              class="w-3.5 h-3.5"
              fill="none"
              stroke="currentColor"
              viewBox="0 0 24 24"
            >
              <path
                stroke-linecap="round"
                stroke-linejoin="round"
                stroke-width="2"
                d="M12 4v16m8-8H4"
              />
            </svg>
            <span>Buat Draft Baru</span>
          </router-link>
        </div>
      </div>

      <!-- Compact Date Range Row -->
      <div class="border-t border-gray-100 pt-2 flex flex-wrap items-center gap-2 text-xs">
        <span class="text-[11px] font-medium text-gray-500">Tanggal Dokumen:</span>
        <input
          v-model="startDate"
          type="date"
          aria-label="Tanggal Mulai"
          class="rounded-lg border border-gray-300 bg-white py-1 px-2 text-xs shadow-2xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500 text-gray-700"
        >
        <span class="text-gray-400 text-[11px]">s/d</span>
        <input
          v-model="endDate"
          type="date"
          aria-label="Tanggal Sampai"
          class="rounded-lg border border-gray-300 bg-white py-1 px-2 text-xs shadow-2xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500 text-gray-700"
        >
      </div>
    </div>

    <BaseAlert
      v-if="store.error"
      :message="store.error"
    />

    <!-- High-Density Table Container -->
    <div class="overflow-x-auto shadow-2xs border border-gray-200 rounded-xl bg-white custom-scrollbar">
      <table class="w-full text-left text-xs border-collapse">
        <thead class="sticky top-0 bg-gray-50/95 backdrop-blur-xs z-10">
          <tr class="text-gray-600 font-semibold border-b border-gray-200 text-[11px]">
            <th
              scope="col"
              class="py-1.5 px-1.5 w-8 text-center"
            >
              No.
            </th>
            <th
              scope="col"
              class="py-1.5 px-2 whitespace-nowrap min-w-[160px]"
            >
              Nomor Dokumen
            </th>
            <th
              scope="col"
              class="py-1.5 px-2 whitespace-nowrap"
            >
              Tanggal
            </th>
            <th
              scope="col"
              class="py-1.5 px-2 min-w-[180px]"
            >
              Sumber / Supplier
            </th>
            <th
              scope="col"
              class="py-1.5 px-2 whitespace-nowrap w-24"
            >
              Status
            </th>
            <th
              scope="col"
              class="py-1.5 px-2 text-center whitespace-nowrap w-16"
            >
              Aksi
            </th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 bg-white">
          <tr v-if="store.loading && (!store.receipts?.data || store.receipts.data.length === 0)">
            <td
              colspan="6"
              class="py-8 text-center text-xs text-gray-500"
            >
              <div class="flex items-center justify-center gap-2">
                <svg
                  class="animate-spin h-4 w-4 text-indigo-600"
                  fill="none"
                  viewBox="0 0 24 24"
                >
                  <circle
                    class="opacity-25"
                    cx="12"
                    cy="12"
                    r="10"
                    stroke="currentColor"
                    stroke-width="4"
                  />
                  <path
                    class="opacity-75"
                    fill="currentColor"
                    d="M4 12a8 8 0 018-8v8H4z"
                  />
                </svg>
                <span>Memuat data penerimaan...</span>
              </div>
            </td>
          </tr>
          <BaseTableEmpty
            v-else-if="!store.receipts?.data || store.receipts.data.length === 0"
            :colspan="6"
            message="Tidak ada data penerimaan yang cocok."
            :hint="hasActiveFilters ? 'Silakan sesuaikan filter pencarian Anda.' : ''"
          />
          <tr
            v-for="(item, index) in (store.receipts?.data || [])"
            :key="item.id"
            class="hover:bg-gray-50/80 transition-colors"
          >
            <td class="py-1.5 px-1.5 text-center text-gray-400 font-mono text-[11px] whitespace-nowrap">
              {{ rowNumber(store.receipts?.meta, index) }}
            </td>
            <td class="py-1.5 px-2 whitespace-nowrap font-mono">
              <div class="font-bold text-gray-900 text-[11px]">
                {{ item.receipt_number }}
              </div>
              <div
                v-if="item.memo_number"
                class="text-[10px] text-indigo-600 font-sans"
              >
                SPB: {{ item.memo_number }}
              </div>
            </td>
            <td class="py-1.5 px-2 whitespace-nowrap text-gray-600 text-[11px]">
              {{ item.date }}
            </td>
            <td class="py-1.5 px-2 text-gray-800 text-[11px]">
              {{ item.supplier?.name || (item.source_type === 'GA_SERVICED' ? 'Hasil Servis GA' : 'Internal GA') }}
            </td>
            <td class="py-1.5 px-2 whitespace-nowrap">
              <DocumentStatusBadge :status="item.status" />
            </td>
            <td class="py-1.5 px-2 text-center whitespace-nowrap space-x-2">
              <router-link
                v-if="hasPermission('stock_receipts.view')"
                :to="`/inventory/receipts/${item.id}`"
                class="text-[11px] font-semibold text-indigo-600 hover:text-indigo-900 hover:underline cursor-pointer"
              >
                Detail
              </router-link>
              <button
                v-if="authStore.isAdmin"
                type="button"
                class="text-[11px] font-semibold text-rose-600 hover:text-rose-800 hover:underline cursor-pointer"
                @click="openDeleteModal(item)"
              >
                Hapus
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <BasePagination
      :pagination="store.receipts?.meta"
      :loading="store.loading"
      @change="changePage"
    />

    <!-- Modal Konfirmasi Hapus (Khusus Admin) -->
    <BaseConfirmation
      v-model="showDeleteModal"
      :danger="true"
      variant="danger"
      title="Hapus Dokumen Penerimaan Barang"
      :description="deleteModalMessage"
      confirm-label="Ya, Hapus Dokumen"
      cancel-label="Batal"
      :loading="isDeleting"
      @confirm="handleConfirmDelete"
      @cancel="showDeleteModal = false"
    />
  </div>
</template>

<script setup>
import { ref, computed } from 'vue';
import { useStockReceiptStore } from '../stores/useStockReceiptStore';
import { useAuthStore } from '@/features/auth/stores/use_auth_store';
import { useDocumentList } from '../composables/use_document_list';
import { rowNumber } from '@/shared/utils/formatters';
import BasePagination from '@/shared/components/BasePagination.vue';
import BaseAlert from '@/shared/components/BaseAlert.vue';
import BaseTableEmpty from '@/shared/components/BaseTableEmpty.vue';
import BaseConfirmation from '@/shared/components/BaseConfirmation.vue';
import DocumentStatusBadge from '../components/DocumentStatusBadge.vue';
import { showToast } from '@/shared/utils/use_toast.js';

const store = useStockReceiptStore();
const authStore = useAuthStore();

const showDeleteModal = ref(false);
const itemToDelete = ref(null);
const isDeleting = ref(false);

const deleteModalMessage = computed(() => {
    if (!itemToDelete.value) return '';
    return `Apakah Anda yakin ingin menghapus penerimaan barang ${itemToDelete.value.receipt_number}? Jika dokumen sudah diposting, saldo fisik di gudang/lokasi akan otomatis dikurangi kembali.`;
});

const openDeleteModal = (item) => {
    itemToDelete.value = item;
    showDeleteModal.value = true;
};

const handleConfirmDelete = async () => {
    if (!itemToDelete.value) return;
    isDeleting.value = true;
    try {
        await store.deleteDocument(itemToDelete.value.id);
        showToast(`Dokumen penerimaan ${itemToDelete.value.receipt_number} berhasil dihapus.`, { type: 'success' });
        showDeleteModal.value = false;
        itemToDelete.value = null;
        store.fetchList({ page: store.receipts?.meta?.current_page || 1 });
    } catch (err) {
        showToast(err.response?.data?.message || 'Gagal menghapus dokumen penerimaan.', { type: 'error' });
    } finally {
        isDeleting.value = false;
    }
};

const { searchQuery, statusFilter, startDate, endDate, onSearch, changePage, hasPermission } = useDocumentList({
    store,
    fetch: (params) => store.fetchList(params),
    collection: 'receipts',
});

const hasActiveFilters = computed(() => {
    return Boolean(searchQuery.value || statusFilter.value || startDate.value || endDate.value);
});

const resetFilters = () => {
    clearTimeout(searchTimer);
    const hadWatchedChange = Boolean(statusFilter.value || startDate.value || endDate.value);
    searchQuery.value = '';
    statusFilter.value = '';
    startDate.value = '';
    endDate.value = '';
    if (!hadWatchedChange) {
        onSearch();
    }
};

let searchTimer = null;
const handleSearch = () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        onSearch();
    }, 300);
};
</script>

<style scoped>
.custom-scrollbar::-webkit-scrollbar {
  height: 6px;
  width: 6px;
}
.custom-scrollbar::-webkit-scrollbar-track {
  background: transparent;
}
.custom-scrollbar::-webkit-scrollbar-thumb {
  background: #cbd5e1;
  border-radius: 4px;
}
.custom-scrollbar::-webkit-scrollbar-thumb:hover {
  background: #94a3b8;
}
</style>