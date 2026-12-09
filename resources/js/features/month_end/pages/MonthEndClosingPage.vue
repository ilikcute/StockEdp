<template>
  <div class="space-y-3">
    <div class="bg-white rounded-xl border border-gray-200 px-4 py-3 shadow-2xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
      <div>
        <h1 class="text-base font-bold text-gray-900 leading-tight flex items-center gap-2">
          <svg
            class="w-5 h-5 text-rose-600"
            fill="none"
            stroke="currentColor"
            viewBox="0 0 24 24"
          >
            <path
              stroke-linecap="round"
              stroke-linejoin="round"
              stroke-width="2"
              d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"
            />
          </svg>
          Tutup Buku Bulanan (Month-End Closing)
        </h1>
        <p class="text-xs text-gray-500 mt-0.5">
          Kunci periode transaksi persediaan dan bekukan saldo akhir bulanan (<span class="italic">snapshot</span>) untuk audit serta laporan keuangan FAD/BIC.
        </p>
      </div>

      <!-- Action Buttons -->
      <div class="flex items-center gap-2">
        <button
          type="button"
          class="inline-flex items-center gap-1.5 rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-xs font-semibold text-gray-700 shadow-2xs hover:bg-gray-50 transition-colors cursor-pointer"
          :disabled="loading"
          @click="fetchPeriods"
        >
          <svg
            class="w-3.5 h-3.5 text-gray-500"
            :class="{ 'animate-spin': loading }"
            fill="none"
            stroke="currentColor"
            viewBox="0 0 24 24"
          >
            <path
              stroke-linecap="round"
              stroke-linejoin="round"
              stroke-width="2"
              d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"
            />
          </svg>
          <span>Refresh</span>
        </button>

        <button
          v-if="canClosePeriod"
          type="button"
          class="inline-flex items-center gap-1.5 rounded-lg bg-rose-600 px-3.5 py-1.5 text-xs font-semibold text-white shadow-xs hover:bg-rose-700 transition-colors cursor-pointer whitespace-nowrap"
          @click="openCloseModal()"
        >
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
              d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"
            />
          </svg>
          <span>Tutup Buku Periode</span>
        </button>
      </div>
    </div>

    <!-- Approaching Period Close Warning Banner (H-3) -->
    <div
      v-if="approachingAlert"
      class="rounded-xl p-3.5 border transition-all flex items-start justify-between gap-3 shadow-2xs"
      :class="approachingAlert.is_imminent ? 'bg-rose-50 border-rose-200 text-rose-900' : 'bg-amber-50 border-amber-200 text-amber-900'"
    >
      <div class="flex items-start gap-2.5">
        <span
          class="p-1 rounded-lg shrink-0 mt-0.5"
          :class="approachingAlert.is_imminent ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-700'"
        >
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
        </span>
        <div>
          <h3 class="font-bold text-xs">
            Peringatan: Periode {{ approachingAlert.month_name }} Mendekati Batas Akhir Penutupan (Sisa {{ approachingAlert.days_remaining }} Hari)
          </h3>
          <p
            class="text-[11px] mt-0.5"
            :class="approachingAlert.is_imminent ? 'text-rose-800' : 'text-amber-800'"
          >
            {{ approachingAlert.message }}
          </p>
        </div>
      </div>
      <button
        v-if="canClosePeriod"
        type="button"
        class="shrink-0 px-3 py-1.5 text-xs font-semibold rounded-lg shadow-2xs transition-colors cursor-pointer"
        :class="approachingAlert.is_imminent ? 'bg-rose-600 hover:bg-rose-700 text-white' : 'bg-amber-600 hover:bg-amber-700 text-white'"
        @click="openCloseModal()"
      >
        Tutup Buku Sekarang
      </button>
    </div>

    <!-- Alert / Toast Messages -->
    <div
      v-if="feedbackMessage"
      class="rounded-xl border p-3 flex items-start justify-between gap-3 text-xs"
      :class="feedbackType === 'success' ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-rose-50 border-rose-200 text-rose-800'"
    >
      <div class="flex items-center gap-2">
        <svg
          v-if="feedbackType === 'success'"
          class="w-4 h-4 text-emerald-600 shrink-0"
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
        <svg
          v-else
          class="w-4 h-4 text-rose-600 shrink-0"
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
        <span>{{ feedbackMessage }}</span>
      </div>
      <button
        type="button"
        class="text-gray-400 hover:text-gray-600 cursor-pointer"
        @click="feedbackMessage = ''"
      >
        &times;
      </button>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
      <!-- Card 1: Periode Berjalan -->
      <div class="bg-white rounded-xl border border-gray-200 p-3.5 shadow-2xs flex flex-col justify-between">
        <div class="flex items-center justify-between text-xs text-gray-500">
          <span>Periode Bulan Ini</span>
          <span
            class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold"
            :class="currentMonthPeriod?.status === 'CLOSED' ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700'"
          >
            {{ currentMonthPeriod?.status === 'CLOSED' ? 'DITUTUP' : 'TERBUKA (OPEN)' }}
          </span>
        </div>
        <div class="mt-2">
          <div class="text-sm font-bold text-gray-900">
            {{ currentMonthLabel }}
          </div>
          <div class="text-[11px] text-gray-500 mt-0.5">
            Transaksi aktif diizinkan jika OPEN
          </div>
        </div>
      </div>

      <!-- Card 2: Tutup Buku Terakhir -->
      <div class="bg-white rounded-xl border border-gray-200 p-3.5 shadow-2xs flex flex-col justify-between">
        <div class="text-xs text-gray-500">
          Tutup Buku Terakhir
        </div>
        <div class="mt-2">
          <div class="text-sm font-bold text-gray-900">
            {{ lastClosedPeriod ? lastClosedPeriod.month_name : 'Belum pernah' }}
          </div>
          <div class="text-[11px] text-gray-500 mt-0.5">
            <template v-if="lastClosedPeriod">
              {{ formatTimestamp(lastClosedPeriod.closed_at) }} &bull; {{ lastClosedPeriod.closed_by?.name || 'Sistem' }}
            </template>
            <template v-else>
              Belum ada data penutupan buku
            </template>
          </div>
        </div>
      </div>

      <!-- Card 3: Valuasi Persediaan Terakhir -->
      <div class="bg-white rounded-xl border border-gray-200 p-3.5 shadow-2xs flex flex-col justify-between">
        <div class="flex items-center justify-between text-xs text-gray-500">
          <span>Total Valuasi Terakhir Dibekukan</span>
          <button
            v-if="lastClosedPeriod"
            type="button"
            class="text-[11px] text-indigo-600 hover:text-indigo-800 font-semibold cursor-pointer flex items-center gap-0.5"
            title="Buka rincian valuasi per kategori"
            @click="openSnapshotModal(lastClosedPeriod)"
          >
            <span>Rincian Kategori</span>
            <svg
              class="w-3 h-3"
              fill="none"
              stroke="currentColor"
              viewBox="0 0 24 24"
            >
              <path
                stroke-linecap="round"
                stroke-linejoin="round"
                stroke-width="2"
                d="M9 5l7 7-7 7"
              />
            </svg>
          </button>
        </div>
        <div class="mt-2">
          <div class="text-base font-extrabold text-emerald-600">
            {{ formatRupiah(lastClosedPeriod?.total_valuation || 0) }}
          </div>
          <div class="text-[11px] text-gray-500 mt-0.5">
            {{ formatQuantity(lastClosedPeriod?.total_closing_qty || 0) }} unit barang tersimpan
          </div>
        </div>
      </div>

      <!-- Card 4: Deteksi Transaksi Draft -->
      <div class="bg-white rounded-xl border border-gray-200 p-3.5 shadow-2xs flex flex-col justify-between">
        <div class="flex items-center justify-between text-xs text-gray-500">
          <span>Integritas Dokumen</span>
          <span
            class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold"
            :class="pendingDraftsCount > 0 ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800'"
          >
            {{ pendingDraftsCount > 0 ? `${pendingDraftsCount} Draft Pending` : 'Siap Ditutup' }}
          </span>
        </div>
        <div class="mt-2">
          <div class="text-xs font-semibold text-gray-800">
            {{ pendingDraftsCount > 0 ? 'Ada transaksi belum diposting' : 'Semua transaksi terposting rapi' }}
          </div>
          <div
            class="text-[11px] text-gray-500 mt-0.5 truncate"
            :title="pendingDraftsSummary"
          >
            {{ pendingDraftsSummary || 'Tidak ada draft tertinggal' }}
          </div>
        </div>
      </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-2xs overflow-hidden">
      <div class="px-4 py-3 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex items-center gap-2">
          <h2 class="text-xs font-bold text-gray-800 uppercase tracking-wider">
            Riwayat Periode Pembukuan Bulanan
          </h2>
          <span class="px-2 py-0.5 bg-gray-100 text-gray-600 rounded-full text-[11px] font-bold">
            {{ periods.length }} Periode
          </span>
        </div>

        <!-- Filter Search -->
        <div class="w-full sm:w-64">
          <input
            v-model="searchQuery"
            type="text"
            placeholder="Cari bulan / tahun..."
            class="w-full text-xs rounded-lg border border-gray-200 px-3 py-1.5 focus:border-rose-500 focus:ring-1 focus:ring-rose-500 focus:outline-hidden"
          >
        </div>
      </div>

      <!-- Table Body -->
      <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 text-xs mobile-stack-table">
          <thead class="bg-gray-50 text-gray-600 font-semibold">
            <tr>
              <th
                scope="col"
                class="py-2.5 px-3 text-left"
              >
                Periode
              </th>
              <th
                scope="col"
                class="py-2.5 px-3 text-left"
              >
                Rentang Tanggal
              </th>
              <th
                scope="col"
                class="py-2.5 px-3 text-center"
              >
                Status
              </th>
              <th
                scope="col"
                class="py-2.5 px-3 text-left"
              >
                Ditutup Pada & Oleh
              </th>
              <th
                scope="col"
                class="py-2.5 px-3 text-left"
              >
                Audit Buka Kembali
              </th>
              <th
                scope="col"
                class="py-2.5 px-3 text-right"
              >
                Saldo Fisik
              </th>
              <th
                scope="col"
                class="py-2.5 px-3 text-right"
              >
                Valuasi Persediaan
              </th>
              <th
                scope="col"
                class="py-2.5 px-3 text-center"
              >
                Aksi
              </th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100 bg-white">
            <tr
              v-if="loading"
              class="text-center"
            >
              <td
                colspan="8"
                class="py-8 text-gray-400"
              >
                <div class="flex items-center justify-center gap-2">
                  <svg
                    class="w-4 h-4 animate-spin text-rose-600"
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
                  <span>Memuat data periode...</span>
                </div>
              </td>
            </tr>

            <BaseTableEmpty
              v-else-if="filteredPeriods.length === 0"
              :colspan="8"
              message="Belum ada data periode yang cocok."
              :hint="searchQuery ? 'Silakan sesuaikan kata kunci pencarian Anda.' : 'Silakan lakukan tutup buku pertama untuk membekukan periode.'"
            />

            <tr
              v-for="item in filteredPeriods"
              :key="item.id"
              class="hover:bg-gray-50/80 transition-colors"
            >
              <!-- Periode -->
              <td
                class="py-2.5 px-3 whitespace-nowrap font-bold text-gray-900"
                data-label="Periode"
              >
                <div class="flex items-center gap-1.5">
                  <span class="text-gray-900">{{ item.month_name }}</span>
                  <span class="text-[11px] text-gray-400 font-mono">({{ item.period_key }})</span>
                </div>
              </td>

              <!-- Rentang Tanggal -->
              <td
                class="py-2.5 px-3 whitespace-nowrap text-gray-500 font-mono text-[11px]"
                data-label="Rentang Tanggal"
              >
                {{ formatDateIndo(item.start_date) }} - {{ formatDateIndo(item.end_date) }}
              </td>

              <!-- Status Badge -->
              <td
                class="py-2.5 px-3 whitespace-nowrap text-center"
                data-label="Status"
              >
                <div class="inline-flex flex-col items-center gap-1">
                  <span
                    class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold"
                    :class="item.status === 'CLOSED' ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200'"
                  >
                    <svg
                      v-if="item.status === 'CLOSED'"
                      class="w-3 h-3"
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
                    <svg
                      v-else
                      class="w-3 h-3"
                      fill="none"
                      stroke="currentColor"
                      viewBox="0 0 24 24"
                    >
                      <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z"
                      />
                    </svg>
                    <span>{{ item.status === 'CLOSED' ? 'Ditutup (Closed)' : 'Terbuka (Open)' }}</span>
                  </span>
                  <span
                    v-if="item.latest_reconciliation"
                    class="px-2 py-0.5 rounded-full text-[11px] font-semibold"
                    :class="item.latest_reconciliation.is_stale ? 'bg-gray-100 text-gray-600' : (item.latest_reconciliation.status === 'MATCHED' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800')"
                  >
                    BR: {{ item.latest_reconciliation.is_stale ? 'Rekonsil Ulang' : (item.latest_reconciliation.status === 'MATCHED' ? 'Match' : 'Ada Selisih') }}
                  </span>
                </div>
              </td>

              <!-- Ditutup Pada & Oleh -->
              <td
                class="py-2.5 px-3 whitespace-nowrap text-gray-600"
                data-label="Ditutup Pada & Oleh"
              >
                <template v-if="item.closed_at">
                  <div class="font-medium text-gray-800">
                    {{ item.closed_by?.name || 'Sistem' }}
                  </div>
                  <div class="text-[11px] text-gray-400">
                    {{ formatTimestamp(item.closed_at) }}
                  </div>
                </template>
                <span
                  v-else
                  class="text-gray-400 italic"
                >-</span>
              </td>

              <!-- Jejak Buka Kembali -->
              <td
                class="py-2.5 px-3 max-w-xs truncate text-gray-600"
                data-label="Audit Buka Kembali"
              >
                <template v-if="item.reopened_at">
                  <div class="text-[11px] font-semibold text-amber-700 flex items-center gap-1">
                    <span>Re-open oleh {{ item.reopened_by?.name || 'User' }}</span>
                  </div>
                  <div
                    class="text-[11px] text-gray-400 truncate"
                    :title="item.reopen_reason"
                  >
                    "{{ item.reopen_reason }}"
                  </div>
                </template>
                <span
                  v-else
                  class="text-gray-400 italic"
                >-</span>
              </td>

              <!-- Saldo Fisik -->
              <td
                class="py-2.5 px-3 whitespace-nowrap text-right font-medium text-gray-700"
                data-label="Saldo Fisik"
              >
                {{ item.snapshots_count > 0 ? `${formatQuantity(item.total_closing_qty)} unit` : '-' }}
              </td>

              <!-- Valuasi Persediaan -->
              <td
                class="py-2.5 px-3 whitespace-nowrap text-right font-bold"
                :class="item.total_valuation > 0 ? 'text-emerald-700' : 'text-gray-400'"
                data-label="Valuasi Persediaan"
              >
                {{ item.snapshots_count > 0 ? formatRupiah(item.total_valuation) : '-' }}
              </td>

              <!-- Aksi -->
              <td
                class="py-2.5 px-3 whitespace-nowrap text-center"
                data-label="Aksi"
              >
                <div class="flex items-center justify-center gap-1.5">
                  <!-- Lihat Snapshot -->
                  <button
                    v-if="item.snapshots_count > 0"
                    type="button"
                    class="p-1 text-indigo-600 hover:text-indigo-800 hover:bg-indigo-50 rounded-md transition-colors cursor-pointer"
                    title="Lihat Rincian Snapshot Saldo & Cetak Berita Acara"
                    @click="openSnapshotModal(item)"
                  >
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
                        d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"
                      />
                      <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"
                      />
                    </svg>
                  </button>

                  <!-- Rekonsiliasi PDF BR Cabang -->
                  <button
                    v-if="item.status === 'CLOSED'"
                    type="button"
                    class="p-1 text-emerald-600 hover:text-emerald-800 hover:bg-emerald-50 rounded-md transition-colors cursor-pointer"
                    title="Rekonsiliasi LPP PDF BR Cabang"
                    @click="openBrReconciliationModal(item)"
                  >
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
                  </button>

                  <!-- Tutup Buku -->
                  <button
                    v-if="item.status === 'OPEN' && canClosePeriod"
                    type="button"
                    class="p-1 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded-md transition-colors cursor-pointer"
                    title="Tutup Buku Periode Ini"
                    @click="openCloseModal(item.year, item.month)"
                  >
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
                        d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"
                      />
                    </svg>
                  </button>

                  <!-- Buka Kembali -->
                  <button
                    v-if="item.status === 'CLOSED' && canReopenPeriod"
                    type="button"
                    class="p-1 text-amber-600 hover:text-amber-800 hover:bg-amber-50 rounded-md transition-colors cursor-pointer"
                    title="Buka Kembali Periode (Re-Open)"
                    @click="openReopenModal(item)"
                  >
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
                        d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z"
                      />
                    </svg>
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <div
      v-if="showCloseModal"
      role="dialog"
      aria-modal="true"
      class="fixed inset-0 z-50 flex items-end sm:items-center justify-center p-0 sm:p-4 bg-gray-900/60 backdrop-blur-xs"
    >
      <div class="bg-white rounded-t-2xl sm:rounded-2xl pb-safe shadow-xl border border-gray-200 max-w-lg w-full overflow-hidden animate-in fade-in zoom-in duration-150">
        <!-- Modal Header -->
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between bg-rose-50/50">
          <div class="flex items-center gap-2 text-rose-700 font-bold text-sm">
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
                d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"
              />
            </svg>
            <span>Konfirmasi Tutup Buku Bulanan</span>
          </div>
          <button
            type="button"
            class="text-gray-400 hover:text-gray-600 cursor-pointer"
            @click="showCloseModal = false"
          >
            &times;
          </button>
        </div>

        <!-- Modal Body -->
        <div class="p-5 space-y-4 text-xs">
          <!-- Selection Grid -->
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block text-gray-700 font-semibold mb-1">Tahun</label>
              <select
                v-model.number="closeForm.year"
                class="w-full text-xs rounded-lg border border-gray-200 px-3 py-2 focus:border-rose-500 focus:ring-1 focus:ring-rose-500"
                @change="checkTargetPending"
              >
                <option
                  v-for="y in yearOptions"
                  :key="y"
                  :value="y"
                >
                  {{ y }}
                </option>
              </select>
            </div>
            <div>
              <label class="block text-gray-700 font-semibold mb-1">Bulan</label>
              <select
                v-model.number="closeForm.month"
                class="w-full text-xs rounded-lg border border-gray-200 px-3 py-2 focus:border-rose-500 focus:ring-1 focus:ring-rose-500"
                @change="checkTargetPending"
              >
                <option
                  v-for="(name, idx) in monthNames"
                  :key="idx + 1"
                  :value="idx + 1"
                >
                  {{ name }}
                </option>
              </select>
            </div>
          </div>

          <!-- Pre-closing check Warning -->
          <div
            v-if="modalPendingDocs.length > 0"
            class="bg-amber-50 border border-amber-200 rounded-xl p-3 text-amber-900 space-y-1.5"
          >
            <div class="font-bold flex items-center gap-1.5 text-amber-800">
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
                  d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"
                />
              </svg>
              <span>Perhatian: Transaksi DRAFT Ditemukan</span>
            </div>
            <p class="text-[11px] text-amber-700">
              Terdapat dokumen transaksi pada bulan ini yang belum diposting:
            </p>
            <ul class="list-disc list-inside text-[11px] text-amber-800 space-y-0.5 pl-1 font-medium">
              <li
                v-for="(doc, i) in modalPendingDocs"
                :key="i"
              >
                {{ doc }}
              </li>
            </ul>
            <div class="pt-2 border-t border-amber-200">
              <label class="flex items-center gap-2 cursor-pointer select-none">
                <input
                  v-model="closeForm.force"
                  type="checkbox"
                  class="rounded text-rose-600 focus:ring-rose-500 border-amber-300"
                >
                <span class="text-[11px] font-bold text-amber-900">
                  Tetap lanjutkan tutup buku (Abaikan peringatan draft)
                </span>
              </label>
            </div>
          </div>

          <!-- Notes -->
          <div>
            <label class="block text-gray-700 font-semibold mb-1">Catatan Penutupan Buku (Opsional)</label>
            <textarea
              v-model="closeForm.notes"
              rows="2"
              placeholder="Contoh: Tutup buku persediaan bulanan per cut-off akhir bulan."
              class="w-full text-xs rounded-lg border border-gray-200 p-2.5 focus:border-rose-500 focus:ring-1 focus:ring-rose-500"
            />
          </div>

          <!-- Info Box -->
          <div class="bg-gray-50 border border-gray-200 rounded-xl p-3 text-gray-600 text-[11px] space-y-1">
            <div class="font-bold text-gray-800">
              Dampak Penutupan Buku:
            </div>
            <ul class="list-disc list-inside space-y-0.5 text-gray-600 pl-1">
              <li>Seluruh transaksi persediaan pada bulan bersangkutan akan <strong>dikunci otomatis</strong>.</li>
              <li>Sistem menolak penyimpanan atau perubahan dokumen transaksi dengan tanggal mundur.</li>
              <li>Posisi saldo akhir dan nilai persediaan per produk/lokasi akan dibekukan permanen.</li>
            </ul>
          </div>
        </div>

        <!-- Modal Footer -->
        <div class="px-5 py-3.5 bg-gray-50 border-t border-gray-100 flex items-center justify-end gap-2">
          <button
            type="button"
            class="px-3 py-1.5 rounded-lg border border-gray-200 text-xs font-semibold text-gray-600 hover:bg-gray-100 transition-colors cursor-pointer"
            @click="showCloseModal = false"
          >
            Batal
          </button>
          <button
            type="button"
            class="px-4 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-xs font-semibold text-white shadow-xs transition-colors cursor-pointer flex items-center gap-1.5"
            :disabled="actionLoading || (modalPendingDocs.length > 0 && !closeForm.force)"
            @click="submitClosePeriod"
          >
            <svg
              v-if="actionLoading"
              class="w-3.5 h-3.5 animate-spin"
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
            <span>Eksekusi Tutup Buku</span>
          </button>
        </div>
      </div>
    </div>

    <div
      v-if="showReopenModal"
      role="dialog"
      aria-modal="true"
      class="fixed inset-0 z-50 flex items-end sm:items-center justify-center p-0 sm:p-4 bg-gray-900/60 backdrop-blur-xs"
    >
      <div class="bg-white rounded-t-2xl sm:rounded-2xl pb-safe shadow-xl border border-gray-200 max-w-md w-full overflow-hidden animate-in fade-in zoom-in duration-150">
        <!-- Header -->
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between bg-amber-50/50">
          <div class="flex items-center gap-2 text-amber-800 font-bold text-sm">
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
                d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z"
              />
            </svg>
            <span>Buka Kembali Periode (Re-Open)</span>
          </div>
          <button
            type="button"
            class="text-gray-400 hover:text-gray-600 cursor-pointer"
            @click="showReopenModal = false"
          >
            &times;
          </button>
        </div>

        <!-- Body -->
        <div class="p-5 space-y-3 text-xs">
          <p class="text-gray-700">
            Anda akan membuka kembali penguncian periode
            <strong class="text-gray-900">{{ selectedPeriod?.month_name }}</strong>.
          </p>

          <div class="bg-amber-50 border border-amber-200 rounded-xl p-3 text-[11px] text-amber-800">
            <strong>Penting:</strong> Tindakan ini akan dicatat dalam audit trail. Alasan pembukaan kembali wajib diisi dengan jelas.
          </div>

          <div>
            <label class="block text-gray-700 font-semibold mb-1">
              Alasan Pembukaan Kembali <span class="text-rose-500">*</span>
            </label>
            <textarea
              v-model="reopenForm.reopen_reason"
              rows="3"
              placeholder="Contoh: Penyesuaian koreksi faktur penerimaan yang tertinggal oleh Finance."
              class="w-full text-xs rounded-lg border border-gray-200 p-2.5 focus:border-amber-500 focus:ring-1 focus:ring-amber-500"
            />
          </div>
        </div>

        <!-- Footer -->
        <div class="px-5 py-3.5 bg-gray-50 border-t border-gray-100 flex items-center justify-end gap-2">
          <button
            type="button"
            class="px-3 py-1.5 rounded-lg border border-gray-200 text-xs font-semibold text-gray-600 hover:bg-gray-100 transition-colors cursor-pointer"
            @click="showReopenModal = false"
          >
            Batal
          </button>
          <button
            type="button"
            class="px-4 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-xs font-semibold text-white shadow-xs transition-colors cursor-pointer flex items-center gap-1.5"
            :disabled="actionLoading || reopenForm.reopen_reason.trim().length < 5"
            @click="submitReopenPeriod"
          >
            <svg
              v-if="actionLoading"
              class="w-3.5 h-3.5 animate-spin"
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
            <span>Konfirmasi Buka Kembali</span>
          </button>
        </div>
      </div>
    </div>

    <div
      v-if="showSnapshotModal"
      role="dialog"
      aria-modal="true"
      class="fixed inset-0 z-50 flex items-end sm:items-center justify-center p-0 sm:p-4 bg-gray-900/60 backdrop-blur-xs"
    >
      <div class="bg-white rounded-t-2xl sm:rounded-2xl pb-safe shadow-2xl border border-gray-200 max-w-5xl w-full max-h-[90vh] flex flex-col overflow-hidden animate-in fade-in zoom-in duration-150">
        <!-- Header -->
        <div class="px-5 py-3.5 border-b border-gray-200 flex items-center justify-between bg-gray-50">
          <div>
            <div class="text-sm font-bold text-gray-900 flex items-center gap-2">
              <span>Rincian Saldo Akhir (Snapshot): {{ snapshotPeriod?.month_name }}</span>
              <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-rose-100 text-rose-800">
                STATUS: CLOSED
              </span>
            </div>
            <p class="text-[11px] text-gray-500 mt-0.5">
              Cut-off: {{ formatDateIndo(snapshotPeriod?.end_date) }} &bull; Ditutup oleh: {{ snapshotPeriod?.closed_by?.name || snapshotPeriod?.closed_by || 'Sistem' }}
            </p>
          </div>

          <div class="flex flex-wrap items-center gap-2">
            <!-- Tombol Cetak Berita Acara (PDF) -->
            <button
              type="button"
              class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors cursor-pointer"
              :disabled="printLoading || snapshotLoading || snapshotSummary.total_items === 0"
              @click="printBeritaAcara"
            >
              <svg
                v-if="printLoading"
                class="w-3.5 h-3.5 animate-spin"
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
              <svg
                v-else
                class="w-3.5 h-3.5"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
              >
                <path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  stroke-width="2"
                  d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"
                />
              </svg>
              <span>{{ printLoading ? 'Menyiapkan PDF...' : 'Cetak Berita Acara (PDF)' }}</span>
            </button>

            <!-- Tombol Ekspor Excel / CSV (sesuai filter) -->
            <ReportExportControl
              size="sm"
              :loading="exportLoading"
              :disabled="snapshotLoading || snapshotSummary.total_items === 0"
              :status="exportStatus"
              @export="handleExportSnapshots"
              @dismiss="clearExportFeedback"
            />

            <button
              type="button"
              class="text-gray-400 hover:text-gray-600 p-1 cursor-pointer"
              @click="showSnapshotModal = false"
            >
              &times;
            </button>
          </div>
        </div>

        <!-- Filter & Summary Toolbar inside Modal -->
        <div class="p-4 border-b border-gray-100 space-y-3 bg-white">
          <ReportCsvExportFeedback
            :error="exportError"
            :status="exportStatus"
            :success-message="exportSuccessMessage"
            @dismiss="clearExportFeedback"
          />
          <!-- Summary Badges -->
          <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
            <div class="bg-gray-50 rounded-lg p-2 border border-gray-200">
              <div class="text-[11px] text-gray-500 uppercase font-semibold">
                Total Item/SKU
              </div>
              <div class="text-xs font-bold text-gray-900 mt-0.5">
                {{ snapshotSummary.total_items }} SKU
              </div>
            </div>
            <div class="bg-gray-50 rounded-lg p-2 border border-gray-200">
              <div class="text-[11px] text-gray-500 uppercase font-semibold">
                Total Saldo Fisik
              </div>
              <div class="text-xs font-bold text-gray-900 mt-0.5">
                {{ formatQuantity(snapshotSummary.total_closing_qty) }} unit
              </div>
            </div>
            <div class="bg-emerald-50 rounded-lg p-2 border border-emerald-200">
              <div class="text-[11px] text-emerald-700 uppercase font-semibold">
                Total Nilai Persediaan
              </div>
              <div class="text-xs font-bold text-emerald-800 mt-0.5">
                {{ formatRupiah(snapshotSummary.total_valuation) }}
              </div>
            </div>
            <div class="bg-gray-50 rounded-lg p-2 border border-gray-200">
              <div class="text-[11px] text-gray-500 uppercase font-semibold">
                Total Mutasi Bersih
              </div>
              <div class="text-xs font-bold text-gray-800 mt-0.5">
                +{{ formatQuantity(snapshotSummary.total_in_qty) }} / -{{ formatQuantity(snapshotSummary.total_out_qty) }}
              </div>
            </div>
          </div>

          <!-- Rekapitulasi per Kategori Produk -->
          <div
            v-if="snapshotCategoryBreakdown.length > 0"
            class="space-y-1.5 pt-1 border-t border-gray-100"
          >
            <div class="flex items-center justify-between text-[11px]">
              <span class="font-bold text-gray-700 flex items-center gap-1.5">
                <svg
                  class="w-3.5 h-3.5 text-indigo-600"
                  fill="none"
                  stroke="currentColor"
                  viewBox="0 0 24 24"
                >
                  <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="2"
                    d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"
                  />
                </svg>
                <span>Rincian Valuasi per Kategori Produk</span>
              </span>
              <span class="text-gray-400 text-[11px]">
                Pilih kategori untuk menyaring
              </span>
            </div>

            <!-- Category Pills -->
            <div class="flex items-center gap-1.5 overflow-x-auto pb-1 custom-scrollbar">
              <button
                type="button"
                class="shrink-0 px-2.5 py-1.5 rounded-lg border text-xs font-medium transition-all flex items-center gap-1.5 cursor-pointer"
                :class="!snapshotFilter.category_id ? 'bg-indigo-600 text-white border-indigo-600 shadow-2xs' : 'bg-gray-50 text-gray-700 border-gray-200 hover:bg-gray-100'"
                @click="selectCategoryFilter('')"
              >
                <span>Semua Kategori</span>
                <span
                  class="px-1.5 py-0.2 rounded-full text-[11px] font-bold"
                  :class="!snapshotFilter.category_id ? 'bg-indigo-500 text-white' : 'bg-gray-200 text-gray-700'"
                >
                  {{ snapshotCategoryBreakdown.length }}
                </span>
              </button>

              <button
                v-for="cat in snapshotCategoryBreakdown"
                :key="cat.category_id ?? 'uncat'"
                type="button"
                class="shrink-0 px-2.5 py-1.5 rounded-lg border text-xs font-medium transition-all flex items-center gap-1.5 cursor-pointer"
                :class="isCategoryActive(cat.category_id) ? 'bg-indigo-600 text-white border-indigo-600 shadow-2xs' : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50'"
                @click="selectCategoryFilter(cat.category_id)"
              >
                <span>{{ cat.category_name }}</span>
                <span
                  class="font-mono text-[11px]"
                  :class="isCategoryActive(cat.category_id) ? 'text-indigo-100 font-bold' : 'text-emerald-700 font-semibold'"
                >
                  {{ formatRupiah(cat.total_valuation) }}
                </span>
                <span
                  class="px-1.5 py-0.2 rounded-full text-[11px]"
                  :class="isCategoryActive(cat.category_id) ? 'bg-indigo-500 text-white' : 'bg-gray-100 text-gray-500'"
                >
                  {{ cat.total_products }} SKU
                </span>
              </button>
            </div>
          </div>

          <!-- Search & Filter Controls -->
          <div class="flex flex-col sm:flex-row sm:flex-wrap items-center gap-2 pt-1 border-t border-gray-100">
            <div class="flex-1 w-full sm:w-auto sm:min-w-44 w-full">
              <input
                v-model="snapshotFilter.search"
                type="text"
                placeholder="Cari SKU atau nama produk..."
                class="w-full text-xs rounded-lg border border-gray-200 px-3 py-1.5 focus:border-rose-500 focus:ring-1 focus:ring-rose-500"
                @input="debounceSnapshotFetch"
              >
            </div>

            <!-- Dropdown Filter Lokasi -->
            <div class="w-full sm:w-48">
              <select
                v-model="snapshotFilter.location_id"
                class="w-full text-xs rounded-lg border border-gray-200 px-3 py-1.5 focus:border-rose-500 focus:ring-1 focus:ring-rose-500"
                @change="fetchSnapshots(1)"
              >
                <option value="">
                  Semua Lokasi
                </option>
                <option
                  v-for="loc in snapshotLocations"
                  :key="loc.id"
                  :value="loc.id"
                >
                  {{ loc.name }} ({{ loc.code }})
                </option>
              </select>
            </div>

            <!-- Dropdown Filter Kategori -->
            <div class="w-full sm:w-48">
              <select
                v-model="snapshotFilter.category_id"
                class="w-full text-xs rounded-lg border border-gray-200 px-3 py-1.5 focus:border-rose-500 focus:ring-1 focus:ring-rose-500"
                @change="fetchSnapshots(1)"
              >
                <option value="">
                  Semua Kategori (Global)
                </option>
                <option
                  v-for="cat in snapshotCategoryBreakdown"
                  :key="cat.category_id ?? 'uncat'"
                  :value="cat.category_id !== null ? cat.category_id : 'uncategorized'"
                >
                  {{ cat.category_name }} ({{ cat.total_products }} SKU)
                </option>
              </select>
            </div>

            <!-- Filter Kondisi -->
            <div class="w-full sm:w-40">
              <select
                v-model="snapshotFilter.condition"
                class="w-full text-xs rounded-lg border border-gray-200 px-3 py-1.5 focus:border-rose-500 focus:ring-1 focus:ring-rose-500"
                @change="fetchSnapshots(1)"
              >
                <option value="">
                  Semua Kondisi
                </option>
                <option value="GOOD">
                  Kondisi Baik (GOOD)
                </option>
                <option value="DEFECTIVE">
                  Kondisi Rusak (DEFECTIVE)
                </option>
              </select>
            </div>

            <!-- View Mode Switcher -->
            <div class="inline-flex rounded-lg border border-gray-200 p-0.5 bg-gray-50 shrink-0">
              <button
                type="button"
                class="px-2.5 py-1 text-xs font-semibold rounded-md transition-colors cursor-pointer flex items-center gap-1"
                :class="snapshotViewMode === 'grouped' ? 'bg-white text-gray-900 shadow-2xs' : 'text-gray-500 hover:text-gray-900'"
                title="Tampilkan Berdasarkan Kategori"
                @click="snapshotViewMode = 'grouped'"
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
                    d="M4 6h16M4 10h16M4 14h16M4 18h16"
                  />
                </svg>
                <span>Per Kategori</span>
              </button>
              <button
                type="button"
                class="px-2.5 py-1 text-xs font-semibold rounded-md transition-colors cursor-pointer flex items-center gap-1"
                :class="snapshotViewMode === 'flat' ? 'bg-white text-gray-900 shadow-2xs' : 'text-gray-500 hover:text-gray-900'"
                title="Tampilkan Daftar Rata"
                @click="snapshotViewMode = 'flat'"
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
                    d="M3 10h18M3 14h18m-9-4v8m-7 0h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"
                  />
                </svg>
                <span>Daftar Rata</span>
              </button>
            </div>
          </div>
        </div>

        <!-- Snapshot Table Content (Scrollable) -->
        <div class="flex-1 overflow-y-auto overflow-x-auto p-4 custom-scrollbar">
          <table class="min-w-full divide-y divide-gray-200 text-xs mobile-stack-table">
            <thead class="bg-gray-50 text-gray-600 font-semibold sticky top-0 z-10 shadow-2xs">
              <tr>
                <th
                  scope="col"
                  class="py-2 px-2.5 text-left"
                >
                  No
                </th>
                <th
                  scope="col"
                  class="py-2 px-2.5 text-left"
                >
                  Produk / SKU
                </th>
                <th
                  scope="col"
                  class="py-2 px-2.5 text-left"
                >
                  Lokasi Stok
                </th>
                <th
                  scope="col"
                  class="py-2 px-2.5 text-center"
                >
                  Kondisi
                </th>
                <th
                  scope="col"
                  class="py-2 px-2.5 text-right"
                >
                  Saldo Awal
                </th>
                <th
                  scope="col"
                  class="py-2 px-2.5 text-right"
                >
                  Masuk
                </th>
                <th
                  scope="col"
                  class="py-2 px-2.5 text-right"
                >
                  Keluar
                </th>
                <th
                  scope="col"
                  class="py-2 px-2.5 text-right"
                >
                  Penyesuaian
                </th>
                <th
                  scope="col"
                  class="py-2 px-2.5 text-right"
                >
                  Saldo Akhir
                </th>
                <th
                  scope="col"
                  class="py-2 px-2.5 text-right"
                >
                  Harga Satuan
                </th>
                <th
                  scope="col"
                  class="py-2 px-2.5 text-right"
                >
                  Total Nilai
                </th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 bg-white">
              <tr
                v-if="snapshotLoading"
                class="text-center"
              >
                <td
                  colspan="11"
                  class="py-8 text-gray-400"
                >
                  <div class="flex items-center justify-center gap-2">
                    <svg
                      class="w-4 h-4 animate-spin text-rose-600"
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
                    <span>Memuat rincian snapshot...</span>
                  </div>
                </td>
              </tr>

              <BaseTableEmpty
                v-else-if="snapshotList.length === 0"
                :colspan="11"
                message="Tidak ada data snapshot untuk filter yang dipilih."
                :hint="snapshotFilter.search || snapshotFilter.condition || snapshotFilter.category_id ? 'Silakan sesuaikan kata kunci atau filter kategori/kondisi barang.' : ''"
              />

              <!-- TAMPILAN PER KATEGORI (GROUPED) -->
              <template v-else-if="snapshotViewMode === 'grouped'">
                <template
                  v-for="group in groupedSnapshots"
                  :key="group.category_name"
                >
                  <!-- Category Header Bar -->
                  <tr class="bg-gray-100/90 border-y border-gray-200">
                    <td
                      colspan="11"
                      class="py-2 px-3"
                    >
                      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-1.5">
                        <div class="flex items-center gap-2">
                          <span class="w-2.5 h-2.5 rounded-full bg-rose-600 shrink-0" />
                          <span class="font-bold text-gray-900 text-xs uppercase tracking-wide">
                            Kategori: {{ group.category_name }}
                          </span>
                          <span class="px-2 py-0.5 rounded-full text-[11px] bg-white border border-gray-200 text-gray-700 font-semibold shadow-2xs">
                            {{ group.items.length }} Item di halaman ini
                          </span>
                        </div>
                        <div class="flex items-center gap-3 text-[11px] text-gray-600 font-medium">
                          <span>Subtotal Fisik: <strong class="text-gray-900 font-mono">{{ formatQuantity(group.total_closing_qty) }}</strong> unit</span>
                          <span>Subtotal Valuasi: <strong class="text-emerald-700 font-mono font-bold">{{ formatRupiah(group.total_value) }}</strong></span>
                        </div>
                      </div>
                    </td>
                  </tr>

                  <!-- Items in this Category -->
                  <tr
                    v-for="(row, idx) in group.items"
                    :key="row.id"
                    class="hover:bg-gray-50/80 transition-colors"
                  >
                    <td
                      class="py-2 px-2.5 text-gray-400 font-mono text-[11px]"
                      data-label="No."
                    >
                      {{ (snapshotPagination.current_page - 1) * snapshotPagination.per_page + idx + 1 }}
                    </td>
                    <td
                      class="py-2 px-2.5"
                      data-label="Produk / SKU"
                    >
                      <div class="font-bold text-gray-900">
                        {{ row.product?.name || 'Item' }}
                      </div>
                      <div class="text-[11px] text-gray-400 font-mono flex items-center gap-1.5 mt-0.5">
                        <span>{{ row.product?.sku }}</span>
                        <span v-if="row.product?.barcode">&bull; {{ row.product?.barcode }}</span>
                        <span class="px-1.5 py-0.2 rounded text-[11px] font-semibold bg-gray-100 text-gray-600">
                          {{ row.product?.category?.name || 'Tanpa Kategori' }}
                        </span>
                      </div>
                    </td>
                    <td
                      class="py-2 px-2.5 text-gray-700"
                      data-label="Lokasi Stok"
                    >
                      <div class="font-medium">
                        {{ row.location?.name }}
                      </div>
                      <div class="text-[11px] text-gray-400">
                        {{ row.location?.type }}
                      </div>
                    </td>
                    <td
                      class="py-2 px-2.5 text-center whitespace-nowrap"
                      data-label="Kondisi"
                    >
                      <span
                        class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold"
                        :class="row.condition === 'GOOD' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-rose-50 text-rose-700 border border-rose-200'"
                      >
                        {{ row.condition === 'GOOD' ? 'BAIK' : 'RUSAK' }}
                      </span>
                    </td>
                    <td
                      class="py-2 px-2.5 text-right font-mono text-gray-600"
                      data-label="Saldo Awal"
                    >
                      {{ formatQuantity(row.opening_balance) }}
                    </td>
                    <td
                      class="py-2 px-2.5 text-right font-mono text-emerald-600"
                      data-label="Masuk"
                    >
                      +{{ formatQuantity(row.total_in) }}
                    </td>
                    <td
                      class="py-2 px-2.5 text-right font-mono text-rose-600"
                      data-label="Keluar"
                    >
                      -{{ formatQuantity(row.total_out) }}
                    </td>
                    <td
                      class="py-2 px-2.5 text-right font-mono"
                      :class="row.total_adjustment >= 0 ? 'text-gray-600' : 'text-amber-600'"
                      data-label="Penyesuaian"
                    >
                      {{ row.total_adjustment > 0 ? '+' : '' }}{{ formatQuantity(row.total_adjustment) }}
                    </td>
                    <td
                      class="py-2 px-2.5 text-right font-mono font-bold text-gray-900 bg-gray-50/50"
                      data-label="Saldo Akhir"
                    >
                      {{ formatQuantity(row.closing_balance) }}
                    </td>
                    <td
                      class="py-2 px-2.5 text-right text-gray-600"
                      data-label="Harga Satuan"
                    >
                      {{ formatRupiah(row.unit_price) }}
                    </td>
                    <td
                      class="py-2 px-2.5 text-right font-bold text-emerald-700"
                      data-label="Total Nilai"
                    >
                      {{ formatRupiah(row.total_value) }}
                    </td>
                  </tr>

                  <!-- Category Subtotal Row -->
                  <tr class="bg-gray-50/80 text-[11px] font-semibold text-gray-700 border-b-2 border-gray-200">
                    <td
                      colspan="4"
                      class="py-2 px-3 text-right text-gray-500 font-medium"
                    >
                      Subtotal {{ group.category_name }}:
                    </td>
                    <td
                      class="py-2 px-2.5 text-right font-mono text-gray-400"
                      data-label="No."
                    >
                      -
                    </td>
                    <td
                      class="py-2 px-2.5 text-right font-mono text-emerald-600"
                      data-label="Produk / SKU"
                    >
                      +{{ formatQuantity(group.total_in) }}
                    </td>
                    <td
                      class="py-2 px-2.5 text-right font-mono text-rose-600"
                      data-label="Lokasi Stok"
                    >
                      -{{ formatQuantity(group.total_out) }}
                    </td>
                    <td
                      class="py-2 px-2.5 text-right font-mono text-gray-400"
                      data-label="Kondisi"
                    >
                      -
                    </td>
                    <td
                      class="py-2 px-2.5 text-right font-mono font-bold text-gray-900 bg-gray-100/60"
                      data-label="Saldo Awal"
                    >
                      {{ formatQuantity(group.total_closing_qty) }}
                    </td>
                    <td
                      class="py-2 px-2.5 text-right text-gray-400"
                      data-label="Masuk"
                    >
                      -
                    </td>
                    <td
                      class="py-2 px-2.5 text-right font-bold text-emerald-700"
                      data-label="Keluar"
                    >
                      {{ formatRupiah(group.total_value) }}
                    </td>
                  </tr>
                </template>
              </template>

              <!-- TAMPILAN FLAT (DAFTAR RATA) -->
              <template v-else>
                <tr
                  v-for="(row, idx) in snapshotList"
                  :key="row.id"
                  class="hover:bg-gray-50/80 transition-colors"
                >
                  <td
                    class="py-2 px-2.5 text-gray-400 font-mono text-[11px]"
                    data-label="No."
                  >
                    {{ (snapshotPagination.current_page - 1) * snapshotPagination.per_page + idx + 1 }}
                  </td>
                  <td
                    class="py-2 px-2.5"
                    data-label="Produk / SKU"
                  >
                    <div class="font-bold text-gray-900">
                      {{ row.product?.name || 'Item' }}
                    </div>
                    <div class="text-[11px] text-gray-400 font-mono flex items-center gap-1.5 mt-0.5">
                      <span>{{ row.product?.sku }}</span>
                      <span v-if="row.product?.barcode">&bull; {{ row.product?.barcode }}</span>
                      <span class="px-1.5 py-0.2 rounded text-[11px] font-semibold bg-gray-100 text-gray-600">
                        {{ row.product?.category?.name || 'Tanpa Kategori' }}
                      </span>
                    </div>
                  </td>
                  <td
                    class="py-2 px-2.5 text-gray-700"
                    data-label="Lokasi Stok"
                  >
                    <div class="font-medium">
                      {{ row.location?.name }}
                    </div>
                    <div class="text-[11px] text-gray-400">
                      {{ row.location?.type }}
                    </div>
                  </td>
                  <td
                    class="py-2 px-2.5 text-center whitespace-nowrap"
                    data-label="Kondisi"
                  >
                    <span
                      class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold"
                      :class="row.condition === 'GOOD' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-rose-50 text-rose-700 border border-rose-200'"
                    >
                      {{ row.condition === 'GOOD' ? 'BAIK' : 'RUSAK' }}
                    </span>
                  </td>
                  <td
                    class="py-2 px-2.5 text-right font-mono text-gray-600"
                    data-label="Saldo Awal"
                  >
                    {{ formatQuantity(row.opening_balance) }}
                  </td>
                  <td
                    class="py-2 px-2.5 text-right font-mono text-emerald-600"
                    data-label="Masuk"
                  >
                    +{{ formatQuantity(row.total_in) }}
                  </td>
                  <td
                    class="py-2 px-2.5 text-right font-mono text-rose-600"
                    data-label="Keluar"
                  >
                    -{{ formatQuantity(row.total_out) }}
                  </td>
                  <td
                    class="py-2 px-2.5 text-right font-mono"
                    :class="row.total_adjustment >= 0 ? 'text-gray-600' : 'text-amber-600'"
                    data-label="Penyesuaian"
                  >
                    {{ row.total_adjustment > 0 ? '+' : '' }}{{ formatQuantity(row.total_adjustment) }}
                  </td>
                  <td
                    class="py-2 px-2.5 text-right font-mono font-bold text-gray-900 bg-gray-50/50"
                    data-label="Saldo Akhir"
                  >
                    {{ formatQuantity(row.closing_balance) }}
                  </td>
                  <td
                    class="py-2 px-2.5 text-right text-gray-600"
                    data-label="Harga Satuan"
                  >
                    {{ formatRupiah(row.unit_price) }}
                  </td>
                  <td
                    class="py-2 px-2.5 text-right font-bold text-emerald-700"
                    data-label="Total Nilai"
                  >
                    {{ formatRupiah(row.total_value) }}
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>

        <!-- Modal Footer with Pagination -->
        <div class="px-5 py-3 border-t border-gray-200 bg-gray-50 flex items-center justify-between text-xs">
          <div class="text-gray-500 text-[11px]">
            Halaman {{ snapshotPagination.current_page }} dari {{ snapshotPagination.last_page }} (Total {{ snapshotPagination.total }} baris)
          </div>
          <div class="flex items-center gap-1">
            <button
              type="button"
              class="px-2.5 py-1 rounded-md border border-gray-200 bg-white text-gray-700 hover:bg-gray-100 disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer"
              :disabled="snapshotPagination.current_page <= 1"
              @click="fetchSnapshots(snapshotPagination.current_page - 1)"
            >
              &lsaquo; Sebelumnya
            </button>
            <button
              type="button"
              class="px-2.5 py-1 rounded-md border border-gray-200 bg-white text-gray-700 hover:bg-gray-100 disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer"
              :disabled="snapshotPagination.current_page >= snapshotPagination.last_page"
              @click="fetchSnapshots(snapshotPagination.current_page + 1)"
            >
              Selanjutnya &rsaquo;
            </button>
          </div>
        </div>
      </div>
    </div>

    <BrReconciliationModal
      :show="showBrReconcileModal"
      :period="brReconcilePeriod"
      :can-reconcile="canClosePeriod"
      @close="showBrReconcileModal = false"
      @reconciled="fetchPeriods"
    />
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import { useAuthStore } from '@/features/auth/stores/use_auth_store';
import { monthEndApi } from '../api/month_end_api';
import { formatRupiah, formatQuantity, formatTimestamp } from '@/shared/utils/formatters';
import BaseTableEmpty from '@/shared/components/BaseTableEmpty.vue';
import ReportExportControl from '@/features/reporting/components/ReportExportControl.vue';
import ReportCsvExportFeedback from '@/features/reporting/components/ReportCsvExportFeedback.vue';
import {
  extractCsvFilename,
  downloadCsvBlob,
  normalizeCsvExportError,
  validateCsvExportResponse,
} from '@/features/reporting/utils/reportCsvDownload';
import { buildBeritaAcaraHtml } from '../utils/print_berita_acara';
import BrReconciliationModal from '../components/BrReconciliationModal.vue';
import { useEscapeKey } from '@/shared/composables/useEscapeKey';

