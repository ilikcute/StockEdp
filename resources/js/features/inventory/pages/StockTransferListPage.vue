<template>
  <div class="space-y-3">
    <BaseHubTabs :tabs="transferHubTabs" />

    <!-- Top Header & Filter Toolbar (Compact) -->
    <div class="bg-white rounded-xl border border-gray-200 px-3.5 py-2.5 shadow-2xs space-y-2.5">
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
          <h1 class="text-base font-bold text-gray-900 leading-tight flex items-center gap-1.5">
            <svg
              class="w-4 h-4 text-blue-600"
              fill="none"
              stroke="currentColor"
              viewBox="0 0 24 24"
            >
              <path
                stroke-linecap="round"
                stroke-linejoin="round"
                stroke-width="2"
                d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"
              />
            </svg>
            Daftar Dokumen Transfer Stok
          </h1>
          <p class="text-[11px] text-gray-500 mt-0.5">
            Kelola dokumen transfer (Draft/Kirim/Terima) dan klik baris untuk intip isi barang; pakai tab Rincian Per Barang untuk tabel datar &amp; ekspor.
          </p>
        </div>

        <!-- Actions, Filter & Search -->
        <div class="flex items-center gap-2 flex-wrap sm:flex-nowrap">
          <!-- Search Input -->
          <div class="w-full sm:w-56">
            <input
              id="search-transfers"
              v-model="searchQuery"
              type="text"
              placeholder="Cari No. Transfer, Lokasi, Catatan..."
              class="block w-full rounded-lg border border-gray-300 bg-white py-1.5 px-2.5 text-xs shadow-2xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
              @input="handleSearch"
            >
          </div>

          <!-- Status Filter -->
          <select
            v-model="statusFilter"
            aria-label="Filter Status"
            class="block rounded-lg border border-gray-300 bg-white py-1.5 pl-2.5 pr-8 text-xs shadow-2xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
          >
            <option value="">
              Semua Status
            </option>
            <option value="DRAFT">
              Draft
            </option>
            <option value="IN_TRANSIT">
              Dikirim / In-Transit
            </option>
            <option value="RECEIVED">
              Diterima
            </option>
            <option value="DISCREPANCY">
              Selisih (Discrepancy)
            </option>
            <option value="CANCELED">
              Dibatalkan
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
            v-if="hasPermission('stock_transfers.create')"
            to="/inventory/transfers/create"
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
            <span>Buat Transfer Baru</span>
          </router-link>
        </div>
      </div>

      <!-- Secondary Filters: Origin, Destination, Date Range & Per Page -->
      <div class="border-t border-gray-100 pt-2 flex flex-wrap items-center justify-between gap-2 text-xs">
        <div class="flex flex-wrap items-center gap-2">
          <select
            v-if="originLocations.length > 0"
            v-model="originFilter"
            aria-label="Filter Lokasi Asal"
            class="rounded-lg border border-gray-300 bg-white py-1 pl-2 pr-7 text-xs shadow-2xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500 text-gray-700 max-w-[185px]"
          >
            <option value="">
              Semua Lokasi Asal
            </option>
            <option
              v-for="loc in originLocations"
              :key="`orig-${loc.id}`"
              :value="String(loc.id)"
            >
              {{ loc.code ? `${loc.code} — ` : '' }}{{ loc.name }}
            </option>
          </select>

          <select
            v-if="destinationLocations.length > 0"
            v-model="destinationFilter"
            aria-label="Filter Lokasi Tujuan"
            class="rounded-lg border border-gray-300 bg-white py-1 pl-2 pr-7 text-xs shadow-2xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500 text-gray-700 max-w-[185px]"
          >
            <option value="">
              Semua Lokasi Tujuan
            </option>
            <option
              v-for="loc in destinationLocations"
              :key="`dest-${loc.id}`"
              :value="String(loc.id)"
            >
              {{ loc.code ? `${loc.code} — ` : '' }}{{ loc.name }}
            </option>
          </select>

          <span class="text-[11px] font-medium text-gray-500">Tanggal:</span>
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

        <div class="flex items-center gap-1.5">
          <span class="text-[11px] text-gray-500">Baris:</span>
          <select
            v-model="perPage"
            aria-label="Jumlah baris per halaman"
            class="rounded-lg border border-gray-300 bg-white py-1 pl-2 pr-6 text-xs shadow-2xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500 text-gray-700"
          >
            <option value="15">
              15 / hal
            </option>
            <option value="25">
              25 / hal
            </option>
            <option value="50">
              50 / hal
            </option>
            <option value="100">
              100 / hal
            </option>
          </select>
        </div>
      </div>
    </div>

    <div
      v-if="store.error"
      class="rounded-lg bg-rose-50 p-2.5 border border-rose-200 text-xs text-rose-800 flex items-center justify-between shadow-2xs"
    >
      <span>{{ store.error }}</span>
      <button
        type="button"
        class="text-rose-500 hover:text-rose-700 text-xs font-semibold cursor-pointer"
        @click="store.error = null"
      >
        Tutup
      </button>
    </div>

    <!-- High-Density Expandable Table Container -->
    <div class="overflow-x-auto shadow-2xs border border-gray-200 rounded-xl bg-white custom-scrollbar">
      <table class="w-full text-left text-xs border-collapse mobile-stack-table">
        <thead class="sticky top-0 bg-gray-50/95 backdrop-blur-xs z-10">
          <tr class="text-gray-600 font-semibold border-b border-gray-200 text-[11px]">
            <th
              scope="col"
              class="py-1.5 px-1.5 w-10 text-center"
            >
              No.
            </th>
            <th
              scope="col"
              class="py-1.5 px-2 whitespace-nowrap min-w-[140px]"
            >
              Nomor Transfer
            </th>
            <th
              scope="col"
              class="py-1.5 px-2 whitespace-nowrap"
            >
              Tanggal
            </th>
            <th
              scope="col"
              class="py-1.5 px-2 min-w-[200px]"
            >
              Rute Lokasi (Asal → Tujuan)
            </th>
            <th
              scope="col"
              class="py-1.5 px-2 min-w-[200px]"
            >
              Ringkasan Item &amp; Nilai
            </th>
            <th
              scope="col"
              class="py-1.5 px-2 whitespace-nowrap w-24"
            >
              Status
            </th>
            <th
              scope="col"
              class="py-1.5 px-2 text-center whitespace-nowrap w-32"
            >
              Aksi
            </th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 bg-white">
          <tr v-if="store.loadingList && (!store.transfers.data || store.transfers.data.length === 0)">
            <td
              colspan="7"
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
                <span>Memuat data transfer stok...</span>
              </div>
            </td>
          </tr>
          <BaseTableEmpty
            v-else-if="!store.transfers.data || store.transfers.data.length === 0"
            :colspan="7"
            message="Tidak ada data transfer stok yang cocok."
            :hint="hasActiveFilters ? 'Silakan sesuaikan filter pencarian Anda.' : ''"
          />
          <template
            v-for="(item, index) in (store.transfers.data || [])"
            :key="item.id"
          >
            <tr
              tabindex="0"
              class="hover:bg-indigo-50/30 transition-colors cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-indigo-500"
              @click="toggleExpand(item.id)"
              @keydown.enter.self="toggleExpand(item.id)"
              @keydown.space.self.prevent="toggleExpand(item.id)"
            >
              <td
                class="py-1.5 px-1.5 text-center text-gray-400 font-mono text-[11px] whitespace-nowrap"
                data-label="No."
              >
                <div class="inline-flex items-center gap-1">
                  <svg
                    class="w-3 h-3 text-gray-400 transition-transform duration-150"
                    :class="{ 'rotate-90 text-indigo-600': isExpanded(item.id) }"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                  >
                    <path
                      stroke-linecap="round"
                      stroke-linejoin="round"
                      stroke-width="2"
                      d="M9 5l7 7-7 7"
                    />
                  </svg>
                  <span>{{ rowNumber(store.transfers?.meta, index) }}</span>
                </div>
              </td>
              <td
                class="py-1.5 px-2 whitespace-nowrap font-mono text-[11px]"
                data-label="Nomor Transfer"
              >
                <div class="font-bold text-gray-900">
                  {{ item.transfer_number }}
                </div>
                <span
                  v-if="item.transfer_type === 'RETURN'"
                  class="inline-block mt-0.5 px-1 py-0.2 rounded bg-amber-50 text-amber-700 font-sans font-semibold text-[11px]"
                >
                  RETUR LAPANGAN
                </span>
              </td>
              <td
                class="py-1.5 px-2 whitespace-nowrap text-gray-600 text-[11px]"
                data-label="Tanggal"
              >
                <div>{{ item.transfer_date }}</div>
                <div
                  v-if="item.created_by"
                  class="text-[10px] text-gray-400 truncate max-w-[115px]"
                >
                  Oleh: {{ item.created_by }}
                </div>
              </td>
              <td
                class="py-1.5 px-2 text-[11px]"
                data-label="Rute Lokasi (Asal → Tujuan)"
              >
                <div class="text-gray-800 font-medium leading-tight">
                  <span class="text-gray-400 text-[10px]">Dari:</span> {{ item.origin_location_name || '-' }}
                </div>
                <div class="text-gray-700 leading-tight mt-0.5">
                  <span class="text-gray-400 text-[10px]">Ke:</span> {{ item.destination_location_name || '-' }}
                </div>
              </td>
              <td
                class="py-1.5 px-2 text-[11px]"
                data-label="Ringkasan Item Nilai"
              >
                <div class="font-medium text-gray-900 truncate max-w-[230px]">
                  {{ summarizeFirstProduct(item) }}
                </div>
                <div class="text-[10px] text-gray-500 font-mono flex items-center gap-1.5">
                  <span class="px-1 py-0.2 rounded bg-indigo-50 text-indigo-700 font-semibold">
                    {{ item.items_count ?? (item.items?.length || 0) }} item
                  </span>
                  <span>Qty: {{ formatQuantity(item.total_quantity ?? 0, false) }}</span>
                  <span
                    v-if="item.total_amount !== undefined"
                    class="text-gray-700 font-semibold"
                  >
                    · {{ formatRupiah(item.total_amount) }}
                  </span>
                </div>
              </td>
              <td
                class="py-1.5 px-2 whitespace-nowrap"
                data-label="Status"
              >
                <span
                  class="px-1.5 py-0.5 rounded text-[11px] font-bold uppercase tracking-wider"
                  :class="{
                    'bg-yellow-100 text-yellow-800': item.status === 'DRAFT',
                    'bg-blue-100 text-blue-800': item.status === 'IN_TRANSIT',
                    'bg-emerald-100 text-emerald-800': item.status === 'RECEIVED',
                    'bg-rose-100 text-rose-800': item.status === 'DISCREPANCY',
                    'bg-gray-100 text-gray-800': item.status === 'CANCELED'
                  }"
                >
                  {{ ({ DRAFT: 'Draft', 'IN_TRANSIT': 'In-Transit', RECEIVED: 'Diterima', DISCREPANCY: 'Selisih', CANCELED: 'Dibatalkan' })[item.status] || item.status }}
                </span>
              </td>
              <td
                class="py-1.5 px-2 text-center whitespace-nowrap space-x-2"
                data-label="Aksi"
                @click.stop
              >
                <button
                  type="button"
                  class="text-[11px] font-semibold text-gray-600 hover:text-indigo-700 cursor-pointer"
                  :title="isExpanded(item.id) ? 'Tutup rincian item' : 'Lihat isi barang langsung'"
                  @click="toggleExpand(item.id)"
                >
                  {{ isExpanded(item.id) ? 'Tutup' : 'Isi' }}
                </button>
                <router-link
                  v-if="item.status === 'DRAFT' && hasPermission('stock_transfers.update')"
                  :to="`/inventory/transfers/${item.id}/edit`"
                  class="text-[11px] font-semibold text-amber-600 hover:text-amber-800 hover:underline cursor-pointer"
                >
                  Edit
                </router-link>
                <router-link
                  v-if="hasPermission('stock_transfers.view')"
                  :to="`/inventory/transfers/${item.id}`"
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

            <!-- Expandable Inline Items Preview -->
            <DocumentListExpandRow
              v-if="isExpanded(item.id)"
              :item="item"
              :colspan="7"
              :detail-to="`/inventory/transfers/${item.id}`"
              :can-view-detail="hasPermission('stock_transfers.view')"
              location-header="Rute Lokasi"
              :fallback-location-text="`${item.origin_location_name || '-'} → ${item.destination_location_name || '-'}`"
              detail-action-label="Buka Halaman Transfer / Proses / Cetak →"
            />
          </template>
        </tbody>
      </table>
    </div>

    <!-- Pagination -->
    <BasePagination
      :pagination="store.transfers.meta"
      :loading="store.loadingList"
      @change="changePage"
    />

    <!-- Modal Konfirmasi Hapus (Khusus Admin) -->
    <BaseConfirmation
      v-model="showDeleteModal"
      :danger="true"
      variant="danger"
      title="Hapus Dokumen Transfer Stok"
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
import { useRoute } from 'vue-router';
import { useStockTransferStore } from '../stores/useStockTransferStore';
import { useAuthStore } from '@features/auth/stores/use_auth_store';
import { useDocumentList } from '../composables/use_document_list';
import { locationApi } from '@/features/location/api/location_api';
import { formatQuantity, formatRupiah, rowNumber } from '@/shared/utils/formatters';
import BasePagination from '@/shared/components/BasePagination.vue';
import BaseHubTabs from '@/shared/components/BaseHubTabs.vue';
import { getStockTransferHubTabs } from '@/shared/layouts/navigation/navigationPermissions';
import BaseTableEmpty from '@/shared/components/BaseTableEmpty.vue';
import BaseConfirmation from '@/shared/components/BaseConfirmation.vue';
import DocumentListExpandRow from '../components/DocumentListExpandRow.vue';
import { showToast } from '@/shared/utils/use_toast.js';

