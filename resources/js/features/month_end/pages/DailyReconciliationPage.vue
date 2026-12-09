<template>
  <div class="space-y-3">
    <BaseHubTabs :tabs="hubTabs" />

    <!-- Header & Primary Filter Toolbar -->
    <div class="bg-white rounded-xl border border-gray-200 px-4 py-3 shadow-2xs space-y-3">
      <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div>
          <h1 class="text-base font-bold text-gray-900 leading-tight flex items-center gap-2">
            <svg
              class="w-4 h-4 text-amber-600 shrink-0"
              fill="none"
              stroke="currentColor"
              viewBox="0 0 24 24"
            >
              <path
                stroke-linecap="round"
                stroke-linejoin="round"
                stroke-width="2"
                d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"
              />
            </svg>
            <span>Rekonsiliasi Harian &amp; LPP Sementara</span>
          </h1>
          <p class="text-[11px] text-gray-500 mt-0.5">
            Agregasi kondisi BAIK (GOOD) lintas seluruh lokasi per SKU s/d tanggal cut-off untuk rekonsiliasi harian melawan PDF BR Cabang.
          </p>
        </div>

        <!-- Mode Switcher Tabs -->
        <div class="inline-flex rounded-xl bg-gray-100 p-1 self-start lg:self-auto">
          <button
            type="button"
            class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer"
            :class="activeTab === 'lpp' ? 'bg-white text-indigo-700 shadow-2xs' : 'text-gray-600 hover:text-gray-900'"
            @click="activeTab = 'lpp'"
          >
            LPP Sementara s/d Tanggal
          </button>
          <button
            type="button"
            class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer flex items-center gap-1.5"
            :class="activeTab === 'reconcile' ? 'bg-white text-indigo-700 shadow-2xs' : 'text-gray-600 hover:text-gray-900'"
            @click="activeTab = 'reconcile'"
          >
            <span>Bandingkan PDF BR Cabang</span>
            <span
              v-if="historyList.length > 0"
              class="px-1.5 py-0.2 rounded-full text-[11px] font-bold bg-indigo-100 text-indigo-700"
            >
              {{ historyList.length }}
            </span>
          </button>
        </div>
      </div>

      <!-- Date Range & Category Filter Row -->
      <div class="pt-2.5 border-t border-gray-100 flex flex-wrap items-end gap-3 text-xs">
        <div>
          <label
            for="daily-start-date"
            class="block text-[11px] font-semibold uppercase text-gray-500 mb-1"
          >
            Tanggal Awal
          </label>
          <input
            id="daily-start-date"
            v-model="filters.start_date"
            type="date"
            class="rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs font-mono focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
          >
        </div>

        <div>
          <label
            for="daily-cutoff-date"
            class="block text-[11px] font-semibold uppercase text-gray-500 mb-1"
          >
            Tanggal Cut-Off (s/d)
          </label>
          <input
            id="daily-cutoff-date"
            v-model="filters.cutoff_date"
            type="date"
            class="rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs font-mono focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
          >
        </div>

        <div class="min-w-56">
          <label
            for="daily-category-id"
            class="block text-[11px] font-semibold uppercase text-gray-500 mb-1"
          >
            Kategori Produk
          </label>
          <select
            id="daily-category-id"
            v-model="filters.category_id"
            class="w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
          >
            <option value="">
              Semua Kategori
            </option>
            <option
              v-for="cat in categories"
              :key="cat.id"
              :value="String(cat.id)"
            >
              {{ cat.name }}
            </option>
          </select>
        </div>

        <button
          type="button"
          class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white shadow-2xs hover:bg-indigo-700 disabled:opacity-50 cursor-pointer"
          :disabled="lppLoading"
          @click="loadProvisionalLpp"
        >
          <span>{{ lppLoading ? 'Menghitung...' : 'Terapkan Filter LPP' }}</span>
        </button>

        <div
          v-if="lppMeta?.opening_source"
          class="ml-auto text-[11px] text-gray-500 bg-slate-50 border border-slate-200 rounded-lg px-2.5 py-1"
        >
          Sumber Saldo Awal:
          <strong class="text-gray-800">
            {{ lppMeta.opening_source === 'CLOSED_PREVIOUS_MONTH' ? `Snapshot CLOSED (${lppMeta.opening_period_key})` : 'Rollback Saldo Live' }}
          </strong>
        </div>
      </div>

      <!-- Inline Feedback Banner -->
      <div
        v-if="feedbackMsg"
        class="rounded-lg border px-3 py-2 text-xs flex items-center justify-between gap-2"
        :class="feedbackType === 'success' ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-rose-50 border-rose-200 text-rose-800'"
      >
        <span>{{ feedbackMsg }}</span>
        <button
          type="button"
          class="text-xs font-bold opacity-70 hover:opacity-100 cursor-pointer"
          @click="feedbackMsg = ''"
        >
          &times;
        </button>
      </div>
    </div>

    <!-- TAB 1: LPP SEMENTARA S/D TANGGAL -->
    <template v-if="activeTab === 'lpp'">
      <!-- Summary KPI Cards -->
      <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5">
        <div class="bg-white rounded-xl border border-gray-200 p-3 shadow-2xs">
          <div class="text-[11px] font-semibold uppercase text-gray-500">
            Cakupan SKU &amp; Kategori
          </div>
          <div class="mt-1 text-base font-bold text-gray-900 font-mono">
            {{ formatQuantity(lppSummary.total_skus || 0) }} SKU
          </div>
          <div class="text-[11px] text-gray-500 truncate mt-0.5">
            {{ lppMeta?.category_name || 'Semua Kategori' }} &bull; GOOD
          </div>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 p-3 shadow-2xs">
          <div class="text-[11px] font-semibold uppercase text-gray-500">
            Saldo Awal &rarr; Akhir s/d Tgl
          </div>
          <div class="mt-1 text-base font-bold text-indigo-700 font-mono">
            {{ formatQuantity(lppSummary.qty?.opening || 0) }} &rarr; {{ formatQuantity(lppSummary.qty?.closing || 0) }}
          </div>
          <div class="text-[11px] text-gray-500 mt-0.5 font-mono">
            Live GOOD saat ini: {{ formatQuantity(lppSummary.qty?.live_good || 0) }}
          </div>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 p-3 shadow-2xs">
          <div class="text-[11px] font-semibold uppercase text-gray-500">
            Mutasi Rentang Tanggal
          </div>
          <div class="mt-1 text-sm font-bold font-mono flex flex-wrap gap-2">
            <span class="text-emerald-700">+{{ formatQuantity(lppSummary.qty?.in || 0) }}</span>
            <span class="text-rose-700">-{{ formatQuantity(lppSummary.qty?.out || 0) }}</span>
            <span class="text-gray-700">Adj: {{ formatQuantity(lppSummary.qty?.adj || 0) }}</span>
          </div>
          <div class="text-[11px] text-gray-500 mt-0.5">
            Transfer internal dinetralkan
          </div>
        </div>

        <div class="bg-white rounded-xl border border-emerald-200 bg-emerald-50/30 p-3 shadow-2xs">
          <div class="text-[11px] font-semibold uppercase text-emerald-700">
            Total Valuasi Akhir (GOOD)
          </div>
          <div class="mt-1 text-base font-bold text-emerald-800 font-mono">
            {{ formatRupiah(lppSummary.rp?.closing || 0) }}
          </div>
          <div class="text-[11px] text-emerald-700/80 mt-0.5">
            Periode {{ lppMeta?.start_date || filters.start_date }} s/d {{ lppMeta?.cutoff_date || filters.cutoff_date }}
          </div>
        </div>
      </div>

      <!-- LPP Table Toolbar -->
      <div class="bg-white rounded-xl border border-gray-200 shadow-2xs overflow-hidden">
        <div class="px-4 py-2.5 border-b border-gray-200 bg-gray-50/70 flex flex-wrap items-center justify-between gap-2 text-xs">
          <div class="flex flex-wrap items-center gap-3">
            <input
              v-model="lppSearch"
              type="text"
              placeholder="Cari SKU / Barcode / Nama produk..."
              class="rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs w-full sm:w-60 focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
              @input="debouncedLoadLpp"
            >
            <label class="inline-flex items-center gap-1.5 text-[11px] text-gray-700 cursor-pointer select-none">
              <input
                v-model="onlyNonZeroLpp"
                type="checkbox"
                class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
                @change="loadProvisionalLpp"
              >
              <span>Sembunyikan item 0 tanpa mutasi</span>
            </label>
          </div>

          <div class="flex items-center gap-2">
            <button
              type="button"
              class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-semibold text-gray-700 shadow-2xs hover:bg-gray-50 disabled:opacity-50 cursor-pointer"
              :disabled="lppLoading || lppRows.length === 0"
              @click="handlePrintProvisionalLpp"
            >
              <span>Cetak / PDF</span>
            </button>
            <button
              type="button"
              class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white shadow-xs hover:bg-emerald-700 disabled:opacity-50 cursor-pointer"
              :disabled="lppExporting || lppLoading"
              @click="handleExportProvisionalLpp"
            >
              <span>{{ lppExporting ? 'Mengekspor...' : 'Export Excel (.xlsx)' }}</span>
            </button>
          </div>
        </div>

        <!-- Mobile Card Ringkas + Expand LPP Sementara (< md) -->
        <div class="md:hidden divide-y divide-gray-100">
          <div
            v-if="lppLoading"
            class="py-10 text-center text-xs text-gray-400"
          >
            Menghitung LPP Sementara s/d tanggal cut-off...
          </div>
          <div
            v-else-if="lppRows.length === 0"
            class="py-10 px-4 text-center text-xs text-gray-400"
          >
            Tidak ada data LPP Sementara pada filter dan rentang tanggal ini.
          </div>
          <div
            v-for="row in lppRows"
            v-else
            :key="`mlpp-${row.product_id}`"
            class="p-3.5 bg-white"
          >
            <button
              type="button"
              class="w-full text-left flex items-start justify-between gap-2 cursor-pointer"
              @click="toggleLppExpand(row.product_id)"
            >
              <div class="min-w-0">
                <div class="text-xs font-bold text-gray-900 leading-snug">
                  {{ row.name }}
                </div>
                <div class="text-[11px] font-mono text-gray-500 mt-0.5">
                  SKU: {{ row.sku }} &bull; {{ row.category_name }}
                </div>
              </div>
              <div class="text-right shrink-0">
                <div class="text-xs font-mono font-bold text-indigo-700">
                  {{ formatQuantity(row.closing_qty) }} <span class="text-[11px] font-normal text-gray-500">{{ row.unit_label || 'unit' }}</span>
                </div>
                <div class="text-[11px] font-mono font-semibold text-emerald-700">
                  {{ formatRupiah(row.closing_rp) }}
                </div>
              </div>
            </button>
            <div
              v-if="expandedLppIds.has(row.product_id)"
              class="mt-2.5 pt-2.5 border-t border-dashed border-gray-200 grid grid-cols-2 gap-2 text-[11px]"
            >
              <div class="flex justify-between gap-1">
                <span class="text-gray-500">Awal:</span>
                <span class="font-mono font-semibold text-gray-800">{{ formatQuantity(row.opening_qty) }}</span>
              </div>
              <div class="flex justify-between gap-1">
                <span class="text-gray-500">Masuk:</span>
                <span class="font-mono font-semibold text-emerald-700">+{{ formatQuantity(row.in_qty) }}</span>
              </div>
              <div class="flex justify-between gap-1">
                <span class="text-gray-500">Keluar:</span>
                <span class="font-mono font-semibold text-rose-700">-{{ formatQuantity(row.out_qty) }}</span>
              </div>
              <div class="flex justify-between gap-1">
                <span class="text-gray-500">Adjust:</span>
                <span class="font-mono font-semibold text-gray-800">{{ formatSignedQty(row.adjustment_qty) }}</span>
              </div>
              <div class="flex justify-between gap-1">
                <span class="text-gray-500">Live GOOD:</span>
                <span class="font-mono font-semibold text-gray-800">{{ formatQuantity(row.live_good_qty) }}</span>
              </div>
              <div class="flex justify-between gap-1">
                <span class="text-gray-500">Harga:</span>
                <span class="font-mono font-semibold text-gray-800">{{ formatRupiah(row.unit_price) }}</span>
              </div>
            </div>
          </div>
        </div>

        <div class="hidden md:block overflow-x-auto custom-scrollbar">
          <table class="min-w-full divide-y divide-gray-200 text-xs">
            <thead class="bg-gray-50 text-gray-600 font-semibold text-[11px]">
              <tr>
                <th class="py-2 px-2 text-center w-10">
                  No.
                </th>
                <th class="py-2 px-3 text-left">
                  SKU &amp; Nama Produk
                </th>
                <th class="py-2 px-2.5 text-left">
                  Kategori
                </th>
                <th class="py-2 px-2.5 text-right">
                  Awal
                </th>
                <th class="py-2 px-2.5 text-right">
                  Masuk
                </th>
                <th class="py-2 px-2.5 text-right">
                  Keluar
                </th>
                <th class="py-2 px-2.5 text-right">
                  Adjust
                </th>
                <th class="py-2 px-2.5 text-right">
                  Akhir s/d Tgl
                </th>
                <th class="py-2 px-2.5 text-right">
                  Live GOOD
                </th>
                <th class="py-2 px-2.5 text-right">
                  Harga Satuan
                </th>
                <th class="py-2 px-3 text-right">
                  Nilai Akhir (Rp)
                </th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 bg-white">
              <tr v-if="lppLoading">
                <td
                  colspan="11"
                  class="py-10 text-center text-gray-400"
                >
                  Menghitung LPP Sementara s/d tanggal cut-off...
                </td>
              </tr>
              <BaseTableEmpty
                v-else-if="lppRows.length === 0"
                :colspan="11"
                message="Tidak ada data LPP Sementara pada filter dan rentang tanggal ini."
              />
              <tr
                v-for="(row, idx) in lppRows"
                v-else
                :key="row.product_id"
                class="hover:bg-gray-50/80"
              >
                <td class="py-2 px-2 text-center text-gray-400 font-mono text-[11px]">
                  {{ idx + 1 }}
                </td>
                <td class="py-2 px-3">
                  <div class="font-medium text-gray-900">
                    {{ row.name }}
                  </div>
                  <div class="text-[11px] text-gray-500 font-mono">
                    SKU: {{ row.sku }}
                    <span v-if="row.unit_label">&bull; {{ row.unit_label }}</span>
                  </div>
                </td>
                <td class="py-2 px-2.5 text-[11px] text-gray-600 whitespace-nowrap">
                  {{ row.category_name }}
                </td>
                <td class="py-2 px-2.5 text-right font-mono text-gray-700 whitespace-nowrap">
                  {{ formatQuantity(row.opening_qty) }}
                </td>
                <td class="py-2 px-2.5 text-right font-mono text-emerald-700 whitespace-nowrap">
                  +{{ formatQuantity(row.in_qty) }}
                </td>
                <td class="py-2 px-2.5 text-right font-mono text-rose-700 whitespace-nowrap">
                  -{{ formatQuantity(row.out_qty) }}
                </td>
                <td class="py-2 px-2.5 text-right font-mono text-gray-700 whitespace-nowrap">
                  {{ formatSignedQty(row.adjustment_qty) }}
                </td>
                <td class="py-2 px-2.5 text-right font-mono font-bold text-indigo-700 whitespace-nowrap">
                  {{ formatQuantity(row.closing_qty) }}
                </td>
                <td
                  class="py-2 px-2.5 text-right font-mono text-[11px] whitespace-nowrap"
                  :class="Math.abs(Number(row.closing_qty) - Number(row.live_good_qty)) > 0.0001 ? 'text-amber-700 font-semibold' : 'text-gray-500'"
                >
                  {{ formatQuantity(row.live_good_qty) }}
                </td>
                <td class="py-2 px-2.5 text-right font-mono text-gray-600 whitespace-nowrap">
                  {{ formatRupiah(row.unit_price) }}
                </td>
                <td class="py-2 px-3 text-right font-mono font-bold text-emerald-700 whitespace-nowrap">
                  {{ formatRupiah(row.closing_rp) }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </template>

    <!-- TAB 2: BANDINGKAN PDF BR CABANG -->
    <template v-else>
      <!-- Upload & History Panel -->
      <div class="bg-white rounded-xl border border-gray-200 p-3.5 shadow-2xs space-y-3 text-xs">
        <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-3">
          <div class="flex flex-wrap items-center gap-2">
            <label class="font-semibold text-gray-700">Riwayat Harian:</label>
            <select
              v-model="selectedReconciliationId"
              class="rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500 w-full sm:w-auto sm:min-w-72"
              :disabled="historyLoading || historyList.length === 0"
              @change="fetchDetail(1)"
            >
              <option
                v-if="historyList.length === 0"
                value=""
              >
                Belum ada riwayat rekonsiliasi harian
              </option>
              <option
                v-for="rec in historyList"
                :key="rec.id"
                :value="rec.id"
              >
                #{{ rec.id }} &bull; {{ rec.cutoff_date || '-' }} &bull; {{ rec.category_name }} &bull; {{ rec.source_filename }} ({{ reconciliationStatusLabel(rec) }})
              </option>
            </select>

            <button
              v-if="activeReconciliation"
              type="button"
              class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white shadow-xs hover:bg-emerald-700 disabled:opacity-50 cursor-pointer"
              :disabled="exportLoading"
              @click="handleExportExcel"
            >
              <span>{{ exportLoading ? 'Menyiapkan Excel...' : 'Export Excel (3 Sheet)' }}</span>
            </button>
          </div>

          <!-- Upload New Daily PDF -->
          <div
            v-if="canManageDaily"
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
              class="rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500 w-full sm:w-40"
            >
            <button
              type="button"
              class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white shadow-xs hover:bg-indigo-700 disabled:opacity-50 cursor-pointer"
              :disabled="!selectedFile || uploading"
              @click="handleUploadPdf"
            >
              <span>{{ uploading ? 'Memproses PDF...' : 'Upload & Bandingkan PDF' }}</span>
            </button>
          </div>
        </div>

        <label
          v-if="showMismatchForceOption && canManageDaily"
          class="inline-flex items-center gap-2 text-[11px] text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-2.5 py-1.5 cursor-pointer"
        >
          <input
            v-model="forceDateMismatch"
            type="checkbox"
            class="rounded border-amber-400 text-amber-600"
          >
          <span>Konfirmasi paksa bandingkan meskipun rentang tanggal header PDF tidak sama persis dengan {{ filters.start_date }} s/d {{ filters.cutoff_date }}.</span>
        </label>

        <div
          v-if="activeReconciliation"
          class="text-[11px] text-gray-500 flex flex-wrap items-center gap-2 pt-1 border-t border-gray-100"
        >
          <span>Periode Data: <strong>{{ activeReconciliation.start_date }} s/d {{ activeReconciliation.cutoff_date }}</strong></span>
          <span>&bull; Kategori: <strong>{{ activeReconciliation.category_name }}</strong></span>
          <span v-if="activeReconciliation.pdf_branch_label">&bull; Cabang PDF: <strong>{{ activeReconciliation.pdf_branch_label }}</strong></span>
          <span v-if="activeReconciliation.pdf_period_label">&bull; Header PDF: <strong>{{ activeReconciliation.pdf_period_label }}</strong></span>
          <span>&bull; Oleh: <strong>{{ activeReconciliation.uploaded_by?.name || 'Sistem' }}</strong></span>
        </div>
      </div>

      <!-- Summary & Comparison Table -->
      <div
        v-if="activeReconciliation"
        class="space-y-3"
      >
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5 text-xs">
          <div class="bg-white rounded-xl border border-gray-200 p-2.5 shadow-2xs">
            <div class="text-[11px] font-semibold uppercase text-gray-500">
              Saldo Akhir: PDF vs StockEdp (GOOD)
            </div>
            <div class="mt-1 flex items-baseline justify-between gap-2">
              <span class="font-bold text-gray-900 font-mono">
                {{ formatQuantity(summaryData.pdf_totals?.qty?.closing || 0) }} vs {{ formatQuantity(summaryData.stockedp_totals?.qty?.closing || 0) }}
              </span>
              <span
                class="text-[11px] font-bold font-mono"
                :class="Math.abs(Number(summaryData.diff_closing_qty || 0)) > 0.0001 ? 'text-rose-600' : 'text-emerald-600'"
              >
                {{ formatSignedQty(summaryData.diff_closing_qty) }}
              </span>
            </div>
            <div
              v-if="(summaryCounts.only_in_pdf || 0) > 0"
              class="text-[11px] text-indigo-700 mt-0.5"
            >
              SKU Terdaftar Master: {{ formatQuantity(summaryData.registered_pdf_totals?.qty?.closing || 0) }} vs {{ formatQuantity(summaryData.stockedp_totals?.qty?.closing || 0) }} (Selisih: {{ formatSignedQty(summaryData.registered_diff_closing_qty) }})
            </div>
          </div>

          <div class="bg-white rounded-xl border border-rose-200 p-2.5 bg-rose-50/30 shadow-2xs">
            <div class="text-[11px] font-semibold uppercase text-rose-700">
              Selisih Qty &amp; Unpaired
            </div>
            <div class="mt-1 flex items-center gap-3 font-bold text-rose-800">
              <span>{{ summaryCounts.qty_diff || 0 }} Selisih Qty</span>
              <span class="text-orange-700">{{ (summaryCounts.only_in_pdf || 0) + (summaryCounts.only_in_stockedp || 0) }} Unpaired</span>
            </div>
            <div class="text-[11px] text-rose-700/80 mt-0.5">
              Hanya di PDF: {{ summaryCounts.only_in_pdf || 0 }} &bull; Hanya di StockEdp: {{ summaryCounts.only_in_stockedp || 0 }}
            </div>
          </div>

          <div class="bg-white rounded-xl border border-amber-200 p-2.5 bg-amber-50/30 shadow-2xs">
            <div class="text-[11px] font-semibold uppercase text-amber-700">
              Beda Harga Saja (Qty Match)
            </div>
            <div class="mt-1 text-sm font-bold text-amber-800">
              {{ summaryCounts.price_diff_only || 0 }} Item
            </div>
            <div class="text-[11px] text-amber-700/80 mt-0.5">
              Qty cocok 100%, selisih karena moving average BR vs unit_price.
            </div>
          </div>

          <div class="bg-white rounded-xl border border-emerald-200 p-2.5 bg-emerald-50/30 shadow-2xs">
            <div class="text-[11px] font-semibold uppercase text-emerald-700">
              Cocok (Match) &amp; Cakupan PDF
            </div>
            <div class="mt-1 text-sm font-bold text-emerald-800">
              {{ summaryCounts.match || 0 }} Item Aktif Match
            </div>
            <div class="text-[11px] text-emerald-700/80 mt-0.5">
              Total PDF: {{ summaryData.pdf_total_items || 0 }} PLU ({{ summaryData.other_category_skipped || 0 }} kategori lain &amp; {{ summaryData.pdf_zero_items_skipped || 0 }} nol dilewati).
            </div>
          </div>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-2xs overflow-hidden">
          <div class="px-4 py-2.5 border-b border-gray-200 flex flex-col lg:flex-row lg:items-center justify-between gap-2 text-xs">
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

              <label class="inline-flex items-center gap-1.5 ml-2 px-2.5 py-1 rounded-lg border border-indigo-200 bg-indigo-50/60 text-[11px] font-semibold text-indigo-800 cursor-pointer select-none">
                <input
                  v-model="focusRegisteredOnly"
                  type="checkbox"
                  class="rounded border-indigo-400 text-indigo-600 focus:ring-indigo-500"
                  @change="fetchDetail(1)"
                >
                <span>Fokus SKU Terdaftar Master</span>
              </label>
            </div>

            <div class="flex flex-wrap items-center gap-2">
              <input
                v-model="searchTerm"
                type="text"
                placeholder="Cari PLU / SKU / Nama..."
                class="rounded-lg border border-gray-300 px-2.5 py-1 text-xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500 w-full sm:w-52"
                @input="debouncedFetchDetail"
              >
              <button
                v-if="canSyncPrices"
                type="button"
                class="inline-flex items-center gap-1.5 rounded-lg bg-amber-600 px-3 py-1 text-xs font-semibold text-white hover:bg-amber-700 disabled:opacity-40 cursor-pointer"
                :disabled="selectedItemIds.length === 0 || syncingPrices"
                @click="handleSyncSelectedPrices"
              >
                <span>{{ syncingPrices ? 'Menyinkronkan...' : `Sinkron Harga Terpilih (${selectedItemIds.length})` }}</span>
              </button>
            </div>
          </div>

          <!-- Mobile Card Ringkas + Expand Banding PDF (< md) -->
          <div class="md:hidden divide-y divide-gray-100">
            <div
              v-if="detailLoading"
              class="py-8 text-center text-xs text-gray-400"
            >
              Memuat detail item rekonsiliasi...
            </div>
            <div
              v-else-if="itemsList.length === 0"
              class="py-8 px-4 text-center text-xs text-gray-400"
            >
              Tidak ada baris yang cocok dengan filter aktif.
            </div>
            <div
              v-for="row in itemsList"
              v-else
              :key="`mrec-${row.id}`"
              class="p-3.5 bg-white space-y-2"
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
                  @click="toggleRecExpand(row.id)"
                >
                  <div class="min-w-0">
                    <div class="text-xs font-bold text-gray-900 leading-snug">
                      {{ row.item_name }}
                    </div>
                    <div class="text-[11px] font-mono text-gray-500 mt-0.5 flex flex-wrap items-center gap-1.5">
                      <span v-if="row.plu">PLU: {{ row.plu }}</span>
                      <span v-if="row.sku && row.sku !== row.plu">SKU: {{ row.sku }}</span>
                    </div>
                    <div class="mt-1 flex flex-wrap items-center gap-1.5">
                      <span
                        class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-bold"
                        :class="itemBadgeClass(row.match_status)"
                      >
                        {{ itemStatusLabel(row.match_status) }}
                      </span>
                      <span
                        v-if="!row.product_exists_in_master"
                        class="px-1.5 py-0.5 rounded bg-rose-100 text-rose-700 text-[11px] font-semibold"
                      >
                        Belum di Master
                      </span>
                    </div>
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
                v-if="expandedRecIds.has(row.id)"
                class="pt-2.5 border-t border-dashed border-gray-200 space-y-2 text-[11px]"
              >
                <div class="rounded-lg bg-slate-50 p-2 font-mono space-y-1">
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
                <div class="rounded-lg bg-indigo-50/50 p-2 font-mono space-y-1">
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

          <div class="hidden md:block overflow-x-auto custom-scrollbar">
            <table class="min-w-full divide-y divide-gray-200 text-xs">
              <thead class="bg-gray-50 text-gray-600 font-semibold">
                <tr>
                  <th
                    v-if="canSyncPrices"
                    class="py-2 px-2 text-center w-8"
                  >
                    <input
                      type="checkbox"
                      :checked="allSelectableChecked"
                      :disabled="selectableRowIds.length === 0"
                      title="Pilih semua item dengan harga PDF berbeda"
                      @change="toggleSelectAllOnPage"
                    >
                  </th>
                  <th class="py-2 px-2.5 text-left">
                    PLU / SKU &amp; Nama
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
                    Selisih Akhir (Qty &amp; Rp)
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

          <div class="px-4 py-2.5 border-t border-gray-200 bg-gray-50 flex items-center justify-between text-xs">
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
      </div>

      <div
        v-else-if="!historyLoading"
        class="bg-white rounded-xl border border-gray-200 p-10 text-center text-xs text-gray-500 shadow-2xs"
      >
        <p class="font-semibold text-gray-700">
          Belum ada riwayat rekonsiliasi harian.
        </p>
        <p class="mt-1">
          Unggah PDF BR Cabang berjalan pada panel di atas untuk membandingkannya dengan LPP Sementara s/d {{ filters.cutoff_date }}.
        </p>
      </div>
    </template>

    <BrItemTraceModal
      :show="showTraceModal"
      :reconciliation-id="selectedReconciliationId"
      :item="traceTargetItem"
      :trace-fn="dailyReconciliationApi.traceReconciliationItem"
      @close="showTraceModal = false"
    />
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRoute } from 'vue-router';
import { useAuthStore } from '@/features/auth/stores/use_auth_store';
import BaseHubTabs from '@/shared/components/BaseHubTabs.vue';
import BaseTableEmpty from '@/shared/components/BaseTableEmpty.vue';
import { getBalanceHubTabs } from '@/shared/layouts/navigation/navigationPermissions';
import { formatQuantity, formatRupiah } from '@/shared/utils/formatters';
import { dailyReconciliationApi } from '../api/month_end_api';
import BrItemTraceModal from '../components/BrItemTraceModal.vue';
import { buildProvisionalLppHtml } from '../utils/print_berita_acara';
import {
  downloadCsvBlob,
  extractCsvFilename,
  normalizeCsvExportError,
  validateCsvExportResponse,
} from '@/features/reporting/utils/reportCsvDownload';
import {
  RECONCILIATION_STATUS_TABS as statusTabs,
  reconciliationStatusLabel,
  itemStatusLabel,
  itemBadgeClass,
  isRowPriceSyncable,
  formatSignedQty,
  formatSignedRupiah,
} from '../utils/reconciliation_formatters';

