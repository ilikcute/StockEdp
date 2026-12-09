<template>
  <div class="space-y-3">
    <BaseHubTabs :tabs="issueHubTabs" />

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
            Daftar Dokumen Pengeluaran Stok
          </h1>
          <p class="text-[11px] text-gray-500 mt-0.5">
            Kelola dokumen keluar (Draft/Posted) dan klik baris untuk intip isi barang; pakai tab Rincian Per Barang untuk tabel datar &amp; ekspor.
          </p>
        </div>

        <!-- Actions, Filter & Search -->
        <div class="flex items-center gap-2 flex-wrap sm:flex-nowrap">
          <!-- Search Input -->
          <div class="w-full sm:w-56">
            <input
              id="search-issues"
              v-model="searchQuery"
              type="text"
              placeholder="Cari No. Ref, Tujuan, Departemen..."
              class="block w-full rounded-lg border border-gray-300 bg-white py-1.5 px-2.5 text-xs shadow-2xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
              @input="handleSearch"
            >
          </div>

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

      <!-- Secondary Filters: Department, Location, Date Range & Per Page -->
      <div class="border-t border-gray-100 pt-2 flex flex-wrap items-center justify-between gap-2 text-xs">
        <div class="flex flex-wrap items-center gap-2">
          <select
            v-model="departmentFilter"
            aria-label="Filter Departemen"
            class="rounded-lg border border-gray-300 bg-white py-1 pl-2 pr-7 text-xs shadow-2xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500 text-gray-700 max-w-[190px]"
          >
            <option value="">
              Semua Departemen
            </option>
            <option
              v-for="dept in departments"
              :key="dept.id"
              :value="String(dept.id)"
            >
              {{ dept.code }} - {{ dept.name }}
            </option>
          </select>

          <select
            v-if="locations.length > 0"
            v-model="locationFilter"
            aria-label="Filter Lokasi Gudang"
            class="rounded-lg border border-gray-300 bg-white py-1 pl-2 pr-7 text-xs shadow-2xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500 text-gray-700 max-w-[190px]"
          >
            <option value="">
              Semua Gudang
            </option>
            <option
              v-for="loc in locations"
              :key="loc.id"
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

    <BaseAlert
      v-if="store.error"
      :message="store.error"
    />

    <!-- High-Density Expandable Table Container -->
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
              class="py-1.5 px-2 whitespace-nowrap min-w-[150px]"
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
              class="py-1.5 px-2 whitespace-nowrap min-w-[140px]"
            >
              Departemen Tujuan
            </th>
            <th
              scope="col"
              class="py-1.5 px-2 whitespace-nowrap min-w-[120px]"
            >
              Gudang Asal
            </th>
            <th
              scope="col"
              class="py-1.5 px-2 min-w-[210px]"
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
          <tr v-if="store.loading && (!store.issues?.data || store.issues.data.length === 0)">
            <td
              colspan="8"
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
            :colspan="8"
            message="Tidak ada data pengeluaran yang cocok."
            :hint="hasActiveFilters ? 'Silakan sesuaikan filter pencarian Anda.' : ''"
          />
          <template
            v-for="(item, index) in (store.issues?.data || [])"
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
                  <span>{{ rowNumber(store.issues?.meta, index) }}</span>
                </div>
              </td>
              <td
                class="py-1.5 px-2 whitespace-nowrap font-mono"
                data-label="Nomor Dokumen"
              >
                <div class="font-bold text-gray-900 text-[11px]">
                  {{ item.issue_number }}
                </div>
                <div
                  v-if="item.purpose"
                  class="text-[10px] text-gray-500 font-sans truncate max-w-[170px]"
                >
                  {{ item.purpose }}
                </div>
              </td>
              <td
                class="py-1.5 px-2 whitespace-nowrap text-gray-600 text-[11px]"
                data-label="Tanggal"
              >
                <div>{{ item.date }}</div>
                <div
                  v-if="item.creator?.name"
                  class="text-[10px] text-gray-400 truncate max-w-[110px]"
                >
                  Oleh: {{ item.creator.name }}
                </div>
              </td>
              <td
                class="py-1.5 px-2 whitespace-nowrap"
                data-label="Departemen Tujuan"
              >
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
              <td
                class="py-1.5 px-2 text-gray-700 text-[11px] whitespace-nowrap"
                data-label="Gudang Asal"
              >
                {{ summarizeLocations(item.items) }}
              </td>
              <td
                class="py-1.5 px-2 text-[11px]"
                data-label="Ringkasan Item Nilai"
              >
                <div class="font-medium text-gray-900 truncate max-w-[230px]">
                  {{ summarizeFirstProduct(item) }}
                </div>
                <div class="text-[10px] text-gray-500 font-mono flex items-center gap-1.5">
                  <span class="px-1 py-0.2 rounded bg-amber-50 text-amber-800 font-semibold">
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
                <DocumentStatusBadge :status="item.status" />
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
                  v-if="item.status === 'DRAFT' && hasPermission('stock_issues.update')"
                  :to="`/inventory/issues/${item.id}/edit`"
                  class="text-[11px] font-semibold text-amber-600 hover:text-amber-800 hover:underline cursor-pointer"
                >
                  Edit
                </router-link>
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

            <DocumentListExpandRow
              v-if="isExpanded(item.id)"
              :item="item"
              :colspan="8"
              :detail-to="`/inventory/issues/${item.id}`"
              :can-view-detail="hasPermission('stock_issues.view')"
              :extra-summary="item.purpose ? `Keperluan: ${item.purpose}` : ''"
            />
          </template>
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
import { useRoute } from 'vue-router';
import { useStockIssueStore } from '../stores/useStockIssueStore';
import { useAuthStore } from '@/features/auth/stores/use_auth_store';
import { useDocumentList } from '../composables/use_document_list';
import { departmentApi } from '@/features/department/api/department_api.js';
import { locationApi } from '@/features/location/api/location_api';
import { formatQuantity, formatRupiah, rowNumber } from '@/shared/utils/formatters';
import BasePagination from '@/shared/components/BasePagination.vue';
import BaseAlert from '@/shared/components/BaseAlert.vue';
import BaseHubTabs from '@/shared/components/BaseHubTabs.vue';
import { getStockIssueHubTabs } from '@/shared/layouts/navigation/navigationPermissions';
import BaseTableEmpty from '@/shared/components/BaseTableEmpty.vue';
import BaseConfirmation from '@/shared/components/BaseConfirmation.vue';
import DocumentStatusBadge from '../components/DocumentStatusBadge.vue';
import DocumentListExpandRow from '../components/DocumentListExpandRow.vue';
import { showToast } from '@/shared/utils/use_toast.js';

