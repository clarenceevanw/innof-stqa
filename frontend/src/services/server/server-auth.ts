import 'server-only';
import { getServerSession } from 'next-auth';
import { authOptions } from '@/pages/api/auth/[...nextauth]';
import { fetchBackend } from '@/lib/fetch-backend';
import { ApiResponse } from '@/types/api';

export async function getOptionalAccessToken(): Promise<string | undefined> {
  const session = await getServerSession(authOptions);
  return session?.accessToken as string | undefined;
}

export async function getRequiredAccessToken(): Promise<string> {
  const token = await getOptionalAccessToken();
  if (!token) {
    throw new Error('Unauthorized: Tidak ada token session.');
  }
  return token;
}

export async function fetchServerApiResponse<T>(
  path: string,
  fallbackErrorMessage: string,
  options: { requireAuth?: boolean } = {}
): Promise<ApiResponse<T>> {
  const { requireAuth = true } = options;
  const token = requireAuth
    ? await getRequiredAccessToken()
    : await getOptionalAccessToken();

  const res = await fetchBackend(path, {
    method: 'GET',
    token,
  });

  const payload = (await res.json()) as ApiResponse<T>;
  if (!res.ok || !payload.success) {
    throw new Error(payload.message || fallbackErrorMessage);
  }

  return payload;
}

export async function fetchServerJson<T>(
  path: string,
  fallbackErrorMessage: string,
  options: { requireAuth?: boolean } = {}
): Promise<T> {
  const payload = await fetchServerApiResponse<T>(path, fallbackErrorMessage, options);

  if (payload.data === undefined || payload.data === null) {
    throw new Error(payload.message || fallbackErrorMessage);
  }

  return payload.data;
}
