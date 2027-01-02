import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { http, HttpResponse } from 'msw';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import toast from 'react-hot-toast';
import Swal from 'sweetalert2';
import EventRegisterClient from '@/components/pages/EventRegisterClient';
import { server } from '../../mocks/server';
import eventFixtures from '../../fixtures/event_register.json';

const API_URL = 'http://127.0.0.1:8000';
const pushMock = vi.fn();
let currentKey = 'design-talkshow';

vi.mock('next/navigation', () => ({
  useParams: () => ({ key: currentKey }),
  useRouter: () => ({ push: pushMock }),
}));

vi.mock('next-auth/react', () => ({
  useSession: () => ({
    data: {
      accessToken: 'test-token',
      user: { name: 'Budi Santoso', email: 'budi@john.petra.ac.id', userType: 'INTERNAL' },
    },
    status: 'authenticated',
  }),
  getSession: vi.fn().mockResolvedValue({ accessToken: 'test-token' }),
  signOut: vi.fn(),
}));

vi.mock('browser-image-compression', () => ({
  default: vi.fn(async (file: File) => file),
}));

vi.mock('sweetalert2', () => ({
  default: {
    fire: vi.fn(),
  },
}));

vi.mock('react-hot-toast', () => ({
  default: {
    error: vi.fn(),
    success: vi.fn(),
  },
}));

function renderEventRegister(key: string) {
  currentKey = key;
  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });

  return render(
    <QueryClientProvider client={queryClient}>
      <EventRegisterClient />
    </QueryClientProvider>
  );
}

function mockEventAndStatus(eventPayload: unknown, statusPayload: unknown) {
  server.use(
    http.get(`${API_URL}/api/events/${currentKey}`, () =>
      HttpResponse.json({ code: 200, success: true, message: 'OK', data: eventPayload })
    ),
    http.get(`${API_URL}/api/events/${currentKey}/status`, () =>
      HttpResponse.json({ code: 200, success: true, message: 'OK', data: statusPayload })
    )
  );
}

beforeEach(() => {
  vi.clearAllMocks();
  vi.mocked(Swal.fire).mockResolvedValue({ isConfirmed: true } as Awaited<ReturnType<typeof Swal.fire>>);
});