const route = useRoute();
const authStore = useAuthStore();

const canManageDaily = computed(() => authStore.hasPermission('daily_reconciliation.manage'));

const todayJakarta = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta' }).format(new Date());
const filters = reactive({
  start_date: `${todayJakarta.slice(0, 7)}-01`,
  cutoff_date: todayJakarta,
  category_id: route.query.category_id ? String(route.query.category_id) : '',
});

const hubTabs = computed(() => getBalanceHubTabs(filters.category_id));
const activeTab = ref('lpp');
const categories = ref([]);

const feedbackMsg = ref('');
const feedbackType = ref('success');

// Tab 1: Provisional LPP state
const lppLoading = ref(false);
const lppExporting = ref(false);
const lppSearch = ref('');
const onlyNonZeroLpp = ref(true);
const lppMeta = ref(null);
const lppSummary = ref({ total_skus: 0, qty: {}, rp: {} });
const lppRows = ref([]);

// Tab 2: PDF Comparison state
const historyLoading = ref(false);
const detailLoading = ref(false);
const uploading = ref(false);
const exportLoading = ref(false);
const syncingPrices = ref(false);

const historyList = ref([]);
const selectedReconciliationId = ref('');
const activeReconciliation = ref(null);
const canSyncPrices = ref(false);
const itemsList = ref([]);
const pagination = ref({ current_page: 1, per_page: 50, total: 0, last_page: 1 });

