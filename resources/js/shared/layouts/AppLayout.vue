<template>
  <div class="app-layout min-h-screen bg-slate-200/75 flex">
    <AppSidebar
      v-if="authStore.isAuthenticated"
      :is-mobile-open="isMobileMenuOpen"
      :is-collapsed="isSidebarCollapsed"
      :health-status="healthStatus"
      :health-label="healthStatusLabel"
      :health-title="healthStatusTitle"
      @update:is-collapsed="handleSidebarCollapse"
      @close-mobile="isMobileMenuOpen = false"
      @check-health="checkHealth(true)"
      @logout="handleLogout"
    />

    <div
      :class="[
        'flex-1 flex flex-col min-w-0 transition-all duration-200 ease-in-out',
        authStore.isAuthenticated ? (isSidebarCollapsed ? 'lg:ml-20' : 'lg:ml-64') : ''
      ]"
    >
      <!-- Mobile/Tablet Contextual Top Header -->
      <header class="lg:hidden bg-white/95 backdrop-blur-xs border-b border-slate-200/80 sticky top-0 z-30 pt-safe">
        <div class="px-3 sm:px-5 h-14 flex items-center justify-between gap-2">
          <div class="flex items-center gap-2 min-w-0">
            <button
              v-if="authStore.isAuthenticated && isSubPage"
              type="button"
              class="min-w-[42px] min-h-[42px] rounded-xl text-slate-700 hover:text-indigo-600 hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 cursor-pointer flex items-center justify-center shrink-0"
              aria-label="Kembali ke halaman sebelumnya"
              @click="handleBack"
            >
              <svg
                class="h-5 w-5"
                fill="none"
                viewBox="0 0 24 24"
                stroke="currentColor"
                aria-hidden="true"
              >
                <path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  stroke-width="2"
                  d="M15 19l-7-7 7-7"
                />
              </svg>
            </button>

            <button
              v-else-if="authStore.isAuthenticated"
              type="button"
              class="min-w-[42px] min-h-[42px] rounded-xl text-slate-700 hover:text-indigo-600 hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 cursor-pointer flex items-center justify-center shrink-0"
              aria-label="Buka menu navigasi"
              @click="isMobileMenuOpen = true"
            >
              <svg
                class="h-5 w-5"
                fill="none"
                viewBox="0 0 24 24"
                stroke="currentColor"
                aria-hidden="true"
              >
                <path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  stroke-width="2"
                  d="M4 6h16M4 12h16M4 18h16"
                />
              </svg>
            </button>

            <div class="min-w-0">
              <div class="text-sm font-bold text-slate-900 truncate leading-tight">
                {{ mobileHeaderTitle }}
              </div>
              <div class="text-[11px] text-slate-500 truncate leading-tight">
                StockEdp
              </div>
            </div>
          </div>

          <div
            v-if="authStore.isAuthenticated"
            class="flex items-center gap-1.5 shrink-0"
          >
            <button
              v-if="canPromptInstall"
              type="button"
              class="min-h-[36px] px-2.5 py-1 rounded-xl text-[11px] font-semibold bg-indigo-600 text-white hover:bg-indigo-700 cursor-pointer"
              @click="promptInstall"
            >
              Install
            </button>

            <button
              type="button"
              class="min-h-[36px] px-2.5 py-1 rounded-xl text-[11px] font-semibold inline-flex items-center gap-1.5 transition-colors cursor-pointer border"
              :class="networkPillClass"
              :title="syncButtonTitle"
              @click="syncStore.drawerOpen = true"
            >
              <span
                class="w-2 h-2 rounded-full shrink-0"
                :class="networkDotClass"
              />
              <span>{{ isOnline ? (syncStore.isSyncing ? 'Sync...' : 'Online') : 'Offline' }}</span>
              <span
                v-if="syncStore.totalCount > 0"
                class="inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 rounded-full text-[11px] font-bold text-white"
                :class="syncStore.conflictCount > 0 ? 'bg-rose-600' : 'bg-indigo-600'"
              >
                {{ syncStore.totalCount }}
              </span>
            </button>
          </div>
        </div>
      </header>

      <!-- Desktop Floating PWA / Offline Sync Status Bar (when relevant) -->
      <div
        v-if="authStore.isAuthenticated && (!isOnline || syncStore.totalCount > 0 || updateAvailable || syncStore.lastSyncMessage || canPromptInstall)"
        class="w-full max-w-[1600px] mx-auto px-3 sm:px-5 lg:px-6 pt-3 space-y-2"
      >
        <div
          v-if="!isOnline"
          role="status"
          class="rounded-xl bg-amber-50 border border-amber-200 px-3.5 py-2.5 text-xs text-amber-900 flex flex-wrap items-center justify-between gap-2"
        >
          <div class="flex items-center gap-2 min-w-0">
            <span class="w-2 h-2 rounded-full bg-amber-500 shrink-0" />
            <span><strong>Mode Offline aktif</strong> — Form transaksi persediaan tetap bisa disimpan ke Antrean Offline.</span>
          </div>
          <button
            v-if="syncStore.totalCount > 0"
            type="button"
            class="px-3 py-1.5 rounded-lg bg-amber-600 text-white text-[11px] font-semibold hover:bg-amber-700 cursor-pointer"
            @click="syncStore.drawerOpen = true"
          >
            Lihat Antrean ({{ syncStore.totalCount }})
          </button>
        </div>

        <div
          v-if="syncStore.lastSyncMessage"
          role="status"
          class="rounded-xl border px-3.5 py-2.5 text-xs flex flex-wrap items-center justify-between gap-2"
          :class="syncBannerClass"
        >
          <span>{{ syncStore.lastSyncMessage }}</span>
          <div class="flex items-center gap-2">
            <button
              v-if="syncStore.totalCount > 0"
              type="button"
              class="px-2.5 py-1 rounded-lg bg-white/90 border border-current/20 text-[11px] font-semibold cursor-pointer"
              @click="syncStore.drawerOpen = true"
            >
              Buka Antrean ({{ syncStore.totalCount }})
            </button>
            <button
              type="button"
              class="px-1.5 py-0.5 text-sm leading-none opacity-70 hover:opacity-100 cursor-pointer"
              aria-label="Tutup notifikasi sinkronisasi"
              @click="syncStore.clearBanner()"
            >
              &times;
            </button>
          </div>
        </div>

        <div
          v-if="isOnline && syncStore.totalCount > 0 && !syncStore.lastSyncMessage"
          class="hidden lg:flex items-center justify-between gap-2 rounded-xl bg-indigo-50 border border-indigo-200 px-3.5 py-2 text-xs text-indigo-900"
        >
          <span>
            Terdapat <strong>{{ syncStore.totalCount }}</strong> transaksi di Antrean Offline
            <span
              v-if="syncStore.conflictCount > 0"
              class="text-rose-700 font-semibold"
            >({{ syncStore.conflictCount }} perlu tinjauan)</span>.
          </span>
          <div class="flex items-center gap-2">
            <button
              type="button"
              class="px-3 py-1 rounded-lg bg-white border border-indigo-200 text-indigo-700 text-[11px] font-semibold hover:bg-indigo-100 cursor-pointer"
              @click="syncStore.drawerOpen = true"
            >
              Kelola Antrean
            </button>
            <button
              type="button"
              :disabled="syncStore.isSyncing"
              class="px-3 py-1 rounded-lg bg-indigo-600 text-white text-[11px] font-semibold hover:bg-indigo-700 disabled:opacity-50 cursor-pointer"
              @click="syncStore.syncQueue()"
            >
              {{ syncStore.isSyncing ? 'Menyinkronkan...' : 'Sinkronkan' }}
            </button>
          </div>
        </div>

        <div
          v-if="updateAvailable"
          role="status"
          class="rounded-xl bg-indigo-950 text-white px-3.5 py-2.5 text-xs flex flex-wrap items-center justify-between gap-2 shadow-sm"
        >
          <span>Versi baru aplikasi StockEdp tersedia. Muat ulang untuk memperbarui.</span>
          <div class="flex items-center gap-2">
            <button
              type="button"
              class="px-3 py-1.5 rounded-lg bg-white text-indigo-950 text-[11px] font-bold hover:bg-indigo-50 cursor-pointer"
              @click="applyUpdate"
            >
              Muat Ulang
            </button>
            <button
              type="button"
              class="px-2 py-1.5 rounded-lg text-indigo-200 hover:text-white text-[11px] cursor-pointer"
              @click="dismissUpdate"
            >
              Nanti
            </button>
          </div>
        </div>

        <div
          v-if="canPromptInstall"
          class="hidden lg:flex items-center justify-between gap-2 rounded-xl bg-white border border-gray-200 px-3.5 py-2 text-xs text-gray-700 shadow-2xs"
        >
          <span>Pasang <strong>StockEdp</strong> sebagai aplikasi PWA di perangkat Anda untuk akses lebih cepat & dukungan offline.</span>
          <button
            type="button"
            class="px-3 py-1 rounded-lg bg-indigo-600 text-white text-[11px] font-semibold hover:bg-indigo-700 cursor-pointer"
            @click="promptInstall"
          >
            Install Aplikasi
          </button>
        </div>
      </div>

      <main class="flex-1 w-full max-w-[1600px] mx-auto px-3 sm:px-5 lg:px-6 py-3.5 sm:py-5 pb-24 lg:pb-6">
        <router-view />
      </main>

      <MobileBottomBar
        v-if="authStore.isAuthenticated"
        @toggle-menu="isMobileMenuOpen = !isMobileMenuOpen"
        @open-quick-actions="isQuickActionOpen = true"
      />
    </div>

    <OfflineSyncDrawer v-if="authStore.isAuthenticated" />
    <QuickActionSheet
      v-if="authStore.isAuthenticated"
      :is-open="isQuickActionOpen"
      @close="isQuickActionOpen = false"
    />
  </div>
