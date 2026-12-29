import 'server-only';
import { Division } from '@/types/division';
import { ApiResponse } from '@/types/api';
import { PaginatedResponse } from '@/types';
import { fetchServerApiResponse, fetchServerJson } from './server-auth';

export const divisionServerService = {
  getDivisions: (page: number = 1): Promise<PaginatedResponse<Division>> => {
    return fetchServerJson<PaginatedResponse<Division>>(
      `/admin/divisions?page=${page}`,
      'Failed to fetch divisions'
    );
  },

  getAllDivisions: (): Promise<ApiResponse<Division[]>> => {
    return fetchServerApiResponse<Division[]>(
      '/admin/divisions?all=true',
      'Failed to fetch divisions'
    );
  },
};
