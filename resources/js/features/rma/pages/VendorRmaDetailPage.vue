<template>
  <div class="space-y-3">
    <!-- Top Header & Actions -->
    <div class="bg-white rounded-xl border border-gray-200 px-3.5 py-2.5 shadow-2xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
      <div class="flex items-center gap-3">
        <router-link
          to="/inventory/vendor-rmas"
          class="inline-flex items-center gap-1 text-xs font-semibold text-gray-600 hover:text-gray-900 bg-gray-50 hover:bg-gray-100 px-2.5 py-1.5 rounded-lg border border-gray-200 transition-colors"
        >
          &larr; Kembali
        </router-link>

        <div class="h-4 w-px bg-gray-200" />

        <div>
          <div class="flex items-center gap-2">
            <h1 class="text-base font-bold text-gray-900 tracking-tight font-mono">
              {{ rma?.rma_number || 'Detail Vendor RMA' }}
            </h1>
            <span
              v-if="rma"
              class="px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider rounded-full"
              :class="getRmaStatusClass(rma.status)"
            >
              {{ getRmaStatusLabel(rma.status, rma.status_label) }}
            </span>
          </div>
          <p class="text-[11px] text-gray-500">
            Rincian dokumen klaim garansi/servis unit rusak ke vendor.
          </p>
        </div>
      </div>

      <div
        v-if="rma && hasPermission('vendor_rmas.manage')"
        class="flex items-center gap-2 flex-wrap"
      >
        <button
          v-if="rma.status === 'DRAFT'"
          type="button"
          :disabled="store.loadingAction"
          class="inline-flex items-center gap-1 rounded-lg border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-700 shadow-2xs hover:bg-rose-100 disabled:opacity-50 cursor-pointer"
          @click="showCancelModal = true"
        >
          Batalkan Draft
        </button>

        <button
          v-if="rma.status === 'DRAFT'"
          type="button"
          :disabled="store.loadingAction"
          class="inline-flex items-center gap-1 rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white shadow-2xs hover:bg-blue-700 disabled:opacity-50 cursor-pointer"
          @click="showDispatchModal = true"
        >
          Kirim ke Vendor (Dispatch)
        </button>

        <button
          v-if="rma.status === 'DISPATCHED'"
          type="button"
          :disabled="store.loadingAction"
          class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white shadow-2xs hover:bg-emerald-700 disabled:opacity-50 cursor-pointer"
          @click="openCompleteModal"
        >
          Terima Kembali (Complete)
        </button>
      </div>
    </div>

    <BaseAlert
      v-if="store.error"
      :message="store.error"
    />

    <div
      v-if="store.loadingDetail"
      class="bg-white rounded-xl border border-gray-200 p-8 text-center text-xs text-gray-500 shadow-2xs"
    >
      Memuat detail dokumen RMA...
    </div>

    <template v-else-if="rma">
      <!-- Info Cards -->
      <div class="bg-white rounded-xl border border-gray-200 p-3.5 shadow-2xs grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
        <div>
          <span class="block text-[11px] font-medium text-gray-400">Vendor / Supplier</span>
          <span class="font-semibold text-gray-900">{{ rma.supplier?.name || '-' }}</span>
          <span
            v-if="rma.supplier?.phone"
            class="block text-[11px] text-gray-500 font-mono"
          >
            {{ rma.supplier.phone }}
          </span>
        </div>

        <div>
          <span class="block text-[11px] font-medium text-gray-400">Lokasi Asal (Stok Rusak)</span>
          <span class="font-semibold text-gray-900">
            {{ rma.origin_location ? `${rma.origin_location.code} — ${rma.origin_location.name}` : '-' }}
          </span>
        </div>

        <div>
          <span class="block text-[11px] font-medium text-gray-400">Tanggal Kirim</span>
          <span class="font-mono font-semibold text-gray-900">{{ rma.dispatch_date || 'Belum dikirim' }}</span>
        </div>

        <div>
          <span class="block text-[11px] font-medium text-gray-400">Dibuat Oleh</span>
          <span class="font-semibold text-gray-900">{{ rma.creator?.name || '-' }}</span>
        </div>

        <div
          v-if="rma.notes"
          class="sm:col-span-2 lg:col-span-4 border-t border-gray-100 pt-2"
        >
          <span class="block text-[11px] font-medium text-gray-400 mb-0.5">Catatan / Riwayat</span>
          <p class="text-xs text-gray-700 whitespace-pre-line">
            {{ rma.notes }}
          </p>
        </div>
      </div>

      <!-- Items Table -->
      <div class="bg-white rounded-xl border border-gray-200 shadow-2xs overflow-hidden">
        <div class="px-3.5 py-2 border-b border-gray-100 bg-gray-50/60 flex items-center justify-between">
          <h2 class="text-xs font-bold text-gray-800 uppercase tracking-wider">
            Daftar Unit Klaim RMA
          </h2>
          <span class="text-[11px] font-mono text-gray-500">Total {{ (rma.items || []).length }} item</span>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-left text-xs border-collapse mobile-stack-table">
            <thead class="bg-gray-50 border-b border-gray-200 text-[11px] text-gray-600">
              <tr>
                <th class="py-1.5 px-2 w-8 text-center">
                  No.
                </th>
                <th class="py-1.5 px-2">
                  SKU / Produk
                </th>
                <th class="py-1.5 px-2">
                  Serial Number
                </th>
                <th class="py-1.5 px-2">
                  Deskripsi Kerusakan
                </th>
                <th class="py-1.5 px-2 text-right">
                  Qty
                </th>
                <th class="py-1.5 px-2">
                  Status Item
                </th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr
                v-for="(item, idx) in rma.items || []"
                :key="item.id"
                class="hover:bg-gray-50/80"
              >
                <td
                  class="py-1.5 px-2 text-center font-mono text-gray-400 text-[11px]"
                  data-label="No."
                >
                  {{ idx + 1 }}
                </td>
                <td
                  class="py-1.5 px-2"
                  data-label="SKU / Produk"
                >
                  <div class="font-medium text-gray-900">
                    {{ item.product?.name || '-' }}
                  </div>
                  <div class="text-[10px] font-mono text-gray-400">
                    SKU: {{ item.product?.sku || '-' }}
                  </div>
                </td>
                <td
                  class="py-1.5 px-2 font-mono text-[11px] text-gray-800"
                  data-label="Serial Number"
                >
                  {{ item.serial_number || '-' }}
                </td>
                <td
                  class="py-1.5 px-2 text-[11px] text-gray-700"
                  data-label="Deskripsi Kerusakan"
                >
                  {{ item.fault_description || '-' }}
                </td>
                <td
                  class="py-1.5 px-2 text-right font-mono font-bold text-gray-900"
                  data-label="Qty"
                >
                  {{ formatQuantity(item.quantity) }} {{ item.product?.unit || '' }}
                </td>
                <td
                  class="py-1.5 px-2"
                  data-label="Status Item"
                >
                  <span class="px-1.5 py-0.5 rounded bg-gray-100 text-gray-700 text-[10px] font-semibold">
                    {{ item.status_label || item.status }}
                  </span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </template>

    <!-- Dispatch Confirmation -->
    <BaseConfirmation
      v-model="showDispatchModal"
      title="Kirim RMA ke Vendor?"
      description="Stok kondisi rusak (DEFECTIVE) di lokasi asal akan dikurangi dan serial number terkait akan ditandai RETURNED_TO_VENDOR."
      confirm-label="Ya, Kirim Sekarang"
      cancel-label="Batal"
      :loading="store.loadingAction"
      @confirm="confirmDispatch"
      @cancel="showDispatchModal = false"
    />

    <!-- Cancel Modal with Reason -->
    <BaseConfirmation
      v-model="showCancelModal"
      title="Batalkan Draft RMA?"
      confirm-label="Ya, Batalkan"
      cancel-label="Tutup"
      variant="danger"
      :loading="store.loadingAction"
      @confirm="confirmCancel"
      @cancel="showCancelModal = false"
    >
      <template #description>
        <p class="text-xs text-gray-600 mb-2">
          Dokumen draft RMA akan ditandai Dibatalkan dan tidak memengaruhi saldo stok.
        </p>
        <input
          v-model="cancelReason"
          type="text"
          placeholder="Alasan pembatalan (opsional)..."
          class="block w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
        >
      </template>
    </BaseConfirmation>

    <!-- Complete RMA Modal -->
    <BaseConfirmation
      v-model="showCompleteModal"
      title="Selesaikan & Terima Kembali Unit?"
      confirm-label="Terima ke Stok Bagus"
      cancel-label="Batal"
      :loading="store.loadingAction"
      @confirm="confirmComplete"
      @cancel="showCompleteModal = false"
    >
      <template #description>
        <div class="space-y-2.5 text-xs text-gray-600">
          <p>Unit yang kembali dari vendor akan ditambahkan sebagai stok <strong>GOOD</strong> ke lokasi tujuan dan serial menjadi <strong>IN_STOCK</strong>.</p>
          <div>
            <label class="block text-[11px] font-semibold text-gray-700 mb-1">Lokasi Tujuan Penerimaan</label>
            <select
              v-model="completeForm.destination_location_id"
              class="block w-full rounded-lg border border-gray-300 bg-white py-1.5 px-2.5 text-xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
            >
              <option value="">
                Lokasi Asal ({{ rma?.origin_location?.name || 'Default' }})
              </option>
              <option
                v-for="loc in locations"
                :key="loc.id"
                :value="loc.id"
              >
                {{ loc.code ? `${loc.code} — ` : '' }}{{ loc.name }}
              </option>
            </select>
          </div>
          <div>
            <label class="block text-[11px] font-semibold text-gray-700 mb-1">Catatan Penyelesaian (Opsional)</label>
            <input
              v-model="completeForm.notes"
              type="text"
              placeholder="Contoh: Selesai ganti mainboard & lolos QC..."
              class="block w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
            >
          </div>
        </div>
      </template>
    </BaseConfirmation>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRoute } from 'vue-router';
