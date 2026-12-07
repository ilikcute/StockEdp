import { ref, reactive, onBeforeUnmount } from 'vue';
import axios from 'axios';
import dashboardApi from '../api/dashboard_api';

export function useDashboard() {
    const loading = ref(false);
    const error = ref(null);
    const dashboardData = ref(null);

    const filters = reactive({
        location_id: '',
        period: '7d',
    });

    let activeController = null;
    let latestRequestSeq = 0;

    const fetchDashboard = async () => {
        if (activeController) {
            activeController.abort();
        }
        activeController = new AbortController();
        const requestSeq = ++latestRequestSeq;

        loading.value = true;
        error.value = null;

        try {
            const params = {};
            if (filters.location_id) {
                params.location_id = filters.location_id;
            }
            if (filters.period) {
                params.period = filters.period;
            }

            const response = await dashboardApi.getDashboard(params, {
                signal: activeController.signal,
            });
            if (requestSeq !== latestRequestSeq) return;

            if (response?.data?.success) {
                dashboardData.value = response.data.data;
            } else {
                dashboardData.value = response?.data || null;
            }
        } catch (err) {
            if (axios.isCancel(err) || err?.code === 'ERR_CANCELED' || err?.name === 'CanceledError') {
                return;
            }
            if (requestSeq !== latestRequestSeq) return;
            console.error('Failed to load operational dashboard:', err);
            error.value = err.response?.data?.message || 'Gagal memuat data dashboard operasional.';
        } finally {
            if (requestSeq === latestRequestSeq) {
                loading.value = false;
            }
        }
    };

    onBeforeUnmount(() => {
        if (activeController) {
            activeController.abort();
        }
    });

    return {
        loading,
        error,
        dashboardData,
        filters,
        fetchDashboard,
    };
}
