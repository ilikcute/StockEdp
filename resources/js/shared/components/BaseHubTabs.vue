<template>
  <nav
    v-if="visibleTabs.length > 1"
    :class="[
      'inline-flex flex-wrap items-center gap-1 rounded-2xl p-1 border',
      surface === 'inset'
        ? 'bg-slate-100 border-slate-200/90'
        : 'bg-white border-slate-300/80 shadow-sm'
    ]"
    aria-label="Navigasi Halaman Terkait"
  >
    <template
      v-for="tab in visibleTabs"
      :key="tabKey(tab)"
    >
      <router-link
        v-if="tab.to"
        :to="tab.to"
        :class="tabClass(tab)"
      >
        <span>{{ tab.label }}</span>
        <span
          v-if="tab.badge !== undefined && tab.badge !== null && tab.badge !== ''"
          :class="badgeClass(tab)"
        >
          {{ tab.badge }}
        </span>
      </router-link>
      <button
        v-else
        type="button"
        :aria-pressed="isTabActive(tab)"
        :class="tabClass(tab)"
        @click="handleButtonTab(tab)"
      >
        <span>{{ tab.label }}</span>
        <span
          v-if="tab.badge !== undefined && tab.badge !== null && tab.badge !== ''"
          :class="badgeClass(tab)"
        >
          {{ tab.badge }}
        </span>
      </button>
    </template>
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
    modelValue: {
        type: [String, Number],
        default: null,
    },
    surface: {
        type: String,
        default: 'canvas',
    },
});

const emit = defineEmits(['update:modelValue', 'select']);

const route = useRoute();
const authStore = useAuthStore();

const visibleTabs = computed(() =>
    props.tabs.filter((tab) => !tab.permission || authStore.hasPermission(tab.permission))
);

const tabKey = (tab) => (
    typeof tab.to === 'string'
        ? tab.to
        : tab.to?.path || (tab.value !== undefined ? String(tab.value) : tab.label)
);

const isTabActive = (tab) => {
    if (!tab.to && tab.value !== undefined) {
        return props.modelValue === tab.value;
    }
    const targetPath = tab.matchPath || (typeof tab.to === 'string' ? tab.to : tab.to?.path);
    return route.path === targetPath;
};

const tabClass = (tab) => [
    'inline-flex items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs transition-all whitespace-nowrap cursor-pointer',
    isTabActive(tab)
        ? 'bg-indigo-600 text-white font-semibold shadow-xs'
        : props.surface === 'inset'
            ? 'text-slate-600 hover:text-indigo-700 hover:bg-white/80 font-medium'
            : 'text-slate-600 hover:text-indigo-700 hover:bg-indigo-50/70 font-medium',
];

const badgeClass = (tab) => [
    'rounded-full px-1.5 py-0.2 text-[10px] font-semibold font-mono',
    isTabActive(tab)
        ? 'bg-white/20 text-white'
        : 'bg-indigo-50 text-indigo-700',
];

const handleButtonTab = (tab) => {
    emit('update:modelValue', tab.value);
    emit('select', tab.value);
};
</script>
