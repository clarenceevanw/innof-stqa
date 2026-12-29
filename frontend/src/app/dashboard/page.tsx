import DashboardClient from '@/components/pages/DashboardClient';
import Beams from '@/components/ui/Beams';

const palette = { greige: '#B7AC9B' };

export default function DashboardPage() {
  return (
    <div className="relative py-24 min-h-screen flex flex-col justify-center bg-[#0a0a0a]">
      <div className="fixed inset-0 z-0 pointer-events-none w-full h-full">
        <Beams beamWidth={3} beamHeight={30} beamNumber={20} lightColor={palette.greige} speed={2} noiseIntensity={1.75} scale={0.2} rotation={30} />
      </div>

      <DashboardClient />
    </div>
  );
}
