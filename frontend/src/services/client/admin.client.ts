import { fetchClient } from '@/lib/fetch-client';
import { Admin, AdminFormData } from '@/types/admin';
import { ApiResponse } from '@/types/api';

export const adminClientService = {
  createAdmin: async (data: AdminFormData): Promise<ApiResponse<Admin>> => {
    return fetchClient<ApiResponse<Admin>>('/api/admin/admins', {
      method: 'POST',
      body: JSON.stringify(data),
    });
  },

  updateAdmin: async (id: string, data: AdminFormData): Promise<ApiResponse<Admin>> => {
    return fetchClient<ApiResponse<Admin>>(`/api/admin/admins/${id}`, {
      method: 'PUT',
      body: JSON.stringify(data),
    });
  },

  deleteAdmin: async (id: string): Promise<ApiResponse<null>> => {
    return fetchClient<ApiResponse<null>>(`/api/admin/admins/${id}`, {
      method: 'DELETE',
    });
  },
};
