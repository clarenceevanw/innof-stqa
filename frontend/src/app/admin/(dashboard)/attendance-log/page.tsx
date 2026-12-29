import { attendanceServerService } from '@/services/server/attendance.server';
import AttendanceLogClient from '@/components/admin/attendance/AttendanceLogClient';
import { redirect } from 'next/navigation';

export default async function AttendanceLogPage({
  searchParams,
}: {
  searchParams: Promise<{ page?: string; search?: string; user_type?: string; event_id?: string }>;
}) {
  const params = await searchParams;
  const page = parseInt(params.page || '1');
  const search = params.search || '';
  const userType = params.user_type || '';
  const eventId = params.event_id || '';

  try {
    const data = await attendanceServerService.getAttendanceLogs(page, search, userType, eventId);
    return <AttendanceLogClient initialData={data} />;
  } catch (error: any) {
    if (error?.message?.includes('Unauthenticated') || error?.message?.includes('Unauthorized')) {
      redirect('/admin/login');
    }
    throw error;
  }
}