const activeStatusFilter = ref('ALL');
const focusRegisteredOnly = ref(false);
const searchTerm = ref('');
const selectedItemIds = ref([]);

const fileInputRef = ref(null);
const selectedFile = ref(null);
const uploadNotes = ref('');
const forceDateMismatch = ref(false);
const showMismatchForceOption = ref(false);

const showTraceModal = ref(false);
const traceTargetItem = ref(null);
const expandedLppIds = ref(new Set());
const expandedRecIds = ref(new Set());

function toggleLppExpand(id) {
  const next = new Set(expandedLppIds.value);
  if (next.has(id)) next.delete(id);
  else next.add(id);
  expandedLppIds.value = next;
}

function toggleRecExpand(id) {
  const next = new Set(expandedRecIds.value);
  if (next.has(id)) next.delete(id);
  else next.add(id);
  expandedRecIds.value = next;
}

const summaryData = computed(() => activeReconciliation.value?.summary || {});
const summaryCounts = computed(() => summaryData.value?.counts || {});

const selectableRowIds = computed(() => itemsList.value
  .filter((r) => isRowPriceSyncable(r))
  .map((r) => r.id));

const allSelectableChecked = computed(() => (
  selectableRowIds.value.length > 0 &&
  selectableRowIds.value.every((id) => selectedItemIds.value.includes(id))
));

