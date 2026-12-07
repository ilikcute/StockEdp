<template>
  <div class="space-y-3">
    <!-- Top Header & Filter Toolbar (Compact) -->
    <div class="bg-white rounded-xl border border-gray-200 px-3.5 py-2.5 shadow-2xs space-y-2.5">
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
          <h1 class="text-base font-bold text-gray-900 leading-tight flex items-center gap-1.5">
            <svg
              class="w-4 h-4 text-amber-600"
              fill="none"
              stroke="currentColor"
              viewBox="0 0 24 24"
            >
              <path
                stroke-linecap="round"
                stroke-linejoin="round"
                stroke-width="2"
                d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"
              />
            </svg>
            Daftar Pengeluaran Stok (Goods Issues)
          </h1>
          <p class="text-[11px] text-gray-500 mt-0.5">
            Pencatatan pengeluaran barang untuk kebutuhan operasional, pemakaian internal, atau produksi.
          </p>
        </div>

        <!-- Actions, Filter & Search -->
        <div class="flex items-center gap-2 flex-wrap sm:flex-nowrap">
          <!-- Search Input -->
          <div class="w-full sm:w-52">
            <input
              id="search-issues"
              v-model="searchQuery"
              type="text"
              placeholder="Cari Nomor Referensi..."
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

          <!-- Department Filter -->
          <select
            v-model="departmentFilter"
            class="block rounded-lg border border-gray-300 bg-white py-1.5 pl-2.5 pr-8 text-xs shadow-2xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
          >
            <option value="">
              Semua Departemen
            </option>
            <option
              v-for="dept in departments"
              :key="dept.id"
              :value="dept.id"
            >
              {{ dept.code }} - {{ dept.name }}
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
            v-if="hasPermission('reports.stock_issues.view')"
            to="/reports/stock-issues"
            class="inline-flex items-center gap-1 rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 shadow-2xs transition-colors whitespace-nowrap"
          >
            <span>Lap. &amp; Ekspor ↗</span>
          </router-link>

          <router-link
            v-if="hasPermission('stock_issues.create')"
            to="/inventory/issues/create"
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
              class="py-1.5 px-2 whitespace-nowrap min-w-[150px]"
            >
              Departemen Tujuan
            </th>
            <th
              scope="col"
              class="py-1.5 px-2 min-w-[180px]"
            >
              Tujuan / Keperluan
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
          <tr v-if="store.loading && (!store.issues?.data || store.issues.data.length === 0)">
            <td
              colspan="7"
              class="py-12 text-center text-xs text-gray-400"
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
                <span>Memuat data pengeluaran...</span>
              </div>
            </td>
          </tr>
          <BaseTableEmpty
            v-else-if="!store.issues?.data || store.issues.data.length === 0"
            :colspan="7"
            message="Tidak ada data pengeluaran yang cocok."
            :hint="hasActiveFilters ? 'Silakan sesuaikan filter pencarian Anda.' : ''"
          />
          <tr
            v-for="(item, index) in (store.issues?.data || [])"
            :key="item.id"
            class="hover:bg-gray-50/80 transition-colors"
          >
            <td class="py-1.5 px-1.5 text-center text-gray-400 font-mono text-[11px] whitespace-nowrap">
              {{ rowNumber(store.issues?.meta, index) }}
            </td>
            <td class="py-1.5 px-2 whitespace-nowrap font-mono font-bold text-gray-900 text-[11px]">
              {{ item.issue_number }}
            </td>
            <td class="py-1.5 px-2 whitespace-nowrap text-gray-600 text-[11px]">
              {{ item.date }}
            </td>
            <td class="py-1.5 px-2 whitespace-nowrap">
              <span
                v-if="item.department"
                class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-teal-50 text-teal-700 border border-teal-200"
              >
                {{ item.department.code }} - {{ item.department.name }}
              </span>
              <span
                v-else
                class="text-gray-400 text-[11px]"
              >-</span>
            </td>
            <td class="py-1.5 px-2 text-gray-800 text-[11px]">
              {{ item.purpose }}
            </td>
            <td class="py-1.5 px-2 whitespace-nowrap">
              <DocumentStatusBadge :status="item.status" />
            </td>
            <td class="py-1.5 px-2 text-center whitespace-nowrap space-x-2">
              <router-link
                v-if="hasPermission('stock_issues.view')"
                :to="`/inventory/issues/${item.id}`"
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
      :pagination="store.issues?.meta"
      :loading="store.loading"
      @change="changePage"
    />

    <!-- Modal Konfirmasi Hapus (Khusus Admin) -->
    <BaseConfirmation
      v-model="showDeleteModal"
      :danger="true"
      variant="danger"
      title="Hapus Dokumen Pengeluaran Barang"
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
import { ref, computed, onMounted } from 'vue';
import { useStockIssueStore } from '../stores/useStockIssueStore';
import { useAuthStore } from '@/features/auth/stores/use_auth_store';
import { useDocumentList } from '../composables/use_document_list';
import { departmentApi } from '@/features/department/api/department_api.js';
import { rowNumber } from '@/shared/utils/formatters';
import BasePagination from '@/shared/components/BasePagination.vue';
import BaseAlert from '@/shared/components/BaseAlert.vue';
import BaseTableEmpty from '@/shared/components/BaseTableEmpty.vue';
import BaseConfirmation from '@/shared/components/BaseConfirmation.vue';
import DocumentStatusBadge from '../components/DocumentStatusBadge.vue';
import { showToast } from '@/shared/utils/use_toast.js';

const store = useStockIssueStore();
const authStore = useAuthStore();
const departments = ref([]);
const departmentFilter = ref('');

const showDeleteModal = ref(false);
const itemToDelete = ref(null);
const isDeleting = ref(false);

const deleteModalMessage = computed(() => {
    if (!itemToDelete.value) return '';
    return `Apakah Anda yakin ingin menghapus pengeluaran barang ${itemToDelete.value.issue_number}? Jika dokumen sudah diposting, saldo fisik di gudang/lokasi akan otomatis dikembalikan.`;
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
        showToast(`Dokumen pengeluaran ${itemToDelete.value.issue_number} berhasil dihapus.`, { type: 'success' });
        showDeleteModal.value = false;
        itemToDelete.value = null;
        store.fetchList({ page: store.issues?.meta?.current_page || 1 });
    } catch (err) {
        showToast(err.response?.data?.message || 'Gagal menghapus dokumen pengeluaran.', { type: 'error' });
    } finally {
        isDeleting.value = false;
    }
};

onMounted(async () => {
    try {
        const res = await departmentApi.getActive();
        departments.value = res.data?.data || [];
    } catch (e) {
        console.error('Failed to load active departments', e);
    }
});

const extraFilters = computed(() => ({
    department_id: departmentFilter.value || undefined,
}));

const { searchQuery, statusFilter, startDate, endDate, onSearch, changePage, hasPermission } = useDocumentList({
    store,
    fetch: (params) => store.fetchList(params),
    collection: 'issues',
    extraFilters,
});

const hasActiveFilters = computed(() => {
    return Boolean(
        searchQuery.value ||
        statusFilter.value ||
        departmentFilter.value ||
        startDate.value ||
        endDate.value
    );
});

const resetFilters = () => {
    clearTimeout(searchTimer);
    const hadWatchedChange = Boolean(
        statusFilter.value || departmentFilter.value || startDate.value || endDate.value
    );
    searchQuery.value = '';
    statusFilter.value = '';
    departmentFilter.value = '';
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