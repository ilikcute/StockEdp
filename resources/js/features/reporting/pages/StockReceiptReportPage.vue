<template>
  <div class="space-y-3">
    <BaseHubTabs :tabs="receiptHubTabs" />

    <!-- TOP Header Compact -->
    <div class="bg-white rounded-xl border border-gray-200 px-3.5 py-2.5 shadow-2xs">
      <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 class="text-base font-bold text-gray-900 tracking-tight flex items-center gap-1.5">
            <svg
              class="w-4 h-4 text-emerald-600"
              fill="none"
              stroke="currentColor"
              viewBox="0 0 24 24"
            >
              <path
                stroke-linecap="round"
                stroke-linejoin="round"
                stroke-width="2"
                d="M19 14l-7 7m0 0l-7-7m7 7V3"
              />
            </svg>
            Laporan Rincian Penerimaan Per Barang
          </h1>
          <p class="text-[11px] text-gray-500 mt-0.5">
            Tampilan datar per item yang sudah diposting (MOVEMENT_POSTED_AT) &amp; ekspor CSV/XLSX. Pakai tab Mode Dokumen untuk Draft/Post.
          </p>
        </div>
        <div class="flex items-center gap-2">
          <ReportExportControl
            size="sm"
            :loading="exportStore.isExporting(reportKey)"
            :disabled="false"
            :error="exportStore.errorFor(reportKey)"
            :status="exportStore.statusFor(reportKey)"
            :validation-errors="exportStore.validationErrorsFor(reportKey)"
            :success-message="exportStore.successFor(reportKey)"
            @export="exportCsv"
            @dismiss="exportStore.clearFeedback(reportKey)"
          />
        </div>
      </div>
    </div>

    <!-- Filters Compact -->
    <StockReceiptReportFilters
      :filters="filters"
      :master-store="masterStore"
      :product-search="productSearch"
      :supplier-search="supplierSearch"
      @update:filter="(key, val) => filters[key] = val"
      @update:product-search="val => productSearch = val"
      @update:supplier-search="val => supplierSearch = val"
      @product-search="onProductSearch"
      @select-product="selectProduct"
      @clear-product="clearProduct"
      @supplier-search="onSupplierSearch"
      @select-supplier="selectSupplier"
      @clear-supplier="clearSupplier"
      @reset="resetFilters"
    />

    <ReportFeedbackPanels
      :loading="store.loading"
      :error="store.error"
      :status="store.status"
      :validation-errors="store.validationErrors"
      :local-validation-error="localValidationError"
      :has-data="store.data.length > 0"
      :has-fetched="hasFetched"
      empty-message="Tidak ada data penerimaan stok yang sesuai filter."
      @retry="fetchData(1)"
      @reset-filters="resetFilters"
    />

    <QuantityByUnitSummary
      v-if="store.summary"
      :summary="store.summary"
      :total-documents="store.summary.total_documents"
      :total-rows="store.summary.total_rows"
    />

    <div
      v-if="!store.loading && !store.error && store.data.length > 0"
      class="space-y-3"
    >
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between text-[11px] text-gray-500 px-1">
        <span>Menampilkan {{ store.data.length }} baris item penerimaan</span>
        <span>Total filtered item: {{ store.pagination?.total || 0 }}</span>
      </div>

      <div class="rounded-xl bg-white shadow-2xs border border-gray-200 overflow-hidden">
        <StockReceiptReportTable
          :items="store.data"
          :pagination="store.pagination"
        />
      </div>

      <BasePagination
        :pagination="store.pagination"
        :loading="store.loading"
        @change="fetchData"
      />
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { useStockReceiptReportStore } from '../stores/useStockReceiptReportStore';
import { useReportFilterOptionsStore } from '../stores/useReportFilterOptionsStore';
import { useReportCsvExportStore } from '../stores/useReportCsvExportStore';
import { cleanReportFilters, cleanReportExportFilters, validatePeriod } from '../utils/reportHelpers';
import BaseHubTabs from '@/shared/components/BaseHubTabs.vue';
import { getStockReceiptHubTabs } from '@/shared/layouts/navigation/navigationPermissions';
import StockReceiptReportFilters from '../components/receipt/StockReceiptReportFilters.vue';
import StockReceiptReportTable from '../components/receipt/StockReceiptReportTable.vue';
import BasePagination from '@/shared/components/BasePagination.vue';
import ReportFeedbackPanels from '../components/ReportFeedbackPanels.vue';
import QuantityByUnitSummary from '../components/QuantityByUnitSummary.vue';
import ReportExportControl from '../components/ReportExportControl.vue';