const authStore = useAuthStore();

// Permissions
const canClosePeriod = computed(() => authStore.hasPermission('month_end.close'));
const canReopenPeriod = computed(() => authStore.hasPermission('month_end.reopen'));

// Data states
const periods = ref([]);
const loading = ref(false);
const actionLoading = ref(false);
const searchQuery = ref('');
const feedbackMessage = ref('');
const feedbackType = ref('success');

// Pre-closing checks
const approachingAlert = ref(null);
const pendingDraftsCount = ref(0);
const pendingDraftsSummary = ref('');
const modalPendingDocs = ref([]);

// Modals
const showCloseModal = ref(false);
const showReopenModal = ref(false);
const showSnapshotModal = ref(false);

useEscapeKey(showCloseModal, () => {
  if (!actionLoading.value) showCloseModal.value = false;
});
useEscapeKey(showReopenModal, () => {
  if (!actionLoading.value) showReopenModal.value = false;
});
useEscapeKey(showSnapshotModal, () => {
  showSnapshotModal.value = false;
});
const showBrReconcileModal = ref(false);
const brReconcilePeriod = ref(null);

const selectedPeriod = ref(null);
const snapshotPeriod = ref(null);
const snapshotList = ref([]);
const snapshotLoading = ref(false);
const snapshotCategoryBreakdown = ref([]);
const snapshotLocations = ref([]);
const snapshotViewMode = ref('grouped');
const printLoading = ref(false);
const exportLoading = ref(false);
const exportError = ref(null);
const exportStatus = ref(null);
const exportSuccessMessage = ref(null);
const snapshotSummary = ref({
  total_items: 0,
  total_closing_qty: 0,
  total_valuation: 0,
  total_in_qty: 0,
  total_out_qty: 0,
});
const snapshotPagination = ref({
  current_page: 1,
  per_page: 50,
  total: 0,
  last_page: 1,
});
const snapshotFilter = ref({
  search: '',
  location_id: '',
  condition: '',
  category_id: '',
});

