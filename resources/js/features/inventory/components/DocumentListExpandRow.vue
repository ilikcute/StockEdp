<template>
  <tr class="bg-slate-50/80">
    <td
      :colspan="colspan"
      class="px-4 py-2.5 border-t border-indigo-100"
    >
      <div class="rounded-lg border border-gray-200 bg-white overflow-hidden">
        <div class="px-3 py-1.5 bg-gray-50 border-b border-gray-200 flex flex-wrap items-center justify-between gap-2 text-[11px]">
          <div class="flex flex-wrap items-center gap-3 text-gray-600">
            <span>
              <strong class="text-gray-800">Rincian Item</strong> ({{ item.items?.length || 0 }} baris)
            </span>
            <span v-if="extraSummary">
              · {{ extraSummary }}
            </span>
            <span v-if="item.notes">
              · Catatan: <em class="text-gray-800">{{ item.notes }}</em>
            </span>
          </div>
          <router-link
            v-if="canViewDetail"
            :to="detailTo"
            class="font-semibold text-indigo-600 hover:text-indigo-800 hover:underline"
          >
            {{ detailActionLabel }}
          </router-link>
        </div>
        <slot>
          <table class="w-full text-left text-[11px] border-collapse mobile-stack-table">
            <thead class="bg-gray-50/70 text-gray-500 border-b border-gray-100">
              <tr>
                <th class="py-1 px-2.5 w-8 text-center">
                  #
                </th>
                <th class="py-1 px-2.5">
                  SKU / Produk
                </th>
                <th class="py-1 px-2.5">
                  {{ locationHeader }}
                </th>
                <th class="py-1 px-2.5 text-right">
                  Harga Satuan
                </th>
                <th class="py-1 px-2.5 text-right">
                  Kuantitas
                </th>
                <th class="py-1 px-2.5 text-right">
                  Subtotal
                </th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr
                v-for="(line, lineIdx) in (item.items || [])"
                :key="line.id"
              >
                <td
                  class="py-1 px-2.5 text-center font-mono text-gray-400"
                  data-label="No."
                >
                  {{ lineIdx + 1 }}
                </td>
                <td
                  class="py-1 px-2.5"
                  data-label="SKU / Produk"
                >
                  <span class="font-mono text-indigo-600 font-semibold mr-1.5">{{ line.product?.sku }}</span>
                  <span class="text-gray-900 font-medium">{{ line.product?.name }}</span>
                </td>
                <td
                  class="py-1 px-2.5 text-gray-600"
                  data-label=""
                >
                  {{ line.location ? `${line.location.code ? `${line.location.code} — ` : ''}${line.location.name || '-'}` : (fallbackLocationText || '-') }}
                </td>
                <td
                  class="py-1 px-2.5 text-right font-mono text-gray-700"
                  data-label="Harga Satuan"
                >
                  {{ formatRupiah(line.product?.unit_price || 0) }}
                </td>
                <td
                  class="py-1 px-2.5 text-right font-mono font-semibold text-gray-900"
                  data-label="Kuantitas"
                >
                  <div>{{ formatQuantity(line.quantity, false) }} {{ line.product?.unit?.symbol || line.product?.unit?.name || '' }}</div>
                  <div
                    v-if="line.received_quantity !== null && line.received_quantity !== undefined"
                    class="text-[10px] font-normal text-emerald-700"
                  >
                    Diterima: {{ formatQuantity(line.received_quantity, false) }}
                  </div>
                </td>
                <td
                  class="py-1 px-2.5 text-right font-mono font-semibold text-indigo-700"
                  data-label="Subtotal"
                >
                  {{ formatRupiah(line.subtotal ?? 0) }}
                </td>
              </tr>
            </tbody>
          </table>
        </slot>
      </div>
    </td>
  </tr>
</template>

<script setup>
import { formatQuantity, formatRupiah } from '@/shared/utils/formatters';

defineProps({
    item: {
        type: Object,
        required: true,
    },
    colspan: {
        type: Number,
        default: 8,
    },
    detailTo: {
        type: String,
        required: true,
    },
    canViewDetail: {
        type: Boolean,
        default: true,
    },
    extraSummary: {
        type: String,
        default: '',
    },
    locationHeader: {
        type: String,
        default: 'Lokasi Gudang',
    },
    fallbackLocationText: {
        type: String,
        default: '',
    },
    detailActionLabel: {
        type: String,
        default: 'Buka Halaman Dokumen / Post / Cetak →',
    },
});
</script>
