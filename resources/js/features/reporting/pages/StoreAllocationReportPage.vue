<template>
  <div class="space-y-3">
    <BaseHubTabs :tabs="allocationHubTabs" />

    <div class="bg-white rounded-xl border border-gray-200 px-3.5 py-2.5 shadow-2xs space-y-2.5">
      <!-- Primary Controls Row -->
      <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <!-- Title & Subtitle -->
        <div>
          <h1 class="text-base font-bold text-gray-900 leading-tight flex items-center gap-1.5">
            <svg
              class="w-4 h-4 text-indigo-600"
              fill="none"
              stroke="currentColor"
              viewBox="0 0 24 24"
            >
              <path
                stroke-linecap="round"
                stroke-linejoin="round"
                stroke-width="2"
                d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"
              />
            </svg>
            Laporan Histori Kerusakan & Alokasi Toko
          </h1>
          <p class="text-[11px] text-gray-500 mt-0.5">
            Analisis tren alokasi, rincian item &amp; ekspor CSV/XLSX. Pakai tab Mode Dokumen untuk catat &amp; lihat dokumen alokasi.
          </p>
        </div>

        <!-- Controls (Search, Store Filter, Toggle Date, Reset, Export CSV) -->
        <div class="flex items-center gap-2 flex-wrap sm:flex-nowrap">
          <!-- Search Input -->
          <div class="w-full sm:w-52">
            <input
              id="search"
              v-model="filters.search"
              type="text"
              placeholder="No. alokasi, S/N, alasan..."
              class="block w-full rounded-lg border border-gray-300 bg-white py-1.5 px-2.5 text-xs shadow-2xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
              @input="handleSearch"
            >
          </div>

          <!-- Store Selector -->
          <div class="w-full sm:w-44">
            <select
              v-model="filters.store_id"
              class="block w-full rounded-lg border border-gray-300 bg-white py-1.5 pl-2.5 pr-8 text-xs shadow-2xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
              @change="fetchData(1)"
            >
              <option value="">
                Semua Toko
              </option>
              <option
                v-for="st in stores"
                :key="st.id"
                :value="st.id"
              >
                {{ st.name }} ({{ st.code }})
              </option>
            </select>
          </div>

          <!-- Reset Filter -->
          <button
            v-if="isAnyFilterActive"
            type="button"
            class="rounded-lg border border-gray-300 bg-white px-2 py-1.5 text-xs font-medium text-gray-500 hover:text-gray-800 hover:bg-gray-50 shadow-2xs cursor-pointer whitespace-nowrap"
            title="Reset Filter"
            @click="resetFilters"
          >
            Reset
          </button>

          <!-- Export Control -->
          <ReportExportControl
            size="sm"
            :loading="exportStore.isExporting('store-allocations')"
            :disabled="false"
            :error="exportStore.errorFor('store-allocations')"
            :status="exportStore.statusFor('store-allocations')"
            :validation-errors="exportStore.validationErrorsFor('store-allocations')"
            :success-message="exportStore.successFor('store-allocations')"
            @export="exportCsv"
            @dismiss="exportStore.clearFeedback('store-allocations')"
          />
        </div>
      </div>

      <!-- Quick Period / Trend Presets Row -->
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pt-2 border-t border-gray-100">
        <div class="flex items-center gap-1.5 flex-wrap">
          <span class="text-[11px] font-bold text-gray-500 uppercase tracking-wider mr-1">
            Periode Tren:
          </span>
          <button
            type="button"
            class="px-2.5 py-1 text-xs font-medium rounded-lg border transition-all cursor-pointer"
            :class="selectedPreset === '1m' ? 'bg-indigo-600 text-white border-indigo-600 shadow-2xs font-semibold' : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50'"
            @click="applyPreset('1m')"
          >
            1 Bulan
          </button>
          <button
            type="button"
            class="px-2.5 py-1 text-xs font-medium rounded-lg border transition-all cursor-pointer"
            :class="selectedPreset === '3m' ? 'bg-indigo-600 text-white border-indigo-600 shadow-2xs font-semibold' : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50'"
            @click="applyPreset('3m')"
          >
            3 Bulan
          </button>
          <button
            type="button"
            class="px-2.5 py-1 text-xs font-medium rounded-lg border transition-all cursor-pointer"
            :class="selectedPreset === '6m' ? 'bg-indigo-600 text-white border-indigo-600 shadow-2xs font-semibold' : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50'"
            @click="applyPreset('6m')"
          >
            6 Bulan
          </button>
          <button
            type="button"
            class="px-2.5 py-1 text-xs font-medium rounded-lg border transition-all cursor-pointer"
            :class="selectedPreset === '1y' ? 'bg-indigo-600 text-white border-indigo-600 shadow-2xs font-semibold' : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50'"
            @click="applyPreset('1y')"
          >
            1 Tahun
          </button>
          <button
            type="button"
            class="px-2.5 py-1 text-xs font-medium rounded-lg border transition-all cursor-pointer flex items-center gap-1"
            :class="selectedPreset === 'custom' || (showDateFilter && !selectedPreset) ? 'bg-indigo-50 text-indigo-700 border-indigo-300 font-semibold' : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50'"
            @click="toggleCustomDate"
          >
            <svg
              class="w-3 h-3 text-gray-500"
              fill="none"
              stroke="currentColor"
              viewBox="0 0 24 24"
            ><path
              stroke-linecap="round"
              stroke-linejoin="round"
              stroke-width="2"
              d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"
            /></svg>
            <span>Kustom Tanggal</span>
          </button>
          <button
            v-if="hasActiveDates"
            type="button"
            class="px-2 py-1 text-xs text-rose-600 hover:text-rose-800 font-medium cursor-pointer"
            @click="applyPreset('')"
          >
            Semua Waktu
          </button>
        </div>

        <!-- Active Date Badge Display -->
        <div
          v-if="hasActiveDates"
          class="text-[11px] font-mono text-gray-600 bg-gray-50 px-2.5 py-1 rounded-lg border border-gray-200 flex items-center gap-1.5 shrink-0"
        >
          <span class="w-2 h-2 rounded-full bg-indigo-600 shrink-0" />
          <span>{{ formatDateIndo(filters.start_date) }} &ndash; {{ formatDateIndo(filters.end_date) }}</span>
          <span
            v-if="presetLabel"
            class="text-[11px] font-sans font-bold text-indigo-600 uppercase"
          >({{ presetLabel }})</span>
        </div>
      </div>

      <!-- Collapsible Custom Date Filter Row -->
      <div
        v-if="showDateFilter"
        class="border-t border-gray-100 pt-2.5 flex flex-wrap items-center gap-3 text-xs"
      >
        <div class="flex items-center gap-2">
          <span class="text-[11px] font-semibold text-gray-600">Mulai:</span>
          <input
            v-model="filters.start_date"
            type="date"
            class="rounded-lg border border-gray-300 bg-white py-1 px-2.5 text-xs shadow-2xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
            @change="handleCustomDateChange"
          >
        </div>
        <div class="flex items-center gap-2">
          <span class="text-[11px] font-semibold text-gray-600">Sampai:</span>
          <input
            v-model="filters.end_date"
            type="date"
            class="rounded-lg border border-gray-300 bg-white py-1 px-2.5 text-xs shadow-2xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
            @change="handleCustomDateChange"
          >
        </div>
        <button
          v-if="hasActiveDates"
          type="button"
          class="text-xs text-gray-500 hover:text-rose-600 cursor-pointer font-medium"
          @click="clearDates"
        >
          Hapus Tanggal
        </button>
      </div>
    </div>

    <!-- Alert Error Compact -->
    <div
      v-if="store.error"
      class="rounded-lg bg-rose-50 border border-rose-200 p-2.5 text-xs text-rose-800 flex items-center justify-between shadow-2xs"
    >
      <span>{{ store.error }}</span>
      <button
        type="button"
        class="text-rose-500 hover:text-rose-700 text-xs font-semibold cursor-pointer"
        @click="store.error = null"
      >
        Tutup
      </button>
    </div>

    <div
      v-if="store.summary"
      class="grid grid-cols-2 sm:grid-cols-4 gap-2"
    >
      <!-- Total Alokasi Selesai -->
      <div class="bg-white px-3 py-2 rounded-xl shadow-2xs border border-gray-200 flex items-center gap-2.5">
        <div class="p-1.5 bg-blue-50 text-blue-600 rounded-lg shrink-0">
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
              d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"
            />
          </svg>
        </div>
        <div class="min-w-0">
          <div class="text-[11px] font-bold uppercase tracking-wider text-gray-500 truncate">
            Total Alokasi
          </div>
          <div class="text-lg font-bold font-mono text-gray-900 leading-tight">
            {{ formatQuantity(store.summary.total_allocations) }} <span class="text-xs font-normal text-gray-500">Dok</span>
          </div>
        </div>
      </div>

      <!-- Total Unit Baru Dipasang -->
      <div class="bg-emerald-50/50 px-3 py-2 rounded-xl shadow-2xs border border-emerald-200 flex items-center gap-2.5">
        <div class="p-1.5 bg-emerald-100 text-emerald-700 rounded-lg shrink-0">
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
              d="M5 13l4 4L19 7"
            />
          </svg>
        </div>
        <div class="min-w-0">
          <div class="text-[11px] font-bold uppercase tracking-wider text-emerald-800 truncate">
            Dipasang (GOOD)
          </div>
          <div class="text-lg font-bold font-mono text-emerald-900 leading-tight">
            {{ formatQuantity(store.summary.total_installed) }} <span class="text-xs font-normal text-emerald-700">Unit</span>
          </div>
        </div>
      </div>

      <!-- Total Unit Rusak Ditarik -->
      <div class="bg-amber-50/50 px-3 py-2 rounded-xl shadow-2xs border border-amber-200 flex items-center gap-2.5">
        <div class="p-1.5 bg-amber-100 text-amber-700 rounded-lg shrink-0">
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
              d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"
            />
          </svg>
        </div>
        <div class="min-w-0">
          <div class="text-[11px] font-bold uppercase tracking-wider text-amber-800 truncate">
            Ditarik (DEFECTIVE)
          </div>
          <div class="text-lg font-bold font-mono text-amber-900 leading-tight">
            {{ formatQuantity(store.summary.total_pulled) }} <span class="text-xs font-normal text-amber-700">Unit</span>
          </div>
        </div>
      </div>

      <!-- Total Nilai Alokasi Dipasang -->
      <div class="bg-indigo-50/50 px-3 py-2 rounded-xl shadow-2xs border border-indigo-200 flex items-center gap-2.5">
        <div class="p-1.5 bg-indigo-100 text-indigo-700 rounded-lg shrink-0">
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
              d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"
            />
          </svg>
        </div>
        <div class="min-w-0">
          <div class="text-[11px] font-bold uppercase tracking-wider text-indigo-800 truncate">
            Total Nilai Dipasang
          </div>
          <div class="text-lg font-bold font-mono text-indigo-900 leading-tight">
            {{ formatRupiah(store.summary.total_value) }}
          </div>
        </div>
      </div>
    </div>

    <div
      v-if="store.trend && store.trend.length > 1"
      class="bg-white rounded-xl border border-gray-200 p-3 shadow-2xs"
    >
      <div class="flex items-center justify-between mb-2">
        <div class="flex items-center gap-2">
          <span class="p-1 rounded bg-indigo-100 text-indigo-700">
            <svg
              class="w-3.5 h-3.5"
              fill="none"
              stroke="currentColor"
              viewBox="0 0 24 24"
            ><path
              stroke-linecap="round"
              stroke-linejoin="round"
              stroke-width="2"
              d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"
            /></svg>
          </span>
          <div>
            <h3 class="text-xs font-bold text-gray-800 leading-none">
              Tren Alokasi Bulanan
            </h3>
            <p class="text-[11px] text-gray-400 mt-0.5">
              Distribusi volume unit dan pembebanan per bulan dalam periode aktif
            </p>
          </div>
        </div>
      </div>

      <!-- Horizontal Trend Cards -->
      <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6 gap-2 pt-1">
        <div
          v-for="t in store.trend"
          :key="t.period_month"
          class="bg-gray-50/80 rounded-lg p-2 border border-gray-200 flex flex-col justify-between"
        >
          <div class="flex items-center justify-between">
            <span class="font-bold text-xs text-gray-800">{{ formatMonthLabel(t.period_month) }}</span>
            <span class="text-[11px] font-mono text-gray-500">{{ t.total_allocations }} Dok</span>
          </div>
          <div class="mt-2">
            <div class="text-xs font-bold text-indigo-700 font-mono">
              {{ formatRupiah(t.total_value) }}
            </div>
            <div class="text-[11px] text-gray-500 mt-0.5 flex items-center justify-between">
              <span>+{{ formatQuantity(t.total_installed) }} Unit</span>
              <span
                v-if="t.total_pulled > 0"
                class="text-amber-600 font-medium"
              >-{{ formatQuantity(t.total_pulled) }} Rsk</span>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
      <!-- KARTU 1: TOP ITEM PENGELUARAN TERBESAR -->
      <div class="bg-white rounded-xl border border-gray-200 p-3 shadow-2xs flex flex-col justify-between">
        <!-- Card Header -->
        <div class="flex items-center justify-between pb-2 border-b border-gray-100">
          <div class="flex items-center gap-2">
            <span class="p-1 rounded-lg bg-emerald-100 text-emerald-700">
              <svg
                class="w-3.5 h-3.5"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
              ><path
                stroke-linecap="round"
                stroke-linejoin="round"
                stroke-width="2"
                d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"
              /></svg>
            </span>
            <div>
              <h2 class="text-xs font-bold text-gray-900 leading-tight flex items-center gap-1.5">
                <span>Item Pengeluaran Terbesar</span>
                <span class="px-1.5 py-0.2 rounded-full text-[11px] bg-emerald-100 text-emerald-800 font-semibold">
                  Top {{ sortedTopProducts.length }}
                </span>
              </h2>
              <p class="text-[11px] text-gray-500 mt-0.5">
                Item dengan alokasi operasional tertinggi
              </p>
            </div>
          </div>

          <!-- Sort Toggle Buttons -->
          <div class="inline-flex rounded-lg border border-gray-200 p-0.5 bg-gray-50 text-[11px] font-semibold">
            <button
              type="button"
              class="px-2 py-0.5 rounded cursor-pointer transition-colors"
              :class="topProductSort === 'quantity' ? 'bg-white text-gray-900 shadow-2xs font-bold' : 'text-gray-500 hover:text-gray-900'"
              @click="topProductSort = 'quantity'"
            >
              Qty Unit
            </button>
            <button
              type="button"
              class="px-2 py-0.5 rounded cursor-pointer transition-colors"
              :class="topProductSort === 'value' ? 'bg-white text-gray-900 shadow-2xs font-bold' : 'text-gray-500 hover:text-gray-900'"
              @click="topProductSort = 'value'"
            >
              Nilai (Rp)
            </button>
          </div>
        </div>

        <!-- Ranking List Body -->
        <div class="divide-y divide-gray-100 my-1 overflow-y-auto max-h-[360px] custom-scrollbar pr-1">
          <div
            v-if="sortedTopProducts.length === 0"
            class="py-8 text-center text-xs text-gray-400"
          >
            Belum ada data alokasi produk pada periode ini.
          </div>
          <button
            v-for="(item, idx) in sortedTopProducts"
            :key="item.product_id"
            type="button"
            class="w-full text-left py-2 px-1.5 hover:bg-gray-50/90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 rounded-lg transition-colors cursor-pointer group flex items-center justify-between gap-3"
            title="Klik untuk melihat rincian alokasi produk ini"
            @click="openProductDetail(item)"
          >
            <div class="flex items-center gap-2.5 min-w-0">
              <!-- Rank Badge -->
              <span
                class="w-5 h-5 rounded-md flex items-center justify-center text-[11px] font-bold font-mono shrink-0 shadow-2xs"
                :class="idx === 0 ? 'bg-amber-100 text-amber-800 border border-amber-300' : idx === 1 ? 'bg-slate-200 text-slate-800' : idx === 2 ? 'bg-orange-100 text-orange-800' : 'bg-gray-100 text-gray-600'"
              >
                {{ idx + 1 }}
              </span>
              <div class="min-w-0">
                <div class="font-bold text-xs text-gray-900 group-hover:text-indigo-600 truncate transition-colors">
                  {{ item.product_name }}
                </div>
                <div class="text-[11px] text-gray-400 font-mono flex items-center gap-1.5 mt-0.5">
                  <span>{{ item.product_sku }}</span>
                  <span>&bull; {{ formatRupiah(item.unit_price) }}/unit</span>
                  <span class="text-indigo-600 font-semibold">&bull; {{ item.stores_count }} Toko</span>
                </div>
              </div>
            </div>

            <div class="text-right shrink-0 flex items-center gap-2">
              <div>
                <div class="text-xs font-bold font-mono text-gray-900">
                  {{ formatQuantity(item.total_quantity) }} <span class="text-[11px] font-normal text-gray-500">Unit</span>
                </div>
                <div class="text-[11px] font-mono font-semibold text-emerald-700">
                  {{ formatRupiah(item.total_value) }}
                </div>
              </div>
              <span
                aria-hidden="true"
                class="p-1 rounded text-gray-400 group-hover:text-indigo-600 group-hover:bg-indigo-50 transition-colors"
              >
                <svg
                  class="w-4 h-4"
                  fill="none"
                  stroke="currentColor"
                  viewBox="0 0 24 24"
                ><path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  stroke-width="2"
                  d="M9 5l7 7-7 7"
                /></svg>
              </span>
            </div>
          </button>
        </div>

        <!-- Card Footer -->
        <div class="pt-2 border-t border-gray-100 text-[11px] text-gray-400 flex items-center justify-between">
          <span>Klik baris item untuk melihat rincian toko penerima alokasi</span>
          <span class="font-mono">{{ sortedTopProducts.length }} SKU tercatat</span>
        </div>
      </div>

      <!-- KARTU 2: TOP TOKO PEMBEBANAN TERBESAR -->
      <div class="bg-white rounded-xl border border-gray-200 p-3 shadow-2xs flex flex-col justify-between">
        <!-- Card Header -->
        <div class="flex items-center justify-between pb-2 border-b border-gray-100">
          <div class="flex items-center gap-2">
            <span class="p-1 rounded-lg bg-indigo-100 text-indigo-700">
              <svg
                class="w-3.5 h-3.5"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
              ><path
                stroke-linecap="round"
                stroke-linejoin="round"
                stroke-width="2"
                d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"
              /></svg>
            </span>
            <div>
              <h2 class="text-xs font-bold text-gray-900 leading-tight flex items-center gap-1.5">
                <span>Toko Pembebanan Terbesar</span>
                <span class="px-1.5 py-0.2 rounded-full text-[11px] bg-indigo-100 text-indigo-800 font-semibold">
                  Top {{ sortedTopStores.length }}
                </span>
              </h2>
              <p class="text-[11px] text-gray-500 mt-0.5">
                Toko dengan total nilai pembebanan tertinggi
              </p>
            </div>
          </div>

          <!-- Sort Toggle Buttons -->
          <div class="inline-flex rounded-lg border border-gray-200 p-0.5 bg-gray-50 text-[11px] font-semibold">
            <button
              type="button"
              class="px-2 py-0.5 rounded cursor-pointer transition-colors"
              :class="topStoreSort === 'value' ? 'bg-white text-gray-900 shadow-2xs font-bold' : 'text-gray-500 hover:text-gray-900'"
              @click="topStoreSort = 'value'"
            >
              Nilai (Rp)
            </button>
            <button
              type="button"
              class="px-2 py-0.5 rounded cursor-pointer transition-colors"
              :class="topStoreSort === 'quantity' ? 'bg-white text-gray-900 shadow-2xs font-bold' : 'text-gray-500 hover:text-gray-900'"
              @click="topStoreSort = 'quantity'"
            >
              Qty Unit
            </button>
          </div>
        </div>

        <!-- Ranking List Body -->
        <div class="divide-y divide-gray-100 my-1 overflow-y-auto max-h-[360px] custom-scrollbar pr-1">
          <div
            v-if="sortedTopStores.length === 0"
            class="py-8 text-center text-xs text-gray-400"
          >
            Belum ada data alokasi toko pada periode ini.
          </div>
          <button
            v-for="(st, idx) in sortedTopStores"
            :key="st.store_id"
            type="button"
            class="w-full text-left py-2 px-1.5 hover:bg-gray-50/90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 rounded-lg transition-colors cursor-pointer group flex items-center justify-between gap-3"
            title="Klik untuk melihat rincian pembebanan toko ini"
            @click="openStoreDetail(st)"
          >
            <div class="flex items-center gap-2.5 min-w-0">
              <!-- Rank Badge -->
              <span
                class="w-5 h-5 rounded-md flex items-center justify-center text-[11px] font-bold font-mono shrink-0 shadow-2xs"
                :class="idx === 0 ? 'bg-amber-100 text-amber-800 border border-amber-300' : idx === 1 ? 'bg-slate-200 text-slate-800' : idx === 2 ? 'bg-orange-100 text-orange-800' : 'bg-gray-100 text-gray-600'"
              >
                {{ idx + 1 }}
              </span>
              <div class="min-w-0">
                <div class="font-bold text-xs text-gray-900 group-hover:text-indigo-600 truncate transition-colors">
                  {{ st.store_name }}
                </div>
                <div class="text-[11px] text-gray-400 font-mono flex items-center gap-1.5 mt-0.5 truncate">
                  <span>{{ st.store_code }}</span>
                  <span v-if="st.store_address">&bull; {{ st.store_address }}</span>
                  <span class="text-indigo-600 font-semibold">&bull; {{ st.allocations_count }} Alokasi</span>
                </div>
              </div>
            </div>

            <div class="text-right shrink-0 flex items-center gap-2">
              <div>
                <div class="text-xs font-bold font-mono text-indigo-900">
                  {{ formatRupiah(st.total_value) }}
                </div>
                <div class="text-[11px] text-gray-500 font-mono mt-0.5 flex items-center justify-end gap-1">
                  <span>+{{ formatQuantity(st.total_quantity) }} Unit</span>
                  <span
                    v-if="st.total_pulled_quantity > 0"
                    class="text-amber-600 font-medium"
                  >/ -{{ formatQuantity(st.total_pulled_quantity) }} Rsk</span>
                </div>
              </div>
              <span
                aria-hidden="true"
                class="p-1 rounded text-gray-400 group-hover:text-indigo-600 group-hover:bg-indigo-50 transition-colors"
              >
                <svg
                  class="w-4 h-4"
                  fill="none"
                  stroke="currentColor"
                  viewBox="0 0 24 24"
                ><path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  stroke-width="2"
                  d="M9 5l7 7-7 7"
                /></svg>
              </span>
            </div>
          </button>
        </div>

        <!-- Card Footer -->
        <div class="pt-2 border-t border-gray-100 text-[11px] text-gray-400 flex items-center justify-between">
          <span>Klik baris toko untuk melihat rincian dokumen & unit alokasi</span>
          <span class="font-mono">{{ sortedTopStores.length }} Toko tercatat</span>
        </div>
      </div>
    </div>

    <div
      v-if="hasAnyFilterActiveBadge"
      class="bg-indigo-50/60 rounded-xl border border-indigo-100 px-3 py-2 flex flex-wrap items-center justify-between gap-2 text-xs"
    >
      <div class="flex items-center gap-2 flex-wrap">
        <span class="text-[11px] font-bold text-indigo-900 flex items-center gap-1">
          <svg
            class="w-3.5 h-3.5 text-indigo-600"
            fill="none"
            stroke="currentColor"
            viewBox="0 0 24 24"
          ><path
            stroke-linecap="round"
            stroke-linejoin="round"
            stroke-width="2"
            d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"
          /></svg>
          Filter Aktif:
        </span>

        <!-- Store Chip -->
        <span
          v-if="filters.store_id"
          class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-medium bg-white border border-indigo-200 text-indigo-800 shadow-2xs"
        >
          <span>Toko: {{ activeStoreName }}</span>
          <button
            type="button"
            class="text-indigo-400 hover:text-indigo-800 font-bold ml-0.5 cursor-pointer"
            @click="clearStoreFilter"
          >&times;</button>
        </span>

        <!-- Product Chip -->
        <span
          v-if="filters.product_id"
          class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-medium bg-white border border-emerald-200 text-emerald-800 shadow-2xs"
        >
          <span>Item: {{ activeProductName }}</span>
          <button
            type="button"
            class="text-emerald-400 hover:text-emerald-800 font-bold ml-0.5 cursor-pointer"
            @click="clearProductFilter"
          >&times;</button>
        </span>

        <!-- Date Chip -->
        <span
          v-if="hasActiveDates"
          class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-medium bg-white border border-indigo-200 text-indigo-800 shadow-2xs"
        >
          <span>Periode: {{ formatDateIndo(filters.start_date) }} - {{ formatDateIndo(filters.end_date) }}</span>
          <button
            type="button"
            class="text-indigo-400 hover:text-indigo-800 font-bold ml-0.5 cursor-pointer"
            @click="clearDates"
          >&times;</button>
        </span>

        <!-- Search Chip -->
        <span
          v-if="filters.search"
          class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-medium bg-white border border-gray-200 text-gray-800 shadow-2xs"
        >
          <span>Pencarian: "{{ filters.search }}"</span>
          <button
            type="button"
            class="text-gray-400 hover:text-gray-800 font-bold ml-0.5 cursor-pointer"
            @click="clearSearch"
          >&times;</button>
        </span>
      </div>

      <button
        type="button"
        class="text-[11px] text-rose-600 hover:text-rose-800 font-semibold cursor-pointer underline"
        @click="resetFilters"
      >
        Hapus Semua Filter
      </button>
    </div>

    <div class="overflow-x-auto shadow-2xs border border-gray-200 rounded-xl bg-white custom-scrollbar">
      <div class="px-3.5 py-2 border-b border-gray-100 flex items-center justify-between bg-gray-50/50">
        <div class="flex items-center gap-2">
          <span class="text-xs font-bold text-gray-800 uppercase tracking-wider">
            Rincian Seluruh Transaksi Alokasi
          </span>
          <span class="px-2 py-0.2 rounded-full text-[11px] font-bold bg-gray-200 text-gray-700">
            {{ store.pagination?.total || 0 }} Baris
          </span>
        </div>
        <div class="text-[11px] text-gray-400">
          Klik nama Toko atau Produk untuk membuka rincian alokasi spesifik
        </div>
      </div>

      <table class="w-full text-left text-xs border-collapse mobile-stack-table">
        <thead class="sticky top-0 bg-gray-50/95 backdrop-blur-xs z-10">
          <tr class="text-gray-600 font-semibold border-b border-gray-200 text-[11px]">
            <th class="py-1.5 px-1.5 w-8 text-center whitespace-nowrap">
              No.
            </th>
            <th class="py-1.5 px-2 whitespace-nowrap">
              No. Alokasi & Tanggal
            </th>
            <th class="py-1.5 px-2 whitespace-nowrap">
              Toko
            </th>
            <th class="py-1.5 px-2 whitespace-nowrap">
              Teknisi / Lokasi
            </th>
            <th class="py-1.5 px-2 whitespace-nowrap">
              Unit Dipasang (GOOD)
            </th>
            <th class="py-1.5 px-2 text-right whitespace-nowrap">
              Harga Satuan
            </th>
            <th class="py-1.5 px-2 text-right w-16 whitespace-nowrap">
              Qty
            </th>
            <th class="py-1.5 px-2 text-right whitespace-nowrap">
              Total Nilai (Rp)
            </th>
            <th class="py-1.5 px-2 whitespace-nowrap">
              S/N Baru
            </th>
            <th class="py-1.5 px-2 whitespace-nowrap">
              Unit Ditarik (DEFECTIVE)
            </th>
            <th class="py-1.5 px-2 text-right w-16 whitespace-nowrap">
              Qty
            </th>
            <th class="py-1.5 px-2 whitespace-nowrap">
              S/N Rusak
            </th>
            <th class="py-1.5 px-2 whitespace-nowrap">
              Alasan Kerusakan
            </th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 bg-white">
          <tr v-if="store.loading && store.data.length === 0">
            <td
              colspan="13"
              class="py-8 text-center text-xs text-gray-400"
            >
              <div class="flex items-center justify-center gap-2">
                <svg
                  class="w-4 h-4 animate-spin text-indigo-600"
                  fill="none"
                  viewBox="0 0 24 24"
                >
                  <circle
                    class="opacity-25"
                    cx="12"
                    cy="12"
                    r="10"
                    stroke="currentColor"
                    stroke-width="4"
                  />
                  <path
                    class="opacity-75"
                    fill="currentColor"
                    d="M4 12a8 8 0 018-8v8H4z"
                  />
                </svg>
                <span>Memuat data histori alokasi...</span>
              </div>
            </td>
          </tr>
          <BaseTableEmpty
            v-else-if="!store.loading && store.data.length === 0"
            :colspan="13"
            message="Tidak ada data alokasi yang sesuai filter."
            :hint="isAnyFilterActive ? 'Silakan sesuaikan parameter pencarian atau filter yang dipilih.' : 'Belum ada data histori alokasi toko yang tercatat.'"
          />
          <tr
            v-for="(row, idx) in store.data"
            :key="row.id"
            class="hover:bg-gray-50/80 transition-colors"
          >
            <td
              class="py-1.5 px-1.5 text-center text-gray-400 font-mono text-[11px] whitespace-nowrap"
              data-label="No."
            >
              {{ rowNumber(idx) }}
            </td>
            <td
              class="py-1.5 px-2 text-[11px] whitespace-nowrap"
              data-label="No. Alokasi & Tanggal"
            >
              <div class="font-mono font-medium text-indigo-600">
                {{ row.allocation_number }}
              </div>
              <div class="text-[11px] text-gray-400">
                {{ row.allocated_at }}
              </div>
            </td>
            <td
              class="py-1.5 px-2 text-[11px] whitespace-nowrap"
              data-label="Toko"
            >
              <button
                type="button"
                class="text-left font-medium text-gray-900 hover:text-indigo-600 hover:underline cursor-pointer block group"
                title="Klik untuk melihat rincian alokasi toko ini"
                @click="openStoreDetail({ store_id: row.store_id, store_name: row.store_name, store_code: row.store_code, store_address: row.store_address })"
              >
                <span>{{ row.store_name }}</span>
                <span class="text-[11px] text-gray-400 font-mono block group-hover:text-indigo-500">
                  {{ row.store_code }} {{ row.store_address ? `• ${row.store_address}` : '' }}
                </span>
              </button>
            </td>
            <td
              class="py-1.5 px-2 text-[11px] whitespace-nowrap"
              data-label="Teknisi / Lokasi"
            >
              <div class="font-medium text-gray-900">
                {{ row.technician_name }}
              </div>
              <div class="text-[11px] text-gray-400">
                {{ row.technician_location_name }}
              </div>
            </td>
            <td
              class="py-1.5 px-2 text-[11px] whitespace-nowrap"
              data-label="Unit Dipasang (GOOD)"
            >
              <button
                type="button"
                class="text-left font-medium text-emerald-900 hover:text-indigo-600 hover:underline cursor-pointer block group"
                title="Klik untuk melihat rincian alokasi produk ini"
                @click="openProductDetail({ product_id: row.product_id, product_name: row.product_name, product_sku: row.product_sku, unit_price: row.unit_price })"
              >
                <span>{{ row.product_name }}</span>
                <span class="text-[11px] font-mono text-gray-400 block group-hover:text-indigo-500">
                  SKU: {{ row.product_sku }}
                </span>
              </button>
            </td>
            <td
              class="py-1.5 px-2 text-right font-mono text-gray-700 text-[11px] whitespace-nowrap"
              data-label="Harga Satuan"
            >
              {{ formatRupiah(row.unit_price) }}
            </td>
            <td
              class="py-1.5 px-2 text-right font-mono font-bold text-emerald-700 text-[11px] whitespace-nowrap"
              data-label="Qty"
            >
              {{ formatQuantity(row.quantity) }}
            </td>
            <td
              class="py-1.5 px-2 text-right font-mono font-bold text-indigo-700 text-[11px] whitespace-nowrap"
              data-label="Total Nilai (Rp)"
            >
              {{ formatRupiah(row.total_value) }}
            </td>
            <td
              class="py-1.5 px-2 font-mono text-gray-700 text-[11px] whitespace-nowrap"
              data-label="S/N Baru"
            >
              {{ row.serial_number || '-' }}
            </td>
            <td
              class="py-1.5 px-2 text-[11px] whitespace-nowrap"
              data-label="Unit Ditarik (DEFECTIVE)"
            >
              <div
                v-if="row.pulled_product_name"
                class="font-medium text-amber-900"
              >
                {{ row.pulled_product_name }}
                <div class="text-[11px] font-mono text-gray-400">
                  SKU: {{ row.pulled_product_sku }}
                </div>
              </div>
              <span
                v-else
                class="text-gray-400 italic text-[11px]"
              >-</span>
            </td>
            <td
              class="py-1.5 px-2 text-right font-mono font-bold text-amber-700 text-[11px] whitespace-nowrap"
              data-label="Qty"
            >
              {{ row.pulled_quantity ? formatQuantity(row.pulled_quantity) : '-' }}
            </td>
            <td
              class="py-1.5 px-2 font-mono text-gray-700 text-[11px] whitespace-nowrap"
              data-label="S/N Rusak"
            >
              {{ row.pulled_serial_number || '-' }}
            </td>
            <td
              class="py-1.5 px-2 text-gray-700 text-[11px]"
              data-label="Alasan Kerusakan"
            >
              {{ row.defective_reason || '-' }}
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <BasePagination
      :pagination="store.pagination"
      :loading="store.loading"
      @change="fetchData"
    />

    <div
      v-if="showDetailModal"
      role="dialog"
      aria-modal="true"
      class="fixed inset-0 z-50 flex items-end sm:items-center justify-center p-0 sm:p-4 bg-gray-900/60 backdrop-blur-xs"
    >
      <div class="bg-white rounded-t-2xl sm:rounded-2xl pb-safe shadow-2xl border border-gray-200 max-w-5xl w-full max-h-[90vh] flex flex-col overflow-hidden animate-in fade-in zoom-in duration-150">
        <!-- Modal Header -->
        <div class="px-5 py-3.5 border-b border-gray-200 flex items-center justify-between bg-gray-50">
          <div class="flex items-center gap-2.5">
            <span
              class="p-2 rounded-xl text-white"
              :class="detailType === 'store' ? 'bg-indigo-600' : 'bg-emerald-600'"
            >
              <svg
                v-if="detailType === 'store'"
                class="w-5 h-5"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
              ><path
                stroke-linecap="round"
                stroke-linejoin="round"
                stroke-width="2"
                d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"
              /></svg>
              <svg
                v-else
                class="w-5 h-5"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
              ><path
                stroke-linecap="round"
                stroke-linejoin="round"
                stroke-width="2"
                d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"
              /></svg>
            </span>
            <div>
              <h2 class="text-sm font-bold text-gray-900 leading-tight">
                {{ modalTitle }}
              </h2>
              <p class="text-[11px] text-gray-500 mt-0.5">
                {{ modalSubtitle }}
              </p>
            </div>
          </div>

          <div class="flex items-center gap-2">
            <button
              type="button"
              class="px-3 py-1.5 rounded-lg border border-indigo-200 bg-indigo-50 text-indigo-700 text-xs font-semibold hover:bg-indigo-100 transition-colors cursor-pointer flex items-center gap-1.5 shadow-2xs"
              @click="applyFilterFromDetail"
            >
              <svg
                class="w-3.5 h-3.5"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
              ><path
                stroke-linecap="round"
                stroke-linejoin="round"
                stroke-width="2"
                d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"
              /></svg>
              <span>Terapkan ke Tabel Utama</span>
            </button>
            <button
              type="button"
              class="text-gray-400 hover:text-gray-600 p-1.5 cursor-pointer text-base leading-none"
              @click="showDetailModal = false"
            >
              &times;
            </button>
          </div>
        </div>

        <!-- Modal Summary Cards -->
        <div
          v-if="detailSummary"
          class="p-4 border-b border-gray-100 bg-white grid grid-cols-2 sm:grid-cols-4 gap-2.5"
        >
          <div class="bg-gray-50 rounded-lg p-2.5 border border-gray-200">
            <div class="text-[11px] text-gray-500 uppercase font-semibold">
              Total Dokumen
            </div>
            <div class="text-sm font-bold font-mono text-gray-900 mt-0.5">
              {{ detailSummary.total_allocations }} Dokumen
            </div>
          </div>
          <div class="bg-emerald-50 rounded-lg p-2.5 border border-emerald-200">
            <div class="text-[11px] text-emerald-800 uppercase font-semibold">
              Unit Dipasang (GOOD)
            </div>
            <div class="text-sm font-bold font-mono text-emerald-900 mt-0.5">
              +{{ formatQuantity(detailSummary.total_installed) }} Unit
            </div>
          </div>
          <div class="bg-amber-50 rounded-lg p-2.5 border border-amber-200">
            <div class="text-[11px] text-amber-800 uppercase font-semibold">
              Unit Ditarik (DEFECTIVE)
            </div>
            <div class="text-sm font-bold font-mono text-amber-900 mt-0.5">
              -{{ formatQuantity(detailSummary.total_pulled) }} Unit
            </div>
          </div>
          <div class="bg-indigo-50 rounded-lg p-2.5 border border-indigo-200">
            <div class="text-[11px] text-indigo-800 uppercase font-semibold">
              Total Nilai Pembebanan
            </div>
            <div class="text-sm font-bold font-mono text-indigo-900 mt-0.5">
              {{ formatRupiah(detailSummary.total_value) }}
            </div>
          </div>
        </div>

        <!-- Modal Detail Table Body -->
        <div class="flex-1 overflow-y-auto overflow-x-auto p-4 custom-scrollbar">
          <table class="min-w-full divide-y divide-gray-200 text-xs mobile-stack-table">
            <thead class="bg-gray-50 text-gray-600 font-semibold sticky top-0 z-10 shadow-2xs">
              <tr>
                <th class="py-2 px-2 text-center w-8">
                  No.
                </th>
                <th class="py-2 px-2 text-left">
                  No. Alokasi & Tanggal
                </th>
                <th
                  v-if="detailType === 'product'"
                  class="py-2 px-2 text-left"
                >
                  Toko Tujuan
                </th>
                <th
                  v-if="detailType === 'store'"
                  class="py-2 px-2 text-left"
                >
                  Produk Dipasang
                </th>
                <th class="py-2 px-2 text-left">
                  Teknisi
                </th>
                <th class="py-2 px-2 text-right">
                  Qty
                </th>
                <th class="py-2 px-2 text-right">
                  Nilai (Rp)
                </th>
                <th class="py-2 px-2 text-left">
                  S/N Baru
                </th>
                <th class="py-2 px-2 text-left">
                  Unit Ditarik (DEFECTIVE)
                </th>
                <th class="py-2 px-2 text-left">
                  Alasan Kerusakan
                </th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 bg-white">
              <tr
                v-if="detailLoading"
                class="text-center"
              >
                <td
                  colspan="10"
                  class="py-8 text-gray-400"
                >
                  <div class="flex items-center justify-center gap-2">
                    <svg
                      class="w-4 h-4 animate-spin text-indigo-600"
                      fill="none"
                      viewBox="0 0 24 24"
                    >
                      <circle
                        class="opacity-25"
                        cx="12"
                        cy="12"
                        r="10"
                        stroke="currentColor"
                        stroke-width="4"
                      />
                      <path
                        class="opacity-75"
                        fill="currentColor"
                        d="M4 12a8 8 0 018-8v8H4z"
                      />
                    </svg>
                    <span>Memuat rincian alokasi...</span>
                  </div>
                </td>
              </tr>
              <tr
                v-else-if="detailData.length === 0"
                class="text-center"
              >
                <td
                  colspan="10"
                  class="py-8 text-gray-400 italic"
                >
                  Tidak ada data alokasi untuk filter periode yang dipilih.
                </td>
              </tr>
              <tr
                v-for="(row, idx) in detailData"
                :key="row.id"
                class="hover:bg-gray-50/80 transition-colors"
              >
                <td
                  class="py-2 px-2 text-center text-gray-400 font-mono text-[11px]"
                  data-label="No."
                >
                  {{ idx + 1 }}
                </td>
                <td
                  class="py-2 px-2 whitespace-nowrap"
                  data-label="No. Alokasi & Tanggal"
                >
                  <div class="font-mono font-bold text-indigo-600">
                    {{ row.allocation_number }}
                  </div>
                  <div class="text-[11px] text-gray-400">
                    {{ row.allocated_at }}
                  </div>
                </td>
                <td
                  v-if="detailType === 'product'"
                  class="py-2 px-2 whitespace-nowrap"
                  data-label="Toko Tujuan"
                >
                  <div class="font-bold text-gray-900">
                    {{ row.store_name }}
                  </div>
                  <div class="text-[11px] text-gray-400 font-mono">
                    {{ row.store_code }}
                  </div>
                </td>
                <td
                  v-if="detailType === 'store'"
                  class="py-2 px-2 whitespace-nowrap"
                  data-label="Produk Dipasang"
                >
                  <div class="font-bold text-emerald-900">
                    {{ row.product_name }}
                  </div>
                  <div class="text-[11px] text-gray-400 font-mono">
                    SKU: {{ row.product_sku }}
                  </div>
                </td>
                <td
                  class="py-2 px-2 whitespace-nowrap"
                  data-label="Teknisi"
                >
                  <div class="font-medium text-gray-800">
                    {{ row.technician_name }}
                  </div>
                  <div class="text-[11px] text-gray-400">
                    {{ row.technician_location_name }}
                  </div>
                </td>
                <td
                  class="py-2 px-2 text-right font-mono font-bold text-emerald-700 whitespace-nowrap"
                  data-label="Qty"
                >
                  {{ formatQuantity(row.quantity) }}
                </td>
                <td
                  class="py-2 px-2 text-right font-mono font-bold text-indigo-700 whitespace-nowrap"
                  data-label="Nilai (Rp)"
                >
                  {{ formatRupiah(row.total_value) }}
                </td>
                <td
                  class="py-2 px-2 font-mono text-gray-700 whitespace-nowrap"
                  data-label="S/N Baru"
                >
                  {{ row.serial_number || '-' }}
                </td>
                <td
                  class="py-2 px-2 whitespace-nowrap"
                  data-label="Unit Ditarik (DEFECTIVE)"
                >
                  <div
                    v-if="row.pulled_product_name"
                    class="font-medium text-amber-900"
                  >
                    {{ row.pulled_product_name }}
                    <span
                      v-if="row.pulled_serial_number"
                      class="text-[11px] font-mono text-gray-500 block"
                    >S/N: {{ row.pulled_serial_number }}</span>
                  </div>
                  <span
                    v-else
                    class="text-gray-400 italic"
                  >-</span>
                </td>
                <td
                  class="py-2 px-2 text-gray-700 max-w-xs truncate"
                  data-label="Alasan Kerusakan"
                >
                  {{ row.defective_reason || '-' }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Modal Footer -->
        <div class="px-5 py-3 border-t border-gray-200 bg-gray-50 flex items-center justify-between text-xs">
          <div class="text-gray-500 text-[11px]">
            Menampilkan {{ detailData.length }} transaksi alokasi
          </div>
          <button
            type="button"
            class="px-4 py-1.5 rounded-lg border border-gray-300 bg-white text-gray-700 hover:bg-gray-100 font-semibold cursor-pointer shadow-2xs transition-colors"
            @click="showDetailModal = false"
          >
            Tutup
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRoute } from 'vue-router';
import { useStoreAllocationReportStore } from '../stores/useStoreAllocationReportStore';
import { useReportCsvExportStore } from '../stores/useReportCsvExportStore';
import { storeApi } from '@/features/store/api/store_api';
import { reportingApi } from '../api/reportingApi';
import { formatQuantity, formatRupiah } from '@/shared/utils/formatters';
import BaseHubTabs from '@/shared/components/BaseHubTabs.vue';
import { getStoreAllocationHubTabs } from '@/shared/layouts/navigation/navigationPermissions';
import ReportExportControl from '../components/ReportExportControl.vue';
import BasePagination from '@/shared/components/BasePagination.vue';
import BaseTableEmpty from '@/shared/components/BaseTableEmpty.vue';
import { useEscapeKey } from '@/shared/composables/useEscapeKey';