// Close Form
const now = new Date();
const closeForm = ref({
  year: now.getFullYear(),
  month: now.getMonth() + 1,
  notes: '',
  force: false,
});

// Reopen Form
const reopenForm = ref({
  reopen_reason: '',
});

const monthNames = [
  'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
  'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
];

const yearOptions = computed(() => {
  const currentY = now.getFullYear();
  return [currentY - 1, currentY, currentY + 1];
});

const currentMonthLabel = computed(() => {
  return `${monthNames[now.getMonth()]} ${now.getFullYear()}`;
});

const currentMonthKey = computed(() => {
  const m = String(now.getMonth() + 1).padStart(2, '0');
  return `${now.getFullYear()}-${m}`;
});

const currentMonthPeriod = computed(() => {
  return periods.value.find((p) => p.period_key === currentMonthKey.value) || null;
});

const lastClosedPeriod = computed(() => {
  return periods.value.find((p) => p.status === 'CLOSED') || null;
});

const filteredPeriods = computed(() => {
  if (!searchQuery.value) return periods.value;
  const q = searchQuery.value.toLowerCase();
  return periods.value.filter((p) =>
    (p.month_name && p.month_name.toLowerCase().includes(q)) ||
    (p.period_key && p.period_key.toLowerCase().includes(q))
  );
});

