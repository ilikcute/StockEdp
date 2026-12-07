import apiClient from '@/shared/api/api_client';

export const rmaApi = {
    getAll: (params = {}) => apiClient.get('/vendor-rmas', { params }),
    getById: (id) => apiClient.get(`/vendor-rmas/${id}`),
    create: (data) => apiClient.post('/vendor-rmas', data),
    dispatch: (id) => apiClient.post(`/vendor-rmas/${id}/dispatch`),
    complete: (id, data = {}) => apiClient.post(`/vendor-rmas/${id}/complete`, data),
    cancel: (id, data = {}) => apiClient.post(`/vendor-rmas/${id}/cancel`, data),
};
