import 'server-only';
import { Admin } from '@/types/admin';
import { PaginatedResponse } from '@/types';
import { fetchServerJson } from './server-auth';

export const adminServerService = {
  getAdmins: (page: number = 1): Promise<PaginatedResponse<Admin>> => {
    return fetchServerJson<PaginatedResponse<Admin>>(
      `/admin/admins?page=${page}`,
      'Failed to fetch admins'
    );
  },
};
