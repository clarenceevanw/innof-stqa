import { eventServerService } from '@/services/server/event.server';
import EventClient from '@/components/admin/event/EventClient';

export default async function ManageEventPage() {
  const events = await eventServerService.getEvents();

  return <EventClient initialEvents={events} />;
}
