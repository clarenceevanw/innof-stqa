import { fetchClient } from '@/lib/fetch-client';
import { ApiResponse } from '@/types/api';
import { BackendAuthResponse, ImpersonateResponse } from '@/types/auth';
import { AuthProfile } from '@/types/user';
import { rethrowClientError } from './client-helpers';

export const authClientService = {
  logout: async (): Promise<string> => {
    try {
      const res = await fetchClient<ApiResponse<string>>('/api/logout', {
        method: 'POST',
      });
      return res.message || 'Logout berhasil!';
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  getProfile: async (): Promise<AuthProfile> => {
    try {
      const res = await fetchClient<ApiResponse<AuthProfile>>('/api/profile', {
        method: 'GET',
      });
      return res.data as AuthProfile;
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  updateProfile: async (formData: FormData): Promise<string> => {
    try {
      const res = await fetchClient<ApiResponse<string>>('/api/profile/update', {
        method: 'POST',
        body: formData,
      });
      return res.message || 'Profile updated successfully!';
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  impersonate: async (userId: string): Promise<BackendAuthResponse> => {
    try {
      const res = await fetchClient<ApiResponse<ImpersonateResponse>>('/api/admin/impersonate', {
        method: 'POST',
        body: JSON.stringify({ user_id: userId }),
      });

      const payload = res.data;
      if (!payload) {
        throw new Error(res.message || 'Failed to impersonate user');
      }

      return {
        id: payload.user.id,
        token: payload.token,
        name: payload.user.name,
        email: payload.user.email,
        is_profile_complete: payload.user.is_profile_complete,
        division: null,
        role: null,
        permissions: [],
        userType: payload.user.type,
      };
    } catch (error) {
      return rethrowClientError(error);
    }
  },
};
