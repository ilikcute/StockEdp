<template>
  <div class="space-y-4">
    <!-- Hero Welcome Banner -->
    <div class="relative overflow-hidden rounded-2xl sm:rounded-3xl bg-gradient-to-br from-indigo-950 via-indigo-900 to-blue-800 px-5 py-5 sm:px-7 sm:py-6 text-white shadow-md">
      <svg
        class="hidden sm:block pointer-events-none absolute -right-4 top-1/2 -translate-y-1/2 w-40 h-40 text-white/10"
        fill="none"
        stroke="currentColor"
        viewBox="0 0 24 24"
        aria-hidden="true"
      >
        <path
          stroke-linecap="round"
          stroke-linejoin="round"
          stroke-width="1.2"
          d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"
        />
      </svg>

      <div class="relative flex flex-col sm:flex-row sm:items-end justify-between gap-3">
        <div>
          <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white/15 border border-white/15 text-[11px] font-semibold text-indigo-100">
            <span class="w-1.5 h-1.5 rounded-full bg-sky-300" />
            Dashboard Operasional Persediaan
          </span>
          <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-white mt-2.5">
            Selamat Datang, {{ authStore.user?.name || 'Tim EDP' }}
          </h1>
          <p class="text-xs sm:text-sm text-indigo-100/85 mt-1 max-w-2xl">
            Pantau kesehatan stok, antrean dokumen, nilai mutasi, dan pergerakan persediaan secara real-time.
          </p>
        </div>

        <div class="flex flex-wrap items-center gap-2 self-start sm:self-end shrink-0">
          <span
            v-if="loading && dashboardData"
            class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-white bg-indigo-500/40 border border-white/20 px-3 py-1.5 rounded-xl"
          >
            <span class="w-1.5 h-1.5 rounded-full bg-sky-300 animate-ping" />
            Memperbarui...
          </span>
          <div
            v-if="dashboardData?.generated_at"
            class="text-[11px] text-indigo-100 bg-white/10 border border-white/15 px-3 py-1.5 rounded-xl tabular-nums backdrop-blur-xs"
          >
            <span class="text-indigo-200/80">Sinkronisasi:</span>
            <span class="font-semibold text-white ml-1">{{ formatTimestamp(dashboardData.generated_at) }}</span>
          </div>
        </div>
      </div>
    </div>

    <!-- Filter Bar -->
    <DashboardFilterBar
      v-model:location-id="filters.location_id"
      v-model:period="filters.period"
      :locations="dashboardData?.filter_options?.locations || []"
      :loading="loading"
      :date-from="dashboardData?.filters?.date_from"
      :date-to="dashboardData?.filters?.date_to"
      @refresh="fetchDashboard"
    />

    <!-- Error Alert -->
    <div
      v-if="error"
      class="p-3 bg-rose-50 border border-rose-200 rounded-xl text-rose-800 text-xs flex items-center justify-between"
    >
      <div class="flex items-center gap-2">
        <svg
          class="w-4 h-4 text-rose-600"
          fill="none"
          stroke="currentColor"
          viewBox="0 0 24 24"
        >
          <path
            stroke-linecap="round"
            stroke-linejoin="round"
            stroke-width="2"
            d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"
          />
        </svg>
        <span>{{ error }}</span>
      </div>
      <button
        type="button"
        class="underline font-semibold hover:text-rose-900 cursor-pointer"
        @click="fetchDashboard"
      >
        Coba Lagi
      </button>
    </div>

    <!-- Loading Skeleton (Initial Load) -->
    <div
      v-if="loading && !dashboardData"
      class="space-y-4 animate-pulse"
    >
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
        <div
          v-for="i in 4"
          :key="i"
          class="h-24 bg-slate-200 rounded-2xl"
        />
      </div>
      <div class="h-12 bg-slate-200 rounded-2xl" />
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="h-44 bg-slate-200 rounded-3xl" />
        <div class="h-44 bg-slate-200 rounded-3xl" />
      </div>
      <div class="h-48 bg-slate-200 rounded-3xl" />
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="h-56 bg-slate-200 rounded-3xl" />
        <div class="h-56 bg-slate-200 rounded-3xl" />
      </div>
    </div>

    <div
      v-else-if="dashboardData"
      :class="['space-y-4 transition-opacity duration-150', loading ? 'opacity-60 pointer-events-none' : '']"
    >
      <!-- 1. Inventory Health Summary Cards -->
      <InventoryHealthCards
        :data="dashboardData.inventory_health"
        :location-id="filters.location_id"
      />

      <!-- 2. Quick Action & Replenishment Toolbar -->
      <DashboardQuickActionBar :location-id="filters.location_id" />

      <!-- 3. Operational Queue & Period Activity Grid (Side by side) -->
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 items-stretch">
        <OperationalQueueCards :data="dashboardData.operational_queue" />
        <PeriodActivityCards :data="dashboardData.period_activity" />
      </div>

      <!-- 4. Movement Intelligence & Alert Center Grid (Side by side) -->
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 items-stretch">
        <InventoryIntelligenceCards
          :movement-data="dashboardData.inventory_movement"
          :location-id="filters.location_id"
        />
        <DashboardAlertList
          :alerts="dashboardData.alerts"
          :location-id="filters.location_id"
        />
      </div>

      <!-- 5. Daily Inbound vs Outbound Trend Chart -->
      <DashboardMovementTrendChart :trend="dashboardData.movement_trend" />

      <!-- 6. Top Movement Products Grid -->
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 items-stretch">
        <TopMovementProductsCard
          title="Top 10 Produk Paling Banyak Dikeluarkan"
          subtitle="Total barang keluar dalam periode terpilih."
          variant="issued"
          quantity-label="Total Keluar"
          empty-message="Tidak ada data pengeluaran barang"
          empty-hint="Belum ada transaksi pengeluaran barang tercatat pada periode ini."
          :products="dashboardData.top_issued_products"
          :location-id="filters.location_id"
          :date-from="dashboardData?.filters?.date_from"
          :date-to="dashboardData?.filters?.date_to"
        />
        <TopMovementProductsCard
          title="Top 10 Produk Paling Banyak Diterima"
          subtitle="Total barang masuk dalam periode terpilih."
          variant="received"
          quantity-label="Total Masuk"
          empty-message="Tidak ada data penerimaan barang"
          empty-hint="Belum ada transaksi penerimaan barang tercatat pada periode ini."
          :products="dashboardData.top_received_products"
          :location-id="filters.location_id"
          :date-from="dashboardData?.filters?.date_from"
          :date-to="dashboardData?.filters?.date_to"
        />
      </div>

      <!-- 7. Recent Inventory Activity Table -->
      <RecentInventoryActivity :activities="dashboardData.recent_activity" />
    </div>
  </div>
