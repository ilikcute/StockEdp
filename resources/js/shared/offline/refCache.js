import { getRefCache, setRefCache } from './offlineDb';
import { isNetworkOfflineError } from '@/shared/api/api_client';

/**
 * Fetch reference data online and persist a snapshot in IndexedDB.
 * Falls back to the cached snapshot when offline or when a network error occurs.
 *
 * @template T
 * @param {string} cacheKey
 * @param {() => Promise<T>} fetcher
 * @returns {Promise<{ data: T, fromCache: boolean, updatedAt: number|null }>}
 */
export async function fetchWithRefCache(cacheKey, fetcher) {
  const isOffline = typeof navigator !== 'undefined' && !navigator.onLine;

  if (!isOffline) {
    try {
      const data = await fetcher();
      try {
        await setRefCache(cacheKey, data);
      } catch {
        // Ignore IndexedDB quota/privacy errors
      }
      return { data, fromCache: false, updatedAt: Date.now() };
    } catch (err) {
      if (!isNetworkOfflineError(err)) {
        throw err;
      }
    }
  }

  try {
    const cached = await getRefCache(cacheKey);
    if (cached && cached.data !== undefined) {
      return {
        data: cached.data,
        fromCache: true,
        updatedAt: cached.updatedAt ?? null,
      };
    }
  } catch {
    // Ignore IndexedDB read failures
  }

  throw new Error('Perangkat sedang offline dan data referensi belum tersimpan di cache lokal.');
}