import {
    useVendorRmaStore,
    getRmaStatusClass,
    getRmaStatusLabel,
    extractCollection,
} from '../stores/useVendorRmaStore';
import { useAuthStore } from '@/features/auth/stores/use_auth_store';
import { locationApi } from '@/features/location/api/location_api';
import { showToast } from '@/shared/utils/use_toast.js';
import { formatQuantity } from '@/shared/utils/formatters.js';
import BaseAlert from '@/shared/components/BaseAlert.vue';
import BaseConfirmation from '@/shared/components/BaseConfirmation.vue';

const route = useRoute();
const store = useVendorRmaStore();
const authStore = useAuthStore();

const rma = computed(() => store.currentRma);
const hasPermission = (perm) => authStore.hasPermission(perm);

const locations = ref([]);
const showDispatchModal = ref(false);
const showCancelModal = ref(false);
const showCompleteModal = ref(false);
const cancelReason = ref('');
const completeForm = reactive({
    destination_location_id: '',
    notes: '',
});

const openCompleteModal = () => {
    completeForm.destination_location_id = '';
    completeForm.notes = '';
    showCompleteModal.value = true;
};

const confirmDispatch = async () => {
    try {
        const res = await store.dispatchRma(rma.value.id);
        showDispatchModal.value = false;
        showToast(res.message || 'RMA berhasil dikirim ke vendor.', { type: 'success' });
    } catch {
        showDispatchModal.value = false;
    }
};

const confirmCancel = async () => {
    try {
        const res = await store.cancelRma(rma.value.id, {
            reason: cancelReason.value?.trim() || undefined,
        });
        showCancelModal.value = false;
        cancelReason.value = '';
        showToast(res.message || 'Draft RMA dibatalkan.', { type: 'success' });
    } catch {
        showCancelModal.value = false;
    }
};

const confirmComplete = async () => {
    try {
        const res = await store.completeRma(rma.value.id, {
            destination_location_id: completeForm.destination_location_id ? Number(completeForm.destination_location_id) : undefined,
            notes: completeForm.notes?.trim() || undefined,
        });
        showCompleteModal.value = false;
        showToast(res.message || 'Pengembalian RMA selesai diproses.', { type: 'success' });
    } catch {
        showCompleteModal.value = false;
    }
};

onMounted(async () => {
    await store.fetchRmaById(route.params.id);
    if (hasPermission('locations.view')) {
        locationApi.getAll({ is_active: 1, assigned_only: true, per_page: 200 })
            .then((res) => { locations.value = extractCollection(res); })
            .catch(() => {});
    }
});
</script>
