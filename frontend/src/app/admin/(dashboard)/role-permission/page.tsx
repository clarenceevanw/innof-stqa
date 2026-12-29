import RolePermissionClient from '@/components/admin/role-permission/RolePermissionClient';
import { rolePermissionServerService } from '@/services/server/role-permission.server';

export default async function RolePermissionPage() {
  const [rolesResponse, permissionsResponse] = await Promise.all([
    rolePermissionServerService.getRoles(),
    rolePermissionServerService.getPermissions(),
  ]);

  return (
    <RolePermissionClient 
      initialRoles={rolesResponse.data || []}
      initialPermissions={permissionsResponse.data || []}
    />
  );
}
