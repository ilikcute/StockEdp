const DB_NAME = 'stockedp_offline_db';
const DB_VERSION = 1;
const QUEUE_STORE = 'offline_queue';
const CACHE_STORE = 'ref_cache';

let dbPromise = null;

function isIndexedDbSupported() {
  return typeof indexedDB !== 'undefined';
}

function openDb() {
  if (!isIndexedDbSupported()) {
    return Promise.resolve(null);
  }
  if (dbPromise) return dbPromise;

  dbPromise = new Promise((resolve, reject) => {
    const request = indexedDB.open(DB_NAME, DB_VERSION);

    request.onupgradeneeded = (event) => {
      const db = event.target.result;
      if (!db.objectStoreNames.contains(QUEUE_STORE)) {
        const queueStore = db.createObjectStore(QUEUE_STORE, { keyPath: 'id' });
        queueStore.createIndex('createdAt', 'createdAt', { unique: false });
        queueStore.createIndex('status', 'status', { unique: false });
      }
      if (!db.objectStoreNames.contains(CACHE_STORE)) {
        db.createObjectStore(CACHE_STORE, { keyPath: 'key' });
      }
    };

    request.onsuccess = () => resolve(request.result);
    request.onerror = () => {
      dbPromise = null;
      reject(request.error);
    };
  });

  return dbPromise;
}

async function runTx(storeName, mode, executor) {
  const db = await openDb();
  if (!db) return null;

  return new Promise((resolve, reject) => {
    const tx = db.transaction(storeName, mode);
    const store = tx.objectStore(storeName);
    let result;

    try {
      result = executor(store);
    } catch (err) {
      reject(err);
      return;
    }

    if (result && typeof result.onsuccess !== 'undefined') {
      result.onsuccess = () => {
        result._resolvedValue = result.result;
      };
      result.onerror = () => reject(result.error);
    }

    tx.oncomplete = () => resolve(result?._resolvedValue ?? result);
    tx.onerror = () => reject(tx.error);
    tx.onabort = () => reject(tx.error || new Error('IndexedDB transaction aborted'));
  });
}

export function generateOfflineId() {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID();
  }
  return `off-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

export async function getAllQueueItems() {
  const items = await runTx(QUEUE_STORE, 'readonly', (store) => store.getAll());
  if (!Array.isArray(items)) return [];
  return items.sort((a, b) => (a.createdAt || 0) - (b.createdAt || 0));
}

export async function putQueueItem(item) {
  const clone = JSON.parse(JSON.stringify(item));
  await runTx(QUEUE_STORE, 'readwrite', (store) => store.put(clone));
  return clone;
}

export async function deleteQueueItem(id) {
  await runTx(QUEUE_STORE, 'readwrite', (store) => store.delete(id));
}

export async function clearQueueItems() {
  await runTx(QUEUE_STORE, 'readwrite', (store) => store.clear());
}

export async function getRefCache(key) {
  const record = await runTx(CACHE_STORE, 'readonly', (store) => store.get(key));
  return record ?? null;
}

export async function setRefCache(key, data) {
  const record = {
    key,
    data: JSON.parse(JSON.stringify(data)),
    updatedAt: Date.now(),
  };
  await runTx(CACHE_STORE, 'readwrite', (store) => store.put(record));
  return record;
}

export async function clearRefCache() {
  await runTx(CACHE_STORE, 'readwrite', (store) => store.clear());
}