// Methods
async function fetchPeriods() {
  loading.value = true;
  try {
    const res = await monthEndApi.getPeriods();
    if (res.data?.success) {
      periods.value = res.data.data || [];
    }
  } catch (err) {
    showFeedback(err.response?.data?.message || 'Gagal memuat daftar periode.', 'error');
  } finally {
    loading.value = false;
  }
}

async function fetchCurrentMonthSummary() {
  try {
    const res = await monthEndApi.getSummary({
      year: now.getFullYear(),
      month: now.getMonth() + 1,
    });
    if (res.data?.success) {
      const docs = res.data.data?.pending_documents || [];
      pendingDraftsCount.value = docs.length;
      pendingDraftsSummary.value = docs.join(', ');
    }
  } catch {
    // Ignore non-fatal pre-check error
  }
}

async function checkTargetPending() {
  modalPendingDocs.value = [];
  try {
    const res = await monthEndApi.getSummary({
      year: closeForm.value.year,
      month: closeForm.value.month,
    });
    if (res.data?.success) {
      modalPendingDocs.value = res.data.data?.pending_documents || [];
    }
  } catch {
    modalPendingDocs.value = [];
  }
}

function openCloseModal(year = null, month = null) {
  closeForm.value = {
    year: year || now.getFullYear(),
    month: month || (now.getMonth() + 1),
    notes: '',
    force: false,
  };
  showCloseModal.value = true;
  checkTargetPending();
}