const route = useRoute();
const store = useStoreAllocationReportStore();
const exportStore = useReportCsvExportStore();

const stores = ref([]);
const showDateFilter = ref(false);
const selectedPreset = ref(''); // '1m', '3m', '6m', '1y', 'custom', ''

const filters = reactive({
    start_date: '',
    end_date: '',
    store_id: '',
    product_id: '',
    search: '',
});

const allocationHubTabs = computed(() =>
    getStoreAllocationHubTabs({
        search: filters.search,
        store_id: filters.store_id,
        start_date: filters.start_date,
        end_date: filters.end_date,
    })
);

// Ranking Sort Controls
const topProductSort = ref('quantity'); // 'quantity' | 'value'
const topStoreSort = ref('value'); // 'value' | 'quantity'

// Drilldown Detail Modal States
const showDetailModal = ref(false);

useEscapeKey(showDetailModal, () => {
    showDetailModal.value = false;
});
const detailType = ref('store'); // 'store' | 'product'
const detailTarget = ref(null);
const detailLoading = ref(false);
const detailData = ref([]);
const detailSummary = ref(null);

const hasActiveDates = computed(() => Boolean(filters.start_date || filters.end_date));
const isAnyFilterActive = computed(() => Boolean(filters.search || filters.store_id || filters.product_id || filters.start_date || filters.end_date));
const hasAnyFilterActiveBadge = computed(() => Boolean(filters.store_id || filters.product_id || hasActiveDates.value || filters.search));

