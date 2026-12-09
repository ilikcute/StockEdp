<template>
  <div
    v-if="show"
    role="dialog"
    aria-modal="true"
    class="fixed inset-0 z-50 flex items-end md:items-center justify-center p-0 md:p-5 bg-gray-900/60 backdrop-blur-xs"
  >
    <div class="bg-white rounded-none md:rounded-2xl shadow-2xl border border-gray-200 max-w-7xl w-full h-[100dvh] md:h-[92vh] flex flex-col overflow-hidden pb-safe">
      <!-- Header -->
      <div class="px-5 py-3.5 border-b border-gray-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 bg-indigo-50/40 shrink-0">
        <div>
          <h3 class="text-sm font-bold text-gray-900 flex items-center gap-2">
            <span>Rekonsiliasi LPP PDF BR Cabang — {{ period?.month_name }}</span>
            <span class="px-2 py-0.5 bg-indigo-100 text-indigo-700 rounded-md text-[11px] font-mono">
              {{ period?.period_key }}
            </span>
            <span
              v-if="activeReconciliation"
              class="px-2 py-0.5 rounded-full text-[11px] font-bold"
              :class="reconciliationStatusBadgeClass(activeReconciliation)"
            >
              {{ reconciliationStatusLabel(activeReconciliation) }}
            </span>
          </h3>
          <p class="text-[11px] text-gray-500 mt-0.5">
            Membandingkan LPP PDF BR Cabang terhadap agregasi seluruh lokasi (kondisi GOOD) dengan transfer internal dinetralkan.
          </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <button
            v-if="activeReconciliation"
            type="button"
            class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white shadow-xs hover:bg-emerald-700 disabled:opacity-50 cursor-pointer"
            :disabled="exportLoading"
            @click="handleExportExcel"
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
                d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"
              />
            </svg>
            <span>{{ exportLoading ? 'Menyiapkan Excel...' : 'Export Excel (3 Sheet)' }}</span>
          </button>

          <button
            type="button"
            class="text-gray-400 hover:text-gray-600 p-1 rounded-md hover:bg-gray-100 cursor-pointer"
            title="Tutup"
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
      </div>

      <!-- Upload & History Panel -->
      <div class="px-5 py-3 border-b border-gray-200 bg-gray-50/70 space-y-2.5 shrink-0 text-xs">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
          <!-- History Selector -->
          <div class="flex flex-wrap items-center gap-2">
            <label class="font-semibold text-gray-700">Riwayat Tersimpan:</label>
            <select
              v-model="selectedReconciliationId"
              class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500 w-full sm:w-auto sm:min-w-64"
              :disabled="historyLoading || historyList.length === 0"
              @change="fetchDetail(1)"
            >
              <option
                v-if="historyList.length === 0"
                value=""
              >
                Belum ada riwayat rekonsiliasi
              </option>
              <option
                v-for="rec in historyList"
                :key="rec.id"
                :value="rec.id"
              >
                #{{ rec.id }} &bull; {{ rec.source_filename }} ({{ formatTimestamp(rec.uploaded_at) }}) — {{ reconciliationStatusLabel(rec) }}
              </option>
            </select>

            <div
              v-if="activeReconciliation"
              class="text-[11px] text-gray-500 flex flex-wrap items-center gap-2"
            >
              <span v-if="activeReconciliation.pdf_branch_label">Cabang PDF: <strong>{{ activeReconciliation.pdf_branch_label }}</strong></span>
              <span v-if="activeReconciliation.pdf_period_label">&bull; Periode PDF: <strong>{{ activeReconciliation.pdf_period_label }}</strong></span>
              <span>&bull; Oleh: <strong>{{ activeReconciliation.uploaded_by?.name || 'Sistem' }}</strong></span>
            </div>
          </div>

          <!-- Upload New PDF -->
          <div
            v-if="canReconcile"
            class="flex flex-wrap items-center gap-2"
          >
            <input
              ref="fileInputRef"
              type="file"
              accept=".pdf,application/pdf"
              class="text-[11px] text-gray-600 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border file:border-indigo-200 file:text-xs file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 cursor-pointer"
              @change="handleFileSelected"
            >
            <input
              v-model="uploadNotes"
              type="text"
              placeholder="Catatan (opsional)..."
              class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500 w-full sm:w-40"
            >
            <button
              type="button"
              class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white shadow-xs hover:bg-indigo-700 disabled:opacity-50 cursor-pointer"
              :disabled="!selectedFile || uploading"
              @click="handleUploadPdf"
            >
              <span>{{ uploading ? 'Memproses PDF...' : 'Upload & Rekonsiliasi' }}</span>
            </button>
          </div>
        </div>

        <label
          v-if="showMismatchForceOption && canReconcile"
          class="inline-flex items-center gap-2 text-[11px] text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-2.5 py-1.5 cursor-pointer"
        >
          <input
            v-model="forcePeriodMismatch"
            type="checkbox"
            class="rounded border-amber-400 text-amber-600"
          >
          <span>Konfirmasi paksa bandingkan meskipun periode header pada PDF tidak sama dengan {{ period?.period_key }}.</span>
        </label>

        <!-- Stale Warning -->
        <div
          v-if="activeReconciliation?.is_stale"
          class="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-[11px] text-amber-900"
        >
          Riwayat rekonsiliasi ini berstatus <strong>STALE (Perlu Rekonsil Ulang)</strong> karena periode sempat dibuka kembali setelah PDF diunggah. Silakan unggah ulang PDF BR Cabang terbaru.
        </div>

        <!-- Inline Feedback -->
        <div
          v-if="modalFeedback"
          class="rounded-lg border px-3 py-2 text-[11px] flex items-center justify-between gap-2"
          :class="modalFeedbackType === 'success' ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-rose-50 border-rose-200 text-rose-800'"
        >
          <span>{{ modalFeedback }}</span>
          <button
            type="button"
            class="text-xs font-bold opacity-70 hover:opacity-100 cursor-pointer"
            @click="modalFeedback = ''"
          >
            &times;
          </button>
        </div>
      </div>

      <!-- Summary Cards + Filters -->
      <div
        v-if="activeReconciliation"
        class="px-5 py-3 border-b border-gray-200 bg-white space-y-2.5 shrink-0 text-xs"
      >
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5">
          <div class="rounded-xl border border-gray-200 p-2.5 bg-gray-50/50">
            <div class="text-[11px] font-semibold uppercase text-gray-500">
              Saldo Akhir: PDF vs StockEdp (GOOD)
            </div>
            <div class="mt-1 flex items-baseline justify-between gap-2">
              <span class="font-bold text-gray-900">
                {{ formatQuantity(summaryData.pdf_totals?.qty?.closing || 0) }} vs {{ formatQuantity(summaryData.stockedp_totals?.qty?.closing || 0) }}
              </span>
              <span
                class="text-[11px] font-bold"
                :class="Math.abs(Number(summaryData.diff_closing_qty || 0)) > 0.0001 ? 'text-rose-600' : 'text-emerald-600'"
              >
                Selisih: {{ formatSignedQty(summaryData.diff_closing_qty) }}
              </span>
            </div>
            <div class="text-[11px] text-gray-600 mt-0.5 flex items-center justify-between gap-2">
              <span>{{ formatRupiah(summaryData.pdf_totals?.rp?.closing || 0) }}</span>
              <span class="font-semibold">{{ formatRupiah(summaryData.stockedp_totals?.rp?.closing || 0) }}</span>
            </div>
          </div>

          <div class="rounded-xl border border-rose-200 p-2.5 bg-rose-50/40">
            <div class="text-[11px] font-semibold uppercase text-rose-700">
              Selisih Qty & Unpaired
            </div>
            <div class="mt-1 flex items-center gap-3 text-xs font-bold text-rose-800">
              <span>{{ summaryCounts.qty_diff || 0 }} Selisih Qty</span>
              <span class="text-orange-700">{{ (summaryCounts.only_in_pdf || 0) + (summaryCounts.only_in_stockedp || 0) }} Unpaired</span>
            </div>
            <div class="text-[11px] text-rose-700/80 mt-0.5">
              Hanya di PDF: {{ summaryCounts.only_in_pdf || 0 }} &bull; Hanya di StockEdp: {{ summaryCounts.only_in_stockedp || 0 }}
            </div>
          </div>

          <div class="rounded-xl border border-amber-200 p-2.5 bg-amber-50/40">
            <div class="text-[11px] font-semibold uppercase text-amber-700">
              Beda Harga Saja (Qty Match)
            </div>
            <div class="mt-1 text-sm font-bold text-amber-800">
              {{ summaryCounts.price_diff_only || 0 }} Item
            </div>
            <div class="text-[11px] text-amber-700/80 mt-0.5">
              Qty cocok 100%, selisih hanya karena moving average BR vs unit_price.
            </div>
          </div>

          <div class="rounded-xl border border-emerald-200 p-2.5 bg-emerald-50/40">
            <div class="text-[11px] font-semibold uppercase text-emerald-700">
              Cocok (Match) & Cakupan PDF
            </div>
            <div class="mt-1 text-sm font-bold text-emerald-800">
              {{ summaryCounts.match || 0 }} Item Aktif Match
            </div>
            <div class="text-[11px] text-emerald-700/80 mt-0.5">
              Total PDF: {{ summaryData.pdf_total_items || 0 }} PLU ({{ summaryData.pdf_zero_items_skipped || 0 }} PLU nol dilewati di UI).
            </div>
          </div>
        </div>

        <!-- Status Pills + Search + Price Sync -->
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-2">
          <div class="flex flex-wrap items-center gap-1.5">
            <button
              v-for="tab in statusTabs"
              :key="tab.value"
              type="button"
              class="px-2.5 py-1 rounded-lg text-[11px] font-semibold border transition-colors cursor-pointer"
              :class="activeStatusFilter === tab.value ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50'"
              @click="selectStatusFilter(tab.value)"
            >
              {{ tab.label }}
            </button>
          </div>

          <div class="flex flex-wrap items-center gap-2">
            <input
              v-model="searchTerm"
              type="text"
              placeholder="Cari PLU / SKU / Nama..."
              class="rounded-lg border border-gray-200 px-2.5 py-1 text-xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500 w-full sm:w-52"
              @input="debouncedFetchDetail"
            >

            <button
              v-if="canSyncPrices"
              type="button"
              class="inline-flex items-center gap-1.5 rounded-lg bg-amber-600 px-3 py-1 text-xs font-semibold text-white hover:bg-amber-700 disabled:opacity-40 cursor-pointer"
              :disabled="selectedItemIds.length === 0 || syncingPrices || activeReconciliation.is_stale"
              @click="handleSyncSelectedPrices"
            >
              <span>{{ syncingPrices ? 'Menyinkronkan...' : `Sinkron Harga Terpilih (${selectedItemIds.length})` }}</span>
            </button>
          </div>
        </div>
      </div>

      <!-- Comparison Table -->
      <div class="flex-1 overflow-auto p-4">
        <div
          v-if="!activeReconciliation && !historyLoading"
          class="h-full flex flex-col items-center justify-center text-center text-gray-500 text-xs py-12"
        >
          <p class="font-semibold text-gray-700">
            Belum ada data rekonsiliasi BR Cabang untuk periode {{ period?.period_key }}.
          </p>
          <p class="mt-1">
            Unggah file PDF LPP BR Cabang pada form di atas untuk memulai pembandingan otomatis.
          </p>
        </div>

        <!-- Mobile Card Ringkas + Expand (< md) -->
        <div
          v-else
          class="md:hidden space-y-2.5"
        >
          <div
            v-if="detailLoading"
            class="py-8 text-center text-xs text-gray-400"
          >
            Memuat detail item rekonsiliasi...
          </div>
          <div
            v-else-if="itemsList.length === 0"
            class="py-8 text-center text-xs text-gray-400"
          >
            Tidak ada baris yang cocok dengan filter aktif.
          </div>
          <div
            v-for="row in itemsList"
            v-else
            :key="`mbr-${row.id}`"
            class="rounded-xl border border-gray-200 bg-white p-3 space-y-2 shadow-2xs"
          >
            <div class="flex items-start gap-2.5">
              <input
                v-if="canSyncPrices"
                v-model="selectedItemIds"
                type="checkbox"
                :value="row.id"
                :disabled="!isRowPriceSyncable(row)"
                class="mt-1 shrink-0"
              >
              <button
                type="button"
                class="flex-1 min-w-0 text-left flex items-start justify-between gap-2 cursor-pointer"
                @click="toggleRowExpand(row.id)"
              >
                <div class="min-w-0">
                  <div class="text-xs font-bold text-gray-900 leading-snug">
                    {{ row.item_name }}
                  </div>
                  <div class="text-[11px] font-mono text-gray-500 mt-0.5">
                    <span v-if="row.plu">PLU: {{ row.plu }}</span>
                    <span v-if="row.sku && row.sku !== row.plu"> &bull; SKU: {{ row.sku }}</span>
                  </div>
                  <span
                    class="mt-1 inline-flex px-2 py-0.5 rounded-full text-[11px] font-bold"
                    :class="itemBadgeClass(row.match_status)"
                  >
                    {{ itemStatusLabel(row.match_status) }}
                  </span>
                </div>
                <div class="text-right shrink-0 font-mono">
                  <div
                    class="text-xs font-bold"
                    :class="Math.abs(Number(row.diff_closing_qty || 0)) > 0.0001 ? 'text-rose-600' : 'text-gray-500'"
                  >
                    {{ formatSignedQty(row.diff_closing_qty) }}
                  </div>
                  <div
                    class="text-[11px] font-semibold"
                    :class="Math.abs(Number(row.diff_closing_rp || 0)) > 1 ? 'text-amber-700' : 'text-gray-400'"
                  >
                    {{ formatSignedRupiah(row.diff_closing_rp) }}
                  </div>
                </div>
              </button>
            </div>

            <div
              v-if="expandedRowIds.has(row.id)"
              class="pt-2 border-t border-dashed border-gray-200 space-y-2 text-[11px]"
            >
              <div class="rounded-lg bg-slate-50 p-2 font-mono space-y-0.5">
                <div class="font-sans font-semibold text-gray-600">
                  PDF BR Cabang
                </div>
                <div>
                  {{ formatQuantity(row.pdf_opening_qty) }} / +{{ formatQuantity(row.pdf_in_qty) }} / -{{ formatQuantity(row.pdf_out_qty) }} / {{ formatQuantity(row.pdf_adjustment_qty) }} / <strong>{{ formatQuantity(row.pdf_closing_qty) }}</strong>
                </div>
                <div class="text-gray-500">
                  Akhir: <strong>{{ formatRupiah(row.pdf_closing_rp) }}</strong> &bull; @{{ formatRupiah(row.pdf_unit_price) }}
                </div>
              </div>
              <div class="rounded-lg bg-indigo-50/50 p-2 font-mono space-y-0.5">
                <div class="font-sans font-semibold text-indigo-700">
                  StockEdp GOOD
                </div>
                <div>
                  {{ formatQuantity(row.sys_opening_qty) }} / +{{ formatQuantity(row.sys_in_qty) }} / -{{ formatQuantity(row.sys_out_qty) }} / {{ formatQuantity(row.sys_adjustment_qty) }} / <strong>{{ formatQuantity(row.sys_closing_qty) }}</strong>
                </div>
                <div class="text-gray-600">
                  Akhir: <strong>{{ formatRupiah(row.sys_closing_rp) }}</strong> &bull; @{{ formatRupiah(row.sys_unit_price) }}
                </div>
              </div>
              <div class="flex justify-end">
                <button
                  type="button"
                  class="min-h-[36px] px-3 py-1.5 rounded-lg bg-indigo-50 text-indigo-700 font-semibold text-xs cursor-pointer"
                  @click="openTraceModal(row)"
                >
                  Trace Histori
                </button>
              </div>
            </div>
          </div>
        </div>

        <table
          v-if="activeReconciliation || historyLoading"
          class="hidden md:table min-w-full divide-y divide-gray-200 text-xs"
        >
          <thead class="bg-gray-50 text-gray-600 font-semibold sticky top-0 z-10 shadow-2xs">
            <tr>
              <th
                v-if="canSyncPrices"
                class="py-2 px-2 text-center w-8"
              >
                <input
                  type="checkbox"
                  :checked="allSelectableChecked"
                  :disabled="selectableRowIds.length === 0"
                  title="Pilih semua item yang memiliki harga PDF berbeda"
                  @change="toggleSelectAllOnPage"
                >
              </th>
              <th class="py-2 px-2.5 text-left">
                PLU / SKU & Nama
              </th>
              <th class="py-2 px-2.5 text-center">
                Status
              </th>
              <th class="py-2 px-2.5 text-right">
                PDF BR (Awal / In / Out / Adj / Akhir)
              </th>
              <th class="py-2 px-2.5 text-right">
                StockEdp GOOD (Awal / In / Out / Adj / Akhir)
              </th>
              <th class="py-2 px-2.5 text-right">
                Selisih Akhir (Qty & Rp)
              </th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100 bg-white">
            <tr v-if="detailLoading">
              <td
                :colspan="canSyncPrices ? 6 : 5"
                class="py-8 text-center text-gray-400"
              >
                Memuat detail item rekonsiliasi...
              </td>
            </tr>
            <BaseTableEmpty
              v-else-if="itemsList.length === 0"
              :colspan="canSyncPrices ? 6 : 5"
              message="Tidak ada baris yang cocok dengan filter aktif."
            />
            <tr
              v-for="row in itemsList"
              v-else
              :key="row.id"
              class="hover:bg-gray-50/80"
            >
              <td
                v-if="canSyncPrices"
                class="py-2 px-2 text-center align-top"
              >
                <input
                  v-model="selectedItemIds"
                  type="checkbox"
                  :value="row.id"
                  :disabled="!isRowPriceSyncable(row)"
                >
              </td>

              <td class="py-2 px-2.5 align-top">
                <div class="font-semibold text-gray-900">
                  {{ row.item_name }}
                </div>
                <div class="text-[11px] font-mono text-gray-500 mt-0.5 flex flex-wrap items-center gap-1.5">
                  <span v-if="row.plu">PLU: {{ row.plu }}</span>
                  <span v-if="row.sku && row.sku !== row.plu">SKU: {{ row.sku }}</span>
                  <span
                    v-if="!row.product_exists_in_master"
                    class="px-1.5 py-0.5 rounded bg-rose-100 text-rose-700 font-sans text-[11px] font-semibold"
                  >
                    Belum di Master
                  </span>
                  <span
                    v-if="row.price_synced_at"
                    class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-700 font-sans text-[11px] font-semibold"
                  >
                    Harga Disinkron
                  </span>
                </div>
              </td>

              <td class="py-2 px-2.5 text-center align-top whitespace-nowrap">
                <div class="inline-flex flex-col items-center gap-1">
                  <span
                    class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-bold"
                    :class="itemBadgeClass(row.match_status)"
                  >
                    {{ itemStatusLabel(row.match_status) }}
                  </span>
                  <button
                    type="button"
                    class="text-[11px] font-semibold text-indigo-600 hover:text-indigo-800 hover:underline cursor-pointer"
                    @click="openTraceModal(row)"
                  >
                    Trace Histori
                  </button>
                </div>
              </td>

              <td class="py-2 px-2.5 text-right align-top font-mono">
                <div class="text-gray-800">
                  {{ formatQuantity(row.pdf_opening_qty) }} /
                  <span class="text-emerald-700">+{{ formatQuantity(row.pdf_in_qty) }}</span> /
                  <span class="text-rose-700">-{{ formatQuantity(row.pdf_out_qty) }}</span> /
                  {{ formatQuantity(row.pdf_adjustment_qty) }} /
                  <strong class="text-gray-950">{{ formatQuantity(row.pdf_closing_qty) }}</strong>
                </div>
                <div class="text-[11px] text-gray-500 mt-0.5">
                  Akhir: <strong>{{ formatRupiah(row.pdf_closing_rp) }}</strong> &bull; Avg @{{ formatRupiah(row.pdf_unit_price) }}
                </div>
              </td>

              <td class="py-2 px-2.5 text-right align-top font-mono">
                <div class="text-gray-800">
                  {{ formatQuantity(row.sys_opening_qty) }} /
                  <span class="text-emerald-700">+{{ formatQuantity(row.sys_in_qty) }}</span> /
                  <span class="text-rose-700">-{{ formatQuantity(row.sys_out_qty) }}</span> /
                  {{ formatQuantity(row.sys_adjustment_qty) }} /
                  <strong class="text-gray-950">{{ formatQuantity(row.sys_closing_qty) }}</strong>
                </div>
                <div class="text-[11px] text-gray-500 mt-0.5">
                  Akhir: <strong>{{ formatRupiah(row.sys_closing_rp) }}</strong> &bull; Master @{{ formatRupiah(row.sys_unit_price) }}
                </div>
              </td>

              <td class="py-2 px-2.5 text-right align-top font-mono whitespace-nowrap">
                <div
                  class="font-bold"
                  :class="Math.abs(Number(row.diff_closing_qty || 0)) > 0.0001 ? 'text-rose-600' : 'text-gray-500'"
                >
                  Qty: {{ formatSignedQty(row.diff_closing_qty) }}
                </div>
                <div
                  class="text-[11px] font-semibold mt-0.5"
                  :class="Math.abs(Number(row.diff_closing_rp || 0)) > 1 ? 'text-amber-700' : 'text-gray-400'"
                >
                  Rp: {{ formatSignedRupiah(row.diff_closing_rp) }}
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Pagination Footer -->
      <div
        v-if="activeReconciliation"
        class="px-5 py-2.5 border-t border-gray-200 bg-gray-50 flex items-center justify-between text-xs shrink-0"
      >
        <div class="text-[11px] text-gray-500">
          Halaman {{ pagination.current_page }} dari {{ pagination.last_page }} (Total {{ pagination.total }} item)
        </div>
        <div class="flex items-center gap-1.5">
          <button
            type="button"
            class="px-2.5 py-1 rounded-md border border-gray-200 bg-white text-gray-700 hover:bg-gray-100 disabled:opacity-40 cursor-pointer"
            :disabled="pagination.current_page <= 1"
            @click="fetchDetail(pagination.current_page - 1)"
          >
            &lsaquo; Sebelumnya
          </button>
          <button
            type="button"
            class="px-2.5 py-1 rounded-md border border-gray-200 bg-white text-gray-700 hover:bg-gray-100 disabled:opacity-40 cursor-pointer"
            :disabled="pagination.current_page >= pagination.last_page"
            @click="fetchDetail(pagination.current_page + 1)"
          >
            Selanjutnya &rsaquo;
          </button>
        </div>
      </div>
    </div>

    <BrItemTraceModal
      :show="showTraceModal"
      :reconciliation-id="selectedReconciliationId"
      :item="traceTargetItem"
      @close="showTraceModal = false"
    />
  </div>
