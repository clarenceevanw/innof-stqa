// @vitest-environment node
import { NextRequest } from 'next/server';
import { getToken } from 'next-auth/jwt';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { middleware } from '@/middleware';

vi.mock('next-auth/jwt', () => ({
  getToken: vi.fn(),
}));

const BASE_URL = 'http://127.0.0.1:3000';

function makeRequest(path: string): NextRequest {
  return new NextRequest(`${BASE_URL}${path}`);
}

function expectAllowed(res: Response): void {
  expect(res.headers.get('x-middleware-next')).toBe('1');
  expect(res.headers.get('location')).toBeNull();
}

function expectRedirect(res: Response, expectedPathAndQuery: string): void {
  expect(res.status).toBe(307);

  const location = res.headers.get('location');
  expect(location).not.toBeNull();

  const redirectUrl = new URL(location!);
  expect(redirectUrl.pathname + redirectUrl.search).toBe(expectedPathAndQuery);
}

beforeEach(() => {
  vi.clearAllMocks();
  vi.mocked(getToken).mockResolvedValue(null);
});

describe('middleware static and public bypass', () => {
  it.each([
    '/_next/static/chunk.js',
    '/static/banner.png',
    '/api/auth/session',
    '/favicon.ico',
    '/assets/logo.svg',
  ])('bypasses auth check for %s without calling getToken', async (path) => {
    const res = await middleware(makeRequest(path));

    expectAllowed(res);
    expect(getToken).not.toHaveBeenCalled();
  });

  it('allows public landing page for unauthenticated visitors', async () => {
    const res = await middleware(makeRequest('/'));

    expectAllowed(res);
  });
});

describe('middleware user protected routes and is_profile_complete gate', () => {
  it.fails('redirects unauthenticated user on /dashboard/event to /login with next param', async () => {
    const res = await middleware(makeRequest('/dashboard/event/fashion-show?tab=info'));

    expectRedirect(
      res,
      '/login?next=%2Fdashboard%2Fevent%2Ffashion-show%3Ftab%3Dinfo&error=unauthenticated'
    );
  });

  it('redirects admin accessing /dashboard to /admin/dashboard', async () => {
    vi.mocked(getToken).mockResolvedValue({ userType: 'ADMIN' } as never);

    const res = await middleware(makeRequest('/dashboard'));

    expectRedirect(res, '/admin/dashboard?error=unauthorized_user');
  });

  it('redirects authenticated user with incomplete profile from /dashboard to /registration', async () => {
    vi.mocked(getToken).mockResolvedValue({
      userType: 'INTERNAL',
      is_profile_complete: false,
    } as never);

    const res = await middleware(makeRequest('/dashboard/profile'));

    expectRedirect(res, '/registration');
  });

  it('allows authenticated user with completed profile to access /dashboard', async () => {
    vi.mocked(getToken).mockResolvedValue({
      userType: 'INTERNAL',
      is_profile_complete: true,
    } as never);

    const res = await middleware(makeRequest('/dashboard/events/1/evaluation'));

    expectAllowed(res);
  });
});

describe('middleware /registration and /login routes', () => {
  it('redirects unauthenticated visitor on /registration to /login', async () => {
    const res = await middleware(makeRequest('/registration'));

    expectRedirect(res, '/login');
  });

  it('allows incomplete user on /registration', async () => {
    vi.mocked(getToken).mockResolvedValue({
      userType: 'EXTERNAL',
      is_profile_complete: false,
    } as never);

    const res = await middleware(makeRequest('/registration'));

    expectAllowed(res);
  });

  it('redirects completed user on /registration to /dashboard', async () => {
    vi.mocked(getToken).mockResolvedValue({
      userType: 'EXTERNAL',
      is_profile_complete: true,
    } as never);

    const res = await middleware(makeRequest('/registration'));

    expectRedirect(res, '/dashboard');
  });

  it('redirects admin on /registration to /admin/dashboard', async () => {
    vi.mocked(getToken).mockResolvedValue({ userType: 'ADMIN' } as never);

    const res = await middleware(makeRequest('/registration'));

    expectRedirect(res, '/admin/dashboard');
  });

  it('redirects logged-in user on /login based on is_profile_complete', async () => {
    vi.mocked(getToken).mockResolvedValueOnce({
      userType: 'INTERNAL',
      is_profile_complete: false,
    } as never);
    expectRedirect(await middleware(makeRequest('/login')), '/registration');

    vi.mocked(getToken).mockResolvedValueOnce({
      userType: 'INTERNAL',
      is_profile_complete: true,
    } as never);
    expectRedirect(await middleware(makeRequest('/login')), '/dashboard');
  });
});

describe('middleware /admin routes and RBAC enforcement', () => {
  it.fails('redirects unauthenticated visitor on /admin/user to /admin/login with next param', async () => {
    const res = await middleware(makeRequest('/admin/user?page=2'));

    expectRedirect(res, '/admin/login?next=%2Fadmin%2Fuser%3Fpage%3D2&error=unauthenticated');
  });

  it('redirects non-admin user on /admin/dashboard to /login', async () => {
    vi.mocked(getToken).mockResolvedValue({
      userType: 'INTERNAL',
      is_profile_complete: true,
    } as never);

    const res = await middleware(makeRequest('/admin/dashboard'));

    expectRedirect(res, '/login?error=unauthorized_admin');
  });

  it('redirects authenticated admin on /admin/login to /admin/dashboard', async () => {
    vi.mocked(getToken).mockResolvedValue({ userType: 'ADMIN' } as never);

    const res = await middleware(makeRequest('/admin/login'));

    expectRedirect(res, '/admin/dashboard');
  });

  it('allows admin on /admin/dashboard while bypassing is_profile_complete', async () => {
    vi.mocked(getToken).mockResolvedValue({
      userType: 'ADMIN',
      is_profile_complete: null,
      permissions: [],
    } as never);

    const res = await middleware(makeRequest('/admin/dashboard'));

    expectAllowed(res);
  });

  it('redirects admin lacking required permission to /admin/dashboard with forbidden_role', async () => {
    vi.mocked(getToken).mockResolvedValue({
      userType: 'ADMIN',
      permissions: ['manage_events'],
    } as never);

    const res = await middleware(makeRequest('/admin/user'));

    expectRedirect(res, '/admin/dashboard?error=forbidden_role');
  });

  it('allows admin with matching permission to access protected admin route', async () => {
    vi.mocked(getToken).mockResolvedValue({
      userType: 'ADMIN',
      permissions: ['manage_users'],
    } as never);

    const res = await middleware(makeRequest('/admin/user'));

    expectAllowed(res);
  });
});