import { fetchClient } from '@/lib/fetch-client';
import { ApiResponse } from '@/types/api';
import { UserRegistrations } from '@/types/registration';
import { ProfileStatusResponse, UserWithRegistrations } from '@/types/user';
import { downloadBlobFile, rethrowClientError } from './client-helpers';

export const userClientService = {
  exportUsers: (): Promise<void> => {
    return downloadBlobFile('/api/admin/users/export', 'users.xlsx', 'Failed to export data');
  },

  getUser: async (id: string): Promise<UserWithRegistrations> => {
    try {
      const res = await fetchClient<ApiResponse<UserWithRegistrations>>(`/api/admin/users/${id}`, {
        method: 'GET',
      });
      return res.data as UserWithRegistrations;
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  checkStatus: async (): Promise<ProfileStatusResponse> => {
    try {
      const res = await fetchClient<ApiResponse<ProfileStatusResponse>>(
        '/api/complete-registration/status',
        { method: 'GET' }
      );
      return res.data as ProfileStatusResponse;
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  submitProfile: async (payload: FormData): Promise<string> => {
    try {
      const res = await fetchClient<ApiResponse>('/api/complete-registration/submit', {
        method: 'POST',
        body: payload,
      });
      return res.message || 'Profil lengkap!';
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  submitGuestProfile: async (payload: {
    name?: string;
    phone?: string;
    institution?: string;
  }): Promise<string> => {
    try {
      const res = await fetchClient<ApiResponse>('/api/complete-registration/guest', {
        method: 'POST',
        body: JSON.stringify(payload),
      });
      return res.message || 'Profile tamu berhasil disimpan!';
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  saveDraft: async (payload: FormData): Promise<string> => {
    try {
      const res = await fetchClient<ApiResponse>('/api/complete-registration/draft', {
        method: 'POST',
        body: payload,
      });
      return res.message || 'Draft profil disimpan';
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  getRegistrations: async (): Promise<UserRegistrations> => {
    try {
      const res = await fetchClient<ApiResponse<UserRegistrations>>('/api/registrations', {
        method: 'GET',
      });
      return res.data as UserRegistrations;
    } catch (error) {
      return rethrowClientError(error);
    }
  },
};