async function submitClosePeriod() {
  actionLoading.value = true;
  try {
    const res = await monthEndApi.closePeriod(closeForm.value);
    if (res.data?.success) {
      showFeedback(res.data.message || 'Tutup buku berhasil dieksekusi.');
      showCloseModal.value = false;
      await fetchPeriods();
      await fetchCurrentMonthSummary();
    }
  } catch (err) {
    showFeedback(err.response?.data?.message || 'Gagal mengeksekusi tutup buku.', 'error');
  } finally {
    actionLoading.value = false;
  }
}

function openReopenModal(period) {
  selectedPeriod.value = period;
  reopenForm.value = { reopen_reason: '' };
  showReopenModal.value = true;
}

async function submitReopenPeriod() {
  if (!selectedPeriod.value) return;
  actionLoading.value = true;
  try {
    const res = await monthEndApi.reopenPeriod(selectedPeriod.value.id, reopenForm.value);
    if (res.data?.success) {
      showFeedback(res.data.message || 'Periode berhasil dibuka kembali.');
      showReopenModal.value = false;
      await fetchPeriods();
      await fetchCurrentMonthSummary();
    }
  } catch (err) {
    showFeedback(err.response?.data?.message || 'Gagal membuka kembali periode.', 'error');
  } finally {
    actionLoading.value = false;
  }
}

