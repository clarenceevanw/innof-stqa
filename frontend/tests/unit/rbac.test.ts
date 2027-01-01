import { describe, expect, it } from 'vitest';
import {
  ADMIN_ROUTE_PERMISSIONS,
  getRequiredAdminPermission,
  hasAdminPermission,
} from '@/config/rbac';

describe('getRequiredAdminPermission', () => {
  it('returns null for /admin/dashboard', () => {
    expect(getRequiredAdminPermission('/admin/dashboard')).toBeNull();
  });

  it('maps every configured admin route to its expected permission', () => {
    for (const [route, permission] of Object.entries(ADMIN_ROUTE_PERMISSIONS)) {
      expect(getRequiredAdminPermission(route)).toBe(permission);
    }
  });

  it('matches longest prefix first for overlapping routes', () => {
    expect(getRequiredAdminPermission('/admin/event-registration')).toBe('manage_registrations');
    expect(getRequiredAdminPermission('/admin/event-attendance')).toBe('scan_attendance');
    expect(getRequiredAdminPermission('/admin/competition-registration')).toBe('manage_registrations');
    expect(getRequiredAdminPermission('/admin/event/create')).toBe('manage_events');
    expect(getRequiredAdminPermission('/admin/competition/123')).toBe('manage_competitions');
  });

  it('returns null for unknown or non-admin routes', () => {
    expect(getRequiredAdminPermission('/admin/unknown-page')).toBeNull();
    expect(getRequiredAdminPermission('/dashboard')).toBeNull();
  });
});

describe('hasAdminPermission', () => {
  it('allows access when no permission is required', () => {
    expect(hasAdminPermission(undefined, null)).toBe(true);
    expect(hasAdminPermission([], null)).toBe(true);
  });

  it('allows access when user has wildcard permission', () => {
    expect(hasAdminPermission(['*'], 'manage_users')).toBe(true);
    expect(hasAdminPermission(['*'], 'manage_admins')).toBe(true);
  });

  it('allows access when user has the exact required permission', () => {
    expect(hasAdminPermission(['manage_events', 'scan_attendance'], 'scan_attendance')).toBe(true);
  });

  it('denies access when required permission is missing or permissions are undefined', () => {
    expect(hasAdminPermission(['manage_events'], 'manage_users')).toBe(false);
    expect(hasAdminPermission([], 'manage_users')).toBe(false);
    expect(hasAdminPermission(undefined, 'manage_users')).toBe(false);
  });
});