const store = useStockTransferStore();
const authStore = useAuthStore();
const route = useRoute();

const originLocations = ref([]);
const destinationLocations = ref([]);
const originFilter = ref(route.query.origin_location_id ? String(route.query.origin_location_id) : '');
const destinationFilter = ref(route.query.destination_location_id ? String(route.query.destination_location_id) : '');
const perPage = ref(route.query.per_page ? String(route.query.per_page) : '15');

const showDeleteModal = ref(false);
const itemToDelete = ref(null);
const isDeleting = ref(false);

const deleteModalMessage = computed(() => {
    if (!itemToDelete.value) return '';
    return `Apakah Anda yakin ingin menghapus transfer stok ${itemToDelete.value.transfer_number}? Saldo fisik akan disesuaikan kembali ke lokasi asal.`;
});

const openDeleteModal = (item) => {
    itemToDelete.value = item;
    showDeleteModal.value = true;
};

const handleConfirmDelete = async () => {
    if (!itemToDelete.value) return;
    isDeleting.value = true;
    try {
        await store.deleteTransfer(itemToDelete.value.id);
        showToast(`Dokumen transfer ${itemToDelete.value.transfer_number} berhasil dihapus.`, { type: 'success' });
        showDeleteModal.value = false;
        itemToDelete.value = null;
        fetchData(store.transfers?.meta?.current_page || 1);
    } catch (err) {
        showToast(err.response?.data?.message || 'Gagal menghapus dokumen transfer.', { type: 'error' });
    } finally {
        isDeleting.value = false;
    }
};

