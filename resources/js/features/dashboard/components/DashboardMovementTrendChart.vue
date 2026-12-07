<template>
  <div class="bg-white rounded-2xl sm:rounded-3xl shadow-sm border border-slate-200 p-4 sm:p-5">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-3 pb-2.5 border-b border-slate-100">
      <div>
        <h3 class="text-sm font-bold text-slate-900 flex items-center gap-2">
          <span class="w-7 h-7 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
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
                d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z"
              />
            </svg>
          </span>
          Tren Pergerakan Harian (Masuk vs Keluar)
        </h3>
        <p class="text-[11px] text-slate-500 mt-0.5">
          Perbandingan total kuantitas penerimaan dan pengeluaran stok per hari pada periode terpilih.
        </p>
      </div>

      <div class="flex items-center gap-3 text-[11px] shrink-0">
        <div class="flex items-center gap-1.5">
          <span class="w-2.5 h-2.5 rounded-xs bg-emerald-500" />
          <span class="text-gray-600">Masuk:</span>
          <span class="font-bold font-mono tabular-nums text-emerald-700">{{ formatQuantity(totalIn, true) }}</span>
        </div>
        <div class="flex items-center gap-1.5">
          <span class="w-2.5 h-2.5 rounded-xs bg-amber-500" />
          <span class="text-gray-600">Keluar:</span>
          <span class="font-bold font-mono tabular-nums text-amber-700">{{ formatQuantity(totalOut, true) }}</span>
        </div>
      </div>
    </div>

    <div
      v-if="!trend || trend.length === 0 || !hasData"
      class="py-8 text-center bg-slate-50/70 rounded-2xl border border-dashed border-slate-200 text-xs text-slate-500"
    >
      Belum ada mutasi penerimaan atau pengeluaran barang pada periode terpilih.
    </div>

    <div
      v-else
      class="pt-2"
    >
      <div class="h-32 flex items-end gap-1 sm:gap-1.5 border-b border-gray-200 pb-1 px-1">
        <div
          v-for="day in trend"
          :key="day.date"
          class="flex-1 min-w-0 h-full flex flex-col justify-end group relative rounded-t hover:bg-gray-50/80 transition-colors px-0.5"
          :title="`${formatDateLabel(day.date, true)} — Masuk: ${formatQuantity(day.receipt_qty, true)} | Keluar: ${formatQuantity(day.issue_qty, true)}`"
        >
          <div class="w-full h-full flex items-end justify-center gap-0.5">
            <div
              class="w-1/2 max-w-[14px] bg-emerald-500 group-hover:bg-emerald-600 rounded-t-xs transition-all duration-200"
              :style="{ height: barHeight(day.receipt_qty) }"
            />
            <div
              class="w-1/2 max-w-[14px] bg-amber-500 group-hover:bg-amber-600 rounded-t-xs transition-all duration-200"
              :style="{ height: barHeight(day.issue_qty) }"
            />
          </div>
        </div>
      </div>

      <div class="flex items-center gap-1 sm:gap-1.5 mt-1.5 px-1">
        <div
          v-for="(day, idx) in trend"
          :key="day.date + '-lbl'"
          class="flex-1 min-w-0 text-center text-[10px] font-mono tabular-nums text-gray-400 truncate"
        >
          <span v-if="shouldShowLabel(idx)">{{ formatDateLabel(day.date) }}</span>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { formatQuantity } from '@/shared/utils/formatters.js';

const props = defineProps({
  trend: {
    type: Array,
    default: () => [],
  },
});

const totalIn = computed(() => props.trend.reduce((sum, d) => sum + (Number(d.receipt_qty) || 0), 0));
const totalOut = computed(() => props.trend.reduce((sum, d) => sum + (Number(d.issue_qty) || 0), 0));
const hasData = computed(() => totalIn.value > 0 || totalOut.value > 0);

const maxQty = computed(() => {
  let max = 0;
  for (const d of props.trend) {
    const r = Number(d.receipt_qty) || 0;
    const i = Number(d.issue_qty) || 0;
    if (r > max) max = r;
    if (i > max) max = i;
  }
  return max > 0 ? max : 1;
});

const barHeight = (val) => {
  const num = Number(val) || 0;
  if (num <= 0) return '0%';
  const pct = Math.round((num / maxQty.value) * 100);
  return `${Math.max(5, pct)}%`;
};

const shouldShowLabel = (idx) => {
  const len = props.trend.length;
  if (len <= 10) return true;
  return idx === 0 || idx === len - 1 || idx % 5 === 0;
};

const formatDateLabel = (isoDate, full = false) => {
  if (!isoDate) return '';
  const [y, m, d] = isoDate.split('-');
  if (!y || !m || !d) return isoDate;
  if (full) {
    const dt = new Date(Number(y), Number(m) - 1, Number(d));
    return dt.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
  }
  return `${d}/${m}`;
};
</script>
