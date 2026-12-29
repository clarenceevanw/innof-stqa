import 'server-only';
import { PaginatedResponse } from '@/types';
import {
  CompetitionRegistrationWithUserAndCompetition,
  EventRegistrationWithUserAndEvent,
} from '@/types/registration';
import { fetchServerJson } from './server-auth';

export interface EventRegistrationsQuery {
  page?: number;
  search?: string;
  status?: string;
  event_name?: string;
  user_type?: string;
  participant_type?: string;
  attended_status?: string;
}

export interface CompetitionRegistrationsQuery {
  page?: number;
  search?: string;
  status?: string;
  competition_name?: string;
  category?: string;
  user_type?: string;
}

export const registrationServerService = {
  getEventRegistrations: (
    params: EventRegistrationsQuery = {}
  ): Promise<PaginatedResponse<EventRegistrationWithUserAndEvent>> => {
    const queryParams = new URLSearchParams();
    if (params.page) queryParams.append('page', params.page.toString());
    if (params.search) queryParams.append('search', params.search);
    if (params.status && params.status !== 'ALL') queryParams.append('status', params.status);
    if (params.event_name && params.event_name !== 'ALL') queryParams.append('event_name', params.event_name);
    if (params.user_type && params.user_type !== 'ALL') queryParams.append('user_type', params.user_type);
    if (params.participant_type && params.participant_type !== 'ALL') queryParams.append('participant_type', params.participant_type);
    if (params.attended_status && params.attended_status !== 'ALL') queryParams.append('attended_status', params.attended_status);

    return fetchServerJson<PaginatedResponse<EventRegistrationWithUserAndEvent>>(
      `/admin/registrations/events?${queryParams.toString()}`,
      'Gagal mengambil data dari server'
    );
  },

  getCompetitionsRegistrations: (
    params: CompetitionRegistrationsQuery = {}
  ): Promise<PaginatedResponse<CompetitionRegistrationWithUserAndCompetition>> => {
    const queryParams = new URLSearchParams();
    if (params.page) queryParams.append('page', params.page.toString());
    if (params.search) queryParams.append('search', params.search);
    if (params.status && params.status !== 'ALL') queryParams.append('status', params.status);
    if (params.competition_name && params.competition_name !== 'ALL') queryParams.append('competition_name', params.competition_name);
    if (params.category && params.category !== 'ALL') queryParams.append('category', params.category);
    if (params.user_type && params.user_type !== 'ALL') queryParams.append('user_type', params.user_type);

    return fetchServerJson<PaginatedResponse<CompetitionRegistrationWithUserAndCompetition>>(
      `/admin/registrations/competitions?${queryParams.toString()}`,
      'Gagal mengambil data dari server'
    );
  },
};
