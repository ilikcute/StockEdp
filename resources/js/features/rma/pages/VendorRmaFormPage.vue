<template>
  <div class="space-y-3">
    <!-- Top Header & Actions -->
    <div class="bg-white rounded-xl border border-gray-200 px-3.5 py-2.5 shadow-2xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
      <div class="flex items-center gap-2.5">
        <router-link
          to="/inventory/vendor-rmas"
          class="p-1.5 rounded-lg text-gray-400 hover:text-gray-700 hover:bg-gray-100 transition-colors cursor-pointer"
          title="Kembali ke daftar RMA"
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
              d="M10 19l-7-7m0 0l7-7m-7 7h18"
            />
          </svg>
        </router-link>
        <div>
          <h1 class="text-base font-bold text-gray-900 leading-tight">
            Buat Draft Klaim Vendor RMA
          </h1>
          <p class="text-[11px] text-gray-500 mt-0.5">
            Catat barang atau unit rusak yang akan dikirim ke supplier/vendor untuk servis atau penggantian.
          </p>
        </div>
      </div>

      <div class="flex items-center gap-2 flex-wrap">
        <div class="inline-flex items-center gap-1.5 px-2.5 py-1 bg-slate-50 border border-slate-200 rounded-lg text-xs">
          <span class="text-gray-500">Baris:</span>
          <span class="font-bold font-mono text-gray-800">{{ form.items.length }}</span>
        </div>
        <div class="inline-flex items-center gap-1.5 px-2.5 py-1 bg-indigo-50 border border-indigo-200 rounded-lg text-xs">
          <span class="text-indigo-700">Total Qty:</span>
          <span class="font-bold font-mono text-indigo-900">{{ formatQuantity(totalQty) }}</span>
        </div>
        <router-link
          to="/inventory/vendor-rmas"
          class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50 shadow-2xs"
        >
          Batal
        </router-link>
        <button
          id="btn-save-rma-draft"
          type="button"
          :disabled="store.loadingAction"
          class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white shadow-xs hover:bg-indigo-700 disabled:opacity-50 cursor-pointer"
          @click="submitForm"
        >
          {{ store.loadingAction ? 'Menyimpan...' : 'Simpan Draft RMA' }}
        </button>
      </div>
    </div>

    <BaseAlert
      v-if="formError || store.error"
      :message="formError || store.error"
    />

    <!-- Metadata Card -->
    <div class="bg-white rounded-xl border border-gray-200 p-3.5 shadow-2xs space-y-3">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div>
          <label
            for="rma-supplier"
            class="block text-xs font-semibold text-gray-700 mb-1"
          >
            Vendor / Supplier Tujuan <span class="text-rose-500">*</span>
          </label>
          <BaseCombobox
            id="rma-supplier"
            v-model="form.supplier_id"
            :options="suppliers"
            placeholder="Pilih vendor / supplier..."
            size="sm"
          />
          <p
            v-if="store.validationErrors?.supplier_id"
            class="text-[11px] text-rose-600 mt-1"
          >
            {{ store.validationErrors.supplier_id[0] }}
          </p>
        </div>

        <div>
          <label
            for="rma-origin-location"
            class="block text-xs font-semibold text-gray-700 mb-1"
          >
            Lokasi Asal (Penyimpan Stok Rusak / DEFECTIVE) <span class="text-rose-500">*</span>
          </label>
          <BaseCombobox
            id="rma-origin-location"
            v-model="form.origin_location_id"
            :options="locations"
            placeholder="Pilih lokasi stok rusak..."
            size="sm"
          />
          <p
            v-if="store.validationErrors?.origin_location_id"
            class="text-[11px] text-rose-600 mt-1"
          >
            {{ store.validationErrors.origin_location_id[0] }}
          </p>
        </div>
      </div>

      <div>
        <label
          for="rma-notes"
          class="block text-xs font-semibold text-gray-700 mb-1"
        >
          Catatan / Keterangan Klaim
        </label>
        <textarea
          id="rma-notes"
          v-model="form.notes"
          rows="2"
          placeholder="Contoh: Tiket keluhan vendor, PIC pengiriman, atau catatan servis..."
          class="block w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs shadow-2xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
        />
      </div>
    </div>

    <!-- Items Card -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-2xs overflow-hidden">
      <div class="px-3.5 py-2 border-b border-gray-100 flex items-center justify-between bg-gray-50/60">
        <h2 class="text-xs font-bold text-gray-800 uppercase tracking-wider">
          Daftar Unit / Item RMA
        </h2>
        <button
          id="btn-add-rma-item"
          type="button"
          class="inline-flex items-center gap-1 rounded-lg bg-white border border-indigo-200 px-2.5 py-1 text-xs font-semibold text-indigo-700 hover:bg-indigo-50 shadow-2xs cursor-pointer"
          @click="addItemRow"
        >
          + Tambah Item
        </button>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-left text-xs border-collapse">
          <thead class="bg-gray-50 border-b border-gray-200 text-[11px] text-gray-600">
            <tr>
              <th class="py-2 px-2.5 w-10 text-center">
                #
              </th>
              <th class="py-2 px-2.5 min-w-[240px]">
                Produk *
              </th>
              <th class="py-2 px-2.5 min-w-[160px]">
                Serial Number (Opsional)
              </th>
              <th class="py-2 px-2.5 w-24 text-right">
                Qty *
              </th>
              <th class="py-2 px-2.5 min-w-[220px]">
                Deskripsi Kerusakan
              </th>
              <th class="py-2 px-2.5 w-16 text-center">
                Aksi
              </th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr
              v-for="(item, index) in form.items"
              :key="index"
              class="align-top"
            >
              <td class="py-2 px-2.5 text-center font-mono text-gray-400">
                {{ index + 1 }}
              </td>
              <td class="py-2 px-2.5">
                <BaseCombobox
                  v-model="item.product_id"
                  :options="products"
                  placeholder="Pilih produk / SKU..."
                  size="sm"
                />
                <p
                  v-if="store.validationErrors?.[`items.${index}.product_id`]"
                  class="text-[10px] text-rose-600 mt-0.5"
                >
                  {{ store.validationErrors[`items.${index}.product_id`][0] }}
                </p>
              </td>
              <td class="py-2 px-2.5">
                <input
                  v-model="item.serial_number"
                  type="text"
                  placeholder="Contoh: SN-EDC-001"
                  class="block w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs font-mono shadow-2xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                >
                <p
                  v-if="store.validationErrors?.[`items.${index}.serial_number`]"
                  class="text-[10px] text-rose-600 mt-0.5"
                >
                  {{ store.validationErrors[`items.${index}.serial_number`][0] }}
                </p>
              </td>
              <td class="py-2 px-2.5">
                <input
                  v-model.number="item.quantity"
                  type="number"
                  min="1"
                  step="1"
                  class="block w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs text-right font-mono shadow-2xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                >
              </td>
              <td class="py-2 px-2.5">
                <input
                  v-model="item.fault_description"
                  type="text"
                  placeholder="Contoh: Layar blank / baterai drop..."
                  class="block w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs shadow-2xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                >
              </td>
              <td class="py-2 px-2.5 text-center">
                <button
                  type="button"
                  :disabled="form.items.length <= 1"
                  class="text-rose-600 hover:text-rose-800 disabled:text-gray-300 text-xs font-semibold cursor-pointer py-1.5"
                  @click="removeItemRow(index)"
                >
                  Hapus
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { useVendorRmaStore, extractCollection } from '../stores/useVendorRmaStore';
import { supplierApi } from '@/features/supplier/api/supplier_api';
import { locationApi } from '@/features/location/api/location_api';
import { productApi } from '@/features/product/api/product_api';
import { showToast } from '@/shared/utils/use_toast.js';
import { formatQuantity } from '@/shared/utils/formatters.js';
import BaseAlert from '@/shared/components/BaseAlert.vue';
import BaseCombobox from '@/shared/components/BaseCombobox.vue';

