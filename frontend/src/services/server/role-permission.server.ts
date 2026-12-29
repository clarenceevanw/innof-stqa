import 'server-only';
import { Role, Permission } from '@/types/admin';
import { ApiResponse } from '@/types/api';
import { fetchServerApiResponse } from './server-auth';

export const rolePermissionServerService = {
  getRoles: (): Promise<ApiResponse<Role[]>> => {
    return fetchServerApiResponse<Role[]>(
      '/admin/roles-permissions/roles',
      'Failed to fetch roles'
    );
  },

  getPermissions: (): Promise<ApiResponse<Permission[]>> => {
    return fetchServerApiResponse<Permission[]>(
      '/admin/roles-permissions/permissions',
      'Failed to fetch permissions'
    );
  },
};
