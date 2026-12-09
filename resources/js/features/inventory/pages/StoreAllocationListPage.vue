<template>
  <div class="space-y-3">
    <BaseHubTabs :tabs="allocationHubTabs" />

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
                d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"
              />
            </svg>
            Daftar Dokumen Alokasi Toko
          </h1>
          <p class="text-[11px] text-gray-500 mt-0.5">
            Catat penggantian unit ke toko (GOOD) &amp; tarik unit rusak; klik baris untuk intip S/N &amp; rincian barang. Pakai tab Laporan untuk analisis &amp; ekspor.
          </p>
        </div>

        <!-- Actions, Filter & Search -->
        <div class="flex items-center gap-2 flex-wrap sm:flex-nowrap">
          <!-- Search Input -->
          <div class="w-full sm:w-56">
            <input
              id="search-allocations"
              v-model="searchQuery"
              type="text"
              placeholder="Cari No. Alokasi, Toko, Teknisi, S/N..."
              class="block w-full rounded-lg border border-gray-300 bg-white py-1.5 px-2.5 text-xs shadow-2xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
              @input="handleSearch"
            >
          </div>

          <!-- Store Filter -->
          <select
            v-model="selectedStoreId"
            aria-label="Filter Toko"
            class="block rounded-lg border border-gray-300 bg-white py-1.5 pl-2.5 pr-8 text-xs shadow-2xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500 max-w-[190px]"
          >
            <option value="">
              Semua Toko
            </option>
            <option
              v-for="storeOption in stores"
              :key="storeOption.id"
              :value="String(storeOption.id)"
            >
              {{ storeOption.name }}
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

          <!-- Add Allocation Button -->
          <router-link
            v-if="hasPermission('store_allocations.create_own|store_allocations.create_for_others')"
            to="/inventory/store-allocations/create"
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
            <span>Catat Alokasi Baru</span>
          </router-link>
        </div>
      </div>

      <!-- Secondary Filters: Location, Date Range & Per Page -->
      <div class="border-t border-gray-100 pt-2 flex flex-wrap items-center justify-between gap-2 text-xs">
        <div class="flex flex-wrap items-center gap-2">
          <select
            v-if="locations.length > 0"
            v-model="technicianLocationFilter"
            aria-label="Filter Lokasi Teknisi"
            class="rounded-lg border border-gray-300 bg-white py-1 pl-2 pr-7 text-xs shadow-2xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500 text-gray-700 max-w-[195px]"
          >
            <option value="">
              Semua Lokasi Teknisi
            </option>
            <option
              v-for="loc in locations"
              :key="loc.id"
              :value="String(loc.id)"
            >
              {{ loc.code ? `${loc.code} — ` : '' }}{{ loc.name }}
            </option>
          </select>

          <span class="text-[11px] font-medium text-gray-500">Tanggal Alokasi:</span>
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

    <!-- Alert / Error -->
    <div
      v-if="store.error"
      class="rounded-lg bg-rose-50 border border-rose-200 p-3 text-xs text-rose-800 flex items-center justify-between"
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
              class="py-1.5 px-2 whitespace-nowrap"
            >
              No. Alokasi
            </th>
            <th
              scope="col"
              class="py-1.5 px-2 whitespace-nowrap"
            >
              Tanggal
            </th>
            <th
              scope="col"
              class="py-1.5 px-2 whitespace-nowrap"
            >
              Toko
            </th>
            <th
              scope="col"
              class="py-1.5 px-2 whitespace-nowrap"
            >
              Teknisi / Lokasi
            </th>
            <th
              scope="col"
              class="py-1.5 px-2 min-w-[215px]"
            >
              Ringkasan Unit &amp; Nilai
            </th>
            <th
              scope="col"
              class="py-1.5 px-2 text-center whitespace-nowrap w-28"
            >
              Aksi
            </th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 bg-white">
          <tr v-if="store.loading && (!store.allocations?.data || store.allocations.data.length === 0)">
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
                <span>Memuat data alokasi...</span>
              </div>
            </td>
          </tr>
          <BaseTableEmpty
            v-else-if="!store.allocations?.data || store.allocations.data.length === 0"
            :colspan="7"
            message="Tidak ada data alokasi toko yang cocok."
            :hint="hasActiveFilters ? 'Silakan sesuaikan filter pencarian Anda.' : ''"
          />
          <template
            v-for="(item, index) in (store.allocations?.data || [])"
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
                  <span>{{ rowNumber(store.allocations?.meta, index) }}</span>
                </div>
              </td>
              <td
                class="py-1.5 px-2 font-mono font-bold text-gray-900 text-[11px] whitespace-nowrap"
                data-label="No. Alokasi"
              >
                {{ item.allocation_number }}
              </td>
              <td
                class="py-1.5 px-2 text-gray-600 text-[11px] whitespace-nowrap"
                data-label="Tanggal"
              >
                <div>{{ item.allocated_at }}</div>
                <div
                  v-if="item.creator_name"
                  class="text-[10px] text-gray-400 truncate max-w-[115px]"
                >
                  Oleh: {{ item.creator_name }}
                </div>
              </td>
              <td
                class="py-1.5 px-2 text-[11px] whitespace-nowrap"
                data-label="Toko"
              >
                <div class="font-medium text-gray-900 leading-tight">
                  {{ item.store_name }}
                </div>
                <div
                  v-if="item.store_code"
                  class="text-[10px] text-gray-400 font-mono"
                >
                  {{ item.store_code }}
                </div>
              </td>
              <td
                class="py-1.5 px-2 text-[11px] whitespace-nowrap"
                data-label="Teknisi / Lokasi"
              >
                <div class="font-medium text-gray-900 leading-tight">
                  {{ item.technician_name }}
                </div>
                <div class="text-[10px] text-gray-400">
                  {{ item.technician_location_name }}
                </div>
              </td>
              <td
                class="py-1.5 px-2 text-[11px]"
                data-label="Ringkasan Unit Nilai"
              >
                <div class="font-medium text-gray-900 truncate max-w-[230px]">
                  {{ summarizeFirstProduct(item) }}
                </div>
                <div class="text-[10px] text-gray-500 font-mono flex flex-wrap items-center gap-1.5 mt-0.5">
                  <span class="px-1 py-0.2 rounded bg-emerald-50 text-emerald-700 font-semibold border border-emerald-200">
                    ✓ {{ formatQuantity(item.installed_quantity ?? countInstalled(item), false) }} Pasang
                  </span>
                  <span
                    v-if="Number(item.pulled_quantity ?? countPulled(item)) > 0"
                    class="px-1 py-0.2 rounded bg-amber-50 text-amber-700 font-semibold border border-amber-200"
                  >
                    ⚠ {{ formatQuantity(item.pulled_quantity ?? countPulled(item), false) }} Tarik
                  </span>
                  <span
                    v-if="item.total_value !== undefined"
                    class="text-gray-700 font-semibold"
                  >
                    · {{ formatRupiah(item.total_value) }}
                  </span>
                </div>
              </td>
              <td
                class="py-1.5 px-2 text-center whitespace-nowrap text-[11px] space-x-2"
                data-label="Aksi"
                @click.stop
              >
                <button
                  type="button"
                  class="font-semibold text-gray-600 hover:text-indigo-700 cursor-pointer"
                  :title="isExpanded(item.id) ? 'Tutup rincian item' : 'Lihat isi barang langsung'"
                  @click="toggleExpand(item.id)"
                >
                  {{ isExpanded(item.id) ? 'Tutup' : 'Isi' }}
                </button>
                <router-link
                  v-if="hasPermission('store_allocations.view')"
                  :to="`/inventory/store-allocations/${item.id}`"
                  class="font-semibold text-indigo-600 hover:text-indigo-900 hover:underline"
                >
                  Detail
                </router-link>
                <button
                  v-if="authStore.isAdmin"
                  type="button"
                  class="font-semibold text-rose-600 hover:text-rose-800 hover:underline cursor-pointer"
                  @click="openDeleteModal(item)"
                >
                  Hapus
                </button>
              </td>
            </tr>

            <!-- Expandable Inline Items Preview (Installed GOOD + Pulled DEFECTIVE) -->
            <DocumentListExpandRow
              v-if="isExpanded(item.id)"
              :item="item"
              :colspan="7"
              :detail-to="`/inventory/store-allocations/${item.id}`"
              :can-view-detail="hasPermission('store_allocations.view')"
              :extra-summary="`Toko: ${item.store_name || '-'} · Teknisi: ${item.technician_name || '-'}`"
              detail-action-label="Buka Halaman Alokasi / Cetak →"
            >
              <table class="w-full text-left text-[11px] border-collapse">
                <thead class="bg-gray-50/70 text-gray-500 border-b border-gray-100">
                  <tr>
                    <th class="py-1 px-2.5 w-8 text-center">
                      #
                    </th>
                    <th class="py-1 px-2.5">
                      Unit Dipasang (GOOD) &amp; S/N
                    </th>
                    <th class="py-1 px-2.5 text-right">
                      Harga Satuan
                    </th>
                    <th class="py-1 px-2.5 text-right">
                      Qty
                    </th>
                    <th class="py-1 px-2.5 text-right">
                      Subtotal
                    </th>
                    <th class="py-1 px-2.5">
                      Unit Ditarik (DEFECTIVE) &amp; Alasan
                    </th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                  <tr
                    v-for="(line, lineIdx) in (item.items || [])"
                    :key="line.id"
                  >
                    <td
                      class="py-1 px-2.5 text-center font-mono text-gray-400"
                      data-label="No."
                    >
                      {{ lineIdx + 1 }}
                    </td>
                    <td
                      class="py-1 px-2.5"
                      data-label="No. Alokasi"
                    >
                      <div>
                        <span class="font-mono text-indigo-600 font-semibold mr-1.5">{{ line.product_sku }}</span>
                        <span class="text-gray-900 font-medium">{{ line.product_name }}</span>
                      </div>
                      <div
                        v-if="line.serial_number"
                        class="text-[10px] font-mono text-emerald-700"
                      >
                        S/N: {{ line.serial_number }}
                      </div>
                    </td>
                    <td
                      class="py-1 px-2.5 text-right font-mono text-gray-700"
                      data-label="Tanggal"
                    >
                      {{ formatRupiah(line.unit_price || 0) }}
                    </td>
                    <td
                      class="py-1 px-2.5 text-right font-mono font-semibold text-gray-900"
                      data-label="Toko"
                    >
                      {{ formatQuantity(line.quantity, false) }} {{ line.unit_symbol || '' }}
                    </td>
                    <td
                      class="py-1 px-2.5 text-right font-mono font-semibold text-indigo-700"
                      data-label="Teknisi / Lokasi"
                    >
                      {{ formatRupiah(line.total_value ?? 0) }}
                    </td>
                    <td
                      class="py-1 px-2.5"
                      data-label="Ringkasan Unit Nilai"
                    >
                      <template v-if="line.pulled_product_name || line.pulled_quantity">
                        <div>
                          <span
                            v-if="line.pulled_product_sku"
                            class="font-mono text-amber-700 font-semibold mr-1"
                          >{{ line.pulled_product_sku }}</span>
                          <span class="text-gray-800">{{ line.pulled_product_name || '-' }}</span>
                          <span
                            v-if="line.pulled_quantity"
                            class="font-mono font-semibold text-amber-700 ml-1"
                          >({{ formatQuantity(line.pulled_quantity, false) }} {{ line.pulled_unit_symbol || '' }})</span>
                        </div>
                        <div
                          v-if="line.pulled_serial_number || line.defective_reason"
                          class="text-[10px] text-gray-500"
                        >
                          <span
                            v-if="line.pulled_serial_number"
                            class="font-mono mr-1.5"
                          >S/N: {{ line.pulled_serial_number }}</span>
                          <span v-if="line.defective_reason">· {{ line.defective_reason }}</span>
                        </div>
                      </template>
                      <span
                        v-else
                        class="text-gray-400"
                      >-</span>
                    </td>
                  </tr>
                </tbody>
              </table>
            </DocumentListExpandRow>
          </template>
        </tbody>
      </table>
    </div>

    <!-- Pagination -->
    <BasePagination
      :pagination="store.allocations?.meta"
      :loading="store.loading"
      @change="changePage"
    />

    <!-- Modal Konfirmasi Hapus (Khusus Admin) -->
    <BaseConfirmation
      v-model="showDeleteModal"
      :danger="true"
      variant="danger"
      title="Hapus Dokumen Alokasi Toko"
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
import { useStoreAllocationStore } from '../stores/useStoreAllocationStore';
import { useAuthStore } from '@/features/auth/stores/use_auth_store';
import { useDocumentList } from '../composables/use_document_list';
import { storeApi } from '@/features/store/api/store_api';
import { locationApi } from '@/features/location/api/location_api';
import { formatQuantity, formatRupiah, rowNumber } from '@/shared/utils/formatters';
import BasePagination from '@/shared/components/BasePagination.vue';
import BaseHubTabs from '@/shared/components/BaseHubTabs.vue';
import { getStoreAllocationHubTabs } from '@/shared/layouts/navigation/navigationPermissions';
import BaseTableEmpty from '@/shared/components/BaseTableEmpty.vue';
import BaseConfirmation from '@/shared/components/BaseConfirmation.vue';
import DocumentListExpandRow from '../components/DocumentListExpandRow.vue';
import { showToast } from '@/shared/utils/use_toast.js';