</template>

<script setup>
import { onMounted, watch } from 'vue';
import { useAuthStore } from '@/features/auth/stores/use_auth_store';
import { useDashboard } from '../composables/use_dashboard';
import DashboardFilterBar from '../components/DashboardFilterBar.vue';
import InventoryHealthCards from '../components/InventoryHealthCards.vue';
import DashboardQuickActionBar from '../components/DashboardQuickActionBar.vue';
import InventoryIntelligenceCards from '../components/InventoryIntelligenceCards.vue';
import OperationalQueueCards from '../components/OperationalQueueCards.vue';
import PeriodActivityCards from '../components/PeriodActivityCards.vue';
import DashboardAlertList from '../components/DashboardAlertList.vue';
import DashboardMovementTrendChart from '../components/DashboardMovementTrendChart.vue';
import RecentInventoryActivity from '../components/RecentInventoryActivity.vue';
import TopMovementProductsCard from '../components/TopMovementProductsCard.vue';

const authStore = useAuthStore();
const { loading, error, dashboardData, filters, fetchDashboard } = useDashboard();

// Single source of truth for filter changes (manual clicks & initial main-warehouse auto-select)
watch(
  () => [filters.location_id, filters.period],
  (newVals, oldVals) => {
    if (oldVals && (newVals[0] !== oldVals[0] || newVals[1] !== oldVals[1])) {
      fetchDashboard();
    }
  }
);

const formatTimestamp = (isoString) => {
  if (!isoString) return '-';
  try {
    const d = new Date(isoString);
    return d.toLocaleString('id-ID', {
      day: '2-digit',
      month: 'short',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    }) + ' WIB';
  } catch {
    return isoString;
  }
};

onMounted(() => {
  fetchDashboard();
});
</script>
