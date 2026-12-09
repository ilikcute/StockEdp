<template>
  <Teleport to="body">
    <div
      v-if="syncStore.drawerOpen"
      role="dialog"
      aria-modal="true"
      aria-label="Antrean Sinkronisasi Offline"
      class="fixed inset-0 z-50 flex items-end md:items-center justify-center md:p-4 bg-gray-900/60 backdrop-blur-xs"
      @click.self="syncStore.drawerOpen = false"
    >
      <div class="w-full md:max-w-xl bg-white rounded-t-2xl md:rounded-2xl shadow-2xl border border-gray-200 max-h-[90dvh] flex flex-col overflow-hidden pb-safe">
        <div class="md:hidden flex justify-center pt-2.5 pb-1">
          <span class="w-10 h-1 rounded-full bg-gray-300" />
        </div>

        <div class="px-4 sm:px-5 py-3.5 border-b border-gray-200 flex items-center justify-between gap-3 bg-gray-50/80">
          <div class="min-w-0">
            <h2 class="text-sm sm:text-base font-bold text-gray-900 flex items-center gap-2">
              <span>Antrean Sinkronisasi Offline</span>
              <span
                class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold"
                :class="isOnline ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800'"
              >
                {{ isOnline ? 'Online' : 'Offline' }}
              </span>
            </h2>
            <p class="text-[11px] text-gray-500 mt-0.5">
              {{ syncStore.pendingCount }} menunggu &bull; {{ syncStore.conflictCount }} perlu tinjauan
            </p>
          </div>

          <button
            type="button"
            class="min-w-[40px] min-h-[40px] rounded-xl text-gray-500 hover:text-gray-800 hover:bg-gray-200/70 flex items-center justify-center cursor-pointer"
            aria-label="Tutup panel antrean"
            @click="syncStore.drawerOpen = false"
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

        <div
          v-if="syncStore.needsReauth"
          class="mx-4 mt-3 p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 flex items-center justify-between gap-2"
        >
          <span>Sesi berakhir. Login kembali agar data tertunda bisa disinkronkan tanpa hilang.</span>
          <button
            type="button"
            class="shrink-0 px-3 py-1.5 rounded-lg bg-amber-600 text-white font-semibold hover:bg-amber-700 cursor-pointer"
            @click="goToRelogin"
          >
            Login Ulang
          </button>
        </div>

        <div class="flex-1 overflow-y-auto p-4 space-y-3 custom-scrollbar">
          <div
            v-if="syncStore.items.length === 0"
            class="py-10 text-center text-xs text-gray-500"
          >
            <p class="font-semibold text-gray-700">
              Tidak ada transaksi tertunda
            </p>
            <p class="mt-1">
              Transaksi yang disimpan saat perangkat offline akan muncul di sini dan tersinkron otomatis begitu koneksi kembali.
            </p>
          </div>

          <div
            v-for="item in syncStore.items"
            :key="item.id"
            class="rounded-xl border p-3.5 space-y-2.5"
            :class="item.status === 'CONFLICT' ? 'border-rose-200 bg-rose-50/40' : 'border-gray-200 bg-white'"
          >
            <div class="flex items-start justify-between gap-2">
              <div class="min-w-0">
                <div class="text-xs font-bold text-gray-900 break-words">
                  {{ item.label }}
                </div>
                <div class="text-[11px] text-gray-500 mt-0.5">
                  {{ formatTime(item.createdAt) }}
                  <span v-if="item.meta?.summary"> &bull; {{ item.meta.summary }}</span>
                </div>
              </div>
              <span
                class="shrink-0 px-2 py-0.5 rounded-full text-[11px] font-semibold"
                :class="statusBadgeClass(item.status)"
              >
                {{ statusLabel(item.status) }}
              </span>
            </div>

            <div
              v-if="item.errorMessage"
              class="p-2.5 rounded-lg bg-rose-100/80 border border-rose-200 text-[11px] text-rose-800 space-y-1"
            >
              <div class="font-semibold">
                {{ item.errorMessage }}
              </div>
              <div
                v-if="item.errorCode"
                class="font-mono text-[11px] text-rose-700"
              >
                Kode: {{ item.errorCode }}
              </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 pt-1">
              <button
                v-if="item.status !== 'SYNCING'"
                type="button"
                :disabled="!isOnline || syncStore.isSyncing"
                class="min-h-[36px] px-3 py-1.5 rounded-lg text-xs font-semibold bg-indigo-600 text-white hover:bg-indigo-700 disabled:opacity-50 cursor-pointer"
                @click="syncStore.retryItem(item.id)"
              >
                Kirim Ulang
              </button>

              <button
                v-if="item.type === OFFLINE_TX_TYPES.OPNAME_COUNT && item.errorCode === 'COUNT_VERSION_CONFLICT'"
                type="button"
                :disabled="!isOnline || syncStore.isSyncing"
                class="min-h-[36px] px-3 py-1.5 rounded-lg text-xs font-semibold bg-amber-600 text-white hover:bg-amber-700 disabled:opacity-50 cursor-pointer"
                @click="syncStore.forceOverwriteOpnameCount(item.id)"
              >
                Timpa Nilai Server
              </button>

              <button
                v-if="item.routePath"
                type="button"
                class="min-h-[36px] px-3 py-1.5 rounded-lg text-xs font-semibold bg-white border border-gray-300 text-gray-700 hover:bg-gray-50 cursor-pointer"
                @click="editItemInForm(item)"
              >
                Edit di Form
              </button>

              <button
                type="button"
                class="min-h-[36px] px-3 py-1.5 rounded-lg text-xs font-semibold text-rose-700 hover:bg-rose-100/80 ml-auto cursor-pointer"
                @click="confirmDelete(item)"
              >
                Hapus
              </button>
            </div>
          </div>
        </div>

        <div class="px-4 sm:px-5 py-3 border-t border-gray-200 bg-gray-50 flex items-center justify-between gap-2">
          <button
            type="button"
            class="min-h-[42px] px-4 py-2 rounded-xl border border-gray-300 bg-white text-xs font-semibold text-gray-700 hover:bg-gray-100 cursor-pointer"
            @click="syncStore.drawerOpen = false"
          >
            Tutup
          </button>
          <button
            type="button"
            :disabled="!isOnline || syncStore.isSyncing || syncStore.totalCount === 0"
            class="min-h-[42px] px-4 py-2 rounded-xl bg-indigo-600 text-white text-xs font-semibold hover:bg-indigo-700 disabled:opacity-50 cursor-pointer"
            @click="syncStore.syncQueue({ includeConflicts: true })"
          >
            {{ syncStore.isSyncing ? 'Menyinkronkan...' : 'Sinkronkan Sekarang' }}
          </button>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<script setup>
