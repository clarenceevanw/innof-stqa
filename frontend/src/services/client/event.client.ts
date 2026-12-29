import { fetchClient } from '@/lib/fetch-client';
import { ApiResponse } from '@/types/api';
import { EvaluationQuestion } from '@/types/evaluation';
import { EventPayload, EventResource } from '@/types/event';
import { StatusResponse } from '@/types/registration';
import { rethrowClientError } from './client-helpers';

export const eventClientService = {
  submitFinal: async (
    key: string,
    paymentProof?: File | null,
    guestNames: string[] = []
  ): Promise<string> => {
    try {
      const formData = new FormData();
      if (paymentProof) {
        formData.append('payment_proof', paymentProof);
      }

      guestNames.forEach((name, index) => {
        formData.append(`guest_names[${index}]`, name);
      });

      const res = await fetchClient<ApiResponse>(`/api/events/${key}/submit`, {
        method: 'POST',
        body: formData,
      });
      return res.message || 'Pendaftaran berhasil';
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  getEvent: async (key: string): Promise<EventResource> => {
    try {
      const res = await fetchClient<ApiResponse<EventResource>>(`/api/events/${key}`, {
        method: 'GET',
      });
      return res.data as EventResource;
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  getEvents: async (): Promise<EventResource[]> => {
    try {
      const res = await fetchClient<ApiResponse<EventResource[]>>('/api/events', {
        method: 'GET',
      });
      return res.data as EventResource[];
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  storeEvent: async (payload: EventPayload): Promise<{ message: string; data: EventResource }> => {
    try {
      const res = await fetchClient<ApiResponse<EventResource>>('/api/admin/events', {
        method: 'POST',
        body: JSON.stringify(payload),
      });
      return {
        message: res.message || 'Event berhasil disimpan',
        data: res.data!,
      };
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  updateEvent: async (
    key: string,
    payload: EventPayload
  ): Promise<{ message: string; data: EventResource }> => {
    try {
      const res = await fetchClient<ApiResponse<EventResource>>(`/api/admin/events/${key}`, {
        method: 'PUT',
        body: JSON.stringify(payload),
      });
      return {
        message: res.message || 'Event berhasil diperbarui',
        data: res.data!,
      };
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  deleteEvent: async (key: string): Promise<string> => {
    try {
      const res = await fetchClient<ApiResponse>(`/api/admin/events/${key}`, {
        method: 'DELETE',
      });
      return res.message || 'Event berhasil dihapus';
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  checkStatusRegistrations: async (key: string): Promise<StatusResponse> => {
    try {
      const res = await fetchClient<ApiResponse<StatusResponse>>(`/api/events/${key}/status`, {
        method: 'GET',
      });
      return res.data as StatusResponse;
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  saveDraft: async (key: string, paymentProof?: File | null): Promise<string> => {
    try {
      const formData = new FormData();
      if (paymentProof) {
        formData.append('draft_data[payment_proof]', paymentProof);
      }

      const res = await fetchClient<ApiResponse>(`/api/events/${key}/draft`, {
        method: 'POST',
        body: formData,
      });
      return res.message || 'Draft disimpan';
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  getRotatingQr: async (key: string, validity: number = 30): Promise<{ token: string }> => {
    try {
      const res = await fetchClient<ApiResponse<{ token: string }>>(
        `/api/admin/events/${key}/rotating-qr?validity=${validity}`,
        { method: 'GET' }
      );
      return res.data!;
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  userScanCheckIn: async (token: string): Promise<{ message: string; data: unknown }> => {
    try {
      const res = await fetchClient<ApiResponse<unknown>>('/api/scanner/user-check-in', {
        method: 'POST',
        body: JSON.stringify({ token }),
      });
      return {
        message: res.message || 'Check-in berhasil',
        data: res.data,
      };
    } catch (error) {
      return rethrowClientError(error, 'Verification failed. Invalid QR Code data.');
    }
  },

  getEvaluationQuestions: async (key: string): Promise<EvaluationQuestion[]> => {
    try {
      const res = await fetchClient<ApiResponse<EvaluationQuestion[]>>(
        `/api/events/${key}/evaluation-questions`,
        { method: 'GET' }
      );
      return res.data || [];
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  submitEvaluation: async (
    key: string,
    answers: { question_id: string; value: string | number | null }[]
  ): Promise<{ message: string; data: unknown }> => {
    try {
      const res = await fetchClient<ApiResponse<unknown>>(`/api/events/${key}/evaluation`, {
        method: 'POST',
        body: JSON.stringify({ answers }),
      });
      return {
        message: res.message || 'Evaluasi berhasil disubmit',
        data: res.data,
      };
    } catch (error) {
      return rethrowClientError(error, 'Gagal mengirim evaluasi.');
    }
  },
};
