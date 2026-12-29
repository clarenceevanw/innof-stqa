export const ADMIN_ROUTE_PERMISSIONS: Record<string, string> = {
  '/admin/competition': 'manage_competitions',
  '/admin/competition-registration': 'manage_registrations',
  '/admin/event-registration': 'manage_registrations',
  '/admin/event-attendance': 'scan_attendance',
  '/admin/scan-attendance': 'scan_attendance',
  '/admin/attendance-log': 'scan_attendance',
  '/admin/qr-event': 'scan_attendance',
  '/admin/evaluation-builder': 'manage_events',
  '/admin/evaluation-responses': 'manage_events',
  '/admin/event': 'manage_events',
  '/admin/user': 'manage_users',
  '/admin/division': 'manage_divisions',
  '/admin/admin-management': 'manage_admins',
  '/admin/role-permission': 'manage_admins',
};

export const USER_PROTECTED_ROUTES: string[] = [
  '/dashboard',
  '/dashboard/event',
  '/dashboard/events',
  '/dashboard/competition',
  '/dashboard/attendance',
  '/dashboard/profile',
];

export function getRequiredAdminPermission(pathname: string): string | null {
  if (pathname === '/admin/dashboard') {
    return null;
  }

  const matched = Object.entries(ADMIN_ROUTE_PERMISSIONS)
    .sort((a, b) => b[0].length - a[0].length)
    .find(([routePath]) => pathname.startsWith(routePath));

  return matched?.[1] ?? null;
}

export function hasAdminPermission(
  userPermissions: readonly string[] | undefined,
  requiredPermission: string | null
): boolean {
  if (!requiredPermission) {
    return true;
  }

  const perms = userPermissions ?? [];
  return perms.includes('*') || perms.includes(requiredPermission);
}
