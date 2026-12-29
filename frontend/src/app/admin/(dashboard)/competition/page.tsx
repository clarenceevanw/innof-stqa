import { competitionServerService } from '@/services/server/competition.server';
import CompetitionClient from '@/components/admin/competition/CompetitionClient';

export default async function ManageCompetitionPage() {
  const competitions = await competitionServerService.getCompetitions();

  return <CompetitionClient initialCompetitions={competitions} />;
}