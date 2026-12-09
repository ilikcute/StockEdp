<template>
  <div class="space-y-3">
    <!-- Top Header & Filter Toolbar (Compact) -->
    <div class="bg-white rounded-xl border border-gray-200 px-3.5 py-2.5 shadow-2xs space-y-2.5">
      <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div>
          <h1 class="text-base font-bold text-gray-900 leading-tight flex items-center gap-1.5">
            <svg
              class="w-4 h-4 text-rose-600 shrink-0"
              fill="none"
              stroke="currentColor"
              viewBox="0 0 24 24"
            >
              <path
                stroke-linecap="round"
                stroke-linejoin="round"
                stroke-width="2"
                d="M14.121 14.121L19 19m-7-7l7-7m-7 7l-2.879 2.879M12 12L9.121 9.121m0 5.758a3 3 0 10-4.243 4.243 3 3 0 004.243-4.243zm0-5.758a3 3 0 10-4.243-4.243 3 3 0 004.243 4.243z"
              />
            </svg>
            <span>Klaim Vendor RMA (Return Merchandise Authorization)</span>
          </h1>
          <p class="text-[11px] text-gray-500 mt-0.5">
            Kelola pengiriman unit rusak (DEFECTIVE) ke vendor/supplier untuk servis atau penggantian dan penerimaan kembali ke stok GOOD.
          </p>
        </div>

        <!-- Primary Controls -->
        <div class="flex items-center gap-2 flex-wrap sm:flex-nowrap">
          <div class="w-full sm:w-52">
            <input
              id="search-rmas"
              v-model="searchQuery"
              type="text"
              placeholder="Cari No. RMA, vendor, catatan..."
              class="block w-full rounded-lg border border-gray-300 bg-white py-1.5 px-2.5 text-xs shadow-2xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
              @input="handleSearch"
            >
          </div>

          <select
            v-model="statusFilter"
            aria-label="Filter Status RMA"
            class="block rounded-lg border border-gray-300 bg-white py-1.5 pl-2.5 pr-8 text-xs shadow-2xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
            @change="fetchData(1)"
          >
            <option value="">
              Semua Status
            </option>
            <option value="DRAFT">
              Draft
            </option>
            <option value="DISPATCHED">
              Dikirim ke Vendor
            </option>
            <option value="COMPLETED">
              Selesai / Diterima Kembali
            </option>
            <option value="CANCELLED">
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
            v-if="hasPermission('vendor_rmas.manage')"
            to="/inventory/vendor-rmas/create"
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
            <span>Buat Klaim RMA Baru</span>
          </router-link>
        </div>
      </div>

      <!-- Secondary Filters: Supplier & Origin Location -->
      <div class="border-t border-gray-100 pt-2 flex flex-wrap items-center gap-2 text-xs">
        <select
          v-model="supplierFilter"
          aria-label="Filter Vendor / Supplier"
          class="rounded-lg border border-gray-300 bg-white py-1 pl-2.5 pr-7 text-xs shadow-2xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
          @change="fetchData(1)"
        >
          <option value="">
            Semua Vendor / Supplier
          </option>
          <option
            v-for="sup in suppliers"
            :key="sup.id"
            :value="sup.id"
          >
            {{ sup.name }}
          </option>
        </select>

        <select
          v-model="locationFilter"
          aria-label="Filter Lokasi Asal"
          class="rounded-lg border border-gray-300 bg-white py-1 pl-2.5 pr-7 text-xs shadow-2xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
          @change="fetchData(1)"
        >
          <option value="">
            Semua Lokasi Asal
          </option>
          <option
            v-for="loc in locations"
            :key="loc.id"
            :value="loc.id"
          >
            {{ loc.code ? `${loc.code} — ` : '' }}{{ loc.name }}
          </option>
        </select>
      </div>
    </div>

    <BaseAlert
      v-if="store.error"
      :message="store.error"
    />

    <!-- Table Container -->
    <div class="overflow-x-auto shadow-2xs border border-gray-200 rounded-xl bg-white custom-scrollbar">
      <table class="w-full text-left text-xs border-collapse mobile-stack-table">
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
              class="py-1.5 px-2 whitespace-nowrap"
            >
              No. RMA
            </th>
            <th
              scope="col"
              class="py-1.5 px-2 whitespace-nowrap"
            >
              Vendor / Supplier
            </th>
            <th
              scope="col"
              class="py-1.5 px-2 whitespace-nowrap"
            >
              Lokasi Asal
            </th>
            <th
              scope="col"
              class="py-1.5 px-2 text-center whitespace-nowrap"
            >
              Item
            </th>
            <th
              scope="col"
              class="py-1.5 px-2 whitespace-nowrap"
            >
              Tgl Kirim
            </th>
            <th
              scope="col"
              class="py-1.5 px-2 whitespace-nowrap"
            >
              Status
            </th>
            <th
              scope="col"
              class="py-1.5 px-2 whitespace-nowrap"
            >
              Dibuat Oleh
            </th>
            <th
              scope="col"
              class="py-1.5 px-2 text-center whitespace-nowrap w-20"
            >
              Aksi
            </th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 bg-white">
          <tr v-if="store.loadingList && (!store.rmas.data || store.rmas.data.length === 0)">
            <td
              colspan="9"
              class="py-8 text-center text-xs text-gray-500"
            >
              Memuat data klaim RMA...
            </td>
          </tr>
          <BaseTableEmpty
            v-else-if="!store.rmas.data || store.rmas.data.length === 0"
            :colspan="9"
            message="Tidak ada dokumen klaim RMA vendor."
            :hint="hasActiveFilters ? 'Coba sesuaikan atau reset filter pencarian.' : 'Klik Buat Klaim RMA Baru untuk mencatat klaim servis ke vendor.'"
          />
          <tr
            v-for="(item, index) in store.rmas.data"
            v-else
            :key="item.id"
            class="hover:bg-gray-50/80 transition-colors"
          >
            <td
              class="py-1.5 px-1.5 text-center text-gray-400 font-mono text-[11px] whitespace-nowrap"
              data-label="No."
            >
              {{ rowNumber(store.rmas.meta, index) }}
            </td>
            <td
              class="py-1.5 px-2 font-mono font-bold text-gray-900 text-[11px] whitespace-nowrap"
              data-label="No. RMA"
            >
              {{ item.rma_number }}
            </td>
            <td
              class="py-1.5 px-2 text-gray-800 text-[11px] font-medium"
              data-label="Vendor / Supplier"
            >
              {{ item.supplier?.name || '-' }}
            </td>
            <td
              class="py-1.5 px-2 text-gray-700 text-[11px] whitespace-nowrap"
              data-label="Lokasi Asal"
            >
              {{ item.origin_location ? `${item.origin_location.code} — ${item.origin_location.name}` : '-' }}
            </td>
            <td
              class="py-1.5 px-2 text-center font-mono text-gray-700 text-[11px]"
              data-label="Item"
            >
              {{ item.items_count ?? 0 }}
            </td>
            <td
              class="py-1.5 px-2 text-gray-600 font-mono text-[11px] whitespace-nowrap"
              data-label="Tgl Kirim"
            >
              {{ item.dispatch_date || '-' }}
            </td>
            <td
              class="py-1.5 px-2 whitespace-nowrap"
              data-label="Status"
            >
              <span
                class="px-1.5 py-0.5 rounded text-[11px] font-bold uppercase tracking-wider"
                :class="getRmaStatusClass(item.status)"
              >
                {{ getRmaStatusLabel(item.status, item.status_label) }}
              </span>
            </td>
            <td
              class="py-1.5 px-2 text-gray-500 text-[11px] whitespace-nowrap"
              data-label="Dibuat Oleh"
            >
              {{ item.creator?.name || '-' }}
            </td>
            <td
              class="py-1.5 px-2 text-center whitespace-nowrap"
              data-label="Aksi"
            >
              <router-link
                :to="`/inventory/vendor-rmas/${item.id}`"
                class="text-[11px] font-semibold text-indigo-600 hover:text-indigo-900 hover:underline cursor-pointer"
              >
                Detail
              </router-link>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <BasePagination
      :pagination="store.rmas.meta"
      :loading="store.loadingList"
      @change="changePage"
    />
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import {
    useVendorRmaStore,
    getRmaStatusClass,
    getRmaStatusLabel,
    extractCollection,
} from '../stores/useVendorRmaStore';
import { useAuthStore } from '@/features/auth/stores/use_auth_store';
import { supplierApi } from '@/features/supplier/api/supplier_api';
import { locationApi } from '@/features/location/api/location_api';
import { rowNumber } from '@/shared/utils/formatters';
import BaseAlert from '@/shared/components/BaseAlert.vue';
import BasePagination from '@/shared/components/BasePagination.vue';
import BaseTableEmpty from '@/shared/components/BaseTableEmpty.vue';

