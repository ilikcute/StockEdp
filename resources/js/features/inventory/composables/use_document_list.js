import { ref, watch, onMounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useAuthStore } from '@features/auth/stores/use_auth_store';

export function useDocumentList({ store, fetch, collection, extraFilters = ref({}), syncQuery = true }) {
    const authStore = useAuthStore();
    const route = useRoute();
    const router = useRouter();

    const searchQuery = ref(syncQuery && route.query.search ? String(route.query.search) : '');
    const statusFilter = ref(syncQuery && route.query.status ? String(route.query.status) : '');
    const startDate = ref(syncQuery && route.query.start_date ? String(route.query.start_date) : '');
    const endDate = ref(syncQuery && route.query.end_date ? String(route.query.end_date) : '');
    const initialPage = syncQuery ? Math.max(1, parseInt(String(route.query.page || '1'), 10) || 1) : 1;

    const buildQueryState = (page, extra) => {
        const query = {};
        if (searchQuery.value) query.search = searchQuery.value;
        if (statusFilter.value) query.status = statusFilter.value;
        if (startDate.value) query.start_date = startDate.value;
        if (endDate.value) query.end_date = endDate.value;
        for (const [key, val] of Object.entries(extra)) {
            if (val !== undefined && val !== null && val !== '') {
                query[key] = String(val);
            }
        }
        if (page > 1) query.page = String(page);
        return query;
    };

    const fetchData = (page = 1) => {
        const extra = typeof extraFilters.value === 'object' && extraFilters.value !== null
            ? extraFilters.value
            : {};
        if (syncQuery) {
            const nextQuery = buildQueryState(page, extra);
            if (JSON.stringify(route.query || {}) !== JSON.stringify(nextQuery)) {
                router.replace({ query: nextQuery });
            }
        }
        fetch({
            page,
            search: searchQuery.value || undefined,
            status: statusFilter.value || undefined,
            start_date: startDate.value || undefined,
            end_date: endDate.value || undefined,
            ...extra,
        });
    };

    watch([statusFilter, startDate, endDate, extraFilters], () => fetchData(1), { deep: true });

    const onSearch = () => {
        fetchData(1);
    };

    const changePage = (page) => {
        const lastPage = store[collection]?.meta?.last_page || 1;
        if (page >= 1 && page <= lastPage) {
            fetchData(page);
        }
    };

    const hasPermission = (permission) => {
        return authStore.hasPermission(permission);
    };

    onMounted(() => {
        fetchData(initialPage);
    });

    const expandedIds = ref([]);
    const isExpanded = (id) => expandedIds.value.includes(id);
    const toggleExpand = (id) => {
        expandedIds.value = isExpanded(id)
            ? expandedIds.value.filter((itemId) => itemId !== id)
            : [...expandedIds.value, id];
    };

    const summarizeLocations = (items = []) => {
        if (!Array.isArray(items) || items.length === 0) return '-';
        const names = [];
        for (const line of items) {
            const name = line.location?.code || line.location?.name;
            if (name && !names.includes(name)) names.push(name);
        }
        if (names.length === 0) return '-';
        return names.length === 1 ? names[0] : `${names[0]} (+${names.length - 1})`;
    };

    const summarizeFirstProduct = (docItem) => {
        const items = docItem?.items || [];
        if (items.length === 0) return `${docItem.items_count ?? 0} item`;
        const first = items[0].product?.name || items[0].product?.sku || items[0].product_name || items[0].product_sku || 'Produk';
        return items.length > 1 ? `${first} (+${items.length - 1} lain)` : first;
    };

    return {
        store,
        searchQuery,
        statusFilter,
        startDate,
        endDate,
        fetchData,
        onSearch,
        changePage,
        hasPermission,
        isExpanded,
        toggleExpand,
        summarizeLocations,
        summarizeFirstProduct,
    };
}