function setFeedback(message, type = 'success') {
  feedbackMsg.value = message;
  feedbackType.value = type;
}

async function loadInitialMetaAndHistory() {
  historyLoading.value = true;
  try {
    const res = await dailyReconciliationApi.getReconciliations();
    if (res.data?.success) {
      categories.value = res.data.data?.categories || [];
      historyList.value = res.data.data?.reconciliations || [];

      if (!filters.category_id && !route.query.category_id) {
        const defaultCat = categories.value.find((c) =>
          (c.name || '').toLowerCase().includes('lpp sparepart edp baru')
        );
        if (defaultCat) {
          filters.category_id = String(defaultCat.id);
        }
      }

      if (historyList.value.length > 0 && !selectedReconciliationId.value) {
        selectedReconciliationId.value = historyList.value[0].id;
        await fetchDetail(1);
      }
    }
  } catch (err) {
    setFeedback(err.response?.data?.message || 'Gagal memuat daftar rekonsiliasi harian.', 'error');
  } finally {
    historyLoading.value = false;
  }
}

async function loadProvisionalLpp() {
  lppLoading.value = true;
  try {
    const res = await dailyReconciliationApi.getProvisionalLpp({
      start_date: filters.start_date,
      cutoff_date: filters.cutoff_date,
      category_id: filters.category_id || undefined,
      search: lppSearch.value || undefined,
      only_non_zero: onlyNonZeroLpp.value ? 1 : 0,
    });
    if (res.data?.success) {
      lppMeta.value = res.data.data?.meta || null;
      lppSummary.value = res.data.data?.summary || { total_skus: 0, qty: {}, rp: {} };
      lppRows.value = res.data.data?.rows || [];
    }
  } catch (err) {
    setFeedback(err.response?.data?.message || 'Gagal menghitung LPP Sementara s/d tanggal cut-off.', 'error');
  } finally {
    lppLoading.value = false;
  }
}

