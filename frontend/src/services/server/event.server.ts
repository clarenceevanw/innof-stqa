import 'server-only';
import { EventResource } from '@/types/event';
import { fetchServerJson } from './server-auth';

export const eventServerService = {
  getEvents: (): Promise<EventResource[]> => {
    return fetchServerJson<EventResource[]>('/events', 'Failed to fetch events', {
      requireAuth: false,
    });
  },

  getEvent: (key: string): Promise<EventResource> => {
    return fetchServerJson<EventResource>(`/events/${key}`, 'Failed to fetch event', {
      requireAuth: false,
    });
  },
};