const presetLabel = computed(() => {
    switch (selectedPreset.value) {
        case '1m': return '1 Bulan Terakhir';
        case '3m': return '3 Bulan Terakhir';
        case '6m': return '6 Bulan Terakhir';
        case '1y': return '1 Tahun Terakhir';
        case 'custom': return 'Kustom Tanggal';
        default: return '';
    }
});

const sortedTopProducts = computed(() => {
    const list = [...(store.topProducts || [])];
    if (topProductSort.value === 'value') {
        return list.sort((a, b) => Number(b.total_value) - Number(a.total_value));
    }
    return list.sort((a, b) => Number(b.total_quantity) - Number(a.total_quantity));
});

const sortedTopStores = computed(() => {
    const list = [...(store.topStores || [])];
    if (topStoreSort.value === 'quantity') {
        return list.sort((a, b) => Number(b.total_quantity) - Number(a.total_quantity));
    }
    return list.sort((a, b) => Number(b.total_value) - Number(a.total_value));
});

const activeStoreName = computed(() => {
    if (!filters.store_id) return '';
    const st = stores.value.find(s => String(s.id) === String(filters.store_id));
    return st ? `${st.name} (${st.code})` : `Toko #${filters.store_id}`;
});

const activeProductName = computed(() => {
    if (!filters.product_id) return '';
    const prod = (store.topProducts || []).find(p => String(p.product_id) === String(filters.product_id));
    return prod ? `${prod.product_name}` : `Produk #${filters.product_id}`;
});