let lppTimer = null;
function debouncedLoadLpp() {
  clearTimeout(lppTimer);
  lppTimer = setTimeout(() => {
    loadProvisionalLpp();
  }, 300);
}

async function handleExportProvisionalLpp() {
  if (lppExporting.value) return;
  lppExporting.value = true;
  try {
    const response = await dailyReconciliationApi.exportProvisionalLpp({
      start_date: filters.start_date,
      cutoff_date: filters.cutoff_date,
      category_id: filters.category_id || undefined,
      search: lppSearch.value || undefined,
      only_non_zero: onlyNonZeroLpp.value ? 1 : 0,
    });
    const validation = validateCsvExportResponse(response);
    if (!validation.valid) {
      setFeedback(validation.message, 'error');
      return;
    }
    const disposition = response.headers?.['content-disposition'] || response.headers?.['Content-Disposition'];
    const filename = extractCsvFilename(disposition, `lpp-sementara-${filters.cutoff_date}.xlsx`);
    downloadCsvBlob(response.data, filename);
    setFeedback(`File ${filename} berhasil diunduh.`);
  } catch (err) {
    const normalized = await normalizeCsvExportError(err);
    setFeedback(normalized.message || 'Gagal mengekspor Excel LPP Sementara.', 'error');
  } finally {
    lppExporting.value = false;
  }
}

