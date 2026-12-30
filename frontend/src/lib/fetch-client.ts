import { getSession, signOut } from "next-auth/react";

export interface FetchClientOptions extends RequestInit {
    responseType?: 'json' | 'blob';
}

export const fetchClient = async <T = any>(path: string, options: FetchClientOptions = {}): Promise<T> => {
    const baseUrl = process.env.NEXT_PUBLIC_API_URL || 'http://127.0.0.1:8000';
    const cleanPath = path.startsWith('/') ? path : `/${path}`;
    const url = `${baseUrl}${cleanPath}`;

    const headers = new Headers(options.headers);

    const session = await getSession();
    if (session && session.accessToken) {
        headers.set('Authorization', `Bearer ${session.accessToken}`);
    }

    if (!(options.body instanceof FormData)) {
        if (!headers.has('Content-Type')) {
            headers.set('Content-Type', 'application/json');
            headers.set('Accept', 'application/json');
        }
    } else {
        headers.delete('Content-Type');
        headers.set('Accept', 'application/json');
    }

    const res = await fetch(url, {
        ...options,
        headers,
    });

    if (res.status === 401) {
        if (typeof window !== 'undefined') {
            signOut({ callbackUrl: '/login' });
        }
        throw { code: 401, message: 'Unauthorized', isValidationError: false };
    }

    if (options.responseType === 'blob') {
        if (!res.ok) {
            const errorText = await res.text().catch(() => 'Error fetching file');
            throw new Error(errorText);
        }
        const blob = await res.blob();
        return blob as unknown as T;
    }

    const responseData = await res.json().catch(() => ({}));

    if (!res.ok) {
        if (res.status === 413) {
            throw new Error('File terlalu besar. Maksimal ukuran file adalah 2MB.');
        }

        const validationErrors = responseData.errors || responseData.data || null;

        throw {
            code: responseData.code || res.status,
            message: responseData.message || 'Terjadi Kesalahan',
            data: validationErrors,
            errors: validationErrors,
            isValidationError: res.status === 422 || responseData.code === 422
        };
    }

    return responseData as T;
};