</template>

<script setup>
import { ref, computed, watch, onUnmounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useAuthStore } from '@/features/auth/stores/use_auth_store';
import { systemApi } from '@/shared/api/system_api';
import { usePwa } from '@/shared/composables/usePwa';
import { useOfflineSyncStore } from '@/shared/offline/useOfflineSyncStore';
import OfflineSyncDrawer from '@/shared/offline/OfflineSyncDrawer.vue';
import AppSidebar from './navigation/AppSidebar.vue';
import MobileBottomBar from './navigation/MobileBottomBar.vue';
import QuickActionSheet from './navigation/QuickActionSheet.vue';

const authStore = useAuthStore();
const syncStore = useOfflineSyncStore();
const router = useRouter();
const route = useRoute();

const {
  isOnline,
  canPromptInstall,
  updateAvailable,
  promptInstall,
  applyUpdate,
  dismissUpdate,
} = usePwa();

const isMobileMenuOpen = ref(false);
const isQuickActionOpen = ref(false);
const isSidebarCollapsed = ref(localStorage.getItem('stockedp_sidebar_collapsed') === 'true');

const mobileHeaderTitle = computed(() => route.meta?.title || 'StockEdp');
const isSubPage = computed(() => {
  const path = route.path || '';
  return (
    path.endsWith('/create') ||
    path.endsWith('/edit') ||
    path.endsWith('/count') ||
    Boolean(route.params?.id)
  );
});