</template>

<script setup>
import { ref, computed, watch } from 'vue';
import { monthEndApi } from '../api/month_end_api';
import { formatRupiah, formatQuantity, formatTimestamp } from '@/shared/utils/formatters';
import BaseTableEmpty from '@/shared/components/BaseTableEmpty.vue';
import { useEscapeKey } from '@/shared/composables/useEscapeKey';
import BrItemTraceModal from './BrItemTraceModal.vue';
import {
  extractCsvFilename,
  downloadCsvBlob,
  normalizeCsvExportError,
  validateCsvExportResponse,
} from '@/features/reporting/utils/reportCsvDownload';
import {
  RECONCILIATION_STATUS_TABS as statusTabs,
  reconciliationStatusLabel,
  reconciliationStatusBadgeClass,
  itemStatusLabel,
  itemBadgeClass,
  isRowPriceSyncable as checkRowPriceSyncable,
  formatSignedQty,
  formatSignedRupiah,
} from '../utils/reconciliation_formatters';

const props = defineProps({
  show: { type: Boolean, default: false },
  period: { type: Object, default: null },
  canReconcile: { type: Boolean, default: false },
});

const emit = defineEmits(['close', 'reconciled']);

const historyLoading = ref(false);
const detailLoading = ref(false);
const uploading = ref(false);
const exportLoading = ref(false);
const syncingPrices = ref(false);

