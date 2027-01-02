
'use client';

import React, { useState } from 'react';
import { useParams, useRouter } from 'next/navigation';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { eventClientService } from '@/services/client/event.client';
import toast from 'react-hot-toast';
import Swal from 'sweetalert2';
import imageCompression from 'browser-image-compression';
import palette from '@/config/palette';
import PaymentInstructionBox from '@/components/user/payment/PaymentInstructionBox';
import { useSession } from 'next-auth/react';

export default function EventRegisterPage() {
  const params = useParams();
  const router = useRouter();
  const queryClient = useQueryClient();
  const { data: session } = useSession();
  
  const key = params?.key as string;

  const { data: event, isLoading } = useQuery({
    queryKey: ['event', key],
    queryFn: () => eventClientService.getEvent(key),
    enabled: !!key, 
  });

  const [paymentFile, setPaymentFile] = useState<File | null>(null);
  const [paymentPreview, setPaymentPreview] = useState<string | null>(null);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [isCompressing, setIsCompressing] = useState(false);
  const [formErrors, setFormErrors] = useState<any>(null);
  const [guestNames, setGuestNames] = useState<string[]>(['']);
  
  React.useEffect(() => {
    if (session?.user?.name) {
      setGuestNames(prev => {
        const newNames = [...prev];
        if (!newNames[0]) newNames[0] = session.user.name as string;
        return newNames;
      });
    }
  }, [session?.user?.name]);

  const maxGuests = event?.dynamic_max_tickets_per_user ?? event?.max_tickets_per_user ?? 1;

  const handleAddGuest = () => {
    if (guestNames.length < maxGuests) {
      setGuestNames([...guestNames, '']);
    }
  };

  const handleRemoveGuest = (index: number) => {
    const newNames = [...guestNames];
    newNames.splice(index, 1);
    setGuestNames(newNames);
  };

  const handleGuestNameChange = (index: number, value: string) => {
    const newNames = [...guestNames];
    newNames[index] = value;
    setGuestNames(newNames);
  };

  const handleFileUpload = async (e: React.ChangeEvent<HTMLInputElement>) => {
  const file = e.target.files?.[0];
  if (!file) {
    setPaymentFile(null);
    setPaymentPreview(null);
    return;
  }

  const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png'];
  if (!allowedTypes.includes(file.type.toLowerCase())) {
    setPaymentFile(null);
    setPaymentPreview(null);
    e.target.value = '';
    toast.error('ONLY JPG, JPEG, OR PNG IMAGES ARE ALLOWED.', {
      style: { background: palette.onyx, color: palette.stucco, border: `1px solid ${palette.graphite}` }
    });
    return;
  }

  setIsCompressing(true);
  let fileToSave: File = file;
  try {
    const options = { maxSizeMB: 0.5, maxWidthOrHeight: 1280, useWebWorker: true };
    const compressedFile = await imageCompression(file, options);
    fileToSave = compressedFile;
    setPaymentFile(compressedFile);
    
    // Create preview
    const reader = new FileReader();
    reader.onloadend = () => {
      setPaymentPreview(reader.result as string);
    };
    reader.readAsDataURL(compressedFile);
  } catch (error) {
    setPaymentFile(file);
    
    // Create preview for original file
    const reader = new FileReader();
    reader.onloadend = () => {
      setPaymentPreview(reader.result as string);
    };
    reader.readAsDataURL(file);
  } finally {
    setIsCompressing(false);
  }

  if (isPaid && !isAlreadyRegistered && !isEligibilityLocked && !isSubmitting) {
    try {
      await eventClientService.saveDraft(key, fileToSave);
      toast.success('Draft payment proof saved.', {
        style: { background: palette.onyx, color: palette.stucco, border: `1px solid ${palette.graphite}` }
      });
    } catch {
      // Non-blocking: user can still submit directly on final submit
    }
  }
};

  const isPaid = event ? Number(event.price) > 0 : false;

  // 🔥 1. FETCH STATUS REGISTRASI UNTUK CEK DOBEL DAFTAR / REJECT 🔥
const { data: regStatus, isLoading: isStatusLoading } = useQuery({
    queryKey: ['event-status', key], // (Pastikan ini 'competition-status' kalau di file lomba)
    queryFn: async () => {
      try {
        return await eventClientService.checkStatusRegistrations(key);
      } catch (error: any) {
        return null;
      }
    },
    enabled: !!key,
    retry: false,
    
    // 🔥 TAMBAHIN DUA BARIS SAKTI INI BRO! 🔥
    staleTime: 0, 
    gcTime: 0     
  });

// Logika Penjaga Gawang
  const statusStr = regStatus?.status?.toUpperCase() || '';
  const isRejected = statusStr.includes('REJECT') || statusStr.includes('TOLAK');

  // 🔥 TAMBAHIN BARIS INI YANG KELUPAAN DI EVENT 🔥
  const isUnregistered = statusStr === 'UNREGISTERED'; 

  // 🔥 TAMBAHIN INI BIAR DRAFT BISA LEWAT 🔥
  const isDraft = statusStr === 'DRAFT';
  
  // Berarti dia "Sudah Daftar" HANYA JIKA statusnya bukan REJECT, bukan UNREGISTERED, dan bukan DRAFT
  const isAlreadyRegistered = regStatus && regStatus.status && !isRejected && !isUnregistered && !isDraft;

  // 🔥 2. EFEK USIR USER KALAU UDAH DAFTAR ATAU TIDAK ELIGIBLE 🔥
  const isEligibilityLocked = regStatus?.is_locked && !!regStatus?.eligibility_error;
  const existingDraftPayment = (regStatus?.draft_data as { payment_proof?: string } | undefined)?.payment_proof;
  const activePaymentPreview = paymentPreview || (existingDraftPayment ? `${process.env.NEXT_PUBLIC_API_URL || ''}/storage/${existingDraftPayment}` : null);

  React.useEffect(() => {
    if (isEligibilityLocked) {
      Swal.fire({
        icon: 'error',
        title: 'ACCESS DENIED',
        html: `<p style="font-size: 14px; line-height: 1.6;">${regStatus?.eligibility_error}</p>`,
        background: palette.onyx,
        color: palette.stucco,
        confirmButtonColor: "#ef4444",
        allowOutsideClick: false,
        customClass: {
          popup: 'border border-[#7b787a] rounded-none',
          title: 'font-black tracking-[0.2em] uppercase text-xl',
          confirmButton: 'font-bold tracking-widest uppercase rounded-none px-8 py-3'
        }
      }).then(() => {
        router.push('/dashboard/event');
      });
    } else if (isAlreadyRegistered) {
      Swal.fire({
        icon: 'info',
        title: 'ALREADY REGISTERED',
        text: 'You have already submitted a registration protocol for this event. Check your dashboard for updates.',
        background: palette.onyx,
        color: palette.stucco,
        confirmButtonColor: palette.walnut,
        allowOutsideClick: false,
        customClass: {
          popup: 'border border-[#7b787a] rounded-none',
          title: 'font-black tracking-[0.2em] uppercase text-xl',
          confirmButton: 'font-bold tracking-widest uppercase rounded-none px-8 py-3'
        }
      }).then(() => {
        router.push('/dashboard');
      });
    }
  }, [isAlreadyRegistered, isEligibilityLocked, regStatus?.eligibility_error, router]);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setFormErrors(null);

    if (isPaid && !paymentFile && !existingDraftPayment) {
      return toast.error('PAYMENT PROOF IS REQUIRED.', {
        style: { background: palette.onyx, color: palette.stucco, border: `1px solid ${palette.graphite}` }
      });
    }

    if (guestNames.some(name => !name.trim())) {
      return toast.error('ALL GUEST NAMES MUST BE FILLED.', {
        style: { background: palette.onyx, color: palette.stucco, border: `1px solid ${palette.graphite}` }
      });
    }

    // Beda message untuk event gratis vs berbayar
    const confirmationMessage = isPaid 
      ? 'Are you sure you want to submit? Please ensure your payment proof is correct. Data cannot be altered later.'
      : 'Are you sure you want to register for this free event? Once confirmed, you cannot cancel your registration.';

    const confirmation = await Swal.fire({
      icon: 'question',
      title: isPaid ? 'CONFIRM SUBMISSION?' : 'CONFIRM REGISTRATION?',
      text: confirmationMessage,
      background: palette.onyx,
      color: palette.stucco,
      showCancelButton: true,
      confirmButtonColor: palette.walnut,
      cancelButtonColor: palette.graphite,
      confirmButtonText: isPaid ? 'SUBMIT NOW' : 'YES, REGISTER',
      cancelButtonText: 'CANCEL',
      customClass: {
        popup: 'border border-[#7b787a] rounded-none',
        title: 'font-black tracking-[0.2em] uppercase text-xl',
        confirmButton: 'font-bold tracking-widest uppercase rounded-none px-6 py-2',
        cancelButton: 'font-bold tracking-widest uppercase rounded-none px-6 py-2'
      }
    });

    if (!confirmation.isConfirmed) return;

    setIsSubmitting(true);
    try {
      await eventClientService.submitFinal(key, paymentFile, guestNames.filter(n => n.trim()));
      toast.success('Registration protocol submitted successfully!', {
        style: { background: palette.onyx, color: palette.stucco, border: `1px solid ${palette.graphite}` }
      });
      
      queryClient.invalidateQueries({ queryKey: ['event', key] });
      router.push('/dashboard/event'); 
    } catch (error: any) {
      if (error.isValidationError) {
        const validationErrors = error.errors ?? error.data ?? {};

        if (validationErrors.status?.[0] || validationErrors.quota?.[0]) {
          const errorMessage = validationErrors.status?.[0] || validationErrors.quota?.[0];
          Swal.fire({
            title: 'ACCESS RESTRICTED',
            text: errorMessage,
            icon: 'warning',
            background: palette.onyx,
            color: palette.stucco,
            confirmButtonColor: palette.walnut,
            confirmButtonText: 'BACK TO DASHBOARD',
            customClass: {
              popup: 'border-2 border-[#494947] rounded-none shadow-[8px_8px_0px_#1a1a1a]', 
              title: 'font-black tracking-[0.2em]',
            }
          }).then(() => {
            router.push('/dashboard');
          });
        } 
        else {
          setFormErrors(validationErrors);
          const firstFieldError = Object.values(validationErrors).flat()[0];
          
          Swal.fire({
            title: 'DATA REJECTED',
            text:
              (typeof firstFieldError === 'string' && firstFieldError) ||
              (isPaid
                ? 'Data entry protocol rejected. Please verify your clearance fee proof.'
                : 'Registration failed. Please try again.'),
            icon: 'error',
            background: palette.onyx,
            color: palette.stucco,
            confirmButtonColor: '#ef4444',
            confirmButtonText: 'REVIEW INPUTS',
            customClass: {
              popup: 'border-2 border-[#494947] rounded-none shadow-[8px_8px_0px_#1a1a1a]', 
              title: 'font-black tracking-[0.2em]',
            }
          });
        }

      } else {
        Swal.fire({
          title: 'SUBMISSION FAILED',
          text: error.message || 'Registration protocol failed to execute.',
          icon: 'error',
          background: palette.onyx,
          color: palette.stucco,
          confirmButtonColor: '#ef4444',
          confirmButtonText: 'CLOSE',
          customClass: {
            popup: 'border-2 border-[#494947] rounded-none shadow-[8px_8px_0px_#1a1a1a]', 
            title: 'font-black tracking-[0.2em]',
          }
        });
      }
    } finally {
      setIsSubmitting(false);
    }
  };

  // Layar Loading ditahan sampai API checkStatus selesai!
  if (isLoading || isStatusLoading) return <div className="min-h-screen flex items-center justify-center font-bold tracking-[0.3em] uppercase animate-pulse bg-[#0a0a0a]" style={{ color: palette.ash }}>LOADING EVENT...</div>;
  if (isEligibilityLocked) return <div className="min-h-screen flex items-center justify-center font-bold tracking-[0.3em] uppercase bg-[#0a0a0a]" style={{ color: palette.ash }}>ACCESS DENIED...</div>;
  if (isAlreadyRegistered) return <div className="min-h-screen flex items-center justify-center font-bold tracking-[0.3em] uppercase bg-[#0a0a0a]" style={{ color: palette.ash }}>CHECKING REGISTRATION...</div>;
  if (!event) return <div className="min-h-screen flex items-center justify-center font-bold tracking-[0.3em] uppercase bg-[#0a0a0a]" style={{ color: palette.ash }}>EVENT NOT FOUND.</div>;

  return (
    <div className="relative py-12 min-h-screen">
      <div className="relative z-10 max-w-6xl mx-auto px-4">
        <div className="mb-6 font-bold text-[10px] tracking-[0.3em] uppercase flex items-center gap-2 text-gray-500">
          <span className="cursor-pointer hover:text-white transition-colors" onClick={() => router.push('/dashboard/event')}>EVENTS</span>
          <span className="opacity-50">/</span>
          <span className="text-[#B7AC9B]">REGISTRATION</span>
        </div>

        <div className="flex items-center gap-3 mb-6 relative z-10">
            <span className="w-2 h-2 rounded-full animate-pulse" style={{ backgroundColor: palette.stucco, boxShadow: `0 0 10px ${palette.stucco}` }}></span>
            <p className="text-[10px] font-bold tracking-[0.4em] uppercase" style={{ color: palette.ash }}>EVENT REGISTRATION</p>
        </div>

        <div className="grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-16">
          
          {/* LEFT COLUMN: Event Details */}
          <div className="lg:col-span-7">
            <h1 className="text-4xl md:text-6xl font-black mb-6 uppercase tracking-widest leading-tight" style={{ color: palette.stucco }}>
              {event.title || 'UNKNOWN EVENT'}
            </h1>
            
            {event.description && (
              <div className="mb-12 border-l-2 pl-6 py-2" style={{ borderColor: palette.greige }}>
                <p className="text-base font-medium tracking-wide leading-relaxed" style={{ color: palette.ash }}>
                  {event.description}
                </p>
              </div>
            )}

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-8 mb-12">
              <div className="p-6 border transition-all hover:-translate-y-1" style={{ backgroundColor: palette.onyx, borderColor: palette.graphite, boxShadow: '4px 4px 0px rgba(0,0,0,0.5)' }}>
                <p className="text-[10px] tracking-[0.2em] mb-3 uppercase flex items-center gap-2" style={{ color: palette.ash }}>
                  <svg xmlns="http://www.w3.org/2000/svg" className="w-4 h-4" viewBox="0 0 24 24" strokeWidth="1.5" stroke="currentColor" fill="none" strokeLinecap="round" strokeLinejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><circle cx="12" cy="12" r="9" /><polyline points="12 7 12 12 15 15" /></svg>
                  START TIME
                </p>
                <span className="text-sm font-black tracking-widest" style={{ color: palette.stucco }}>
                  {event.start_time_human || 'TBA'}
                </span>
              </div>
              
              {event.venue && (
                <div className="p-6 border transition-all hover:-translate-y-1" style={{ backgroundColor: palette.onyx, borderColor: palette.graphite, boxShadow: '4px 4px 0px rgba(0,0,0,0.5)' }}>
                  <p className="text-[10px] tracking-[0.2em] mb-3 uppercase flex items-center gap-2" style={{ color: palette.ash }}>
                    <svg xmlns="http://www.w3.org/2000/svg" className="w-4 h-4" viewBox="0 0 24 24" strokeWidth="1.5" stroke="currentColor" fill="none" strokeLinecap="round" strokeLinejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><circle cx="12" cy="11" r="3" /><path d="M17.657 16.657l-4.243 4.243a2 2 0 0 1 -2.827 0l-4.244 -4.243a8 8 0 1 1 11.314 0z" /></svg>
                    VENUE
                  </p>
                  <span className="text-sm font-black tracking-widest" style={{ color: palette.stucco }}>
                    {event.venue}
                  </span>
                </div>
              )}

              <div className="p-6 border transition-all hover:-translate-y-1" style={{ backgroundColor: palette.onyx, borderColor: palette.graphite, boxShadow: '4px 4px 0px rgba(0,0,0,0.5)' }}>
                <p className="text-[10px] tracking-[0.2em] mb-3 uppercase flex items-center gap-2" style={{ color: palette.ash }}>
                  <svg xmlns="http://www.w3.org/2000/svg" className="w-4 h-4" viewBox="0 0 24 24" strokeWidth="1.5" stroke="currentColor" fill="none" strokeLinecap="round" strokeLinejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M3 21v-2a4 4 0 0 1 4 -4h4a4 4 0 0 1 4 4v2" /><path d="M16 3.13a4 4 0 0 1 0 7.75" /><path d="M21 21v-2a4 4 0 0 0 -3 -3.85" /><circle cx="9" cy="7" r="4" /></svg>
                  MAX TICKETS
                </p>
                <span className="text-sm font-black tracking-widest" style={{ color: palette.stucco }}>
                  {event.dynamic_max_tickets_per_user ?? event.max_tickets_per_user ?? 1} PER USER
                </span>
              </div>
              
              <div className="p-6 border transition-all hover:-translate-y-1" style={{ backgroundColor: palette.onyx, borderColor: palette.graphite, boxShadow: '4px 4px 0px rgba(0,0,0,0.5)' }}>
                <p className="text-[10px] tracking-[0.2em] mb-3 uppercase flex items-center gap-2" style={{ color: palette.ash }}>
                  <svg xmlns="http://www.w3.org/2000/svg" className="w-4 h-4" viewBox="0 0 24 24" strokeWidth="1.5" stroke="currentColor" fill="none" strokeLinecap="round" strokeLinejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M9 5h-2a2 2 0 0 0 -2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2 -2v-12a2 2 0 0 0 -2 -2h-2" /><rect x="9" y="3" width="6" height="4" rx="2" /><path d="M9 14l2 2l4 -4" /></svg>
                  AVAILABLE QUOTA
                </p>
                <span className="text-sm font-black tracking-widest" style={{ color: palette.stucco }}>
                  {event.quota_left !== null && event.quota_left !== undefined ? `${event.quota_left} SLOTS LEFT` : 'UNLIMITED'}
                </span>
              </div>
            </div>
          </div>

          {/* RIGHT COLUMN: Form & Action (Sticky) */}
          <div className="lg:col-span-5 relative">
            <div className="sticky top-24 p-8 md:p-10 border backdrop-blur-md transition-all duration-700 shadow-xl" style={{ backgroundColor: palette.onyx, borderColor: palette.graphite }}>
              <div className="absolute top-0 right-0 p-6 opacity-[0.03] pointer-events-none">
                <span className="text-8xl font-black italic" style={{ color: palette.stucco }}>R</span>
              </div>

              <div className="mb-10 pb-8 border-b" style={{ borderColor: palette.graphite }}>
                <div className="flex justify-between items-start mb-6">
                  <div>
                    <p className="text-[10px] tracking-[0.2em] mb-2 uppercase flex items-center gap-2" style={{ color: palette.ash }}>
                      <svg xmlns="http://www.w3.org/2000/svg" className="w-4 h-4" viewBox="0 0 24 24" strokeWidth="1.5" stroke="currentColor" fill="none" strokeLinecap="round" strokeLinejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><rect x="3" y="5" width="18" height="14" rx="3" /><line x1="3" y1="10" x2="21" y2="10" /><line x1="7" y1="15" x2="7.01" y2="15" /><line x1="11" y1="15" x2="13" y2="15" /></svg>
                      CLEARANCE FEE
                    </p>
                    <span className="text-3xl font-black tracking-widest" style={{ color: isPaid ? palette.stucco : palette.greige }}>
                      {isPaid ? `Rp ${Number(event.price).toLocaleString('id-ID')}` : 'NO CHARGE'}
                    </span>
                  </div>
                </div>

                <div className="p-4" style={{ backgroundColor: 'rgba(0,0,0,0.3)' }}>
                    <p className="text-[10px] tracking-[0.2em] mb-2 uppercase text-center" style={{ color: palette.ash }}>REGISTRATION STATUS</p>
                    <div className="text-xs font-bold uppercase tracking-widest text-center" style={{ color: !event.is_registration_open || isRejected ? '#ef4444' : palette.greige }}>
                        {!event.is_registration_open ? 'REGISTRATION CLOSED' : isRejected ? 'REJECTED - AWAITING RESUBMISSION' : isPaid ? 'AWAITING PAYMENT' : 'READY TO SECURE'}
                    </div>
                </div>
              </div>

              {/* Warnings and Instructions */}
              {isPaid && event.payment_details && (
                <div className="mb-8">
                  <PaymentInstructionBox paymentDetails={event.payment_details} price={Number(event.price)} />
                </div>
              )}

              {isRejected && (
                <div className="border p-6 mb-8 text-center" style={{ borderColor: '#ef4444', backgroundColor: 'rgba(239, 68, 68, 0.1)' }}>
                  <h3 className="text-red-500 font-bold tracking-[0.2em] uppercase mb-2 text-xs">⚠️ PREVIOUS SUBMISSION REJECTED</h3>
                  <p className="text-red-200 text-xs mb-3">Reason: {regStatus?.rejection_reason || 'Rejected by Administrator.'}</p>
                  <p className="text-white text-[9px] tracking-[0.2em] uppercase font-bold">
                    {isPaid ? 'Please upload a valid payment proof.' : 'Please resubmit your registration.'}
                  </p>
                </div>
              )}

              {!event.is_registration_open && (
                <div className="border p-6 mb-8 text-center" style={{ borderColor: '#ef4444', backgroundColor: 'rgba(239, 68, 68, 0.1)' }}>
                  <h3 className="text-red-500 font-bold tracking-[0.2em] uppercase mb-2 text-xs">⚠️ REGISTRATION CLOSED</h3>
                  <p className="text-red-200 text-xs">Sorry, the registration is closed or the quota is full.</p>
                </div>
              )}

              {/* Registration Form */}
              <form onSubmit={handleSubmit} className="space-y-8 relative z-10">
                {maxGuests > 1 && (
                  <div className="space-y-4">
                    <div className="flex justify-between items-center mb-2">
                      <label className="block text-[10px] font-bold uppercase tracking-[0.2em]" style={{ color: palette.greige }}>
                        GUEST NAMES (MAX {maxGuests}) *
                      </label>
                      {guestNames.length < maxGuests && (
                        <button 
                          type="button" 
                          onClick={handleAddGuest}
                          disabled={!event.is_registration_open}
                          className="text-[10px] font-bold uppercase tracking-[0.2em] px-2 py-1 border transition-colors disabled:opacity-50 hover:bg-white/5"
                          style={{ borderColor: palette.stucco, color: palette.stucco, backgroundColor: 'transparent' }}
                        >
                          + GUEST
                        </button>
                      )}
                    </div>
                    
                    {guestNames.map((name, index) => {
                      const guestFieldError = formErrors?.[`guest_names.${index}`]?.[0];
                      return (
                        <div key={index} className="space-y-1">
                          <div className="flex gap-3">
                            <div className="flex-1">
                              <input 
                                type="text" 
                                value={name}
                                onChange={(e) => handleGuestNameChange(index, e.target.value)}
                                placeholder={`GUEST ${index + 1} NAME`}
                                disabled={!event.is_registration_open}
                                className="w-full text-xs border p-3 font-bold uppercase tracking-widest transition-all focus:outline-none focus:border-white/50 disabled:opacity-50 disabled:cursor-not-allowed"
                                style={{ backgroundColor: palette.obsidian, borderColor: guestFieldError ? '#ef4444' : palette.graphite, color: palette.stucco }}
                              />
                            </div>
                            {index > 0 && (
                              <button 
                                type="button" 
                                onClick={() => handleRemoveGuest(index)}
                                disabled={!event.is_registration_open}
                                className="px-4 border transition-colors disabled:opacity-50 hover:bg-red-500/20"
                                style={{ borderColor: '#ef4444', color: '#ef4444', backgroundColor: 'rgba(239, 68, 68, 0.1)' }}
                              >
                                X
                              </button>
                            )}
                          </div>
                          {guestFieldError && <p className="text-red-500 text-[10px] font-bold uppercase tracking-[0.2em]">⚠️ {guestFieldError}</p>}
                        </div>
                      );
                    })}
                    {formErrors?.guest_names && <p className="text-red-500 text-[10px] mt-1 font-bold uppercase tracking-[0.2em]">⚠️ {formErrors.guest_names[0]}</p>}
                  </div>
                )}

                {isPaid && (
                  <div>
                    <label className="block text-[10px] font-bold mb-3 uppercase tracking-[0.2em]" style={{ color: palette.greige }}>
                      PAYMENT PROOF (JPG/PNG) *
                    </label>
                    <input 
                      type="file" accept=".jpg,.jpeg,.png"
                      onChange={handleFileUpload}
                      disabled={!event.is_registration_open}
                      className="w-full text-xs border p-3 cursor-pointer file:mr-4 file:py-2 file:px-4 file:border-0 file:font-bold file:uppercase file:tracking-widest transition-all focus:outline-none focus:border-white/50 disabled:opacity-50 disabled:cursor-not-allowed"
                      style={{ backgroundColor: palette.obsidian, borderColor: formErrors?.payment_proof ? '#ef4444' : palette.graphite, color: palette.ash }}
                    />
                    {formErrors?.payment_proof && <p className="text-red-500 text-[10px] mt-2 font-bold uppercase tracking-[0.2em]">⚠️ {formErrors.payment_proof[0]}</p>}
                    
                    {activePaymentPreview && (
                      <div className="mt-4 border p-2" style={{ borderColor: palette.graphite, backgroundColor: palette.obsidian }}>
                        <p className="text-[9px] font-bold mb-2 uppercase tracking-[0.2em]" style={{ color: palette.greige }}>PREVIEW:</p>
                        <img src={activePaymentPreview} alt="Payment proof preview" className="w-full mx-auto rounded" style={{ border: `1px solid ${palette.graphite}` }} />
                      </div>
                    )}
                  </div>
                )}

                <button 
                  type="submit" disabled={isSubmitting || isCompressing || !event.is_registration_open}
                  className={`w-full py-5 mt-4 font-black text-sm uppercase tracking-[0.2em] transition-all hover:scale-[1.02] disabled:opacity-50 disabled:hover:scale-100 ${!event.is_registration_open ? 'cursor-not-allowed' : 'cursor-pointer'}`}
                  style={{ backgroundColor: palette.stucco, color: palette.onyx, boxShadow: `0 0 15px ${palette.greige}40` }}
                >
                  {!event.is_registration_open ? 'REGISTRATION CLOSED' : isCompressing ? 'COMPRESSING...' : isSubmitting ? 'PROCESSING...' : (isPaid ? 'SUBMIT PROOF' : 'REGISTER NOW')}
                </button>
              </form>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}
