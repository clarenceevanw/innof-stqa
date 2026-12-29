import 'server-only';
import { AttendanceLogResponse } from '@/types/attendance';
import { fetchServerJson } from './server-auth';

export const attendanceServerService = {
  getAttendanceLogs: (
    page: number = 1,
    search: string = '',
    userType: string = '',
    eventId: string = '',
    ticketCategory: string = ''
  ): Promise<AttendanceLogResponse> => {
    const params = new URLSearchParams();
    params.set('page', String(page));
    if (search) params.set('search', search);
    if (userType && userType !== 'ALL') params.set('user_type', userType);
    if (eventId) params.set('event_id', eventId);
    if (ticketCategory && ticketCategory !== 'ALL') params.set('ticket_category', ticketCategory);

    return fetchServerJson<AttendanceLogResponse>(
      `/admin/attendance-logs?${params.toString()}`,
      'Failed to fetch attendance logs'
    );
  },
};
