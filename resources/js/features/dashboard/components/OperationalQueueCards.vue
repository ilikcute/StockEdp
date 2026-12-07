<template>
  <div class="bg-white rounded-2xl sm:rounded-3xl shadow-sm border border-slate-200 p-4 sm:p-5 flex flex-col justify-between h-full">
    <div>
      <div class="flex items-center justify-between mb-3 pb-2.5 border-b border-slate-100">
        <div>
          <h3 class="text-sm font-bold text-slate-900 flex items-center gap-2">
            <span class="w-7 h-7 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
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
                  d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"
                />
              </svg>
            </span>
            Antrean Tindakan Operasional
          </h3>
          <p class="text-[11px] text-slate-500 mt-0.5">
            Transaksi yang membutuhkan verifikasi atau penyelesaian.
          </p>
        </div>
      </div>

      <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5">
        <component
          :is="canNavigate(item.permission) ? 'button' : 'div'"
          v-for="item in queueItems"
          :key="item.id"
          type="button"
          :class="[
            'rounded-2xl p-3 text-left transition-all border',
            item.count > 0 ? 'bg-indigo-50/75 border-indigo-200' : 'bg-slate-100/80 border-slate-200',
            canNavigate(item.permission) ? 'hover:bg-indigo-50 hover:border-indigo-300 cursor-pointer group focus:outline-none focus:ring-2 focus:ring-indigo-500' : ''
          ]"
          @click="canNavigate(item.permission) && navigateTo(item.routeName)"
        >
          <span class="text-[10px] font-medium text-gray-500 block truncate">{{ item.label }}</span>
          <div class="mt-1 flex items-baseline justify-between">
            <span
              :id="item.id"
              :class="[
                'text-base font-bold tabular-nums',
                item.count > 0 ? 'text-indigo-700' : 'text-gray-900'
              ]"
            >{{ item.count }}</span>
            <span
              v-if="canNavigate(item.permission)"
              class="text-[10px] text-indigo-600 font-semibold group-hover:translate-x-0.5 transition-transform"
            >&rarr;</span>
          </div>
        </component>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '../../auth/stores/use_auth_store';

const props = defineProps({
  data: {
    type: Object,
    default: () => ({
      receipt_draft_count: 0,
      issue_draft_count: 0,
      transfer_awaiting_receipt_count: 0,
      adjustment_pending_count: 0,
      opname_in_progress_count: 0,
      opname_awaiting_post_count: 0,
    }),
  },
});

const router = useRouter();
const authStore = useAuthStore();

const queueItems = computed(() => [
  {
    id: 'queue-receipt-draft-count',
    label: 'Draft Penerimaan',
    count: Number(props.data?.receipt_draft_count || 0),
    permission: 'stock_receipts.view',
    routeName: 'inventory.receipts',
  },
  {
    id: 'queue-issue-draft-count',
    label: 'Draft Pengeluaran',
    count: Number(props.data?.issue_draft_count || 0),
    permission: 'stock_issues.view',
    routeName: 'inventory.issues',
  },
  {
    id: 'queue-transfer-awaiting-receipt-count',
    label: 'Transfer Dikirim',
    count: Number(props.data?.transfer_awaiting_receipt_count || 0),
    permission: 'stock_transfers.view',
    routeName: 'inventory.transfers',
  },
  {
    id: 'queue-adjustment-pending-count',
    label: 'Draft Penyesuaian',
    count: Number(props.data?.adjustment_pending_count || 0),
    permission: 'stock_adjustments.view',
    routeName: 'inventory.adjustments',
  },
  {
    id: 'queue-opname-in-progress-count',
    label: 'Opname Dihitung',
    count: Number(props.data?.opname_in_progress_count || 0),
    permission: 'stock_opnames.view',
    routeName: 'stockOpnames',
  },
  {
    id: 'queue-opname-awaiting-post-count',
    label: 'Opname Menunggu Post',
    count: Number(props.data?.opname_awaiting_post_count || 0),
    permission: 'stock_opnames.view',
    routeName: 'stockOpnames',
  },
]);

const canNavigate = (permission) => {
  return authStore && authStore.hasPermission ? authStore.hasPermission(permission) : false;
};

const navigateTo = (routeName) => {
  if (router && routeName) {
    router.push({ name: routeName });
  }
};
</script>
