<template>
  <div class="bg-white rounded-2xl sm:rounded-3xl shadow-sm border border-slate-200 p-4 sm:p-5 flex flex-col justify-between h-full">
    <div>
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-3 pb-2.5 border-b border-slate-100">
        <div>
          <h3 class="text-sm font-bold text-slate-900 flex items-center gap-2">
            <span
              class="w-7 h-7 rounded-xl flex items-center justify-center shrink-0"
              :class="variant === 'issued' ? 'bg-amber-50 text-amber-600' : 'bg-emerald-50 text-emerald-600'"
            >
              <svg
                v-if="variant === 'issued'"
                class="w-4 h-4"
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
              <svg
                v-else
                class="w-4 h-4"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
              >
                <path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  stroke-width="2"
                  d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"
                />
              </svg>
            </span>
            {{ title }}
          </h3>
          <p class="text-[11px] text-slate-500 mt-0.5">
            {{ subtitle }}
          </p>
        </div>

        <div
          v-if="products && products.length > 1"
          class="inline-flex rounded-xl border border-slate-200 p-0.5 bg-slate-50 self-start sm:self-auto shrink-0"
          role="group"
          aria-label="Urutkan berdasarkan"
        >
          <button
            v-for="opt in sortOptions"
            :key="opt.key"
            type="button"
            :class="[
              'px-2.5 py-0.5 text-[10px] font-semibold rounded-lg transition-colors cursor-pointer',
              sortBy === opt.key
                ? 'bg-white text-indigo-700 shadow-2xs border border-slate-200'
                : 'text-slate-500 hover:text-slate-800'
            ]"
            @click="sortBy = opt.key"
          >
            {{ opt.label }}
          </button>
        </div>
      </div>

      <!-- Table -->
      <div class="overflow-x-auto custom-scrollbar">
        <table class="w-full text-left text-xs border-collapse mobile-stack-table">
          <thead class="bg-gray-50/95">
            <tr class="text-gray-600 font-semibold border-b border-gray-200 text-[11px]">
              <th class="py-1.5 px-1.5 w-8 text-center whitespace-nowrap">
                No.
              </th>
              <th class="py-1.5 px-2 whitespace-nowrap">
                SKU &amp; Produk
              </th>
              <th class="py-1.5 px-2 text-right whitespace-nowrap">
                Harga
              </th>
              <th class="py-1.5 px-2 text-right whitespace-nowrap">
                {{ quantityLabel }}
              </th>
              <th class="py-1.5 px-2 text-right whitespace-nowrap">
                Total Gross
              </th>
              <th class="py-1.5 px-1.5 text-center whitespace-nowrap">
                Trx
              </th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <BaseTableEmpty
              v-if="sortedProducts.length === 0"
              :colspan="6"
              :message="emptyMessage"
              :hint="emptyHint"
            />
            <tr
              v-for="(item, index) in sortedProducts"
              v-else
              :key="item.product_id || index"
              :class="[
                'transition-colors',
                canOpenStockCard ? 'hover:bg-indigo-50/40 cursor-pointer group' : 'hover:bg-gray-50/80'
              ]"
              :title="canOpenStockCard ? 'Klik untuk membuka Kartu Stok produk ini' : ''"
              @click="openStockCard(item)"
            >
              <td
                class="py-1.5 px-1.5 text-center text-gray-400 font-mono tabular-nums text-[11px]"
                data-label="No."
              >
                {{ index + 1 }}
              </td>
              <td
                class="py-1.5 px-2"
                data-label="SKU Produk"
              >
                <div class="font-medium text-gray-900 leading-tight group-hover:text-indigo-700 transition-colors">
                  {{ item.name }}
                </div>
                <div class="text-[10px] text-gray-400 font-mono">
                  {{ item.sku }}
                </div>
              </td>
              <td
                class="py-1.5 px-2 text-right font-mono tabular-nums text-gray-600 whitespace-nowrap text-[11px]"
                data-label="Harga"
              >
                {{ formatRupiah(item.unit_price) }}
              </td>
              <td
                :class="[
                  'py-1.5 px-2 text-right font-mono tabular-nums font-bold whitespace-nowrap',
                  variant === 'issued' ? 'text-amber-600' : 'text-emerald-600'
                ]"
                data-label=""
              >
                {{ formatQuantity(item.total_quantity, true) }} {{ item.unit_symbol }}
              </td>
              <td
                class="py-1.5 px-2 text-right font-mono tabular-nums font-bold text-gray-900 whitespace-nowrap text-[11px]"
                data-label="Total Gross"
              >
                {{ formatRupiah(calculateGross(item)) }}
              </td>
              <td
                class="py-1.5 px-1.5 text-center text-gray-500 font-mono tabular-nums text-[10px]"
                data-label="Trx"
              >
                {{ item.movement_count }}x
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '@/features/auth/stores/use_auth_store';
import { formatQuantity, formatRupiah } from '@/shared/utils/formatters.js';
import BaseTableEmpty from '@/shared/components/BaseTableEmpty.vue';

const props = defineProps({
  title: { type: String, required: true },
  subtitle: { type: String, default: '' },
  products: { type: Array, default: () => [] },
  variant: { type: String, default: 'issued' },
  quantityLabel: { type: String, default: 'Total' },
  emptyMessage: { type: String, default: 'Tidak ada data' },
  emptyHint: { type: String, default: '' },
  locationId: { type: [String, Number], default: '' },
  dateFrom: { type: String, default: '' },
  dateTo: { type: String, default: '' },
});

const router = useRouter();
const authStore = useAuthStore();

const sortBy = ref('qty');
const sortOptions = [
  { key: 'qty', label: 'Qty' },
  { key: 'gross', label: 'Gross' },
  { key: 'trx', label: 'Trx' },
];

const canOpenStockCard = computed(() => authStore.hasPermission('reports.stock_card.view'));

const calculateGross = (item) => {
  if (item.total_gross !== undefined && item.total_gross !== null) {
    return Number(item.total_gross) || 0;
  }
  const qty = parseFloat(item.total_quantity) || 0;
  const price = parseFloat(item.unit_price) || 0;
  return qty * price;
};

const sortedProducts = computed(() => {
  const list = [...(props.products || [])];
  if (sortBy.value === 'gross') {
    return list.sort((a, b) => calculateGross(b) - calculateGross(a));
  }
  if (sortBy.value === 'trx') {
    return list.sort((a, b) => (Number(b.movement_count) || 0) - (Number(a.movement_count) || 0));
  }
  return list.sort((a, b) => (parseFloat(b.total_quantity) || 0) - (parseFloat(a.total_quantity) || 0));
});

const openStockCard = (item) => {
  if (!canOpenStockCard.value || !item?.product_id) return;
  const query = {
    product_id: item.product_id,
    sku: item.sku,
    name: item.name,
  };
  if (props.locationId) query.location_id = props.locationId;
  if (props.dateFrom) query.start_date = props.dateFrom;
  if (props.dateTo) query.end_date = props.dateTo;

  router.push({ name: 'reports.stock-card', query });
};
</script>
