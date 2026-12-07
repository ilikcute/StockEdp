<template>
  <div class="bg-white rounded-2xl sm:rounded-3xl shadow-sm border border-slate-200 p-4 sm:p-5 flex flex-col justify-between h-full">
    <div>
      <div class="flex items-center justify-between mb-3 pb-2.5 border-b border-slate-100">
        <div>
          <h3 class="text-sm font-bold text-slate-900 flex items-center gap-2">
            <span class="w-7 h-7 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
              <svg
                class="w-4 h-4"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
              >
                <path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  stroke-width="2"
                  d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"
                />
              </svg>
            </span>
            Operational Alert Center
          </h3>
          <p class="text-[11px] text-slate-500 mt-0.5">
            Peringatan otomatis berdasarkan kondisi real-time persediaan.
          </p>
        </div>
        <span
          v-if="alerts.length > 0"
          class="inline-flex items-center px-2.5 py-1 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800"
        >
          {{ alerts.length }} Peringatan
        </span>
      </div>

      <!-- Empty State -->
      <div
        v-if="!alerts || alerts.length === 0"
        class="flex items-center gap-2.5 p-3 bg-emerald-50 border border-emerald-200 rounded-2xl text-emerald-800"
      >
        <svg
          class="w-4 h-4 flex-shrink-0 text-emerald-600"
          fill="none"
          stroke="currentColor"
          viewBox="0 0 24 24"
        >
          <path
            stroke-linecap="round"
            stroke-linejoin="round"
            stroke-width="2"
            d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"
          />
        </svg>
        <div class="text-[11px]">
          <span class="font-bold">Semua Operasi Normal.</span> Tidak ada kondisi kritis yang membutuhkan tindakan segera.
        </div>
      </div>

      <!-- Alert List -->
      <div
        v-else
        class="space-y-2"
      >
        <div
          v-for="(alert, idx) in alerts"
          :key="alert.type || idx"
          :class="[
            'p-2.5 rounded-2xl border flex flex-col sm:flex-row sm:items-center justify-between gap-2 transition-colors',
            severityClasses(alert.severity)
          ]"
        >
          <div class="flex items-start gap-2 min-w-0">
            <div :class="['w-1.5 h-1.5 rounded-full mt-1.5 flex-shrink-0', severityDot(alert.severity)]" />
            <div class="min-w-0">
              <div class="flex items-center gap-1.5">
                <span class="text-xs font-bold text-gray-900 truncate">{{ alert.title }}</span>
                <span :class="['px-1.5 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider shrink-0 tabular-nums', severityBadge(alert.severity)]">
                  {{ alert.count }}
                </span>
              </div>
              <p class="text-[11px] text-gray-600 mt-0.5 line-clamp-1">
                {{ alert.message }}
              </p>
            </div>
          </div>

          <button
            v-if="alert.route_name && canNavigate(alert.permission)"
            type="button"
            class="self-end sm:self-center px-2.5 py-1 bg-white hover:bg-indigo-50 border border-slate-200 text-indigo-700 text-[11px] font-semibold rounded-xl shadow-2xs transition-colors flex-shrink-0 focus:outline-none focus:ring-1 focus:ring-indigo-500 cursor-pointer"
            @click="navigateToAlert(alert)"
          >
            Tindak Lanjuti &rarr;
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { useRouter } from 'vue-router';
import { useAuthStore } from '../../auth/stores/use_auth_store';

const props = defineProps({
  alerts: {
    type: Array,
    default: () => [],
  },
  locationId: {
    type: [String, Number],
    default: '',
  },
});

const router = useRouter();
const authStore = useAuthStore();

const canNavigate = (permission) => {
  return authStore && authStore.hasPermission ? authStore.hasPermission(permission) : false;
};

const navigateToAlert = (alert) => {
  if (!router || !alert?.route_name) return;
  const query = {};
  if (alert.route_name === 'reports.inventory-balances') {
    query.zero_stock = 1;
    if (props.locationId) query.location_id = props.locationId;
  } else if (alert.route_name === 'reports.low-stock' && props.locationId) {
    query.location_id = props.locationId;
  }
  router.push({ name: alert.route_name, query });
};

const severityClasses = (severity) => {
  switch (severity) {
    case 'CRITICAL':
      return 'bg-rose-50/70 border-rose-200 text-rose-900';
    case 'WARNING':
      return 'bg-amber-50/70 border-amber-200 text-amber-900';
    case 'INFO':
    default:
      return 'bg-blue-50/70 border-blue-200 text-blue-900';
  }
};

const severityBadge = (severity) => {
  switch (severity) {
    case 'CRITICAL':
      return 'bg-rose-100 text-rose-800';
    case 'WARNING':
      return 'bg-amber-100 text-amber-800';
    case 'INFO':
    default:
      return 'bg-blue-100 text-blue-800';
  }
};

const severityDot = (severity) => {
  switch (severity) {
    case 'CRITICAL':
      return 'bg-rose-500';
    case 'WARNING':
      return 'bg-amber-500';
    case 'INFO':
    default:
      return 'bg-blue-500';
  }
};
</script>

<style scoped>
.custom-scrollbar::-webkit-scrollbar {
  width: 4px;
}
.custom-scrollbar::-webkit-scrollbar-track {
  background: transparent;
}
.custom-scrollbar::-webkit-scrollbar-thumb {
  background: #e2e8f0;
  border-radius: 4px;
}
</style>
