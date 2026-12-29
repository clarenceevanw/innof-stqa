import 'server-only';
import { PaginatedResponse } from '@/types';
import { UserWithRegistrations } from '@/types/user';
import { fetchServerJson } from './server-auth';

export const userServerService = {
  getUsers: (
    page: number = 1,
    search: string = '',
    type: string = ''
  ): Promise<PaginatedResponse<UserWithRegistrations>> => {
    const params = new URLSearchParams();
    params.set('page', String(page));
    if (search) params.set('search', search);
    if (type && type !== 'ALL') params.set('type', type);

    return fetchServerJson<PaginatedResponse<UserWithRegistrations>>(
      `/admin/users?${params.toString()}`,
      'Failed to fetch users'
    );
  },
};