const modalTitle = computed(() => {
    if (!detailTarget.value) return 'Rincian Alokasi';
    if (detailType.value === 'store') {
        return `Rincian Pembebanan Toko: ${detailTarget.value.store_name} (${detailTarget.value.store_code || '-'})`;
    }
    return `Rincian Alokasi Produk: ${detailTarget.value.product_name}`;
});

const modalSubtitle = computed(() => {
    const dateRange = hasActiveDates.value
        ? `Periode: ${formatDateIndo(filters.start_date)} - ${formatDateIndo(filters.end_date)}`
        : 'Seluruh Periode Tercatat';
    if (detailType.value === 'store') {
        const addr = detailTarget.value?.store_address ? ` • ${detailTarget.value.store_address}` : '';
        return `${dateRange}${addr}`;
    }
    const sku = detailTarget.value?.product_sku ? `SKU: ${detailTarget.value.product_sku}` : '';
    const price = detailTarget.value?.unit_price ? ` • Harga: ${formatRupiah(detailTarget.value.unit_price)}` : '';
    return `${sku}${price} • ${dateRange}`;
});

const loadStores = async () => {
    try {
        const res = await storeApi.getAll({ is_active: 1, per_page: 500 });
        stores.value = res.data?.data?.data || res.data?.data || [];
    } catch {
        // quiet error
    }
};

