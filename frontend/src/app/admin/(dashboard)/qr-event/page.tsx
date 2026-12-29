import { eventServerService } from '@/services/server/event.server';
import QrEventClient from '@/components/admin/attendance/QrEventClient';

export default async function QrEventPage() {
  const events = await eventServerService.getEvents();

  return <QrEventClient initialEvents={events} />;
}