useEscapeKey(() => props.show, () => {
  if (!uploading.value && !syncingPrices.value) emit('close');
});

const historyList = ref([]);
const selectedReconciliationId = ref('');
const activeReconciliation = ref(null);
const canSyncPrices = ref(false);
const itemsList = ref([]);
const pagination = ref({ current_page: 1, per_page: 50, total: 0, last_page: 1 });

const activeStatusFilter = ref('ALL');
const searchTerm = ref('');
const selectedItemIds = ref([]);

const fileInputRef = ref(null);
const selectedFile = ref(null);
const uploadNotes = ref('');
const forcePeriodMismatch = ref(false);
const showMismatchForceOption = ref(false);

const modalFeedback = ref('');
const modalFeedbackType = ref('success');
const showTraceModal = ref(false);
const traceTargetItem = ref(null);
const expandedRowIds = ref(new Set());

function toggleRowExpand(id) {
  const next = new Set(expandedRowIds.value);
  if (next.has(id)) next.delete(id);
  else next.add(id);
  expandedRowIds.value = next;
}

const summaryData = computed(() => activeReconciliation.value?.summary || {});
const summaryCounts = computed(() => summaryData.value?.counts || {});

const selectableRowIds = computed(() =>
  itemsList.value.filter(isRowPriceSyncable).map((r) => r.id)
);