const store = useStoreAllocationStore();
const authStore = useAuthStore();
const route = useRoute();

const selectedStoreId = ref(route.query.store_id ? String(route.query.store_id) : '');
const technicianLocationFilter = ref(route.query.technician_location_id ? String(route.query.technician_location_id) : '');
const perPage = ref(route.query.per_page ? String(route.query.per_page) : '15');
const stores = ref([]);
const locations = ref([]);
let searchTimer = null;

const showDeleteModal = ref(false);
const itemToDelete = ref(null);
const isDeleting = ref(false);

const deleteModalMessage = computed(() => {
    if (!itemToDelete.value) return '';
    return `Apakah Anda yakin ingin menghapus alokasi ${itemToDelete.value.allocation_number} untuk ${itemToDelete.value.store_name}? Saldo unit bagus akan dikembalikan ke teknisi dan status serial number akan dipulihkan.`;
});

const openDeleteModal = (item) => {
    itemToDelete.value = item;
    showDeleteModal.value = true;
};

const handleConfirmDelete = async () => {
    if (!itemToDelete.value) return;
    isDeleting.value = true;
    try {
        await store.deleteAllocation(itemToDelete.value.id);
        showToast(`Alokasi toko ${itemToDelete.value.allocation_number} berhasil dihapus.`, { type: 'success' });
        showDeleteModal.value = false;
        itemToDelete.value = null;
        fetchData(store.allocations?.meta?.current_page || 1);
    } catch (err) {
        showToast(err.response?.data?.message || 'Gagal menghapus dokumen alokasi.', { type: 'error' });
    } finally {
        isDeleting.value = false;
    }
};