describe('EventRegisterClient', () => {
  it('renders free event details without payment protocol or file input', async () => {
    currentKey = 'design-talkshow';
    mockEventAndStatus(eventFixtures.FREE_EVENT, eventFixtures.STATUS_UNREGISTERED);

    renderEventRegister(currentKey);

    expect(await screen.findByRole('heading', { name: 'Design Talkshow' })).toBeInTheDocument();
    expect(screen.getByText('NO CHARGE')).toBeInTheDocument();
    expect(screen.getByText('12 SLOTS LEFT')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'REGISTER NOW' })).toBeEnabled();
    expect(screen.queryByText('PAYMENT PROTOCOL')).not.toBeInTheDocument();
    expect(document.querySelector('input[type="file"]')).toBeNull();
  });

  it('renders paid event instructions and blocks submit without payment proof', async () => {
    currentKey = 'styling-workshop';
    mockEventAndStatus(eventFixtures.PAID_EVENT, eventFixtures.STATUS_UNREGISTERED);

    renderEventRegister(currentKey);

    expect(await screen.findByRole('heading', { name: 'Styling Workshop' })).toBeInTheDocument();
    expect(screen.getByText('PAYMENT PROTOCOL')).toBeInTheDocument();
    expect(screen.getByText('1234567890')).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: 'SUBMIT PROOF' }));

    expect(toast.error).toHaveBeenCalledWith(
      'PAYMENT PROOF IS REQUIRED.',
      expect.any(Object)
    );
    expect(Swal.fire).not.toHaveBeenCalled();
  });

  it('supports dynamic multi-guest add and remove up to max_tickets limit', async () => {
    currentKey = 'fashion-show-gala';
    mockEventAndStatus(eventFixtures.MULTI_GUEST_EVENT, eventFixtures.STATUS_UNREGISTERED);

    renderEventRegister(currentKey);

    expect(await screen.findByPlaceholderText('GUEST 1 NAME')).toHaveValue('Budi Santoso');
    expect(screen.getByText('GUEST NAMES (MAX 3) *')).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: '+ GUEST' }));
    fireEvent.click(screen.getByRole('button', { name: '+ GUEST' }));

    expect(screen.getByPlaceholderText('GUEST 3 NAME')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: '+ GUEST' })).not.toBeInTheDocument();

    const removeButtons = screen.getAllByRole('button', { name: 'X' });
    fireEvent.click(removeButtons[0]);

    expect(screen.queryByPlaceholderText('GUEST 3 NAME')).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: '+ GUEST' })).toBeInTheDocument();
  });

  it('submits free event registration after confirmation and navigates to event catalog', async () => {
    currentKey = 'design-talkshow';
    mockEventAndStatus(eventFixtures.FREE_EVENT, eventFixtures.STATUS_UNREGISTERED);

    let capturedGuest0: FormDataEntryValue | null = null;
    server.use(
      http.post(`${API_URL}/api/events/${currentKey}/submit`, async ({ request }) => {
        const body = await request.formData();
        capturedGuest0 = body.get('guest_names[0]');
        return HttpResponse.json({ code: 200, success: true, message: 'Submitted', data: {} });
      })
    );

    renderEventRegister(currentKey);
    fireEvent.click(await screen.findByRole('button', { name: 'REGISTER NOW' }));

    await waitFor(() => {
      expect(capturedGuest0).toBe('Budi Santoso');
      expect(toast.success).toHaveBeenCalledWith(
        'Registration protocol submitted successfully!',
        expect.any(Object)
      );
      expect(pushMock).toHaveBeenCalledWith('/dashboard/event');
    });
  });

  it('displays inline validation error and Swal alert on 422 field error payload', async () => {
    currentKey = 'fashion-show-gala';
    mockEventAndStatus(eventFixtures.MULTI_GUEST_EVENT, eventFixtures.STATUS_UNREGISTERED);
    server.use(
      http.post(`${API_URL}/api/events/${currentKey}/submit`, () =>
        HttpResponse.json(
          {
            code: 422,
            success: false,
            message: 'Guest name invalid.',
            data: { 'guest_names.0': ['Guest name invalid.'] },
          },
          { status: 422 }
        )
      )
    );

    renderEventRegister(currentKey);
    fireEvent.click(await screen.findByRole('button', { name: 'REGISTER NOW' }));

    expect(await screen.findByText('⚠️ Guest name invalid.')).toBeInTheDocument();
    expect(Swal.fire).toHaveBeenCalledWith(
      expect.objectContaining({
        title: 'DATA REJECTED',
        text: 'Guest name invalid.',
        icon: 'error',
      })
    );
  });

  it('shows access restricted alert and redirects to dashboard on 422 quota full error', async () => {
    currentKey = 'design-talkshow';
    mockEventAndStatus(eventFixtures.FREE_EVENT, eventFixtures.STATUS_UNREGISTERED);
    server.use(
      http.post(`${API_URL}/api/events/${currentKey}/submit`, () =>
        HttpResponse.json(
          {
            code: 422,
            success: false,
            message: 'Quota exceeded.',
            data: { quota: ['Mohon maaf, sisa kuota tiket tidak mencukupi untuk permintaan Anda.'] },
          },
          { status: 422 }
        )
      )
    );

    renderEventRegister(currentKey);
    fireEvent.click(await screen.findByRole('button', { name: 'REGISTER NOW' }));

    await waitFor(() => {
      expect(Swal.fire).toHaveBeenCalledWith(
        expect.objectContaining({
          title: 'ACCESS RESTRICTED',
          text: 'Mohon maaf, sisa kuota tiket tidak mencukupi untuk permintaan Anda.',
          icon: 'warning',
        })
      );
      expect(pushMock).toHaveBeenCalledWith('/dashboard');
    });
  });

  it('disables submit button when registration is closed', async () => {
    currentKey = 'closed-seminar';
    mockEventAndStatus(eventFixtures.CLOSED_EVENT, eventFixtures.STATUS_UNREGISTERED);

    renderEventRegister(currentKey);

    expect(await screen.findByRole('heading', { name: 'Closed Seminar' })).toBeInTheDocument();
    expect(screen.getByText('0 SLOTS LEFT')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'REGISTRATION CLOSED' })).toBeDisabled();
  });

  it('renders rejected banner fallback text when checkStatus omits rejection_reason', async () => {
    currentKey = 'design-talkshow';
    mockEventAndStatus(eventFixtures.FREE_EVENT, eventFixtures.STATUS_REJECTED_NO_REASON);

    renderEventRegister(currentKey);

    expect(await screen.findByText('⚠️ PREVIOUS SUBMISSION REJECTED')).toBeInTheDocument();
    expect(screen.getByText('Reason: Rejected by Administrator.')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'REGISTER NOW' })).toBeEnabled();
  });

  it('shows access denied alert and redirects when user is ineligible', async () => {
    currentKey = 'design-talkshow';
    mockEventAndStatus(eventFixtures.FREE_EVENT, eventFixtures.STATUS_INELIGIBLE_LOCKED);

    renderEventRegister(currentKey);

    await waitFor(() => {
      expect(screen.getByText('ACCESS DENIED...')).toBeInTheDocument();
      expect(Swal.fire).toHaveBeenCalledWith(
        expect.objectContaining({
          title: 'ACCESS DENIED',
          icon: 'error',
        })
      );
      expect(pushMock).toHaveBeenCalledWith('/dashboard/event');
    });
  });

  it('auto-saves draft payment proof when uploading a valid image on a paid event', async () => {
    currentKey = 'styling-workshop';
    mockEventAndStatus(eventFixtures.PAID_EVENT, eventFixtures.STATUS_UNREGISTERED);

    let capturedDraftBytes: string | null = null;
    server.use(
      http.post(`${API_URL}/api/events/${currentKey}/draft`, async ({ request }) => {
        const body = await request.formData();
        const entry = body.get('draft_data[payment_proof]');
        // jsdom File -> undici FormData can normalize filename to "blob", so assert the uploaded bytes directly.
        capturedDraftBytes = entry && typeof entry === 'object' && 'text' in entry ? await entry.text() : null;
        return HttpResponse.json({ code: 200, success: true, message: 'Draft saved', data: {} });
      })
    );

    renderEventRegister(currentKey);
    await screen.findByRole('heading', { name: 'Styling Workshop' });

    const fileInput = document.querySelector('input[type="file"]') as HTMLInputElement;
    const file = new File(['receipt-bytes'], 'receipt.jpg', { type: 'image/jpeg' });
    fireEvent.change(fileInput, { target: { files: [file] } });

    await waitFor(() => {
      expect(capturedDraftBytes).toBe('receipt-bytes');
      expect(toast.success).toHaveBeenCalledWith('Draft payment proof saved.', expect.any(Object));
    });
  });

  it('keeps registration submittable when draft payment proof auto-save fails', async () => {
    currentKey = 'styling-workshop';
    mockEventAndStatus(eventFixtures.PAID_EVENT, eventFixtures.STATUS_UNREGISTERED);

    let draftAttempted = false;
    let submittedBytes: string | null = null;
    server.use(
      http.post(`${API_URL}/api/events/${currentKey}/draft`, () => {
        draftAttempted = true;
        return HttpResponse.json({ code: 500, success: false, message: 'Server error', data: null }, { status: 500 });
      }),
      http.post(`${API_URL}/api/events/${currentKey}/submit`, async ({ request }) => {
        const body = await request.formData();
        const entry = body.get('payment_proof');
        submittedBytes = entry && typeof entry === 'object' && 'text' in entry ? await entry.text() : null;
        return HttpResponse.json({ code: 200, success: true, message: 'Submitted', data: {} });
      })
    );

    renderEventRegister(currentKey);
    await screen.findByRole('heading', { name: 'Styling Workshop' });

    const fileInput = document.querySelector('input[type="file"]') as HTMLInputElement;
    const file = new File(['receipt-bytes'], 'receipt.jpg', { type: 'image/jpeg' });
    fireEvent.change(fileInput, { target: { files: [file] } });

    await waitFor(() => {
      expect(draftAttempted).toBe(true);
    });
    expect(toast.success).not.toHaveBeenCalledWith('Draft payment proof saved.', expect.any(Object));

    fireEvent.click(screen.getByRole('button', { name: 'SUBMIT PROOF' }));

    await waitFor(() => {
      expect(submittedBytes).toBe('receipt-bytes');
      expect(pushMock).toHaveBeenCalledWith('/dashboard/event');
    });
  });

  it('restores draft payment preview and submits paid event without re-uploading a file', async () => {
    currentKey = 'styling-workshop';
    mockEventAndStatus(eventFixtures.PAID_EVENT, eventFixtures.STATUS_DRAFT_WITH_PAYMENT);

    let hasPaymentProofField: boolean | null = null;
    server.use(
      http.post(`${API_URL}/api/events/${currentKey}/submit`, async ({ request }) => {
        const body = await request.formData();
        hasPaymentProofField = body.has('payment_proof');
        return HttpResponse.json({ code: 200, success: true, message: 'Submitted', data: {} });
      })
    );

    renderEventRegister(currentKey);

    const previewImg = await screen.findByAltText('Payment proof preview');
    expect(previewImg.getAttribute('src')).toContain('/storage/payments/draft/receipt.jpg');
    expect(Swal.fire).not.toHaveBeenCalled();

    fireEvent.click(screen.getByRole('button', { name: 'SUBMIT PROOF' }));

    await waitFor(() => {
      expect(toast.error).not.toHaveBeenCalled();
      expect(hasPaymentProofField).toBe(false);
      expect(pushMock).toHaveBeenCalledWith('/dashboard/event');
    });
  });
});