const allSelectableChecked = computed(() => {
  if (selectableRowIds.value.length === 0) return false;
  return selectableRowIds.value.every((id) => selectedItemIds.value.includes(id));
});

watch(
  () => [props.show, props.period?.id],
  ([isOpen, periodId]) => {
    if (isOpen && periodId) {
      resetModalState();
      loadHistory(periodId);
    }
  }
);

function resetModalState() {
  historyList.value = [];
  selectedReconciliationId.value = '';
  activeReconciliation.value = null;
  itemsList.value = [];
  selectedItemIds.value = [];
  activeStatusFilter.value = 'ALL';
  searchTerm.value = '';
  selectedFile.value = null;
  uploadNotes.value = '';
  forcePeriodMismatch.value = false;
  showMismatchForceOption.value = false;
  modalFeedback.value = '';
  if (fileInputRef.value) {
    fileInputRef.value.value = '';
  }
}

async function loadHistory(periodId) {
  historyLoading.value = true;
  try {
    const res = await monthEndApi.getReconciliations(periodId);
    if (res.data?.success) {
      historyList.value = res.data.data?.reconciliations || [];
      if (historyList.value.length > 0) {
        selectedReconciliationId.value = historyList.value[0].id;
        await fetchDetail(1);
      }
    }
  } catch (err) {
    setModalFeedback(err.response?.data?.message || 'Gagal memuat riwayat rekonsiliasi.', 'error');
  } finally {
    historyLoading.value = false;
  }
}