// Category grouping & helpers
const groupedSnapshots = computed(() => {
  if (!snapshotList.value || snapshotList.value.length === 0) return [];
  const groups = {};
  for (const item of snapshotList.value) {
    const catName = item.product?.category?.name || 'Tanpa Kategori';
    const catId = item.product?.category_id || 0;
    if (!groups[catName]) {
      groups[catName] = {
        category_id: catId,
        category_name: catName,
        items: [],
        total_closing_qty: 0,
        total_value: 0,
        total_in: 0,
        total_out: 0,
      };
    }
    groups[catName].items.push(item);
    groups[catName].total_closing_qty += Number(item.closing_balance || 0);
    groups[catName].total_value += Number(item.total_value || 0);
    groups[catName].total_in += Number(item.total_in || 0);
    groups[catName].total_out += Number(item.total_out || 0);
  }
  return Object.values(groups);
});

function isCategoryActive(catId) {
  if (catId === null || catId === undefined) {
    return snapshotFilter.value.category_id === 'uncategorized';
  }
  return String(snapshotFilter.value.category_id) === String(catId);
}

function selectCategoryFilter(catId) {
  if (catId === '') {
    snapshotFilter.value.category_id = '';
  } else if (catId === null || catId === undefined) {
    snapshotFilter.value.category_id = snapshotFilter.value.category_id === 'uncategorized' ? '' : 'uncategorized';
  } else {
    snapshotFilter.value.category_id = String(snapshotFilter.value.category_id) === String(catId) ? '' : catId;
  }
  fetchSnapshots(1);
}