const store = useStockIssueStore();
const authStore = useAuthStore();
const route = useRoute();
const departments = ref([]);
const locations = ref([]);
const departmentFilter = ref(route.query.department_id ? String(route.query.department_id) : '');
const locationFilter = ref(route.query.location_id ? String(route.query.location_id) : '');
const perPage = ref(route.query.per_page ? String(route.query.per_page) : '15');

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
        fetchData(store.issues?.meta?.current_page || 1);
    } catch (err) {
        showToast(err.response?.data?.message || 'Gagal menghapus dokumen pengeluaran.', { type: 'error' });
    } finally {
        isDeleting.value = false;
    }
};

onMounted(async () => {
    const loaders = [
        departmentApi.getActive()
            .then((res) => { departments.value = res.data?.data || []; })
            .catch(() => {}),
    ];
    if (hasPermission('locations.view')) {
        loaders.push(
            locationApi.getAll({ is_active: 1, assigned_only: true, per_page: 200 })
                .then((res) => {
                    const raw = res.data?.data;
                    locations.value = Array.isArray(raw) ? raw : (raw?.data || []);
                })
                .catch(() => {})
        );
    }
    await Promise.all(loaders);
});

const extraFilters = computed(() => ({
    department_id: departmentFilter.value || undefined,
    location_id: locationFilter.value || undefined,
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
    summarizeLocations,
    summarizeFirstProduct,
} = useDocumentList({
    store,
    fetch: (params) => store.fetchList(params),
    collection: 'issues',
    extraFilters,
});

const issueHubTabs = computed(() =>
    getStockIssueHubTabs({
        search: searchQuery.value,
        location_id: locationFilter.value,
        start_date: startDate.value,
        end_date: endDate.value,
    })
);

const hasActiveFilters = computed(() => {
    return Boolean(
        searchQuery.value ||
        statusFilter.value ||
        departmentFilter.value ||
        locationFilter.value ||
        startDate.value ||
        endDate.value ||
        perPage.value !== '15'
    );
});

const resetFilters = () => {
    clearTimeout(searchTimer);
    const hadWatchedChange = Boolean(
        statusFilter.value ||
        departmentFilter.value ||
        locationFilter.value ||
        startDate.value ||
        endDate.value ||
        perPage.value !== '15'
    );
    searchQuery.value = '';
    statusFilter.value = '';
    departmentFilter.value = '';
    locationFilter.value = '';
    startDate.value = '';
    endDate.value = '';
    perPage.value = '15';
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