const route = useRoute();
const store = useStockReceiptReportStore();
const masterStore = useReportFilterOptionsStore();
const exportStore = useReportCsvExportStore();
const reportKey = 'stock-receipts';

const defaultFilters = {
    supplier_id: '',
    location_id: '',
    product_id: '',
    category_id: '',
    unit_id: '',
    start_date: '',
    end_date: '',
    search: '',
    sort_by: 'posted_at',
    sort_order: 'desc',
    per_page: '15',
};

const filters = reactive({ ...defaultFilters });
const productSearch = ref('');
const supplierSearch = ref('');
const localValidationError = ref('');
const hasFetched = ref(false);

const receiptHubTabs = computed(() =>
    getStockReceiptHubTabs({
        search: filters.search,
        location_id: filters.location_id,
        supplier_id: filters.supplier_id,
        start_date: filters.start_date,
        end_date: filters.end_date,
    })
);

let debounceTimer = null;
const debouncedFetch = () => {
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(() => fetchData(1), 500);
};

watch(() => ({ ...filters }), debouncedFetch, { deep: true });

let productSearchTimer = null;
const onProductSearch = (query) => {
    productSearch.value = query;
    filters.product_id = '';
    clearTimeout(productSearchTimer);
    productSearchTimer = setTimeout(() => {
        if (query.trim().length >= 2) {
            masterStore.searchProducts(query);
        }
    }, 300);
};

const selectProduct = (prod) => {
    filters.product_id = prod.id;
    productSearch.value = prod.name;
};

const clearProduct = () => {
    filters.product_id = '';
    productSearch.value = '';
    masterStore.resetProducts();
};

let supplierSearchTimer = null;
const onSupplierSearch = (query) => {
    supplierSearch.value = query;
    filters.supplier_id = '';
    clearTimeout(supplierSearchTimer);
    supplierSearchTimer = setTimeout(() => {
        if (query.trim().length >= 2 || query === '') {
            masterStore.searchSuppliers(query);
        }
    }, 300);
};

const selectSupplier = (sup) => {
    filters.supplier_id = sup.id;
    supplierSearch.value = sup.name;
};

const clearSupplier = () => {
    filters.supplier_id = '';
    supplierSearch.value = '';
    masterStore.resetSuppliers();
};

const buildParams = (page) => {
    const periodCheck = validatePeriod(filters.start_date, filters.end_date);
    if (!periodCheck.valid) {
        localValidationError.value = periodCheck.message;
        return null;
    }
    localValidationError.value = '';
    return cleanReportFilters({ page, ...filters });
};

const fetchData = async (page = 1) => {
    const params = buildParams(page);
    if (!params) {
        store.reset();
        hasFetched.value = false;
        return;
    }
    hasFetched.value = true;
    await store.fetchReport(params);
};

const exportCsv = async (format = 'xlsx') => {
    const exportFormat = typeof format === 'string' && (format.toLowerCase() === 'csv' || format.toLowerCase() === 'xlsx')
        ? format.toLowerCase()
        : 'xlsx';
    const periodCheck = validatePeriod(filters.start_date, filters.end_date);
    if (!periodCheck.valid) {
        localValidationError.value = periodCheck.message;
        return;
    }
    localValidationError.value = '';
    const params = cleanReportExportFilters({ ...filters, format: exportFormat });
    await exportStore.exportReport(reportKey, params);
};

const resetFilters = () => {
    clearTimeout(debounceTimer);
    clearTimeout(productSearchTimer);
    clearTimeout(supplierSearchTimer);

    productSearch.value = '';
    supplierSearch.value = '';
    masterStore.resetProducts();
    masterStore.resetSuppliers();

    Object.assign(filters, defaultFilters);
    store.reset();
    hasFetched.value = false;
    debouncedFetch();
};

onMounted(async () => {
    if (route.query.location_id) {
        filters.location_id = String(route.query.location_id);
    }
    if (route.query.search) {
        filters.search = String(route.query.search);
    }
    if (route.query.start_date && route.query.end_date) {
        filters.start_date = String(route.query.start_date);
        filters.end_date = String(route.query.end_date);
    }
    await masterStore.fetchBaseOptions();
    await masterStore.searchSuppliers('');
    if (route.query.supplier_id) {
        filters.supplier_id = String(route.query.supplier_id);
        const matched = masterStore.suppliers.find(
            (sup) => String(sup.id) === String(route.query.supplier_id)
        );
        if (matched) {
            supplierSearch.value = matched.name;
        }
    }
    fetchData(1);
});
</script>