import { useRouter } from 'vue-router';
import { useEscapeKey } from '@/shared/composables/useEscapeKey';
import { usePwa } from '@/shared/composables/usePwa';
import { OFFLINE_TX_TYPES, useOfflineSyncStore } from './useOfflineSyncStore';

const router = useRouter();
const syncStore = useOfflineSyncStore();
const { isOnline } = usePwa();

useEscapeKey(() => syncStore.drawerOpen, () => {
  syncStore.drawerOpen = false;
});

function statusLabel(status) {
  switch (status) {
    case 'SYNCING':
      return 'Mengirim...';
    case 'CONFLICT':
      return 'Perlu Tinjauan';
    case 'AUTH_REQUIRED':
      return 'Perlu Login';
    default:
      return 'Menunggu Sinyal';
  }
}

function statusBadgeClass(status) {
  switch (status) {
    case 'SYNCING':
      return 'bg-blue-100 text-blue-700';
    case 'CONFLICT':
      return 'bg-rose-100 text-rose-700';
    case 'AUTH_REQUIRED':
      return 'bg-amber-100 text-amber-800';
    default:
      return 'bg-slate-100 text-slate-700';
  }
}

function formatTime(ts) {
  if (!ts) return '-';
  try {
    return new Intl.DateTimeFormat('id-ID', {
      day: '2-digit',
      month: 'short',
      hour: '2-digit',
      minute: '2-digit',
    }).format(new Date(ts));
  } catch {
    return '-';
  }
}

function editItemInForm(item) {
  syncStore.startEditingDraft(item);
  router.push(item.routePath);
}

function confirmDelete(item) {
  syncStore.removeItem(item.id);
}

function goToRelogin() {
  syncStore.drawerOpen = false;
  router.push({ path: '/login', query: { redirect: router.currentRoute.value.fullPath } });
}
</script>
