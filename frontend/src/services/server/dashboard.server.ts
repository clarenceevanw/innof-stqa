import 'server-only';
import { fetchBackend } from '@/lib/fetch-backend';
import { DashboardData } from '@/types/dashboard';
import { getOptionalAccessToken } from './server-auth';

const DEFAULT_DASHBOARD_DATA: DashboardData = {
  eventStats: { total: 0, validated: 0, pending: 0 },
  compStats: { total: 0, validated: 0, pending: 0 },
  eventBreakdown: [],
  compBreakdown: [],
};

export const dashboardServerService = {
  getStats: async (): Promise<DashboardData> => {
    try {
      const token = await getOptionalAccessToken();
      if (!token) return DEFAULT_DASHBOARD_DATA;

      const backendRes = await fetchBackend('/admin/dashboard/stats', {
        method: 'GET',
        token,
      });

      const result = await backendRes.json();
      if (result.success && result.data) {
        return result.data as DashboardData;
      }

      return DEFAULT_DASHBOARD_DATA;
    } catch (error) {
      console.error('Gagal menarik data dashboard dari server:', error);
      return DEFAULT_DASHBOARD_DATA;
    }
  },
};