function clearExportFeedback() {
  exportError.value = null;
  exportStatus.value = null;
  exportSuccessMessage.value = null;
}

function buildSnapshotParams(extra = {}) {
  return {
    search: snapshotFilter.value.search || undefined,
    location_id: snapshotFilter.value.location_id || undefined,
    condition: snapshotFilter.value.condition || undefined,
    category_id: snapshotFilter.value.category_id || undefined,
    ...extra,
  };
}

// Snapshot modal logic
function openSnapshotModal(period) {
  snapshotPeriod.value = period;
  snapshotFilter.value = { search: '', location_id: '', condition: '', category_id: '' };
  snapshotCategoryBreakdown.value = [];
  snapshotLocations.value = [];
  snapshotViewMode.value = 'grouped';
  clearExportFeedback();
  showSnapshotModal.value = true;
  fetchSnapshots(1);
}

function openBrReconciliationModal(period) {
  brReconcilePeriod.value = period;
  showBrReconcileModal.value = true;
}

let debounceTimer = null;
function debounceSnapshotFetch() {
  clearTimeout(debounceTimer);
  debounceTimer = setTimeout(() => {
    fetchSnapshots(1);
  }, 300);
}

async function fetchSnapshots(page = 1) {
  if (!snapshotPeriod.value) return;
  snapshotLoading.value = true;
  try {
    const params = buildSnapshotParams({
      page,
      per_page: snapshotPagination.value.per_page,
    });
    const res = await monthEndApi.getSnapshots(snapshotPeriod.value.id, params);
    if (res.data?.success) {
      const payload = res.data.data;
      if (payload.period) {
        snapshotPeriod.value = payload.period;
      }
      snapshotList.value = payload.snapshots || [];
      snapshotSummary.value = payload.summary || {};
      snapshotCategoryBreakdown.value = payload.category_breakdown || [];
      snapshotLocations.value = payload.locations || [];
      snapshotPagination.value = payload.pagination || snapshotPagination.value;
    }
  } catch (err) {
    showFeedback(err.response?.data?.message || 'Gagal memuat snapshot saldo.', 'error');
  } finally {
    snapshotLoading.value = false;
  }
}

