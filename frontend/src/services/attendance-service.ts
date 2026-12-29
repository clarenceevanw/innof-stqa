import { fetchBackend } from '@/lib/fetch-backend';
import { getServerSession } from 'next-auth';
import { authOptions } from '@/pages/api/auth/[...nextauth]';

export interface AttendanceLogItem {
  id: string;
  source_type: 'ticket' | 'registration';
  user_name: string;
  user_type: 'INTERNAL' | 'EXTERNAL' | 'GUEST';
  email: string | null;
  institution: string;
  ticket_code: string;
  event_title: string;
  ticket_category: string;
  check_in_at: string | null;
  scan_date: string;
  scan_time: string;
}

export interface AttendanceLogStats {
  total_scanned: number;
  internal: number;
  external: number;
  guest: number;
  total_dft22: number;
  total_participant: number;
  total_guest_ticket: number;
}

export interface AttendanceLogResponse {
  data: AttendanceLogItem[];
  meta: {
    current_page: number;
    per_page: number;
    total: number;
    last_page: number;
  };
  stats: AttendanceLogStats;
}

export const attendanceService = {
  getAttendanceLogs: async (
    page: number = 1,
    search: string = '',
    userType: string = '',
    eventId: string = '',
    ticketCategory: string = ''
  ): Promise<AttendanceLogResponse> => {
    try {
      const session = await getServerSession(authOptions);
      const token = session?.accessToken;

      if (!token) {
        throw new Error('Unauthorized: Tidak ada token session.');
      }

      const params = new URLSearchParams();
      params.set('page', String(page));
      if (search) params.set('search', search);
      if (userType && userType !== 'ALL') params.set('user_type', userType);
      if (eventId) params.set('event_id', eventId);
      if (ticketCategory && ticketCategory !== 'ALL') params.set('ticket_category', ticketCategory);

      const res = await fetchBackend(`/admin/attendance-logs?${params.toString()}`, {
        method: 'GET',
        token: token as string,
      });

      const response = await res.json();

      if (response.success && response.data) {
        return response.data;
      }

      throw new Error(response.message || 'Failed to fetch attendance logs');
    } catch (error: any) {
      console.error('Error fetching attendance logs:', error);
      throw error;
    }
  },
};