let searchTimer = null;
const handleSearch = () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        fetchData(1);
    }, 300);
};

const applyPreset = (preset) => {
    selectedPreset.value = preset;
    if (!preset) {
        filters.start_date = '';
        filters.end_date = '';
        showDateFilter.value = false;
        fetchData(1);
        return;
    }
    const now = new Date();
    const end = now.toISOString().split('T')[0];
    const start = new Date(now);
    if (preset === '1m') start.setDate(start.getDate() - 30);
    else if (preset === '3m') start.setDate(start.getDate() - 90);
    else if (preset === '6m') start.setDate(start.getDate() - 180);
    else if (preset === '1y') start.setDate(start.getDate() - 365);

    filters.start_date = start.toISOString().split('T')[0];
    filters.end_date = end;
    showDateFilter.value = false;
    fetchData(1);
};

const toggleCustomDate = () => {
    showDateFilter.value = !showDateFilter.value;
    if (showDateFilter.value) {
        selectedPreset.value = 'custom';
    }
};

const handleCustomDateChange = () => {
    selectedPreset.value = 'custom';
    fetchData(1);
};

const clearDates = () => {
    filters.start_date = '';
    filters.end_date = '';
    selectedPreset.value = '';
    fetchData(1);
};

const clearStoreFilter = () => {
    filters.store_id = '';
    fetchData(1);
};