function handlePrintProvisionalLpp() {
  if (lppRows.value.length === 0) return;
  const printWindow = window.open('', '_blank', 'width=1100,height=780');
  if (!printWindow) {
    setFeedback('Pop-up diblokir browser. Izinkan pop-up untuk mencetak LPP Sementara.', 'error');
    return;
  }
  const html = buildProvisionalLppHtml({
    meta: lppMeta.value || filters,
    summary: lppSummary.value,
    rows: lppRows.value,
    formatRupiah,
    formatQuantity,
  });
  printWindow.document.open();
  printWindow.document.write(html);
  printWindow.document.close();
}

async function fetchDetail(page = 1) {
  if (!selectedReconciliationId.value) return;
  detailLoading.value = true;
  selectedItemIds.value = [];
  try {
    const params = {
      page,
      per_page: pagination.value.per_page,
      product_scope: focusRegisteredOnly.value ? 'registered' : 'all',
      search: searchTerm.value || undefined,
    };
    if (activeStatusFilter.value === 'DISCREPANCY') {
      params.only_discrepancies = 1;
    } else if (activeStatusFilter.value !== 'ALL') {
      params.match_status = activeStatusFilter.value;
    }

    const res = await dailyReconciliationApi.getReconciliationDetail(selectedReconciliationId.value, params);
    if (res.data?.success) {
      activeReconciliation.value = res.data.data?.reconciliation || null;
      canSyncPrices.value = Boolean(res.data.data?.can_sync_prices);
      itemsList.value = res.data.data?.items || [];
      pagination.value = res.data.data?.pagination || { current_page: 1, per_page: 50, total: 0, last_page: 1 };
    }
  } catch (err) {
    setFeedback(err.response?.data?.message || 'Gagal memuat detail rekonsiliasi harian.', 'error');
  } finally {
    detailLoading.value = false;
  }
}

