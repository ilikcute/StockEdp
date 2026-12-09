<template>
  <Teleport to="body">
    <div
      v-if="isOpen"
      role="dialog"
      aria-modal="true"
      aria-label="Buat Transaksi Cepat"
      class="fixed inset-0 z-50 flex items-end justify-center bg-gray-900/60 backdrop-blur-xs"
      @click.self="emit('close')"
    >
      <div class="w-full max-w-lg bg-white rounded-t-2xl shadow-2xl border-t border-gray-200 pb-safe overflow-hidden">
        <div class="flex justify-center pt-2.5 pb-1">
          <span class="w-10 h-1 rounded-full bg-gray-300" />
        </div>

        <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between">
          <div>
            <h2 class="text-sm font-bold text-gray-900">
              Buat Transaksi Cepat
            </h2>
            <p class="text-[11px] text-gray-500">
              Pilih transaksi yang ingin dicatat (mendukung mode offline)
            </p>
          </div>
          <button
            type="button"
            class="min-w-[40px] min-h-[40px] rounded-xl text-gray-500 hover:bg-gray-100 flex items-center justify-center cursor-pointer"
            aria-label="Tutup menu transaksi cepat"
            @click="emit('close')"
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

        <div class="p-4 grid grid-cols-2 gap-2.5 max-h-[65dvh] overflow-y-auto">
          <button
            v-for="action in permittedActions"
            :key="action.to"
            type="button"
            class="min-h-[68px] p-3 rounded-xl border border-gray-200 bg-white hover:border-indigo-300 hover:bg-indigo-50/40 active:scale-[0.99] transition-all text-left flex items-start gap-2.5 cursor-pointer"
            @click="goTo(action.to)"
          >
            <span
              class="w-9 h-9 rounded-lg shrink-0 flex items-center justify-center text-xs font-bold"
              :class="action.badgeClass"
            >
              {{ action.shortCode }}
            </span>
            <div class="min-w-0">
              <div class="text-xs font-bold text-gray-900 leading-tight">
                {{ action.label }}
              </div>
              <div class="text-[11px] text-gray-500 mt-0.5 leading-snug">
                {{ action.description }}
              </div>
            </div>
          </button>
        </div>

        <div
          v-if="permittedActions.length === 0"
          class="px-4 py-8 text-center text-xs text-gray-500"
        >
          Akun Anda tidak memiliki izin untuk membuat transaksi persediaan.
        </div>
      </div>
    </div>
  </Teleport>
</template>

<script setup>
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '@/features/auth/stores/use_auth_store';
import { useEscapeKey } from '@/shared/composables/useEscapeKey';

const props = defineProps({
  isOpen: { type: Boolean, default: false },
});

const emit = defineEmits(['close']);

const router = useRouter();
const authStore = useAuthStore();

useEscapeKey(() => props.isOpen, () => emit('close'));

const allActions = [
  {
    to: '/inventory/store-allocations/create',
    label: 'Alokasi Toko',
    description: 'Pasang & tarik unit toko',
    shortCode: 'AL',
    badgeClass: 'bg-indigo-100 text-indigo-700',
    permission: 'store_allocations.create_own|store_allocations.create_for_others',
  },
  {
    to: '/inventory/opnames',
    label: 'Stock Opname',
    description: 'Hitung fisik persediaan',
    shortCode: 'OP',
    badgeClass: 'bg-emerald-100 text-emerald-700',
    permission: 'stock_opnames.view',
  },
  {
    to: '/inventory/receipts/create',
    label: 'Penerimaan Stok',
    description: 'Catat barang masuk',
    shortCode: 'IN',
    badgeClass: 'bg-blue-100 text-blue-700',
    permission: 'stock_receipts.create',
  },
  {
    to: '/inventory/issues/create',
    label: 'Pengeluaran Stok',
    description: 'Catat barang keluar',
    shortCode: 'OT',
    badgeClass: 'bg-amber-100 text-amber-800',
    permission: 'stock_issues.create',
  },
  {
    to: '/inventory/transfers/create',
    label: 'Transfer Gudang',
    description: 'Pindah stok antar lokasi',
    shortCode: 'TF',
    badgeClass: 'bg-purple-100 text-purple-700',
    permission: 'stock_transfers.create',
  },
  {
    to: '/inventory/adjustments/create',
    label: 'Penyesuaian',
    description: 'Koreksi +/- stok',
    shortCode: 'AD',
    badgeClass: 'bg-rose-100 text-rose-700',
    permission: 'stock_adjustments.create',
  },
  {
    to: '/inventory/vendor-rmas/create',
    label: 'Klaim RMA',
    description: 'Kirim unit rusak vendor',
    shortCode: 'RM',
    badgeClass: 'bg-orange-100 text-orange-800',
    permission: 'vendor_rmas.manage',
  },
];

const permittedActions = computed(() =>
  allActions.filter((action) => authStore.hasPermission(action.permission))
);

function goTo(path) {
  emit('close');
  router.push(path);
}
</script>