const clearProductFilter = () => {
    filters.product_id = '';
    fetchData(1);
};

const clearSearch = () => {
    filters.search = '';
    fetchData(1);
};

const resetFilters = () => {
    filters.start_date = '';
    filters.end_date = '';
    filters.store_id = '';
    filters.product_id = '';
    filters.search = '';
    selectedPreset.value = '';
    showDateFilter.value = false;
    fetchData(1);
};

const fetchData = (page = 1) => {
    const params = {
        page,
        start_date: filters.start_date || undefined,
        end_date: filters.end_date || undefined,
        store_id: filters.store_id || undefined,
        product_id: filters.product_id || undefined,
        search: filters.search || undefined,
    };
    store.fetchReport(params);
};

// Open Drilldown Detail for Store
const openStoreDetail = async (st) => {
    detailType.value = 'store';
    detailTarget.value = st;
    showDetailModal.value = true;
    detailLoading.value = true;
    detailData.value = [];
    detailSummary.value = null;

    try {
        const res = await reportingApi.getStoreAllocations({
            store_id: st.store_id || st.id,
            start_date: filters.start_date || undefined,
            end_date: filters.end_date || undefined,
            per_page: 100,
        });
        detailData.value = res.data?.data || [];
        detailSummary.value = res.data?.meta?.summary || null;
    } catch (err) {
        console.error('Gagal memuat rincian alokasi toko:', err);
    } finally {
        detailLoading.value = false;
    }
};