const extraFilters = computed(() => ({
    store_id: selectedStoreId.value || undefined,
    technician_location_id: technicianLocationFilter.value || undefined,
    per_page: perPage.value !== '15' ? perPage.value : undefined,
}));

const {
    searchQuery,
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
    fetch: ({ start_date, end_date, status: _unusedStatus, ...rest }) =>
        store.fetchAllocations({
            ...rest,
            date_from: start_date,
            date_to: end_date,
        }),
    collection: 'allocations',
    extraFilters,
});

const allocationHubTabs = computed(() =>
    getStoreAllocationHubTabs({
        search: searchQuery.value,
        store_id: selectedStoreId.value,
        start_date: startDate.value,
        end_date: endDate.value,
    })
);

const hasActiveFilters = computed(() => {
    return Boolean(
        searchQuery.value ||
        selectedStoreId.value ||
        technicianLocationFilter.value ||
        startDate.value ||
        endDate.value ||
        perPage.value !== '15'
    );
});

const resetFilters = () => {
    clearTimeout(searchTimer);
    const hadWatchedChange = Boolean(
        selectedStoreId.value ||
        technicianLocationFilter.value ||
        startDate.value ||
        endDate.value ||
        perPage.value !== '15'
    );
    searchQuery.value = '';
    selectedStoreId.value = '';
    technicianLocationFilter.value = '';
    startDate.value = '';
    endDate.value = '';
    perPage.value = '15';
    if (!hadWatchedChange) {
        onSearch();
    }
};

const handleSearch = () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        onSearch();
    }, 300);
};

const countInstalled = (allocation) => {
    if (!allocation.items) return 0;
    return allocation.items.reduce((sum, i) => sum + Number(i.quantity || 0), 0);
};

const countPulled = (allocation) => {
    if (!allocation.items) return 0;
    return allocation.items.reduce((sum, i) => sum + Number(i.pulled_quantity || 0), 0);
};

onMounted(async () => {
    const loaders = [
        storeApi.getAll({ is_active: 1, per_page: 1000 })
            .then((res) => {
                stores.value = res.data?.data || res.data || [];
            })
            .catch(() => {}),
    ];
    if (hasPermission('locations.view')) {
        loaders.push(
            locationApi.getAll({ is_active: true, per_page: 200 })
                .then((res) => {
                    const raw = res.data?.data;
                    locations.value = Array.isArray(raw) ? raw : (raw?.data || []);
                })
                .catch(() => {})
        );
    }
    await Promise.all(loaders);
});
</script>
