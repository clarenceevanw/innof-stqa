import { fetchClient } from '@/lib/fetch-client';
import { ApiResponse } from '@/types/api';
import { Division } from '@/types/division';

export const divisionClientService = {
  createDivision: async (data: { name: string; slug: string }): Promise<ApiResponse<Division>> => {
    return fetchClient<ApiResponse<Division>>('/api/admin/divisions', {
      method: 'POST',
      body: JSON.stringify(data),
    });
  },

  updateDivision: async (
    id: string,
    data: { name: string; slug: string }
  ): Promise<ApiResponse<Division>> => {
    return fetchClient<ApiResponse<Division>>(`/api/admin/divisions/${id}`, {
      method: 'PUT',
      body: JSON.stringify(data),
    });
  },

  deleteDivision: async (id: string): Promise<ApiResponse<null>> => {
    return fetchClient<ApiResponse<null>>(`/api/admin/divisions/${id}`, {
      method: 'DELETE',
    });
  },
};
