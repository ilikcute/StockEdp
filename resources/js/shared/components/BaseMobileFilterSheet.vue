<template>
  <div>
    <!-- Mobile compact trigger bar -->
    <div class="md:hidden flex items-center gap-2">
      <div class="flex-1 min-w-0">
        <slot name="mobile-search" />
      </div>
      <button
        type="button"
        class="shrink-0 min-h-[42px] px-3 py-2 rounded-xl border text-xs font-semibold inline-flex items-center gap-1.5 transition-colors cursor-pointer"
        :class="activeCount > 0 ? 'border-indigo-300 bg-indigo-50 text-indigo-700' : 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50'"
        @click="sheetOpen = true"
      >
        <svg
          class="w-4 h-4"
          fill="none"
          stroke="currentColor"
          viewBox="0 0 24 24"
          aria-hidden="true"
        >
          <path
            stroke-linecap="round"
            stroke-linejoin="round"
            stroke-width="2"
            d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"
          />
        </svg>
        <span>{{ buttonLabel }}</span>
        <span
          v-if="activeCount > 0"
          class="inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 rounded-full bg-indigo-600 text-white text-[11px] font-bold"
        >
          {{ activeCount }}
        </span>
      </button>
    </div>

    <!-- Desktop inline filters -->
    <div class="hidden md:block">
      <slot />
    </div>

    <!-- Mobile Bottom Sheet -->
    <Teleport to="body">
      <div
        v-if="sheetOpen"
        role="dialog"
        aria-modal="true"
        :aria-label="title"
        class="md:hidden fixed inset-0 z-50 flex items-end justify-center bg-gray-900/60 backdrop-blur-xs"
        @click.self="sheetOpen = false"
      >
        <div class="w-full bg-white rounded-t-2xl shadow-2xl border-t border-gray-200 max-h-[88dvh] flex flex-col overflow-hidden pb-safe">
          <div class="flex justify-center pt-2.5 pb-1">
            <span class="w-10 h-1 rounded-full bg-gray-300" />
          </div>
          <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between">
            <h3 class="text-sm font-bold text-gray-900">
              {{ title }}
            </h3>
            <button
              type="button"
              class="min-w-[40px] min-h-[40px] rounded-xl text-gray-500 hover:bg-gray-100 flex items-center justify-center cursor-pointer"
              aria-label="Tutup filter"
              @click="sheetOpen = false"
            >
              &times;
            </button>
          </div>
          <div class="flex-1 overflow-y-auto p-4 space-y-3 custom-scrollbar">
            <slot />
          </div>
          <div class="px-4 py-3 border-t border-gray-200 bg-gray-50 flex items-center gap-2">
            <button
              v-if="showReset"
              type="button"
              class="min-h-[44px] px-4 py-2 rounded-xl border border-gray-300 bg-white text-xs font-semibold text-gray-700 cursor-pointer"
              @click="handleReset"
            >
              Reset
            </button>
            <button
              type="button"
              class="flex-1 min-h-[44px] px-4 py-2 rounded-xl bg-indigo-600 text-white text-xs font-semibold hover:bg-indigo-700 cursor-pointer"
              @click="handleApply"
            >
              Terapkan Filter
            </button>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<script setup>
import { ref } from 'vue';
import { useEscapeKey } from '@/shared/composables/useEscapeKey';

defineProps({
  title: { type: String, default: 'Filter Data' },
  buttonLabel: { type: String, default: 'Filter' },
  activeCount: { type: Number, default: 0 },
  showReset: { type: Boolean, default: true },
});

const emit = defineEmits(['apply', 'reset']);
const sheetOpen = ref(false);

useEscapeKey(sheetOpen, () => {
  sheetOpen.value = false;
});

function handleApply() {
  sheetOpen.value = false;
  emit('apply');
}

function handleReset() {
  emit('reset');
  sheetOpen.value = false;
}
</script>
