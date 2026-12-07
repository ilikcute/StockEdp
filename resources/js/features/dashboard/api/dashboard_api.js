import apiClient from '@/shared/api/api_client';

export const dashboardApi = {
    getDashboard: (params = {}, config = {}) => apiClient.get('/dashboard', { ...config, params }),
    getMovementSummary: (params = {}, config = {}) => apiClient.get('/dashboard/inventory-movement-summary', { ...config, params }),
};

export default dashboardApi;