async function fetchDetail(page = 1) {
  if (!selectedReconciliationId.value) return;
  detailLoading.value = true;
  selectedItemIds.value = [];
  try {
    const params = {
      page,
      per_page: pagination.value.per_page,
      search: searchTerm.value || undefined,
    };
    if (activeStatusFilter.value === 'DISCREPANCY') {
      params.only_discrepancies = 1;
    } else if (activeStatusFilter.value !== 'ALL') {
      params.match_status = activeStatusFilter.value;
    }

    const res = await monthEndApi.getReconciliationDetail(selectedReconciliationId.value, params);
    if (res.data?.success) {
      const payload = res.data.data || {};
      activeReconciliation.value = payload.reconciliation || null;
      canSyncPrices.value = Boolean(payload.can_sync_prices);
      itemsList.value = payload.items || [];
      pagination.value = payload.pagination || { current_page: 1, per_page: 50, total: 0, last_page: 1 };
    }
  } catch (err) {
    setModalFeedback(err.response?.data?.message || 'Gagal memuat detail item rekonsiliasi.', 'error');
  } finally {
    detailLoading.value = false;
  }
}

function handleFileSelected(event) {
  const file = event.target?.files?.[0] || null;
  selectedFile.value = file;
  showMismatchForceOption.value = false;
  forcePeriodMismatch.value = false;
}

