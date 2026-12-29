import { fetchBackend } from '@/lib/fetch-backend';
import { BackendAuthResponse } from '@/types/auth';

export const authServerService = {
  loginGoogleAdmin: async (googleIdToken: string): Promise<BackendAuthResponse> => {
    const res = await fetchBackend('/auth/admin/login/google', {
      method: 'POST',
      body: JSON.stringify({ token: googleIdToken }),
    });

    const result = await res.json();
    if (!res.ok || !result.success) {
      throw new Error(result.message || 'Gagal login Admin');
    }

    return {
      token: result.data.token,
      name: result.data.admin.name,
      email: result.data.admin.email,
      division: result.data.admin.division,
      is_profile_complete: null,
      role: result.data.admin.roles || null,
      permissions: result.data.admin.permissions || [],
      userType: 'ADMIN',
    };
  },

  loginGoogleUser: async (googleIdToken: string): Promise<BackendAuthResponse> => {
    const res = await fetchBackend('/auth/login/google', {
      method: 'POST',
      body: JSON.stringify({ token: googleIdToken }),
    });

    const result = await res.json();
    if (!res.ok || !result.success) {
      throw new Error(result.message || 'Gagal login Peserta');
    }

    return {
      id: result.data.user.id,
      token: result.data.token,
      name: result.data.user.name,
      email: result.data.user.email,
      is_profile_complete: result.data.user.is_profile_complete,
      division: null,
      role: null,
      permissions: [],
      userType: result.data.user.type || 'USER',
    };
  },
};