const router = useRouter();
const store = useVendorRmaStore();

const suppliers = ref([]);
const locations = ref([]);
const products = ref([]);
const formError = ref('');

const createEmptyItem = () => ({
    product_id: '',
    serial_number: '',
    quantity: 1,
    fault_description: '',
});

const form = reactive({
    supplier_id: '',
    origin_location_id: '',
    notes: '',
    items: [createEmptyItem()],
});

const totalQty = computed(() =>
    form.items.reduce((sum, item) => sum + (parseInt(item.quantity, 10) || 0), 0)
);

const addItemRow = () => {
    form.items.push(createEmptyItem());
};

const removeItemRow = (index) => {
    if (form.items.length > 1) {
        form.items.splice(index, 1);
    }
};

const submitForm = async () => {
    formError.value = '';
    if (!form.supplier_id || !form.origin_location_id) {
        formError.value = 'Mohon pilih Vendor/Supplier dan Lokasi Asal terlebih dahulu.';
        return;
    }

    const validItems = form.items.filter((i) => i.product_id && Number(i.quantity) >= 1);
    if (validItems.length === 0 || validItems.length !== form.items.length) {
        formError.value = 'Setiap baris item wajib memilih Produk dan mengisi Qty minimal 1.';
        return;
    }

    try {
        const res = await store.createRma({
            supplier_id: Number(form.supplier_id),
            origin_location_id: Number(form.origin_location_id),
            notes: form.notes?.trim() || null,
            items: validItems.map((i) => ({
                product_id: Number(i.product_id),
                serial_number: i.serial_number?.trim() || null,
                quantity: parseInt(i.quantity, 10),
                fault_description: i.fault_description?.trim() || null,
            })),
        });
        showToast(res.message || 'Draft klaim RMA vendor berhasil dibuat.', { type: 'success' });
        router.push(`/inventory/vendor-rmas/${res.data.id}`);
    } catch {
        // Error surfaced in store.error & store.validationErrors
    }
};

onMounted(async () => {
    store.error = null;
    store.validationErrors = {};
    const [supRes, locRes, prodRes] = await Promise.allSettled([
        supplierApi.getAll({ is_active: true, per_page: 100 }),
        locationApi.getAll({ is_active: 1, assigned_only: true, per_page: 200 }),
        productApi.getAll({ is_active: true, per_page: 100 }),
    ]);

    if (supRes.status === 'fulfilled') suppliers.value = extractCollection(supRes.value);
    if (locRes.status === 'fulfilled') locations.value = extractCollection(locRes.value);
    if (prodRes.status === 'fulfilled') products.value = extractCollection(prodRes.value);
});
</script>
