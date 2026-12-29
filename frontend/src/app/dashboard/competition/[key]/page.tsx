import Beams from '@/components/ui/Beams';
import CompetitionRegisterClient from '@/components/pages/CompetitionRegisterClient';

const palette = { greige: '#B7AC9B' };

export default function CompetitionRegisterPage() {
  return (
    <div className="relative py-12 min-h-screen bg-[#0a0a0a]">
      <div className="fixed inset-0 z-0 pointer-events-none w-full h-full">
        <Beams beamWidth={3} beamHeight={30} beamNumber={20} lightColor={palette.greige} speed={2} noiseIntensity={1.75} scale={0.2} rotation={30} />
      </div>
      <CompetitionRegisterClient />
    </div>
  );
}
