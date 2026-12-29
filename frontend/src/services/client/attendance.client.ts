import { fetchClient } from '@/lib/fetch-client';
import { ApiResponse } from '@/types/api';
import { ScanAttendancePayload, ScanAttendanceResult } from '@/types/attendance';

export const attendanceClientService = {
  scanAttendance: async (
    payload: ScanAttendancePayload
  ): Promise<ApiResponse<ScanAttendanceResult>> => {
    return fetchClient<ApiResponse<ScanAttendanceResult>>('/api/admin/scan/attendance', {
      method: 'POST',
      body: JSON.stringify(payload),
    });
  },
};