function handleFileSelected(event) {
  selectedFile.value = event.target?.files?.[0] || null;
  showMismatchForceOption.value = false;
  forceDateMismatch.value = false;
}

async function handleUploadPdf() {
  if (!selectedFile.value || uploading.value) return;
  uploading.value = true;
  feedbackMsg.value = '';
  try {
    const formData = new FormData();
    formData.append('start_date', filters.start_date);
    formData.append('cutoff_date', filters.cutoff_date);
    if (filters.category_id) {
      formData.append('category_id', filters.category_id);
    }
    formData.append('pdf_file', selectedFile.value);
    if (forceDateMismatch.value) {
      formData.append('force_date_mismatch', '1');
    }
    if (uploadNotes.value.trim()) {
      formData.append('notes', uploadNotes.value.trim());
    }

    const res = await dailyReconciliationApi.reconcilePdf(formData);
    if (res.data?.success) {
      const created = res.data.data;
      setFeedback(res.data.message || 'Rekonsiliasi harian berhasil disimpan.');
      selectedFile.value = null;
      uploadNotes.value = '';
      showMismatchForceOption.value = false;
      forceDateMismatch.value = false;
      if (fileInputRef.value) fileInputRef.value.value = '';

      await loadInitialMetaAndHistory();
      if (created?.id) {
        selectedReconciliationId.value = created.id;
        await fetchDetail(1);
      }
    }
  } catch (err) {
    const respData = err.response?.data;
    if (respData?.errors?.period_mismatch || respData?.data?.period_mismatch) {
      showMismatchForceOption.value = true;
    }
    setFeedback(respData?.message || 'Gagal memproses PDF BR Cabang harian.', 'error');
  } finally {
    uploading.value = false;
  }
}

