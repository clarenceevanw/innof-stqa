import { fetchClient } from '@/lib/fetch-client';
import { ApiResponse } from '@/types/api';
import { RegistrationStatus } from '@/types/registration';
import { downloadBlobFile } from './client-helpers';

export const registrationClientService = {
  exportCompetitionsRegistrations: (): Promise<void> => {
    return downloadBlobFile(
      '/api/admin/registrations/competitions/export',
      'competition_registrations.xlsx',
      'Gagal mengexport data'
    );
  },

  exportEventRegistrations: (): Promise<void> => {
    return downloadBlobFile(
      '/api/admin/registrations/events/export',
      'event_registrations.xlsx',
      'Gagal mengexport data events'
    );
  },

  updateEventStatus: async (
    id: string,
    status: RegistrationStatus,
    rejection_reason?: string
  ): Promise<ApiResponse<null>> => {
    return fetchClient<ApiResponse<null>>(`/api/admin/registrations/events/${id}/status`, {
      method: 'PATCH',
      body: JSON.stringify({ status, rejection_reason }),
    });
  },

  updateCompetitionStatus: async (
    id: string,
    status: RegistrationStatus,
    rejection_reason?: string
  ): Promise<ApiResponse<null>> => {
    return fetchClient<ApiResponse<null>>(`/api/admin/registrations/competitions/${id}/status`, {
      method: 'PATCH',
      body: JSON.stringify({ status, rejection_reason }),
    });
  },

  updateTicketAttendance: async (id: string, attended: string): Promise<ApiResponse<null>> => {
    return fetchClient<ApiResponse<null>>(
      `/api/admin/registrations/events/tickets/${id}/attendance`,
      {
        method: 'PATCH',
        body: JSON.stringify({ attended }),
      }
    );
  },
};
