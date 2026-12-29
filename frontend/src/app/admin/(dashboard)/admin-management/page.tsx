import { adminServerService } from '@/services/server/admin.server';
import { divisionServerService } from '@/services/server/division.server';
import { rolePermissionServerService } from '@/services/server/role-permission.server';
import AdminManagementClient from '@/components/admin/admin-management/AdminManagementClient';

export default async function AdminManagementPage({ searchParams }: { searchParams: Promise<{ page?: string }> }) {
  const params = await searchParams;
  const page = parseInt(params.page || "1");
  
  const [admins, divisionsResponse, rolesResponse] = await Promise.all([
    adminServerService.getAdmins(page),
    divisionServerService.getAllDivisions(),
    rolePermissionServerService.getRoles(),
  ]);

  return (
    <AdminManagementClient 
      data={admins} 
      divisions={divisionsResponse.data || []}
      roles={rolesResponse.data || []}
    />
  );
}