// Open Drilldown Detail for Product
const openProductDetail = async (prod) => {
    detailType.value = 'product';
    detailTarget.value = prod;
    showDetailModal.value = true;
    detailLoading.value = true;
    detailData.value = [];
    detailSummary.value = null;

    try {
        const res = await reportingApi.getStoreAllocations({
            product_id: prod.product_id || prod.id,
            start_date: filters.start_date || undefined,
            end_date: filters.end_date || undefined,
            per_page: 100,
        });
        detailData.value = res.data?.data || [];
        detailSummary.value = res.data?.meta?.summary || null;
    } catch (err) {
        console.error('Gagal memuat rincian alokasi produk:', err);
    } finally {
        detailLoading.value = false;
    }
};

// Apply drilldown target to main table filter
const applyFilterFromDetail = () => {
    if (detailType.value === 'store' && detailTarget.value) {
        filters.store_id = detailTarget.value.store_id || detailTarget.value.id;
        filters.product_id = '';
    } else if (detailType.value === 'product' && detailTarget.value) {
        filters.product_id = detailTarget.value.product_id || detailTarget.value.id;
    }
    showDetailModal.value = false;
    fetchData(1);
};

const exportCsv = (format = 'xlsx') => {
    const exportFormat = typeof format === 'string' && (format.toLowerCase() === 'csv' || format.toLowerCase() === 'xlsx')
        ? format.toLowerCase()
        : 'xlsx';
    const params = {
        start_date: filters.start_date || undefined,
        end_date: filters.end_date || undefined,
        store_id: filters.store_id || undefined,
        product_id: filters.product_id || undefined,
        search: filters.search || undefined,
        format: exportFormat,
    };
    exportStore.exportReport('store-allocations', params);
};

const rowNumber = (idx) => {
    if (!store.pagination) return idx + 1;
    return (store.pagination.current_page - 1) * store.pagination.per_page + idx + 1;
};

const formatDateIndo = (dateStr) => {
    if (!dateStr) return '-';
    const parts = dateStr.split('-');
    if (parts.length !== 3) return dateStr;
    return `${parts[2]}/${parts[1]}/${parts[0]}`;
};

const formatMonthLabel = (periodMonth) => {
    if (!periodMonth) return '-';
    const [year, month] = periodMonth.split('-');
    const monthNames = [
        'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
        'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'
    ];
    const mIdx = parseInt(month, 10) - 1;
    return `${monthNames[mIdx] || month} ${year}`;
};

onMounted(() => {
    if (route.query.store_id) {
        filters.store_id = String(route.query.store_id);
    }
    if (route.query.search) {
        filters.search = String(route.query.search);
    }
    if (route.query.start_date && route.query.end_date) {
        filters.start_date = String(route.query.start_date);
        filters.end_date = String(route.query.end_date);
        selectedPreset.value = 'custom';
        showDateFilter.value = true;
    }
    loadStores();
    fetchData(1);
});
</script>