async function handleExportSnapshots(format = 'xlsx') {
  if (!snapshotPeriod.value || exportLoading.value) return;
  clearExportFeedback();
  exportLoading.value = true;

  const targetFormat = format === 'csv' ? 'csv' : 'xlsx';
  try {
    const response = await monthEndApi.exportSnapshots(
      snapshotPeriod.value.id,
      buildSnapshotParams({ format: targetFormat })
    );

    const validation = validateCsvExportResponse(response);
    if (!validation.valid) {
      exportError.value = validation.message;
      return;
    }

    const disposition = response.headers?.['content-disposition'] || response.headers?.['Content-Disposition'];
    const fallback = `tutup-buku-${snapshotPeriod.value.period_key || snapshotPeriod.value.id}.${targetFormat}`;
    const filename = extractCsvFilename(disposition, fallback);

    downloadCsvBlob(response.data, filename);
    exportStatus.value = response.status;
    exportSuccessMessage.value = `File ${filename} berhasil diunduh.`;
  } catch (err) {
    const normalized = await normalizeCsvExportError(err);
    exportStatus.value = normalized.status ?? 500;
    exportError.value = normalized.message || 'Gagal mengekspor data tutup buku.';
  } finally {
    exportLoading.value = false;
  }
}

async function printBeritaAcara() {
  if (!snapshotPeriod.value || printLoading.value) return;

  // Buka popup sebelum request async agar tidak diblokir browser
  const printWindow = window.open('', '_blank');
  if (!printWindow) {
    exportError.value = 'Popup terblokir oleh browser. Izinkan popup untuk mencetak Berita Acara PDF.';
    return;
  }

  printWindow.document.write('<p style="font-family:sans-serif;padding:24px;">Menyiapkan Berita Acara Tutup Buku...</p>');
  printLoading.value = true;

  try {
    const res = await monthEndApi.getSnapshots(
      snapshotPeriod.value.id,
      buildSnapshotParams({ for_print: 1 })
    );
    const payload = res.data?.data || {};
    const rows = payload.snapshots || [];

    const activeFilterLabels = [];
    if (snapshotFilter.value.location_id) {
      const loc = snapshotLocations.value.find((l) => String(l.id) === String(snapshotFilter.value.location_id));
      activeFilterLabels.push(`Lokasi: ${loc ? `${loc.name} (${loc.code})` : snapshotFilter.value.location_id}`);
    }
    if (snapshotFilter.value.category_id) {
      const cat = snapshotCategoryBreakdown.value.find((c) =>
        (c.category_id === null ? 'uncategorized' : String(c.category_id)) === String(snapshotFilter.value.category_id)
      );
      activeFilterLabels.push(`Kategori: ${cat ? cat.category_name : snapshotFilter.value.category_id}`);
    }
    if (snapshotFilter.value.condition) {
      activeFilterLabels.push(`Kondisi: ${snapshotFilter.value.condition === 'GOOD' ? 'BAIK' : 'RUSAK'}`);
    }
    if (snapshotFilter.value.search) {
      activeFilterLabels.push(`Pencarian: "${snapshotFilter.value.search}"`);
    }

    const html = buildBeritaAcaraHtml({
      period: payload.period || snapshotPeriod.value,
      summary: payload.summary || snapshotSummary.value,
      rows,
      filterLabels: activeFilterLabels,
      formatRupiah,
      formatQuantity,
      formatTimestamp,
    });

    printWindow.document.open();
    printWindow.document.write(html);
    printWindow.document.close();
  } catch (err) {
    printWindow.close();
    exportError.value = err.response?.data?.message || 'Gagal menyiapkan data Berita Acara untuk dicetak.';
  } finally {
    printLoading.value = false;
  }
}

function formatDateIndo(dateStr) {
  if (!dateStr) return '-';
  const parts = dateStr.split('-');
  if (parts.length !== 3) return dateStr;
  return `${parts[2]}/${parts[1]}/${parts[0]}`;
}

function showFeedback(msg, type = 'success') {
  feedbackMessage.value = msg;
  feedbackType.value = type;
  setTimeout(() => {
    if (feedbackMessage.value === msg) {
      feedbackMessage.value = '';
    }
  }, 6000);
}

async function fetchApproachingAlert() {
  try {
    const res = await monthEndApi.getApproachingAlert();
    approachingAlert.value = res.data.data;
  } catch (err) {
    console.error('Gagal memuat alert approaching period close:', err);
  }
}

onMounted(() => {
  fetchPeriods();
  fetchCurrentMonthSummary();
  fetchApproachingAlert();
});
</script>
