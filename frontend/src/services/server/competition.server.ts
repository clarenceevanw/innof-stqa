import 'server-only';
import { Competition } from '@/types/competition';
import { fetchServerJson } from './server-auth';

export const competitionServerService = {
  getCompetitions: (): Promise<Competition[]> => {
    return fetchServerJson<Competition[]>('/competitions', 'Failed to fetch competitions', {
      requireAuth: false,
    });
  },

  getCompetition: (key: string): Promise<Competition> => {
    return fetchServerJson<Competition>(`/competitions/${key}`, 'Failed to fetch competition', {
      requireAuth: false,
    });
  },
};