async function handleUploadPdf() {
  if (!props.period?.id || !selectedFile.value || uploading.value) return;
  uploading.value = true;
  modalFeedback.value = '';

  try {
    const formData = new FormData();
    formData.append('pdf_file', selectedFile.value);
    if (forcePeriodMismatch.value) {
      formData.append('force_period_mismatch', '1');
    }
    if (uploadNotes.value.trim()) {
      formData.append('notes', uploadNotes.value.trim());
    }

    const res = await monthEndApi.reconcilePdf(props.period.id, formData);
    if (res.data?.success) {
      const created = res.data.data;
      setModalFeedback(res.data.message || 'Rekonsiliasi PDF BR Cabang berhasil disimpan.', 'success');
      selectedFile.value = null;
      uploadNotes.value = '';
      showMismatchForceOption.value = false;
      forcePeriodMismatch.value = false;
      if (fileInputRef.value) fileInputRef.value.value = '';

      await loadHistory(props.period.id);
      if (created?.id) {
        selectedReconciliationId.value = created.id;
        await fetchDetail(1);
      }
      emit('reconciled');
    }
  } catch (err) {
    const respData = err.response?.data;
    if (respData?.errors?.period_mismatch) {
      showMismatchForceOption.value = true;
    }
    setModalFeedback(respData?.message || 'Gagal memproses file PDF BR Cabang.', 'error');
  } finally {
    uploading.value = false;
  }
}

