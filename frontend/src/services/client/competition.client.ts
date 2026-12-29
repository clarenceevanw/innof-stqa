import { fetchClient } from '@/lib/fetch-client';
import { ApiResponse } from '@/types/api';
import { Competition, CompetitionPayload } from '@/types/competition';
import { StatusResponse } from '@/types/registration';
import { rethrowClientError } from './client-helpers';

export const competitionClientService = {
  getCompetitions: async (): Promise<Competition[]> => {
    try {
      const res = await fetchClient<ApiResponse<Competition[]>>('/api/competitions', {
        method: 'GET',
      });
      return res.data as Competition[];
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  getCompetition: async (key: string): Promise<Competition> => {
    try {
      const res = await fetchClient<ApiResponse<Competition>>(`/api/competitions/${key}`, {
        method: 'GET',
      });
      return res.data as Competition;
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  storeCompetition: async (
    payload: CompetitionPayload
  ): Promise<{ message: string; data: Competition }> => {
    try {
      const res = await fetchClient<ApiResponse<Competition>>('/api/admin/competitions', {
        method: 'POST',
        body: JSON.stringify(payload),
      });
      return {
        message: res.message || 'Competition berhasil disimpan',
        data: res.data!,
      };
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  updateCompetition: async (
    key: string,
    payload: CompetitionPayload
  ): Promise<{ message: string; data: Competition }> => {
    try {
      const res = await fetchClient<ApiResponse<Competition>>(`/api/admin/competitions/${key}`, {
        method: 'PUT',
        body: JSON.stringify(payload),
      });
      return {
        message: res.message || 'Competition berhasil diperbarui',
        data: res.data!,
      };
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  deleteCompetition: async (key: string): Promise<string> => {
    try {
      const res = await fetchClient<ApiResponse>(`/api/admin/competitions/${key}`, {
        method: 'DELETE',
      });
      return res.message || 'Competition berhasil dihapus';
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  checkStatusRegistrations: async (key: string): Promise<StatusResponse> => {
    try {
      const res = await fetchClient<ApiResponse<StatusResponse>>(`/api/competitions/${key}/status`, {
        method: 'GET',
      });
      return res.data as StatusResponse;
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  submitFinal: async (key: string, formData: FormData): Promise<string> => {
    try {
      const res = await fetchClient<ApiResponse>(`/api/competitions/${key}/submit`, {
        method: 'POST',
        body: formData,
      });
      return res.message || 'Pendaftaran berhasil';
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  saveDraft: async (key: string, formData: FormData): Promise<string> => {
    try {
      const res = await fetchClient<ApiResponse>(`/api/competitions/${key}/draft`, {
        method: 'POST',
        body: formData,
      });
      return res.message || 'Draft disimpan';
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  uploadChunk: async (key: string, formData: FormData): Promise<ApiResponse> => {
    try {
      return await fetchClient<ApiResponse>(`/api/competitions/${key}/chunk-upload`, {
        method: 'POST',
        body: formData,
      });
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  submitSubmission: async (key: string, fileId: string): Promise<ApiResponse> => {
    try {
      return await fetchClient<ApiResponse>(`/api/competitions/${key}/submission`, {
        method: 'POST',
        body: JSON.stringify({ file_id: fileId }),
      });
    } catch (error) {
      return rethrowClientError(error);
    }
  },
};
