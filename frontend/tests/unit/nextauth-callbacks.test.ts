// @vitest-environment node
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { authOptions } from '@/pages/api/auth/[...nextauth]';
import { authServerService } from '@/services/server/auth.server';
import type { Session } from 'next-auth';

vi.mock('@/services/server/auth.server', () => ({
  authServerService: {
    loginGoogleAdmin: vi.fn(),
    loginGoogleUser: vi.fn(),
  },
}));

const signInCallback = authOptions.callbacks!.signIn!;
const jwtCallback = authOptions.callbacks!.jwt!;
const sessionCallback = authOptions.callbacks!.session!;

beforeEach(() => {
  vi.clearAllMocks();
});

describe('NextAuth signIn callback', () => {
  it('blocks non-petra email on google-admin provider', async () => {
    const result = await signInCallback({
      account: { provider: 'google-admin' },
      profile: { email: 'outsider@gmail.com' },
    } as never);

    expect(result).toBe('/admin/login?error=EmailNotAllowed');
  });

  it('allows petra email on google-admin and any email on google-user', async () => {
    const adminResult = await signInCallback({
      account: { provider: 'google-admin' },
      profile: { email: 'c14220099@john.petra.ac.id' },
    } as never);
    const userResult = await signInCallback({
      account: { provider: 'google-user' },
      profile: { email: 'external@gmail.com' },
    } as never);

    expect(adminResult).toBe(true);
    expect(userResult).toBe(true);
  });
});

describe('NextAuth jwt callback', () => {
  it('updates is_profile_complete and userType when trigger is update', async () => {
    const token = await jwtCallback({
      token: { is_profile_complete: false, userType: 'INTERNAL' },
      trigger: 'update',
      session: { is_profile_complete: true, userType: 'GUEST' },
    } as never);

    expect(token.is_profile_complete).toBe(true);
    expect(token.userType).toBe('GUEST');
  });

  it('copies impersonated user fields on credentials login and clears admin claims', async () => {
    const token = await jwtCallback({
      token: {},
      account: { provider: 'credentials' },
      user: { accessToken: 'imp-tok', is_profile_complete: true, userType: 'INTERNAL' },
    } as never);

    expect(token.accessToken).toBe('imp-tok');
    expect(token.is_profile_complete).toBe(true);
    expect(token.userType).toBe('INTERNAL');
    expect(token.role).toBeNull();
    expect(token.division).toBeNull();
    expect(token.permissions).toEqual([]);
  });

  it('populates token claims when google-user login succeeds', async () => {
    vi.mocked(authServerService.loginGoogleUser).mockResolvedValueOnce({
      token: 'user-tok',
      role: null,
      division: null,
      is_profile_complete: false,
      permissions: [],
      userType: 'INTERNAL',
    } as never);

    const token = await jwtCallback({
      token: {},
      account: { provider: 'google-user', access_token: 'g-tok' },
    } as never);

    expect(authServerService.loginGoogleUser).toHaveBeenCalledWith('g-tok');
    expect(token.accessToken).toBe('user-tok');
    expect(token.is_profile_complete).toBe(false);
    expect(token.userType).toBe('INTERNAL');
  });

  it('propagates error when google-user login fails', async () => {
    vi.mocked(authServerService.loginGoogleUser).mockRejectedValueOnce(new Error('Token expired'));

    await expect(
      jwtCallback({
        token: {},
        account: { provider: 'google-user', access_token: 'g-tok' },
      } as never)
    ).rejects.toThrow('Token expired');
  });

  it('populates admin claims when google-admin login succeeds', async () => {
    vi.mocked(authServerService.loginGoogleAdmin).mockResolvedValueOnce({
      token: 'adm-tok',
      role: 'super_admin',
      division: 'IT',
      is_profile_complete: null,
      permissions: ['*'],
      userType: 'ADMIN',
    } as never);

    const token = await jwtCallback({
      token: {},
      account: { provider: 'google-admin', access_token: 'g-adm-tok' },
    } as never);

    expect(authServerService.loginGoogleAdmin).toHaveBeenCalledWith('g-adm-tok');
    expect(token.accessToken).toBe('adm-tok');
    expect(token.role).toBe('super_admin');
    expect(token.division).toBe('IT');
    expect(token.is_profile_complete).toBeNull();
    expect(token.permissions).toEqual(['*']);
    expect(token.userType).toBe('ADMIN');
  });

  it('prefixes error with ADMIN_ERROR when google-admin login fails', async () => {
    vi.mocked(authServerService.loginGoogleAdmin).mockRejectedValueOnce(new Error('Bukan Admin'));

    await expect(
      jwtCallback({
        token: {},
        account: { provider: 'google-admin', access_token: 'g-adm-tok' },
      } as never)
    ).rejects.toThrow('ADMIN_ERROR:Bukan Admin');
  });
});

describe('NextAuth session callback', () => {
  it('maps user token claims into session object', async () => {
    const session = await sessionCallback({
      session: { user: {} },
      token: {
        accessToken: 'user-tok',
        role: null,
        permissions: [],
        division: null,
        is_profile_complete: true,
        userType: 'INTERNAL',
      },
    } as never) as Session;

    expect(session.accessToken).toBe('user-tok');
    expect(session.user.role).toBeNull();
    expect(session.user.permissions).toEqual([]);
    expect(session.user.is_profile_complete).toBe(true);
    expect(session.user.userType).toBe('INTERNAL');
  });

  // Untuk Admin yang is profile complete nya null, harus di coerce ke false
  it('maps admin claims and coerces null is_profile_complete to false', async () => {
    const session = await sessionCallback({
      session: { user: {} },
      token: {
        accessToken: 'adm-tok',
        role: 'super_admin',
        permissions: ['*'],
        division: 'IT',
        is_profile_complete: null,
        userType: 'ADMIN',
      },
    } as never) as Session;

    expect(session.accessToken).toBe('adm-tok');
    expect(session.user.role).toBe('super_admin');
    expect(session.user.permissions).toEqual(['*']);
    expect(session.user.division).toBe('IT');
    expect(session.user.userType).toBe('ADMIN');
    expect(session.user.is_profile_complete).toBe(false);
  });
});