function handleBack() {
  if (window.history.length > 1) {
    router.back();
  } else {
    router.push('/dashboard');
  }
}

const handleSidebarCollapse = (collapsed) => {
  isSidebarCollapsed.value = collapsed;
  try {
    localStorage.setItem('stockedp_sidebar_collapsed', String(collapsed));
  } catch {
    // ignore storage error
  }
};

watch(() => route.path, () => {
  isMobileMenuOpen.value = false;
  isQuickActionOpen.value = false;
});

const networkPillClass = computed(() => {
  if (!isOnline.value) return 'bg-amber-50 text-amber-800 border-amber-200';
  if (syncStore.conflictCount > 0) return 'bg-rose-50 text-rose-700 border-rose-200';
  if (syncStore.totalCount > 0) return 'bg-indigo-50 text-indigo-700 border-indigo-200';
  return 'bg-emerald-50 text-emerald-700 border-emerald-200';
});

const networkDotClass = computed(() => {
  if (!isOnline.value) return 'bg-amber-500';
  if (syncStore.conflictCount > 0) return 'bg-rose-500';
  if (syncStore.isSyncing) return 'bg-indigo-500 animate-pulse';
  return 'bg-emerald-500';
});

const syncButtonTitle = computed(() => {
  if (!isOnline.value) return 'Mode Offline — klik untuk melihat Antrean Sinkronisasi';
  if (syncStore.totalCount > 0) return `${syncStore.totalCount} transaksi di antrean — klik untuk mengelola`;
  return 'Koneksi Online — klik untuk melihat status sinkronisasi';
});

