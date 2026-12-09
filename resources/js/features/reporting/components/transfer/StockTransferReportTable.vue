<template>
  <div class="overflow-x-auto shadow-2xs border border-gray-200 rounded-xl bg-white custom-scrollbar">
    <table class="w-full text-left text-xs border-collapse mobile-stack-table">
      <thead class="sticky top-0 bg-gray-50/95 backdrop-blur-xs z-10">
        <tr class="text-gray-600 font-semibold border-b border-gray-200 text-[11px]">
          <th
            scope="col"
            class="py-1.5 px-1.5 w-8 text-center whitespace-nowrap"
          >
            No.
          </th>
          <th
            scope="col"
            class="py-1.5 px-2 whitespace-nowrap"
          >
            No. Transfer
          </th>
          <th
            scope="col"
            class="py-1.5 px-2 whitespace-nowrap"
          >
            Tgl Dokumen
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
            Asal → Tujuan
          </th>
          <th
            scope="col"
            class="py-1.5 px-2 whitespace-nowrap"
          >
            Produk
          </th>
          <th
            scope="col"
            class="py-1.5 px-2 text-right whitespace-nowrap"
          >
            Harga Satuan
          </th>
          <th
            scope="col"
            class="py-1.5 px-2 text-right whitespace-nowrap"
          >
            Quantity
          </th>
          <th
            scope="col"
            class="py-1.5 px-2 text-right whitespace-nowrap"
          >
            Nilai Transfer
          </th>
          <th
            scope="col"
            class="py-1.5 px-2 whitespace-nowrap"
          >
            Pengiriman
          </th>
          <th
            scope="col"
            class="py-1.5 px-2 whitespace-nowrap"
          >
            Penerimaan
          </th>
          <th
            scope="col"
            class="py-1.5 px-2 whitespace-nowrap"
          >
            Durasi Transit
          </th>
        </tr>
      </thead>
      <tbody class="divide-y divide-gray-100 bg-white">
        <BaseTableEmpty
          v-if="items.length === 0"
          :colspan="12"
          message="Tidak ada data transfer stok"
          hint="Silakan sesuaikan parameter filter atau periode laporan."
        />
        <tr
          v-for="(item, index) in items"
          v-else
          :key="item.item_id"
          class="hover:bg-gray-50/80 transition-colors"
        >
          <td
            class="py-1.5 px-1.5 text-center text-gray-400 font-mono text-[11px] whitespace-nowrap"
            data-label="No."
          >
            {{ rowNumber(pagination, index) }}
          </td>
          <td
            class="py-1.5 px-2 text-[11px] font-mono font-medium text-indigo-600 whitespace-nowrap"
            data-label="No. Transfer"
          >
            {{ item.transfer_number }}
          </td>
          <td
            class="py-1.5 px-2 text-[11px] text-gray-600 whitespace-nowrap"
            data-label="Tgl Dokumen"
          >
            {{ item.document_date }}
          </td>
          <td
            class="py-1.5 px-2 text-[11px] whitespace-nowrap"
            data-label="Status"
          >
            <span
              class="px-1.5 py-0.5 rounded text-[11px] font-bold uppercase tracking-wider inline-flex items-center"
              :class="{
                'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-600/20': item.status === 'RECEIVED',
                'bg-rose-50 text-rose-700 ring-1 ring-rose-600/20': item.status === 'DISCREPANCY',
                'bg-amber-50 text-amber-700 ring-1 ring-amber-600/20': item.status !== 'RECEIVED' && item.status !== 'DISCREPANCY'
              }"
            >
              {{ getTransferStatusLabel(item.status) }}
            </span>
            <span
              v-if="item.is_in_transit"
              class="ml-1 px-1.5 py-0.5 rounded text-[11px] font-bold uppercase tracking-wider inline-flex items-center bg-blue-50 text-blue-700 ring-1 ring-blue-600/20"
            >
              In-Transit
            </span>
          </td>
          <td
            class="py-1.5 px-2 text-[11px] text-gray-900 whitespace-nowrap"
            data-label="Asal → Tujuan"
          >
            <div>{{ item.origin_location?.name }}</div>
            <div class="text-[10px] text-gray-400">
              → {{ item.destination_location?.name }}
            </div>
          </td>
          <td
            class="py-1.5 px-2 text-[11px] whitespace-nowrap"
            data-label="Produk"
          >
            <div class="font-medium text-gray-900">
              {{ item.product?.name }}
            </div>
            <div class="text-[10px] text-gray-400 font-mono">
              SKU: {{ item.product?.sku }}
            </div>
          </td>
          <td
            class="py-1.5 px-2 text-[11px] font-mono text-right text-gray-700 whitespace-nowrap"
            data-label="Harga Satuan"
          >
            {{ formatRupiah(item.product?.unit_price) }}
          </td>
          <td
            class="py-1.5 px-2 text-[11px] font-mono text-right text-gray-900 font-semibold whitespace-nowrap"
            data-label="Quantity"
          >
            {{ formatQuantity(item.quantity, false) }}
          </td>
          <td
            class="py-1.5 px-2 text-[11px] font-mono text-right text-indigo-700 font-semibold whitespace-nowrap"
            data-label="Nilai Transfer"
          >
            {{ formatRupiah(item.total_amount) }}
          </td>
          <td
            class="py-1.5 px-2 text-[11px] text-gray-600 whitespace-nowrap"
            data-label="Pengiriman"
          >
            <div>{{ item.sent_at || '-' }}</div>
            <div class="text-[10px] text-gray-400">
              {{ item.sent_by?.name || '-' }}
            </div>
          </td>
          <td
            class="py-1.5 px-2 text-[11px] text-gray-600 whitespace-nowrap"
            data-label="Penerimaan"
          >
            <div>{{ item.received_at || '-' }}</div>
            <div class="text-[10px] text-gray-400">
              {{ item.received_by?.name || '-' }}
            </div>
          </td>
          <td
            class="py-1.5 px-2 text-[11px] text-gray-500 whitespace-nowrap"
            data-label="Durasi Transit"
          >
            {{ formatTransitDuration(item.transit_duration_seconds) }}
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<script setup>
import { formatTransitDuration, getTransferStatusLabel } from '../../utils/reportHelpers';
import { formatRupiah, formatQuantity, rowNumber } from '@/shared/utils/formatters.js';
import BaseTableEmpty from '@/shared/components/BaseTableEmpty.vue';

defineProps({
  items: { type: Array, required: true },
  pagination: { type: Object, default: null },
});
</script>
