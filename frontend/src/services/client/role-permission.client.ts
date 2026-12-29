import { fetchClient } from '@/lib/fetch-client';
import { Role, Permission, RoleFormData, PermissionFormData } from '@/types/admin';
import { ApiResponse } from '@/types/api';

export const rolePermissionClientService = {
  getRoles: async (): Promise<ApiResponse<Role[]>> => {
    return fetchClient<ApiResponse<Role[]>>('/api/admin/roles-permissions/roles', {
      method: 'GET',
    });
  },

  createRole: async (data: RoleFormData): Promise<ApiResponse<Role>> => {
    return fetchClient<ApiResponse<Role>>('/api/admin/roles-permissions/roles', {
      method: 'POST',
      body: JSON.stringify(data),
    });
  },

  updateRole: async (id: number, data: RoleFormData): Promise<ApiResponse<Role>> => {
    return fetchClient<ApiResponse<Role>>(`/api/admin/roles-permissions/roles/${id}`, {
      method: 'PUT',
      body: JSON.stringify(data),
    });
  },

  deleteRole: async (id: number): Promise<ApiResponse<null>> => {
    return fetchClient<ApiResponse<null>>(`/api/admin/roles-permissions/roles/${id}`, {
      method: 'DELETE',
    });
  },

  assignPermissions: async (roleId: number, permissions: string[]): Promise<ApiResponse<Role>> => {
    return fetchClient<ApiResponse<Role>>(
      `/api/admin/roles-permissions/roles/${roleId}/permissions`,
      {
        method: 'POST',
        body: JSON.stringify({ permissions }),
      }
    );
  },

  getPermissions: async (): Promise<ApiResponse<Permission[]>> => {
    return fetchClient<ApiResponse<Permission[]>>('/api/admin/roles-permissions/permissions', {
      method: 'GET',
    });
  },

  createPermission: async (data: PermissionFormData): Promise<ApiResponse<Permission>> => {
    return fetchClient<ApiResponse<Permission>>('/api/admin/roles-permissions/permissions', {
      method: 'POST',
      body: JSON.stringify(data),
    });
  },

  updatePermission: async (
    id: number,
    data: PermissionFormData
  ): Promise<ApiResponse<Permission>> => {
    return fetchClient<ApiResponse<Permission>>(`/api/admin/roles-permissions/permissions/${id}`, {
      method: 'PUT',
      body: JSON.stringify(data),
    });
  },

  deletePermission: async (id: number): Promise<ApiResponse<null>> => {
    return fetchClient<ApiResponse<null>>(`/api/admin/roles-permissions/permissions/${id}`, {
      method: 'DELETE',
    });
  },
};
