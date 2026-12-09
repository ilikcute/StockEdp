<template>
  <div
    v-if="show"
    role="dialog"
    aria-modal="true"
    class="fixed inset-0 z-[60] flex items-end sm:items-center justify-center p-0 sm:p-4 bg-gray-950/65 backdrop-blur-xs"
  >
    <div class="bg-white rounded-t-2xl sm:rounded-2xl pb-safe shadow-2xl border border-gray-200 max-w-6xl w-full max-h-[90vh] flex flex-col overflow-hidden">
      <!-- Header -->
      <div class="px-5 py-3.5 border-b border-gray-200 flex items-center justify-between gap-3 bg-slate-50 shrink-0">
        <div>
          <h4 class="text-sm font-bold text-gray-900 flex flex-wrap items-center gap-2">
            <span>Trace Historis Item Lintas Bulan</span>
            <span
              v-if="item"
              class="px-2 py-0.5 rounded-md bg-indigo-100 text-indigo-800 text-[11px] font-mono"
            >
              PLU: {{ item.plu || '-' }}
            </span>
            <span
              v-if="traceData?.product?.sku && traceData.product.sku !== item?.plu"
              class="px-2 py-0.5 rounded-md bg-gray-200 text-gray-800 text-[11px] font-mono"
            >
              SKU: {{ traceData.product.sku }}
            </span>
          </h4>
          <p class="text-xs text-gray-600 mt-0.5">
            {{ traceData?.product?.name || item?.item_name || '-' }} &bull; Periode Target:
            <strong>{{ traceData?.target_period_key || '-' }}</strong>
          </p>
        </div>

        <button
          type="button"
          class="text-gray-400 hover:text-gray-700 p-1 rounded-md hover:bg-gray-200/70 cursor-pointer"
          title="Tutup Trace"
          @click="$emit('close')"
        >
          <svg
            class="w-5 h-5"
            fill="none"
            stroke="currentColor"
            viewBox="0 0 24 24"
          >
            <path
              stroke-linecap="round"
              stroke-linejoin="round"
              stroke-width="2"
              d="M6 18L18 6M6 6l12 12"
            />
          </svg>
        </button>
      </div>

      <!-- Content -->
      <div class="flex-1 overflow-y-auto p-5 space-y-5 text-xs">
        <div
          v-if="loading"
          class="py-12 text-center text-gray-500"
        >
          Menelusuri riwayat snapshot, PDF, dan mutasi stok item...
        </div>

        <div
          v-else-if="errorMsg"
          class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-rose-800"
        >
          {{ errorMsg }}
        </div>

        <template v-else-if="traceData">
          <div
            v-if="traceData.diagnostics?.length"
            class="rounded-xl border border-amber-200 bg-amber-50/70 p-3.5 space-y-1"
          >
            <div class="font-bold text-amber-900">
              Temuan Otomatis dari Riwayat Database:
            </div>
            <ul class="list-disc list-inside text-amber-800 space-y-0.5">
              <li
                v-for="(diag, idx) in traceData.diagnostics"
                :key="idx"
              >
                {{ diag }}
              </li>
            </ul>
          </div>

          <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <div class="border border-gray-200 rounded-xl overflow-hidden">
              <div class="px-3.5 py-2 bg-gray-50 border-b border-gray-200 font-bold text-gray-800">
                Snapshot Periode {{ traceData.target_period_key }} per Lokasi & Kondisi
              </div>
              <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-[11px] mobile-stack-table">
                  <thead class="bg-gray-50/70 text-gray-600 font-semibold">
                    <tr>
                      <th class="py-1.5 px-2.5 text-left">
                        Lokasi
                      </th>
                      <th class="py-1.5 px-2 text-center">
                        Kondisi
                      </th>
                      <th class="py-1.5 px-2 text-right">
                        Awal
                      </th>
                      <th class="py-1.5 px-2 text-right">
                        In / Out / Adj
                      </th>
                      <th class="py-1.5 px-2.5 text-right">
                        Akhir
                      </th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-gray-100">
                    <tr v-if="!traceData.active_period_breakdown?.length">
                      <td
                        colspan="5"
                        class="py-4 text-center text-gray-400"
                      >
                        Tidak ada baris snapshot pada periode ini.
                      </td>
                    </tr>
                    <tr
                      v-for="(row, idx) in traceData.active_period_breakdown"
                      v-else
                      :key="idx"
                    >
                      <td
                        class="py-1.5 px-2.5"
                        data-label="Lokasi"
                      >
                        <div class="font-medium text-gray-900">
                          {{ row.location_name }}
                        </div>
                        <div class="text-[10px] font-mono text-gray-500">
                          {{ row.location_code }}
                        </div>
                      </td>
                      <td
                        class="py-1.5 px-2 text-center"
                        data-label="Kondisi"
                      >
                        <span
                          class="px-1.5 py-0.5 rounded text-[10px] font-bold"
                          :class="row.condition === 'DEFECTIVE' ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700'"
                        >
                          {{ row.condition }}
                        </span>
                      </td>
                      <td
                        class="py-1.5 px-2 text-right font-mono"
                        data-label="Awal"
                      >
                        {{ formatQuantity(row.opening_qty) }}
                      </td>
                      <td
                        class="py-1.5 px-2 text-right font-mono text-gray-600"
                        data-label="In / Out / Adj"
                      >
                        +{{ formatQuantity(row.in_qty) }} / -{{ formatQuantity(row.out_qty) }} / {{ formatQuantity(row.adjustment_qty) }}
                      </td>
                      <td
                        class="py-1.5 px-2.5 text-right font-mono font-bold"
                        data-label="Akhir"
                      >
                        {{ formatQuantity(row.closing_qty) }}
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>

            <div class="border border-gray-200 rounded-xl overflow-hidden">
              <div class="px-3.5 py-2 bg-gray-50 border-b border-gray-200 font-bold text-gray-800">
                Saldo Berjalan Saat Ini (Inventory Balance Live)
              </div>
              <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-[11px] mobile-stack-table">
                  <thead class="bg-gray-50/70 text-gray-600 font-semibold">
                    <tr>
                      <th class="py-1.5 px-2.5 text-left">
                        Lokasi
                      </th>
                      <th class="py-1.5 px-2 text-center">
                        Kondisi
                      </th>
                      <th class="py-1.5 px-2.5 text-right">
                        Qty Tersedia
                      </th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-gray-100">
                    <tr v-if="!traceData.live_balances?.length">
                      <td
                        colspan="3"
                        class="py-4 text-center text-gray-400"
                      >
                        Tidak ada catatan saldo berjalan.
                      </td>
                    </tr>
                    <tr
                      v-for="(bal, idx) in traceData.live_balances"
                      v-else
                      :key="idx"
                    >
                      <td
                        class="py-1.5 px-2.5"
                        data-label="Lokasi"
                      >
                        {{ bal.location_name }} <span class="text-gray-400 font-mono">({{ bal.location_code }})</span>
                      </td>
                      <td
                        class="py-1.5 px-2 text-center"
                        data-label="Kondisi"
                      >
                        <span
                          class="px-1.5 py-0.5 rounded text-[10px] font-bold"
                          :class="bal.condition === 'DEFECTIVE' ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700'"
                        >
                          {{ bal.condition }}
                        </span>
                      </td>
                      <td
                        class="py-1.5 px-2.5 text-right font-mono font-bold"
                        data-label="Qty Tersedia"
                      >
                        {{ formatQuantity(bal.quantity) }}
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </div>

          <div class="border border-gray-200 rounded-xl overflow-hidden">
            <div class="px-3.5 py-2 bg-indigo-50/60 border-b border-gray-200 font-bold text-indigo-950">
              Timeline Lintas Bulan (Snapshot vs Mutasi Ledger vs PDF BR Cabang)
            </div>
            <div class="overflow-x-auto">
              <table class="min-w-full divide-y divide-gray-200 text-[11px] mobile-stack-table">
                <thead class="bg-gray-50 text-gray-600 font-semibold">
                  <tr>
                    <th class="py-2 px-2.5 text-left">
                      Periode
                    </th>
                    <th class="py-2 px-2.5 text-right">
                      Snapshot GOOD (Awal -> Akhir)
                    </th>
                    <th class="py-2 px-2.5 text-right">
                      Defective Akhir
                    </th>
                    <th class="py-2 px-2.5 text-right">
                      Mutasi Ledger (In / Out / Adj)
                    </th>
                    <th class="py-2 px-2.5 text-right">
                      PDF BR Cabang (Awal -> Akhir)
                    </th>
                    <th class="py-2 px-2.5 text-center">
                      Kontinuitas & Peringatan
                    </th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                  <tr v-if="!traceData.monthly_timeline?.length">
                    <td
                      colspan="6"
                      class="py-5 text-center text-gray-400"
                    >
                      Belum ada riwayat periode yang tercatat.
                    </td>
                  </tr>
                  <tr
                    v-for="row in traceData.monthly_timeline"
                    v-else
                    :key="row.period_id"
                    :class="row.period_key === traceData.target_period_key ? 'bg-indigo-50/30 font-medium' : ''"
                  >
                    <td
                      class="py-2 px-2.5 whitespace-nowrap font-mono"
                      data-label="Periode"
                    >
                      <span>{{ row.period_key }}</span>
                      <span
                        class="ml-1.5 px-1.5 py-0.5 rounded text-[11px] font-sans font-bold"
                        :class="row.period_status === 'CLOSED' ? 'bg-gray-100 text-gray-700' : 'bg-amber-100 text-amber-800'"
                      >
                        {{ row.period_status }}
                      </span>
                    </td>
                    <td
                      class="py-2 px-2.5 text-right font-mono"
                      data-label="Snapshot GOOD (Awal -> Akhir)"
                    >
                      {{ formatQuantity(row.sys_good_opening_qty) }} &rarr; <strong>{{ formatQuantity(row.sys_good_closing_qty) }}</strong>
                    </td>
                    <td
                      class="py-2 px-2.5 text-right font-mono text-rose-700"
                      data-label="Defective Akhir"
                    >
                      {{ formatQuantity(row.sys_defective_closing_qty) }}
                    </td>
                    <td
                      class="py-2 px-2.5 text-right font-mono text-gray-600"
                      data-label="Mutasi Ledger (In / Out / Adj)"
                    >
                      +{{ formatQuantity(row.ledger_ext_in_qty) }} / -{{ formatQuantity(row.ledger_ext_out_qty) }} / {{ formatQuantity(row.ledger_adj_qty) }}
                    </td>
                    <td
                      class="py-2 px-2.5 text-right font-mono"
                      data-label="PDF BR Cabang (Awal -> Akhir)"
                    >
                      <template v-if="row.pdf_reconcil">
                        {{ formatQuantity(row.pdf_reconcil.pdf_opening_qty) }} &rarr; <strong>{{ formatQuantity(row.pdf_reconcil.pdf_closing_qty) }}</strong>
                        <span class="block text-[10px] text-amber-700">
                          {{ row.pdf_reconcil.match_status }}
                        </span>
                      </template>
                      <span
                        v-else
                        class="text-gray-400 font-sans italic"
                      >Belum diupload</span>
                    </td>
                    <td
                      class="py-2 px-2.5 text-center space-y-1"
                      data-label="Kontinuitas & Peringatan"
                    >
                      <span
                        v-if="row.continuity_gap_qty !== null && Math.abs(Number(row.continuity_gap_qty)) > 0.0001"
                        class="inline-block px-1.5 py-0.5 rounded bg-rose-100 text-rose-700 font-semibold text-[10px]"
                      >
                        Gap Awal vs Bulan Lalu: {{ Number(row.continuity_gap_qty) > 0 ? `+${formatQuantity(row.continuity_gap_qty)}` : formatQuantity(row.continuity_gap_qty) }}
                      </span>
                      <span
                        v-if="row.backdated_count > 0"
                        class="inline-block px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 font-semibold text-[10px]"
                      >
                        {{ row.backdated_count }} Transaksi Backdated
                      </span>
                      <span
                        v-if="(row.continuity_gap_qty === null || Math.abs(Number(row.continuity_gap_qty)) <= 0.0001) && row.backdated_count === 0"
                        class="text-gray-400"
                      >-</span>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <div class="border border-gray-200 rounded-xl overflow-hidden">
            <div class="px-3.5 py-2 bg-gray-50 border-b border-gray-200 font-bold text-gray-800">
              Riwayat Transaksi Ledger (Maks. 100 Mutasi Terbaru)
            </div>
            <div class="overflow-x-auto max-h-64">
              <table class="min-w-full divide-y divide-gray-200 text-[11px] mobile-stack-table">
                <thead class="bg-gray-50 text-gray-600 font-semibold sticky top-0">
                  <tr>
                    <th class="py-1.5 px-2.5 text-left">
                      Tgl Dokumen (occurred_at)
                    </th>
                    <th class="py-1.5 px-2.5 text-left">
                      Tgl Input (created_at)
                    </th>
                    <th class="py-1.5 px-2.5 text-left">
                      Lokasi & Kondisi
                    </th>
                    <th class="py-1.5 px-2.5 text-left">
                      Tipe & Ref
                    </th>
                    <th class="py-1.5 px-2.5 text-right">
                      Qty (Before &rarr; After)
                    </th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                  <tr v-if="!traceData.recent_movements?.length">
                    <td
                      colspan="5"
                      class="py-5 text-center text-gray-400"
                    >
                      Tidak ada riwayat mutasi di stock_movements.
                    </td>
                  </tr>
                  <tr
                    v-for="mov in traceData.recent_movements"
                    v-else
                    :key="mov.id"
                    :class="mov.is_backdated || mov.is_after_period_close ? 'bg-amber-50/40' : ''"
                  >
                    <td
                      class="py-1.5 px-2.5 whitespace-nowrap font-mono"
                      data-label="Tgl Dokumen (occurred_at)"
                    >
                      {{ formatTimestamp(mov.occurred_at) }}
                    </td>
                    <td
                      class="py-1.5 px-2.5 whitespace-nowrap font-mono"
                      data-label="Tgl Input (created_at)"
                    >
                      <div>{{ formatTimestamp(mov.created_at) }}</div>
                      <div class="flex gap-1 mt-0.5">
                        <span
                          v-if="mov.is_backdated"
                          class="px-1 rounded bg-amber-200 text-amber-900 font-sans text-[11px] font-bold"
                        >BACKDATED</span>
                        <span
                          v-if="mov.is_after_period_close"
                          class="px-1 rounded bg-rose-200 text-rose-900 font-sans text-[11px] font-bold"
                        >POST-CLOSE</span>
                      </div>
                    </td>
                    <td
                      class="py-1.5 px-2.5"
                      data-label="Lokasi & Kondisi"
                    >
                      <span>{{ mov.location_name }}</span>
                      <span
                        class="ml-1 px-1 rounded text-[11px] font-bold"
                        :class="mov.condition === 'DEFECTIVE' ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700'"
                      >{{ mov.condition }}</span>
                    </td>
                    <td
                      class="py-1.5 px-2.5 font-mono"
                      data-label="Tipe & Ref"
                    >
                      <div class="font-semibold text-gray-800">
                        {{ mov.movement_type }}
                      </div>
                      <div class="text-[10px] text-gray-500">
                        {{ mov.reference_number || '-' }}
                      </div>
                    </td>
                    <td
                      class="py-1.5 px-2.5 text-right font-mono whitespace-nowrap"
                      data-label="Qty (Before After)"
                    >
                      <span class="font-bold">{{ formatQuantity(mov.quantity) }}</span>
                      <span class="block text-[10px] text-gray-500">
                        {{ formatQuantity(mov.quantity_before) }} &rarr; {{ formatQuantity(mov.quantity_after) }}
                      </span>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </template>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, watch } from 'vue';
import { monthEndApi } from '../api/month_end_api';
import { formatQuantity, formatTimestamp } from '@/shared/utils/formatters';
import { useEscapeKey } from '@/shared/composables/useEscapeKey';

const props = defineProps({
  show: { type: Boolean, default: false },
  reconciliationId: { type: [Number, String], default: null },
  item: { type: Object, default: null },
  traceFn: { type: Function, default: null },
});

const emit = defineEmits(['close']);

useEscapeKey(() => props.show, () => emit('close'));

const loading = ref(false);
const errorMsg = ref('');
const traceData = ref(null);

watch(
  () => [props.show, props.reconciliationId, props.item?.id],
  async ([isOpen, recId, itemId]) => {
    if (!isOpen || !recId || !itemId) return;
    loading.value = true;
    errorMsg.value = '';
    traceData.value = null;
    try {
      const fetchTrace = props.traceFn || monthEndApi.traceReconciliationItem;
      const res = await fetchTrace(recId, itemId);
      traceData.value = res.data?.data || null;
    } catch (err) {
      errorMsg.value = err.response?.data?.message || 'Gagal memuat trace historis item.';
    } finally {
      loading.value = false;
    }
  }
);
</script>
