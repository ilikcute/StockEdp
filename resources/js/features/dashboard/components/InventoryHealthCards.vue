<template>
  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
    <!-- Out of Stock Card -->
    <component
      :is="canNavigate('reports.inventory_balance.view') ? 'button' : 'div'"
      type="button"
      :class="[
        'bg-white rounded-2xl border p-4 shadow-sm text-left transition-all',
        hasOutOfStock ? 'border-rose-300/80' : 'border-slate-200',
        canNavigate('reports.inventory_balance.view') ? 'hover:shadow-md cursor-pointer group focus:outline-none focus:ring-2 focus:ring-rose-500' : ''
      ]"
      @click="canNavigate('reports.inventory_balance.view') && navigateTo('reports.inventory-balances', locationId ? { location_id: locationId, zero_stock: 1 } : { zero_stock: 1 })"
    >
      <div class="flex items-center justify-between">
        <span
          :class="[
            'text-[11px] font-semibold uppercase tracking-wider',
            hasOutOfStock ? 'text-rose-600' : 'text-slate-500'
          ]"
        >Stok Habis (0)</span>
        <div
          :class="[
            'w-8 h-8 rounded-xl flex items-center justify-center group-hover:scale-110 transition-transform',
            hasOutOfStock ? 'bg-rose-50 text-rose-600' : 'bg-slate-100 text-slate-500'
          ]"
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
              d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"
            />
          </svg>
        </div>
      </div>
      <div class="mt-2 flex items-baseline justify-between">
        <span
          id="stat-out-of-stock-count"
          :class="[
            'text-2xl font-bold tabular-nums',
            hasOutOfStock ? 'text-rose-700' : 'text-slate-900'
          ]"
        >{{ data.out_of_stock_count || 0 }}</span>
        <span
          v-if="canNavigate('reports.inventory_balance.view')"
          :class="[
            'text-[11px] font-medium group-hover:underline flex items-center gap-1',
            hasOutOfStock ? 'text-rose-600' : 'text-gray-500'
          ]"
        >
          Lihat &rarr;
        </span>
      </div>
    </component>

    <!-- Low Stock Card -->
    <component
      :is="canNavigate('reports.low_stock.view') ? 'button' : 'div'"
      type="button"
      :class="[
        'bg-white rounded-2xl border p-4 shadow-sm text-left transition-all',
        hasLowStock ? 'border-amber-300/80' : 'border-slate-200',
        canNavigate('reports.low_stock.view') ? 'hover:shadow-md cursor-pointer group focus:outline-none focus:ring-2 focus:ring-amber-500' : ''
      ]"
      @click="canNavigate('reports.low_stock.view') && navigateTo('reports.low-stock', locationId ? { location_id: locationId } : {})"
    >
      <div class="flex items-center justify-between">
        <span
          :class="[
            'text-[11px] font-semibold uppercase tracking-wider',
            hasLowStock ? 'text-amber-600' : 'text-slate-500'
          ]"
        >Di Bawah Min. Stok</span>
        <div
          :class="[
            'w-8 h-8 rounded-xl flex items-center justify-center group-hover:scale-110 transition-transform',
            hasLowStock ? 'bg-amber-50 text-amber-600' : 'bg-slate-100 text-slate-500'
          ]"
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
              d="M13 17h8m0 0V9m0 8l-8-8-4 4-6-6"
            />
          </svg>
        </div>
      </div>
      <div class="mt-2 flex items-baseline justify-between">
        <span
          id="stat-low-stock-count"
          :class="[
            'text-2xl font-bold tabular-nums',
            hasLowStock ? 'text-amber-700' : 'text-slate-900'
          ]"
        >{{ data.low_stock_count || 0 }}</span>
        <span
          v-if="canNavigate('reports.low_stock.view')"
          :class="[
            'text-[11px] font-medium group-hover:underline flex items-center gap-1',
            hasLowStock ? 'text-amber-600' : 'text-gray-500'
          ]"
        >
          Laporan &rarr;
        </span>
      </div>
    </component>

    <!-- Active Opname Card -->
    <component
      :is="canNavigate('stock_opnames.view') ? 'button' : 'div'"
      type="button"
      :class="[
        'bg-white rounded-2xl border p-4 shadow-sm text-left transition-all',
        hasActiveOpname ? 'border-indigo-300/80' : 'border-slate-200',
        canNavigate('stock_opnames.view') ? 'hover:shadow-md cursor-pointer group focus:outline-none focus:ring-2 focus:ring-indigo-500' : ''
      ]"
      @click="canNavigate('stock_opnames.view') && navigateTo('stockOpnames')"
    >
      <div class="flex items-center justify-between">
        <span
          :class="[
            'text-[11px] font-semibold uppercase tracking-wider',
            hasActiveOpname ? 'text-indigo-600' : 'text-slate-500'
          ]"
        >Opname Aktif</span>
        <div
          :class="[
            'w-8 h-8 rounded-xl flex items-center justify-center group-hover:scale-110 transition-transform',
            hasActiveOpname ? 'bg-indigo-50 text-indigo-600' : 'bg-slate-100 text-slate-500'
          ]"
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
              d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"
            />
          </svg>
        </div>
      </div>
      <div class="mt-2 flex items-baseline justify-between">
        <span
          id="stat-active-opname-count"
          :class="[
            'text-2xl font-bold tabular-nums',
            hasActiveOpname ? 'text-indigo-700' : 'text-slate-900'
          ]"
        >{{ data.active_opname_count || 0 }}</span>
        <span
          v-if="canNavigate('stock_opnames.view')"
          :class="[
            'text-[11px] font-medium group-hover:underline flex items-center gap-1',
            hasActiveOpname ? 'text-indigo-600' : 'text-slate-500'
          ]"
        >
          Kelola &rarr;
        </span>
      </div>
    </component>

    <!-- Frozen Location Card -->
    <component
      :is="canNavigate('locations.view') ? 'button' : 'div'"
      type="button"
      :class="[
        'bg-white rounded-2xl border p-4 shadow-sm text-left transition-all',
        hasFrozenLocation ? 'border-sky-300/80' : 'border-slate-200',
        canNavigate('locations.view') ? 'hover:shadow-md cursor-pointer group focus:outline-none focus:ring-2 focus:ring-sky-500' : ''
      ]"
      @click="canNavigate('locations.view') && navigateTo('locations.index')"
    >
      <div class="flex items-center justify-between">
        <span
          :class="[
            'text-[11px] font-semibold uppercase tracking-wider',
            hasFrozenLocation ? 'text-sky-600' : 'text-slate-500'
          ]"
        >Lokasi Beku</span>
        <div
          :class="[
            'w-8 h-8 rounded-xl flex items-center justify-center group-hover:scale-110 transition-transform',
            hasFrozenLocation ? 'bg-sky-50 text-sky-600' : 'bg-slate-100 text-slate-500'
          ]"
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
              d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"
            />
          </svg>
        </div>
      </div>
      <div class="mt-2 flex items-baseline justify-between">
        <span
          id="stat-frozen-location-count"
          :class="[
            'text-2xl font-bold tabular-nums',
            hasFrozenLocation ? 'text-sky-700' : 'text-slate-900'
          ]"
        >{{ data.frozen_location_count || 0 }}</span>
        <span
          v-if="canNavigate('locations.view')"
          :class="[
            'text-[11px] font-medium group-hover:underline flex items-center gap-1',
            hasFrozenLocation ? 'text-sky-600' : 'text-slate-500'
          ]"
        >
          Lokasi &rarr;
        </span>
      </div>
    </component>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '../../auth/stores/use_auth_store';

const props = defineProps({
  data: {
    type: Object,
    default: () => ({
      low_stock_count: 0,
      out_of_stock_count: 0,
      active_opname_count: 0,
      frozen_location_count: 0,
    }),
  },
  locationId: {
    type: [String, Number],
    default: '',
  },
});

const router = useRouter();
const authStore = useAuthStore();

const hasOutOfStock = computed(() => Number(props.data?.out_of_stock_count || 0) > 0);
const hasLowStock = computed(() => Number(props.data?.low_stock_count || 0) > 0);
const hasActiveOpname = computed(() => Number(props.data?.active_opname_count || 0) > 0);
const hasFrozenLocation = computed(() => Number(props.data?.frozen_location_count || 0) > 0);

const canNavigate = (permission) => {
  return authStore && authStore.hasPermission ? authStore.hasPermission(permission) : false;
};

const navigateTo = (routeName, query = {}) => {
  if (router && routeName) {
    router.push({ name: routeName, query });
  }
};
</script>