const syncBannerClass = computed(() => {
  if (syncStore.lastSyncType === 'error') return 'bg-rose-50 border-rose-200 text-rose-800';
  if (syncStore.lastSyncType === 'warning') return 'bg-amber-50 border-amber-200 text-amber-900';
  return 'bg-emerald-50 border-emerald-200 text-emerald-800';
});

const healthStatus = ref('checking');

const healthStatusLabel = computed(() => {
  if (!isOnline.value) return 'Offline';
  if (healthStatus.value === 'healthy') return 'Sistem OK';
  if (healthStatus.value === 'degraded') return 'Degraded';
  if (healthStatus.value === 'checking') return 'Checking...';
  return 'Offline';
});
const healthStatusTitle = computed(() => {
  if (!isOnline.value) return 'Perangkat sedang offline.';
  if (healthStatus.value === 'healthy') return 'Sistem berjalan normal. Klik untuk cek ulang.';
  if (healthStatus.value === 'degraded') return 'Sistem berjalan dengan gangguan. Klik untuk cek ulang.';
  return 'Tidak dapat terhubung ke server. Klik untuk cek ulang.';
});

async function checkHealth(isManual = false) {
  if (!isOnline.value) {
    healthStatus.value = 'error';
    return;
  }
  if (isManual || healthStatus.value === 'checking') {
    healthStatus.value = 'checking';
  }
  try {
    const response = await systemApi.getHealth();
    healthStatus.value = response.data?.data?.status || 'healthy';
  } catch {
    healthStatus.value = 'error';
  }
}

let healthInterval = null;

function startHealthCheck() {
  if (healthInterval) clearInterval(healthInterval);
  checkHealth();
  healthInterval = setInterval(() => checkHealth(false), 60000);
}

function stopHealthCheck() {
  if (healthInterval) {
    clearInterval(healthInterval);
    healthInterval = null;
  }
}

watch(
  () => authStore.isAuthenticated,
  async (isAuth) => {
    if (isAuth) {
      startHealthCheck();
      await syncStore.hydrate();
      if (isOnline.value && syncStore.pendingCount > 0) {
        syncStore.syncQueue();
      }
    } else {
      stopHealthCheck();
      healthStatus.value = 'checking';
    }
  },
  { immediate: true }
);

onUnmounted(() => {
  stopHealthCheck();
});

async function handleLogout() {
  isMobileMenuOpen.value = false;
  await authStore.logout();
  router.push('/login');
}
</script>
