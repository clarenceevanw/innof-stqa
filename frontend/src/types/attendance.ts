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

export type ScanAttendancePayload =
  | { id: string; type: string }
  | { token: string };

export interface ScanAttendanceResult {
  category?: string;
  [key: string]: unknown;
}