const store = useVendorRmaStore();
const authStore = useAuthStore();

const searchQuery = ref('');
const statusFilter = ref('');
const supplierFilter = ref('');
const locationFilter = ref('');
const suppliers = ref([]);
const locations = ref([]);
let searchTimer = null;

const hasPermission = (perm) => authStore.hasPermission(perm);

const hasActiveFilters = computed(() =>
    Boolean(searchQuery.value || statusFilter.value || supplierFilter.value || locationFilter.value)
);

const fetchData = (page = 1) => {
    store.fetchRmas({
        page,
        search: searchQuery.value || undefined,
        status: statusFilter.value || undefined,
        supplier_id: supplierFilter.value || undefined,
        origin_location_id: locationFilter.value || undefined,
    });
};

const handleSearch = () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => fetchData(1), 300);
};

const resetFilters = () => {
    clearTimeout(searchTimer);
    searchQuery.value = '';
    statusFilter.value = '';
    supplierFilter.value = '';
    locationFilter.value = '';
    fetchData(1);
};

const changePage = (page) => {
    const lastPage = store.rmas.meta?.last_page || 1;
    if (page >= 1 && page <= lastPage) {
        fetchData(page);
    }
};

onMounted(async () => {
    fetchData(1);
    const loaders = [];
    if (hasPermission('suppliers.view')) {
        loaders.push(
            supplierApi.getAll({ is_active: true, per_page: 100 })
                .then((res) => { suppliers.value = extractCollection(res); })
                .catch(() => {})
        );
    }
    if (hasPermission('locations.view')) {
        loaders.push(
            locationApi.getAll({ is_active: 1, assigned_only: true, per_page: 200 })
                .then((res) => { locations.value = extractCollection(res); })
                .catch(() => {})
        );
    }
    await Promise.all(loaders);
});
</script>
