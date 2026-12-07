<template>
  <div class="app-layout min-h-screen bg-slate-200/75 flex">
    <!-- Reusable Sidebar -->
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

    <!-- Content Column -->
    <div
      :class="[
        'flex-1 flex flex-col min-w-0 transition-all duration-200 ease-in-out',
        authStore.isAuthenticated ? (isSidebarCollapsed ? 'lg:ml-20' : 'lg:ml-64') : ''
      ]"
    >
      <!-- Top Header Bar (Mobile/Tablet only; Desktop uses Sidebar & Page Hero directly) -->
      <header class="lg:hidden bg-white/95 backdrop-blur-xs border-b border-slate-200/80 sticky top-0 z-30 pt-safe">
        <div class="px-4 sm:px-6 h-14 flex items-center justify-between">
          <!-- Left side: Mobile Toggle & Brand -->
          <div class="flex items-center gap-3">
            <!-- Mobile Menu Trigger -->
            <button
              v-if="authStore.isAuthenticated"
              type="button"
              class="p-2 rounded-xl text-slate-700 hover:text-indigo-600 hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer min-w-[36px] min-h-[36px] flex items-center justify-center"
              aria-label="Buka menu navigasi"
              @click="isMobileMenuOpen = true"
            >
              <svg
                class="h-5 w-5"
                fill="none"
                viewBox="0 0 24 24"
                stroke="currentColor"
              >
                <path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  stroke-width="2"
                  d="M4 6h16M4 12h16M4 18h16"
                />
              </svg>
            </button>

            <!-- Brand on mobile -->
            <div class="flex items-center gap-2">
              <span class="w-6 h-6 rounded-lg bg-indigo-600 text-white flex items-center justify-center text-[10px] font-black">
                EDP
              </span>
              <span class="text-sm font-bold text-slate-900">StockEdp</span>
            </div>
          </div>

          <!-- Right side: Health & Quick Logout on mobile -->
          <div
            v-if="authStore.isAuthenticated"
            class="flex items-center gap-2"
          >
            <button
              type="button"
              class="hidden sm:flex items-center gap-1.5 px-2.5 py-1 rounded-xl text-xs font-medium transition-colors cursor-pointer"
              :class="healthStatusClass"
              :title="healthStatusTitle"
              @click="checkHealth(true)"
            >
              <span
                class="w-2 h-2 rounded-full"
                :class="[healthDotClass, healthStatus === 'checking' ? 'animate-pulse' : '']"
              />
              {{ healthStatusLabel }}
            </button>

            <button
              type="button"
              class="px-3 py-1 text-xs font-semibold text-rose-600 bg-rose-50 hover:bg-rose-100 rounded-xl transition-colors cursor-pointer"
              title="Keluar dari sesi"
              @click="handleLogout"
            >
              Keluar
            </button>
          </div>
        </div>
      </header>

      <!-- Main Page Content -->
      <main class="flex-1 w-full max-w-[1600px] mx-auto px-3 sm:px-5 lg:px-6 py-4 sm:py-5 pb-20 lg:pb-6">
        <router-view />
      </main>

      <!-- Mobile Bottom Bar -->
      <MobileBottomBar
        v-if="authStore.isAuthenticated"
        @toggle-menu="isMobileMenuOpen = !isMobileMenuOpen"
      />
    </div>
  </div>
</template>

<script setup>
import { ref, computed, watch, onUnmounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useAuthStore } from '@/features/auth/stores/use_auth_store';
import { systemApi } from '@/shared/api/system_api';
import AppSidebar from './navigation/AppSidebar.vue';
import MobileBottomBar from './navigation/MobileBottomBar.vue';

const authStore = useAuthStore();
const router = useRouter();
const route = useRoute();

const isMobileMenuOpen = ref(false);
const isSidebarCollapsed = ref(localStorage.getItem('stockedp_sidebar_collapsed') === 'true');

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
});

// ---- Health Check ----
const healthStatus = ref('checking'); // 'healthy' | 'degraded' | 'checking' | 'error'

const healthStatusLabel = computed(() => {
  if (healthStatus.value === 'healthy') return 'Sistem OK';
  if (healthStatus.value === 'degraded') return 'Degraded';
  if (healthStatus.value === 'checking') return 'Checking...';
  return 'Offline';
});
const healthStatusTitle = computed(() => {
  if (healthStatus.value === 'healthy') return 'Sistem berjalan normal. Klik untuk cek ulang.';
  if (healthStatus.value === 'degraded') return 'Sistem berjalan dengan gangguan. Klik untuk cek ulang.';
  return 'Tidak dapat terhubung ke server. Klik untuk cek ulang.';
});
const healthStatusClass = computed(() => {
  if (healthStatus.value === 'healthy') return 'bg-green-50 text-green-700 hover:bg-green-100';
  if (healthStatus.value === 'degraded') return 'bg-yellow-50 text-yellow-700 hover:bg-yellow-100';
  if (healthStatus.value === 'checking') return 'bg-gray-50 text-gray-500';
  return 'bg-red-50 text-red-700 hover:bg-red-100';
});
const healthDotClass = computed(() => {
  if (healthStatus.value === 'healthy') return 'bg-green-500';
  if (healthStatus.value === 'degraded') return 'bg-yellow-500';
  if (healthStatus.value === 'checking') return 'bg-gray-400';
  return 'bg-red-500';
});

async function checkHealth(isManual = false) {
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
  healthInterval = setInterval(() => checkHealth(false), 60000); // check every 60s
}

function stopHealthCheck() {
  if (healthInterval) {
    clearInterval(healthInterval);
    healthInterval = null;
  }
}

watch(
  () => authStore.isAuthenticated,
  (isAuth) => {
    if (isAuth) {
      startHealthCheck();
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
// ---- End Health Check ----

async function handleLogout() {
  isMobileMenuOpen.value = false;
  await authStore.logout();
  router.push('/login');
}
</script>
