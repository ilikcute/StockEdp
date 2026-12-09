import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import apiClient, { isNetworkOfflineError } from '@/shared/api/api_client';
import {
  deleteQueueItem,
  generateOfflineId,
  getAllQueueItems,
  putQueueItem,
} from './offlineDb';

export const OFFLINE_TX_TYPES = {
  STORE_ALLOCATION: 'STORE_ALLOCATION',
  OPNAME_COUNT: 'OPNAME_COUNT',
  OPNAME_UNEXPECTED: 'OPNAME_UNEXPECTED',
  STOCK_RECEIPT: 'STOCK_RECEIPT',
  STOCK_ISSUE: 'STOCK_ISSUE',
  STOCK_TRANSFER: 'STOCK_TRANSFER',
  STOCK_ADJUSTMENT: 'STOCK_ADJUSTMENT',
  VENDOR_RMA: 'VENDOR_RMA',
};

let onlineListenerBound = false;

export const useOfflineSyncStore = defineStore('offlineSync', () => {
  const items = ref([]);
  const isSyncing = ref(false);
  const needsReauth = ref(false);
  const drawerOpen = ref(false);
  const lastSyncMessage = ref('');
  const lastSyncType = ref('success'); // 'success' | 'warning' | 'error'
  const editingDraft = ref(null);

  const pendingCount = computed(() =>
    items.value.filter((i) => i.status === 'PENDING' || i.status === 'SYNCING' || i.status === 'AUTH_REQUIRED').length
  );
  const conflictCount = computed(() =>
    items.value.filter((i) => i.status === 'CONFLICT').length
  );
  const totalCount = computed(() => items.value.length);

  function setBanner(message, type = 'success') {
    lastSyncMessage.value = message;
    lastSyncType.value = type;
  }

  function clearBanner() {
    lastSyncMessage.value = '';
  }

  async function hydrate() {
    try {
      items.value = await getAllQueueItems();
    } catch {
      items.value = [];
    }

    if (!onlineListenerBound && typeof window !== 'undefined') {
      onlineListenerBound = true;
      window.addEventListener('online', () => {
        if (pendingCount.value > 0) {
          syncQueue();
        }
      });
    }
  }

  async function enqueue({ type, label, method, url, payload, routePath = '', meta = {} }) {
    const now = Date.now();
    const record = {
      id: generateOfflineId(),
      type,
      label,
      method: method.toUpperCase(),
      url,
      payload: JSON.parse(JSON.stringify(payload)),
      routePath,
      meta: JSON.parse(JSON.stringify(meta)),
      status: 'PENDING',
      errorMessage: null,
      errorCode: null,
      serverDetails: null,
      retryCount: 0,
      createdAt: now,
      updatedAt: now,
    };

    await putQueueItem(record);
    items.value = [...items.value, record];
    return record;
  }

  /**
   * Submit directly when online; automatically queue in IndexedDB when offline
   * or when a network failure occurs (without response from server).
   */
  async function submitOrQueue({ type, label, method, url, payload, routePath = '', meta = {}, replaceQueueId = null }) {
    const isOffline = typeof navigator !== 'undefined' && !navigator.onLine;
    const idempotencyKey = generateOfflineId();

    if (!isOffline) {
      try {
        const response = await apiClient.request({
          method,
          url,
          data: payload,
          headers: { 'X-Idempotency-Key': idempotencyKey },
        });
        if (replaceQueueId) {
          await removeItem(replaceQueueId);
        }
        return { queued: false, response };
      } catch (err) {
        if (!isNetworkOfflineError(err)) {
          throw err;
        }
      }
    }

    if (replaceQueueId) {
      await removeItem(replaceQueueId);
    }

    const queueItem = await enqueue({ type, label, method, url, payload, routePath, meta });
    setBanner(`Disimpan ke Antrean Offline: ${label}. Akan disinkronkan otomatis saat online.`, 'warning');
    return { queued: true, queueItem };
  }

  async function updateRecord(record) {
    record.updatedAt = Date.now();
    await putQueueItem(record);
    const idx = items.value.findIndex((i) => i.id === record.id);
    if (idx !== -1) {
      items.value.splice(idx, 1, { ...record });
    }
  }

  async function removeItem(id) {
    await deleteQueueItem(id);
    items.value = items.value.filter((i) => i.id !== id);
    if (editingDraft.value?.id === id) {
      editingDraft.value = null;
    }
  }

  async function sendSingleItem(item) {
    const working = { ...item, status: 'SYNCING', errorMessage: null, errorCode: null };
    await updateRecord(working);

    try {
      await apiClient.request({
        method: working.method,
        url: working.url,
        data: working.payload,
        headers: { 'X-Idempotency-Key': working.id },
        skipAuthRedirect: true,
      });

      await removeItem(working.id);
      return { ok: true };
    } catch (err) {
      if (isNetworkOfflineError(err)) {
        working.status = 'PENDING';
        await updateRecord(working);
        return { ok: false, stop: true, reason: 'network' };
      }

      const status = err.response?.status ?? 0;
      const data = err.response?.data ?? {};

      if (status === 401 || status === 419) {
        working.status = 'AUTH_REQUIRED';
        working.errorMessage = 'Sesi login berakhir. Silakan login kembali untuk melanjutkan sinkronisasi.';
        await updateRecord(working);
        needsReauth.value = true;
        return { ok: false, stop: true, reason: 'auth' };
      }

      working.status = 'CONFLICT';
      working.retryCount = (working.retryCount || 0) + 1;
      working.errorMessage = data.message || `Gagal sinkronisasi (HTTP ${status}).`;
      working.errorCode = data.errors?.code || null;
      working.serverDetails = data.errors || null;
      await updateRecord(working);
      return { ok: false, stop: false, reason: 'conflict' };
    }
  }

  async function syncQueue({ includeConflicts = false } = {}) {
    if (isSyncing.value) return;
    if (typeof navigator !== 'undefined' && !navigator.onLine) {
      setBanner('Perangkat masih offline. Sinkronisasi akan berjalan otomatis saat terhubung.', 'warning');
      return;
    }

    const targets = items.value.filter((i) =>
      i.status === 'PENDING' ||
      i.status === 'AUTH_REQUIRED' ||
      (includeConflicts && i.status === 'CONFLICT')
    );

    if (targets.length === 0) return;

    isSyncing.value = true;
    needsReauth.value = false;
    let syncedCount = 0;
    let failedCount = 0;

    try {
      for (const item of targets) {
        const result = await sendSingleItem(item);
        if (result.ok) {
          syncedCount++;
          continue;
        }
        if (result.reason === 'conflict') {
          failedCount++;
        }
        if (result.stop) {
          break;
        }
      }

      if (needsReauth.value) {
        setBanner('Sesi berakhir — Login kembali untuk menyinkronkan data tertunda.', 'warning');
      } else if (syncedCount > 0 && failedCount === 0) {
        setBanner(`${syncedCount} transaksi offline berhasil disinkronkan ke server.`, 'success');
      } else if (syncedCount > 0 && failedCount > 0) {
        setBanner(`${syncedCount} berhasil disinkronkan, ${failedCount} perlu tinjauan konflik.`, 'warning');
      } else if (failedCount > 0) {
        setBanner(`${failedCount} transaksi offline mengalami konflik/validasi dan perlu tinjauan.`, 'error');
      }
    } finally {
      isSyncing.value = false;
    }
  }

  async function retryItem(id) {
    const item = items.value.find((i) => i.id === id);
    if (!item || isSyncing.value) return;
    isSyncing.value = true;
    try {
      const res = await sendSingleItem(item);
      if (res.ok) {
        setBanner(`Berhasil menyinkronkan: ${item.label}.`, 'success');
      }
    } finally {
      isSyncing.value = false;
    }
  }

  /**
   * Specifically for OPNAME_COUNT 409 COUNT_VERSION_CONFLICT:
   * fetch latest item version from server and re-submit with user's counted value.
   */
  async function forceOverwriteOpnameCount(id) {
    const item = items.value.find((i) => i.id === id);
    if (!item || item.type !== OFFLINE_TX_TYPES.OPNAME_COUNT || isSyncing.value) return;

    const opnameId = item.meta?.opnameId;
    const opnameItemId = item.meta?.itemId;
    if (!opnameId || !opnameItemId) return;

    isSyncing.value = true;
    try {
      const res = await apiClient.get(`/stock-opnames/${opnameId}`, { skipAuthRedirect: true });
      const opnameItems = res.data?.data?.items || [];
      const latest = opnameItems.find((row) => Number(row.id) === Number(opnameItemId));
      if (!latest) {
        throw new Error('Item stock opname tidak lagi ditemukan di server.');
      }

      const updatedPayload = {
        ...item.payload,
        expected_version: latest.count_version,
      };

      const freshKey = generateOfflineId();
      await apiClient.request({
        method: item.method,
        url: item.url,
        data: updatedPayload,
        headers: { 'X-Idempotency-Key': freshKey },
        skipAuthRedirect: true,
      });

      await removeItem(item.id);
      setBanner(`Nilai hitung opname berhasil ditimpa ke versi terbaru: ${item.label}.`, 'success');
    } catch (err) {
      const msg = err.response?.data?.message || err.message || 'Gagal menimpa nilai opname.';
      await updateRecord({ ...item, status: 'CONFLICT', errorMessage: msg });
      setBanner(msg, 'error');
    } finally {
      isSyncing.value = false;
    }
  }

  function startEditingDraft(item) {
    editingDraft.value = JSON.parse(JSON.stringify(item));
    drawerOpen.value = false;
  }

  function consumeEditingDraft(expectedType) {
    if (!editingDraft.value || editingDraft.value.type !== expectedType) return null;
    const draft = editingDraft.value;
    editingDraft.value = null;
    return draft;
  }

  return {
    items,
    isSyncing,
    needsReauth,
    drawerOpen,
    lastSyncMessage,
    lastSyncType,
    editingDraft,
    pendingCount,
    conflictCount,
    totalCount,
    hydrate,
    enqueue,
    submitOrQueue,
    removeItem,
    syncQueue,
    retryItem,
    forceOverwriteOpnameCount,
    startEditingDraft,
    consumeEditingDraft,
    setBanner,
    clearBanner,
  };
});