async function handleExportExcel() {
  if (!selectedReconciliationId.value || exportLoading.value) return;
  exportLoading.value = true;
  try {
    const response = await monthEndApi.exportReconciliation(selectedReconciliationId.value);
    const validation = validateCsvExportResponse(response);
    if (!validation.valid) {
      setModalFeedback(validation.message, 'error');
      return;
    }

    const disposition = response.headers?.['content-disposition'] || response.headers?.['Content-Disposition'];
    const fallback = `rekonsiliasi-br-cabang-${props.period?.period_key || selectedReconciliationId.value}.xlsx`;
    const filename = extractCsvFilename(disposition, fallback);
    downloadCsvBlob(response.data, filename);
    setModalFeedback(`File ${filename} berhasil diunduh.`, 'success');
  } catch (err) {
    const normalized = await normalizeCsvExportError(err);
    setModalFeedback(normalized.message || 'Gagal mengekspor Excel rekonsiliasi.', 'error');
  } finally {
    exportLoading.value = false;
  }
}

async function handleSyncSelectedPrices() {
  if (!selectedReconciliationId.value || selectedItemIds.value.length === 0 || syncingPrices.value) return;
  syncingPrices.value = true;
  try {
    const res = await monthEndApi.syncReconciliationPrices(selectedReconciliationId.value, selectedItemIds.value);
    if (res.data?.success) {
      setModalFeedback(res.data.message || 'Harga satuan produk berhasil disinkronkan.', 'success');
      await fetchDetail(pagination.value.current_page);
    }
  } catch (err) {
    setModalFeedback(err.response?.data?.message || 'Gagal menyinkronkan harga produk.', 'error');
  } finally {
    syncingPrices.value = false;
  }
}

function selectStatusFilter(val) {
  activeStatusFilter.value = val;
  fetchDetail(1);
}

let searchTimer = null;
function debouncedFetchDetail() {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => {
    fetchDetail(1);
  }, 300);
}

function isRowPriceSyncable(row) {
  return checkRowPriceSyncable(row, { isStale: Boolean(activeReconciliation.value?.is_stale) });
}

function toggleSelectAllOnPage(e) {
  if (e.target?.checked) {
    selectedItemIds.value = [...selectableRowIds.value];
  } else {
    selectedItemIds.value = [];
  }
}

function openTraceModal(row) {
  traceTargetItem.value = row;
  showTraceModal.value = true;
}

function setModalFeedback(message, type = 'success') {
  modalFeedback.value = message;
  modalFeedbackType.value = type;
}
</script>
