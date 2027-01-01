import { http, HttpResponse } from 'msw';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { getSession, signOut } from 'next-auth/react';
import { fetchClient } from '@/lib/fetch-client';
import { server } from '../mocks/server';

vi.mock('next-auth/react', () => ({
  getSession: vi.fn(),
  signOut: vi.fn(),
}));

const API_URL = 'http://127.0.0.1:8000';

beforeEach(() => {
  vi.clearAllMocks();
  vi.mocked(getSession).mockResolvedValue(null);
});

describe('fetchClient', () => {
  it('injects bearer token, normalizes path, and sets json headers on success', async () => {
    vi.mocked(getSession).mockResolvedValue({ accessToken: 'secret-sanctum-token' } as never);

    let capturedAuth: string | null = null;
    let capturedContentType: string | null = null;
    let capturedAccept: string | null = null;

    server.use(
      http.get(`${API_URL}/api/profile`, ({ request }) => {
        capturedAuth = request.headers.get('Authorization');
        capturedContentType = request.headers.get('Content-Type');
        capturedAccept = request.headers.get('Accept');
        return HttpResponse.json({ success: true, data: { name: 'Budi' } });
      })
    );

    const result = await fetchClient<{ success: boolean; data: { name: string } }>('api/profile');

    expect(result.data.name).toBe('Budi');
    expect(capturedAuth).toBe('Bearer secret-sanctum-token');
    expect(capturedContentType).toBe('application/json');
    expect(capturedAccept).toBe('application/json');
  });

  it('triggers signOut and throws 401 error object on unauthorized response', async () => {
    server.use(
      http.get(`${API_URL}/api/profile`, () =>
        HttpResponse.json({ message: 'Unauthenticated.' }, { status: 401 })
      )
    );

    await expect(fetchClient('/api/profile')).rejects.toEqual({
      code: 401,
      message: 'Unauthorized',
      isValidationError: false,
    });

    expect(signOut).toHaveBeenCalledOnce();
    expect(signOut).toHaveBeenCalledWith({ callbackUrl: '/login' });
  });

  it('formats 422 validation error from laravel data payload', async () => {
    server.use(
      http.post(`${API_URL}/api/events/submit`, () =>
        HttpResponse.json(
          {
            code: 422,
            message: 'Validation failed',
            data: { ktm_path: ['Must be an image'] },
          },
          { status: 422 }
        )
      )
    );

    await expect(
      fetchClient('/api/events/submit', { method: 'POST', body: JSON.stringify({}) })
    ).rejects.toEqual({
      code: 422,
      message: 'Validation failed',
      data: { ktm_path: ['Must be an image'] },
      errors: { ktm_path: ['Must be an image'] },
      isValidationError: true,
    });
  });

  it('deletes json content-type and keeps accept header for FormData requests', async () => {
    vi.mocked(getSession).mockResolvedValue({ accessToken: 'secret-sanctum-token' } as never);

    let contentType: string | null = null;
    let accept: string | null = null;

    server.use(
      http.post(`${API_URL}/api/upload`, ({ request }) => {
        contentType = request.headers.get('Content-Type');
        accept = request.headers.get('Accept');
        return HttpResponse.json({ success: true });
      })
    );

    const formData = new FormData();
    formData.append('file', new Blob(['file content'], { type: 'image/jpeg' }));

    await fetchClient('/api/upload', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: formData,
    });

    expect(contentType).not.toBe('application/json');
    expect(accept).toBe('application/json');
  });

  it('throws friendly file size error on 413 Payload Too Large', async () => {
    server.use(
      http.post(`${API_URL}/api/upload`, () =>
        new HttpResponse('Request Entity Too Large', { status: 413 })
      )
    );

    await expect(
      fetchClient('/api/upload', { method: 'POST', body: new FormData() })
    ).rejects.toThrow('File terlalu besar. Maksimal ukuran file adalah 2MB.');
  });

  it('falls back to default error payload on 500 with non-JSON body', async () => {
    server.use(
      http.get(`${API_URL}/api/profile`, () =>
        new HttpResponse('Internal Server Error', { status: 500 })
      )
    );

    await expect(fetchClient('/api/profile')).rejects.toEqual({
      code: 500,
      message: 'Terjadi Kesalahan',
      data: null,
      errors: null,
      isValidationError: false,
    });
  });

  it('returns a Blob when responseType is blob and request succeeds', async () => {
    server.use(
      http.get(`${API_URL}/api/download`, () =>
        HttpResponse.text('pdf-binary', { headers: { 'Content-Type': 'application/pdf' } })
      )
    );

    const result = await fetchClient<Blob>('/api/download', { responseType: 'blob' });

    expect(Object.prototype.toString.call(result)).toBe('[object Blob]');
    expect(result.type).toBe('application/pdf');
    expect(result.size).toBe(10);
    expect(await result.text()).toBe('pdf-binary');
  });

  it('throws server error text when blob request fails', async () => {
    server.use(
      http.get(`${API_URL}/api/download`, () =>
        new HttpResponse('File missing', { status: 404 })
      )
    );

    await expect(
      fetchClient('/api/download', { responseType: 'blob' })
    ).rejects.toThrow('File missing');
  });
});