import EvaluationFormBuilder from '@/components/admin/evaluation/EvaluationFormBuilder';
import { eventServerService } from '@/services/server/event.server';

export default async function EventEvaluationBuilderPage({
  params,
}: {
  params: Promise<{ id: string }>;
}) {
  const { id } = await params;
  const event = await eventServerService.getEvent(id);

  return <EvaluationFormBuilder eventId={event.id} eventTitle={event.title} />;
}