async function handleExportExcel() {
  if (!selectedReconciliationId.value || exportLoading.value) return;
  exportLoading.value = true;
  try {
    const response = await dailyReconciliationApi.exportReconciliation(selectedReconciliationId.value);
    const validation = validateCsvExportResponse(response);
    if (!validation.valid) {
      setFeedback(validation.message, 'error');
      return;
    }
    const disposition = response.headers?.['content-disposition'] || response.headers?.['Content-Disposition'];
    const fallback = `rekonsiliasi-harian-${activeReconciliation.value?.cutoff_date || selectedReconciliationId.value}.xlsx`;
    const filename = extractCsvFilename(disposition, fallback);
    downloadCsvBlob(response.data, filename);
    setFeedback(`File ${filename} berhasil diunduh.`);
  } catch (err) {
    const normalized = await normalizeCsvExportError(err);
    setFeedback(normalized.message || 'Gagal mengekspor Excel rekonsiliasi.', 'error');
  } finally {
    exportLoading.value = false;
  }
}

async function handleSyncSelectedPrices() {
  if (!selectedReconciliationId.value || selectedItemIds.value.length === 0 || syncingPrices.value) return;
  syncingPrices.value = true;
  try {
    const res = await dailyReconciliationApi.syncReconciliationPrices(selectedReconciliationId.value, selectedItemIds.value);
    if (res.data?.success) {
      setFeedback(res.data.message || 'Harga satuan produk berhasil disinkronkan.');
      await fetchDetail(pagination.value.current_page);
    }
  } catch (err) {
    setFeedback(err.response?.data?.message || 'Gagal menyinkronkan harga produk.', 'error');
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

function toggleSelectAllOnPage(e) {
  selectedItemIds.value = e.target?.checked ? [...selectableRowIds.value] : [];
}

function openTraceModal(row) {
  traceTargetItem.value = row;
  showTraceModal.value = true;
}

onMounted(async () => {
  await loadInitialMetaAndHistory();
  await loadProvisionalLpp();
});
</script>
