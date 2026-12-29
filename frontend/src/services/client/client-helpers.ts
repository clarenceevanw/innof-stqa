import { fetchClient } from '@/lib/fetch-client';
import { ApiValidationErrors } from '@/types/api';

interface ClientErrorShape {
  message?: string;
  data?: unknown;
  errors?: unknown;
  isValidationError?: boolean;
}

export function rethrowClientError(error: unknown, validationFallbackMessage?: string): never {
  const err = (error ?? {}) as ClientErrorShape;

  if (err.isValidationError) {
    const errorData = err.data ?? err.errors;
    let message = err.message;
    if (!message && errorData) {
      message =
        typeof errorData === 'string'
          ? errorData
          : String(Object.values(errorData as Record<string, unknown>).flat()[0] ?? '');
    }

    throw {
      isValidationError: true,
      errors: errorData as ApiValidationErrors,
      ...(validationFallbackMessage ? { message: message || validationFallbackMessage } : {}),
    };
  }

  throw new Error(err.message || 'Terjadi Kesalahan');
}

export async function downloadBlobFile(
  path: string,
  filename: string,
  errorMessage: string
): Promise<void> {
  try {
    const blob = await fetchClient<Blob>(path, {
      method: 'GET',
      responseType: 'blob',
    });

    const downloadUrl = window.URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = downloadUrl;
    link.download = filename;
    document.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(() => window.URL.revokeObjectURL(downloadUrl), 100);
  } catch {
    throw new Error(errorMessage);
  }
}
