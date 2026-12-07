<template>
  <nav
    v-if="visibleTabs.length > 1"
    class="inline-flex flex-wrap items-center gap-1 rounded-xl bg-gray-100/90 p-1 border border-gray-200/80 shadow-2xs"
    aria-label="Navigasi Halaman Terkait"
  >
    <router-link
      v-for="tab in visibleTabs"
      :key="tabKey(tab)"
      :to="tab.to"
      :class="[
        'inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs transition-all whitespace-nowrap cursor-pointer',
        isTabActive(tab)
          ? 'bg-white text-indigo-700 font-semibold shadow-2xs ring-1 ring-gray-200/80'
          : 'text-gray-600 hover:text-gray-900 hover:bg-white/60 font-medium'
      ]"
    >
      <span>{{ tab.label }}</span>
      <span
        v-if="tab.badge"
        class="rounded px-1.5 py-0.2 text-[10px] font-medium bg-indigo-50 text-indigo-700"
      >
        {{ tab.badge }}
      </span>
    </router-link>
  </nav>
</template>

<script setup>
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { useAuthStore } from '@/features/auth/stores/use_auth_store';

const props = defineProps({
    tabs: {
        type: Array,
        required: true,
    },
});

const route = useRoute();
const authStore = useAuthStore();

const visibleTabs = computed(() =>
    props.tabs.filter((tab) => !tab.permission || authStore.hasPermission(tab.permission))
);

const tabKey = (tab) => (typeof tab.to === 'string' ? tab.to : tab.to?.path || tab.label);

const isTabActive = (tab) => {
    const targetPath = tab.matchPath || (typeof tab.to === 'string' ? tab.to : tab.to?.path);
    return route.path === targetPath;
};
</script>