const extraFilters = computed(() => ({
    origin_location_id: originFilter.value || undefined,
    destination_location_id: destinationFilter.value || undefined,
    per_page: perPage.value !== '15' ? perPage.value : undefined,
}));

const {
    searchQuery,
    statusFilter,
    startDate,
    endDate,
    fetchData,
    onSearch,
    changePage,
    hasPermission,
    isExpanded,
    toggleExpand,
    summarizeFirstProduct,
} = useDocumentList({
    store,
    fetch: (params) => store.fetchTransfers(params),
    collection: 'transfers',
    extraFilters,
});

const transferHubTabs = computed(() =>
    getStockTransferHubTabs({
        search: searchQuery.value,
        origin_location_id: originFilter.value,
        destination_location_id: destinationFilter.value,
        start_date: startDate.value,
        end_date: endDate.value,
    })
);

const hasActiveFilters = computed(() => {
    return Boolean(
        searchQuery.value ||
        statusFilter.value ||
        originFilter.value ||
        destinationFilter.value ||
        startDate.value ||
        endDate.value ||
        perPage.value !== '15'
    );
});

let debounceTimer = null;
const handleSearch = () => {
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(() => onSearch(), 300);
};

const resetFilters = () => {
    clearTimeout(debounceTimer);
    const hadWatchedChange = Boolean(
        statusFilter.value ||
        originFilter.value ||
        destinationFilter.value ||
        startDate.value ||
        endDate.value ||
        perPage.value !== '15'
    );
    searchQuery.value = '';
    statusFilter.value = '';
    originFilter.value = '';
    destinationFilter.value = '';
    startDate.value = '';
    endDate.value = '';
    perPage.value = '15';
    if (!hadWatchedChange) {
        onSearch();
    }
};

onMounted(async () => {
    if (hasPermission('locations.view')) {
        try {
            const [originRes, destRes] = await Promise.all([
                locationApi.getAll({ is_active: true, transfer_origin_only: 1, per_page: 200 }),
                locationApi.getAll({ is_active: true, per_page: 200 }),
            ]);
            const rawOrigin = originRes.data?.data;
            const rawDest = destRes.data?.data;
            originLocations.value = Array.isArray(rawOrigin) ? rawOrigin : (rawOrigin?.data || []);
            destinationLocations.value = Array.isArray(rawDest) ? rawDest : (rawDest?.data || []);
        } catch {
            // ignore
        }
    }
});
</script>
