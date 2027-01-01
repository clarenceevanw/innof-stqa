'use client';

import { useState, useEffect, useRef } from 'react';
import { useQuery } from '@tanstack/react-query';
import { userClientService } from '@/services/client/user.client'; 
import { signOut, useSession } from 'next-auth/react';
import Swal from 'sweetalert2'; 
import imageCompression from 'browser-image-compression';
import PhoneInput from '@/components/ui/PhoneInput';

// INJEKSI COLOR PALETTE DYSTOPIAN
const palette = {
  onyx: '#1C1C1B',
  obsidian: '#1a1a1a',
  walnut: '#6A5D52',
  greige: '#B7AC9B',
  ash: '#979086',
  stucco: '#E2E2DE',
  graphite: '#494947',
  gravel: '#7b787a'
};

const getErrorMsg = (err: any) => {
  if (!err) return null;
  if (Array.isArray(err)) return typeof err[0] === 'string' ? err[0] : JSON.stringify(err[0]);
  if (typeof err === 'string') return err;
  return JSON.stringify(err);
};

type RegistrationType = 'PARTICIPANT' | 'GUEST' | null;

const REDIRECT_ATTEMPT_KEY = 'innof_profile_redirect_attempts';
const MAX_REDIRECT_ATTEMPTS = 2;

export function CompleteProfileForm() {
  const { data: session, status, update } = useSession();
  const userType = session?.user?.userType;

  const { data: statusData, isLoading: isLoadingStatus } = useQuery({
      queryKey: ['profileStatus'],
      queryFn: userClientService.checkStatus,
      enabled: status === 'authenticated'
  });

  const [regType, setRegType] = useState<RegistrationType>(null);

  const [phone, setPhone] = useState('');
  const [line, setLine] = useState(''); 
  const [major, setMajor] = useState('');
  const [documentFile, setDocumentFile] = useState<File | null>(null);
  const [nrp, setNrp] = useState('');
  const [batch, setBatch] = useState('');
  const [institution, setInstitution] = useState('');
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');

  const [guestPhone, setGuestPhone] = useState('');

  const [isLoading, setIsLoading] = useState(false);
  const [isCompressing, setIsCompressing] = useState(false);
  const [formErrors, setFormErrors] = useState<any>(null);

  const handleFileUpload = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return setDocumentFile(null);

    const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png'];
    if (!allowedTypes.includes(file.type.toLowerCase())) {
      setDocumentFile(null);
      e.target.value = '';
      return Swal.fire({
        icon: 'warning',
        title: 'INVALID FILE TYPE',
        text: 'File harus berupa gambar JPG, JPEG, atau PNG.',
        background: palette.onyx,
        color: palette.stucco,
        confirmButtonColor: palette.walnut,
      });
    }

    if (file.size > 5 * 1024 * 1024) {
      setDocumentFile(null);
      e.target.value = '';
        return Swal.fire({
            icon: 'warning',
            title: 'FILE TOO LARGE',
            text: 'File maksimal 5MB sebelum dikompresi. Gunakan foto yang lebih kecil.',
            background: palette.onyx,
            color: palette.stucco,
            confirmButtonColor: palette.walnut,
        });
    }

    setIsCompressing(true);
    try {
        const options = {
            maxSizeMB: 0.8,
            maxWidthOrHeight: 1280,
            useWebWorker: true,
        };
        const compressedFile = await imageCompression(file, options);
        
        if (compressedFile.size > 2 * 1024 * 1024) {
            return Swal.fire({
                icon: 'error',
                title: 'COMPRESSION FAILED',
                text: 'File masih terlalu besar setelah dikompresi. Coba foto dengan resolusi lebih rendah.',
                background: palette.onyx,
                color: palette.stucco,
                confirmButtonColor: palette.walnut,
            });
        }

        setDocumentFile(compressedFile);
    } catch (error) {
        console.error("Gagal compress:", error);
        Swal.fire({
            icon: 'error',
            title: 'UPLOAD ERROR',
            text: 'Gagal memproses file. Pastikan file adalah gambar JPG/PNG yang valid.',
            background: palette.onyx,
            color: palette.stucco,
            confirmButtonColor: palette.walnut,
        });
        setDocumentFile(null);
        e.target.value = '';
    } finally {
        setIsCompressing(false);
    }
  };

  const isUpdatingRef = useRef(false);
  const isSubmittingRef = useRef(false);
  const [syncLoopBlocked, setSyncLoopBlocked] = useState(false);

  const navigateToDashboardWithSession = async (
    payload: { is_profile_complete: boolean; userType?: 'GUEST' } = { is_profile_complete: true },
    resetAttempts = false
  ) => {
    if (resetAttempts) {
      sessionStorage.removeItem(REDIRECT_ATTEMPT_KEY);
    }

    const attempts = Number(sessionStorage.getItem(REDIRECT_ATTEMPT_KEY) || '0');
    if (attempts >= MAX_REDIRECT_ATTEMPTS) {
      setSyncLoopBlocked(true);
      return;
    }

    const updatedSession = await update(payload);
    if (updatedSession?.user?.is_profile_complete !== true) {
      setSyncLoopBlocked(true);
      return;
    }

    sessionStorage.setItem(REDIRECT_ATTEMPT_KEY, String(attempts + 1));
    window.location.replace('/dashboard');
  };

  useEffect(() => {
    if (!statusData) return;

    if (statusData.is_completed) {
      if (isSubmittingRef.current || isUpdatingRef.current || syncLoopBlocked) {
        return;
      }

      const attempts = Number(sessionStorage.getItem(REDIRECT_ATTEMPT_KEY) || '0');
      if (attempts >= MAX_REDIRECT_ATTEMPTS) {
        setSyncLoopBlocked(true);
        return;
      }

      isUpdatingRef.current = true;
      console.log('[SYSTEM] Sinkronisasi Token...');

      const syncAndGo = async () => {
        try {
          if (session?.user?.is_profile_complete !== true) {
            const updatedSession = await update({ is_profile_complete: true });
            if (updatedSession?.user?.is_profile_complete !== true) {
              setSyncLoopBlocked(true);
              return;
            }
          }

          sessionStorage.setItem(REDIRECT_ATTEMPT_KEY, String(attempts + 1));
          window.location.replace('/dashboard');
        } catch {
          isUpdatingRef.current = false;
          setSyncLoopBlocked(true);
        }
      };

      syncAndGo();
      return;
    }

    sessionStorage.removeItem(REDIRECT_ATTEMPT_KEY);
    
    const data = statusData as any;
    setName(data?.draft_data?.name || data?.profile_data?.name || session?.user?.name || '');
    setEmail(data?.profile_data?.email || session?.user?.email || '');
    setPhone(data?.draft_data?.phone || data?.profile_data?.phone || '');
    setLine(data?.draft_data?.line || data?.profile_data?.line || ''); 
    setMajor(data?.draft_data?.major || data?.profile_data?.major || '');
    setInstitution(data?.draft_data?.institution || data?.profile_data?.institution || '');

    if (userType === 'INTERNAL') {
      let defaultNrp = data?.draft_data?.nrp || data?.profile_data?.nrp || '';
      let defaultBatch = data?.draft_data?.batch || data?.profile_data?.batch || '';

      if (!defaultNrp && session?.user?.email) {
        const userEmail = session.user.email;
        const extractedNrp = userEmail.split('@')[0];
        defaultNrp = extractedNrp;

        if (extractedNrp.length >= 5) {
          defaultBatch = '20' + extractedNrp.substring(3, 5); 
        }
      }

      setNrp(prev => prev || defaultNrp);
      setBatch(prev => prev || defaultBatch);
    } else {
      setNrp(data?.draft_data?.nrp || data?.profile_data?.nrp || '');
      setBatch(data?.draft_data?.batch || data?.profile_data?.batch || '');
    }
  }, [statusData, session, update, userType, syncLoopBlocked]);

  const isInitialMount = useRef(true);
  
  useEffect(() => {
    if (isInitialMount.current) {
      isInitialMount.current = false;
      return;
    }
    
    if (isLoadingStatus || statusData?.is_completed || isLoading || regType !== 'PARTICIPANT') return;

    const timer = setTimeout(() => {
      if (name || phone || line || major || nrp || batch || institution) {
        const draftForm = new FormData();
        if (name) draftForm.append('draft_data[name]', name);
        if (phone) draftForm.append('draft_data[phone]', phone);
        if (line) draftForm.append('draft_data[line]', line);
        if (major) draftForm.append('draft_data[major]', major);
        if (nrp) draftForm.append('draft_data[nrp]', nrp);
        if (batch) draftForm.append('draft_data[batch]', batch);
        if (institution) draftForm.append('draft_data[institution]', institution);

        userClientService.saveDraft(draftForm)
          .then(() => {
            console.log("Draft auto-saved");
            setFormErrors(null);
          })
          .catch((error: any) => {
            console.error("Draft save failed:", error);
            if (error.isValidationError) {
              const flatErrors: any = {};
              Object.keys(error.errors).forEach(key => {
                const cleanKey = key.replace('draft_data.', '');
                flatErrors[cleanKey] = error.errors[key];
              });
              setFormErrors(flatErrors);
            }
          });
      }
    }, 2000);

    return () => clearTimeout(timer);
    
  }, [phone, line, major, nrp, batch, institution, documentFile, regType]);

  const handleSubmitParticipant = async (e: React.FormEvent) => {
    e.preventDefault();
    setFormErrors(null);

    if (!documentFile) {
      return Swal.fire({
        icon: 'warning',
        title: 'FILE MISSING',
        text: `Please upload your ${userType === 'INTERNAL' ? 'KTM' : 'ID Card'}!`,
        background: palette.onyx,
        color: palette.stucco,
        confirmButtonColor: palette.walnut,
        customClass: {
            popup: 'border border-[#7b787a] rounded-none',
            title: 'font-black tracking-[0.2em] uppercase text-xl',
            confirmButton: 'font-bold tracking-widest uppercase rounded-none px-6 py-2'
        }
      });
    }

    isSubmittingRef.current = true;
    setIsLoading(true);
    try {
      const formData = new FormData();
      formData.append('name', name);
      formData.append('phone', phone);
      if (line) formData.append('line', line); 
      formData.append('major', major);

      if (userType === 'INTERNAL') {
        formData.append('nrp', nrp);
        formData.append('batch', batch);
        formData.append('ktm_path', documentFile); 
        formData.append('institution', 'Petra Christian University'); 
      } else {
        formData.append('institution', institution);
        formData.append('id_card_path', documentFile); 
      }

      await userClientService.submitProfile(formData as any);
      sessionStorage.removeItem(REDIRECT_ATTEMPT_KEY);
      const updatedSession = await update({ is_profile_complete: true });
      
      await Swal.fire({
        icon: 'success',
        title: 'IDENTITY VERIFIED',
        html: '<p style="font-size: 14px; margin-top: 12px; line-height: 1.6;">Your profile has been successfully submitted and is now under review by our system administrators. You will be notified once verification is complete.</p>',
        background: palette.onyx,
        color: palette.stucco,
        confirmButtonColor: palette.walnut,
        confirmButtonText: 'GO TO DASHBOARD',
        customClass: {
            popup: 'border border-[#7b787a] rounded-none',
            title: 'font-black tracking-[0.2em] uppercase text-xl',
            confirmButton: 'font-bold tracking-widest uppercase rounded-none px-6 py-2'
        }
      });

      if (updatedSession?.user?.is_profile_complete === true) {
        sessionStorage.setItem(REDIRECT_ATTEMPT_KEY, '1');
        window.location.replace('/dashboard');
      } else {
        await navigateToDashboardWithSession({ is_profile_complete: true }, true);
      }
      
    } catch (error: any) {
      isSubmittingRef.current = false;
      console.error("DEBUG ERROR DARI LARAVEL:", error);
      
      if (error.isValidationError) {
        setFormErrors(error.errors);
        Swal.fire({
          icon: 'error',
          title: 'VALIDATION FAILED',
          html: '<p style="font-size: 14px; margin-top: 12px; line-height: 1.6;">Your submission contains invalid or incomplete data. Please review the highlighted fields and ensure all information is accurate before resubmitting.</p>',
          background: palette.onyx,
          color: palette.stucco,
          confirmButtonColor: '#ef4444',
          confirmButtonText: 'REVIEW INPUTS',
          customClass: {
            popup: 'border-2 border-[#494947] rounded-none shadow-[8px_8px_0px_#1a1a1a]', 
            title: 'font-black tracking-[0.2em]',
            confirmButton: 'font-bold tracking-widest uppercase rounded-none px-6 py-2'
          }
        });
      } else {
        const safeErrorMsg = typeof error.message === 'string' ? error.message : JSON.stringify(error.message || 'SYSTEM FAILURE');
        Swal.fire({
          icon: 'error',
          title: 'SUBMISSION FAILED',
          html: `<p style="font-size: 14px; margin-top: 12px; line-height: 1.6;">${safeErrorMsg}</p>`,
          background: palette.onyx,
          color: palette.stucco,
          confirmButtonColor: '#ef4444',
          confirmButtonText: 'TRY AGAIN',
          customClass: {
            popup: 'border-2 border-[#494947] rounded-none shadow-[8px_8px_0px_#1a1a1a]', 
            title: 'font-black tracking-[0.2em]',
            confirmButton: 'font-bold tracking-widest uppercase rounded-none px-6 py-2'
          }
        });
      }
    } finally {
      setIsLoading(false);
    }
  };

  const handleSubmitGuest = async (e: React.FormEvent) => {
    e.preventDefault();
    setFormErrors(null);
    isSubmittingRef.current = true;
    setIsLoading(true);

    try {
      await userClientService.submitGuestProfile({
        name: name || undefined,
        phone: guestPhone || undefined,
      });

      sessionStorage.removeItem(REDIRECT_ATTEMPT_KEY);
      const updatedSession = await update({ is_profile_complete: true, userType: 'GUEST' });

      await Swal.fire({
        icon: 'success',
        title: 'ACCESS GRANTED',
        html: '<p style="font-size:14px;margin-top:12px;line-height:1.6;">You are now registered as a Guest. Your RSVP tickets will be available in your dashboard.</p>',
        background: palette.onyx,
        color: palette.stucco,
        confirmButtonColor: palette.walnut,
        confirmButtonText: 'GO TO DASHBOARD',
        customClass: { popup: 'border border-[#7b787a] rounded-none', title: 'font-black tracking-[0.2em] uppercase text-xl', confirmButton: 'font-bold tracking-widest uppercase rounded-none px-6 py-2' },
      });

      if (updatedSession?.user?.is_profile_complete === true) {
        sessionStorage.setItem(REDIRECT_ATTEMPT_KEY, '1');
        window.location.replace('/dashboard');
      } else {
        await navigateToDashboardWithSession({ is_profile_complete: true, userType: 'GUEST' }, true);
      }

    } catch (error: any) {
      isSubmittingRef.current = false;
      if (error.isValidationError) {
        setFormErrors(error.errors);
        Swal.fire({
          icon: 'error',
          title: 'VALIDATION FAILED',
          html: '<p style="font-size:14px;margin-top:12px;">Please check your input format.</p>',
          background: palette.onyx, color: palette.stucco, confirmButtonColor: '#ef4444', confirmButtonText: 'FIX INPUTS',
          customClass: { popup: 'border-2 border-[#494947] rounded-none shadow-[8px_8px_0px_#1a1a1a]', title: 'font-black tracking-[0.2em]', confirmButton: 'font-bold tracking-widest uppercase rounded-none px-6 py-2' }
        });
      } else {
        Swal.fire({
          icon: 'error', title: 'SYSTEM ERROR', text: typeof error.message === 'string' ? error.message : 'An error occurred.',
          background: palette.onyx, color: palette.stucco, confirmButtonColor: '#ef4444'
        });
      }
    } finally {
      setIsLoading(false);
    }
  };

  if (isLoadingStatus || status === 'loading') {
    return <div className="relative z-10 text-xs font-bold tracking-[0.4em] uppercase animate-pulse" style={{ color: palette.ash }}>LOADING PROFILE...</div>;
  }
  if (statusData?.is_completed) {
    if (syncLoopBlocked) {
      return (
        <div className="relative z-10 w-full max-w-lg mx-auto px-4 my-10">
          <div
            className="p-8 border bg-black/40 backdrop-blur-md space-y-4 text-center"
            style={{ borderColor: palette.graphite }}
          >
            <p className="text-xs font-bold tracking-[0.3em] uppercase" style={{ color: palette.stucco }}>
              PROFILE COMPLETED — SESSION SYNC REQUIRED
            </p>
            <p className="text-xs leading-relaxed" style={{ color: palette.ash }}>
              Profil Anda sudah tersimpan, tetapi sesi browser belum diperbarui. Klik tombol di bawah untuk sinkronisasi atau login ulang.
            </p>
            <div className="flex flex-col sm:flex-row gap-3 pt-2">
              <button
                type="button"
                onClick={() => {
                  setSyncLoopBlocked(false);
                  void navigateToDashboardWithSession({ is_profile_complete: true }, true);
                }}
                className="flex-1 py-3 px-4 font-bold text-xs uppercase tracking-widest cursor-pointer"
                style={{ backgroundColor: palette.stucco, color: palette.onyx }}
              >
                SYNC & GO TO DASHBOARD
              </button>
              <button
                type="button"
                onClick={() => void signOut({ callbackUrl: '/login' })}
                className="flex-1 py-3 px-4 font-bold text-xs uppercase tracking-widest border cursor-pointer"
                style={{ borderColor: palette.graphite, color: palette.stucco, backgroundColor: palette.obsidian }}
              >
                SIGN OUT & RE-LOGIN
              </button>
            </div>
          </div>
        </div>
      );
    }

    return <div className="relative z-10 text-xs font-bold tracking-[0.4em] uppercase" style={{ color: palette.stucco }}>PROFILE COMPLETED. REDIRECTING...</div>;
  }
  if (!userType) return null;

  if (regType === null) {
    return (
      <div className="relative z-10 w-full max-w-4xl mx-auto px-4 my-10">
        <div 
          className="p-10 md:p-14 border bg-black/40 backdrop-blur-md relative overflow-hidden transition-all duration-700 ease-[cubic-bezier(0.25,1,0.5,1)]"
          style={{ borderColor: palette.graphite, boxShadow: '0 10px 30px -10px rgba(0,0,0,0.5)' }}
        >
          <div className="absolute top-0 right-0 p-8 opacity-[0.03] pointer-events-none">
            <span className="text-9xl font-black italic" style={{ color: palette.stucco }}>?</span>
          </div>

          <div className="flex items-center gap-3 mb-6 relative z-10">
              <span className="w-2 h-2 rounded-full animate-pulse" style={{ backgroundColor: palette.stucco, boxShadow: `0 0 10px ${palette.stucco}` }}></span>
              <p className="text-[10px] font-bold tracking-[0.4em] uppercase" style={{ color: palette.ash }}>PROFILE VERIFICATION</p>
          </div>

          <h1 className="text-4xl md:text-5xl font-black mb-6 uppercase tracking-widest relative z-10" style={{ color: palette.stucco }}>
            COMPLETE PROFILE
          </h1>
          <p className="mb-10 text-sm font-medium tracking-wide leading-relaxed relative z-10" style={{ color: palette.ash }}>
            Please select your registration type.
          </p>

          <div className="grid grid-cols-1 md:grid-cols-2 gap-8 relative z-10">
            <div
              onClick={() => setRegType('PARTICIPANT')}
              className="group relative overflow-hidden border bg-black/40 backdrop-blur-md p-10 cursor-pointer transition-all duration-700 hover:-translate-y-2 flex flex-col justify-between"
              style={{ borderColor: palette.graphite, boxShadow: "0 10px 30px -10px rgba(0,0,0,0.5)" }}
            >
              <div className="absolute top-0 right-0 p-8 opacity-[0.03] group-hover:opacity-10 transition-opacity duration-700 pointer-events-none">
                <span className="text-9xl font-black italic" style={{ color: palette.stucco }}>P</span>
              </div>
              <div>
                <p className="text-[10px] font-bold tracking-[0.3em] mb-6 uppercase" style={{ color: palette.greige }}>[ OPTION A ]</p>
                <h2 className="text-3xl font-black mb-4 uppercase tracking-widest leading-tight" style={{ color: palette.stucco }}>Participant</h2>
                <p className="text-sm leading-relaxed font-medium tracking-wide" style={{ color: palette.ash }}>Ikuti kompetisi dan event resmi Innofashion. Wajib melengkapi data diri, NRP/Identitas, dan dokumen KTM/ID.</p>
              </div>
              <div className="flex items-center gap-4 mt-8">
                <span className="h-[1px] w-12 group-hover:w-24 transition-all duration-700" style={{ backgroundColor: palette.ash }}></span>
                <span className="font-bold tracking-widest text-xs uppercase transition-colors group-hover:text-white" style={{ color: palette.stucco }}>PILIH PESERTA &gt;</span>
              </div>
            </div>

            <div
              onClick={() => setRegType('GUEST')}
              className="group relative overflow-hidden border bg-black/40 backdrop-blur-md p-10 cursor-pointer transition-all duration-700 hover:-translate-y-2 flex flex-col justify-between"
              style={{ borderColor: palette.walnut, boxShadow: `0 10px 30px -10px ${palette.walnut}40` }}
            >
              <div className="absolute top-0 right-0 p-8 opacity-[0.03] group-hover:opacity-10 transition-opacity duration-700 pointer-events-none">
                <span className="text-9xl font-black italic" style={{ color: palette.stucco }}>G</span>
              </div>
              <div>
                <p className="text-[10px] font-bold tracking-[0.3em] mb-6 uppercase" style={{ color: palette.walnut }}>[ OPTION B ]</p>
                <h2 className="text-3xl font-black mb-4 uppercase tracking-widest leading-tight" style={{ color: palette.stucco }}>GUEST</h2>
                <p className="text-sm leading-relaxed font-medium tracking-wide" style={{ color: palette.ash }}>Untuk tamu VIP atau penonton yang hanya ingin melihat RSVP tiket. Hanya memerlukan nomor handphone.</p>
              </div>
              <div className="flex items-center gap-4 mt-8">
                <span className="h-[1px] w-12 group-hover:w-24 transition-all duration-700" style={{ backgroundColor: palette.ash }}></span>
                <span className="font-bold tracking-widest text-xs uppercase transition-colors group-hover:text-white" style={{ color: palette.stucco }}>PILIH TAMU &gt;</span>
              </div>
            </div>
          </div>
        </div>
      </div>
    );
  }

  if (regType === 'PARTICIPANT') {
    return (
      <div className="relative z-10 w-full max-w-3xl mx-auto px-4 my-10">
        <div 
          className="p-10 md:p-14 border bg-black/40 backdrop-blur-md relative overflow-hidden transition-all duration-700 ease-[cubic-bezier(0.25,1,0.5,1)]"
          style={{ borderColor: palette.graphite, boxShadow: '0 10px 30px -10px rgba(0,0,0,0.5)' }}
        >
          <div className="absolute top-0 right-0 p-8 opacity-[0.03] pointer-events-none">
            <span className="text-9xl font-black italic" style={{ color: palette.stucco }}>P</span>
          </div>

          <div className="flex items-center gap-4 mb-6 relative z-10">
              <button onClick={() => { setRegType(null); setFormErrors(null); }} className="text-[10px] font-bold tracking-[0.3em] uppercase transition-colors hover:text-white cursor-pointer" style={{ color: palette.ash }}>← BACK</button>
              <span style={{ color: palette.graphite }}>|</span>
              <span className="w-2 h-2 rounded-full animate-pulse" style={{ backgroundColor: palette.stucco, boxShadow: `0 0 10px ${palette.stucco}` }}></span>
              <p className="text-[10px] font-bold tracking-[0.4em] uppercase" style={{ color: palette.ash }}>PESERTA LOMBA / EVENT</p>
          </div>

          <h1 className="text-4xl md:text-5xl font-black mb-6 uppercase tracking-widest relative z-10" style={{ color: palette.stucco }}>
            COMPLETE PROFILE
          </h1>
          <p className="mb-10 text-sm font-medium tracking-wide leading-relaxed relative z-10" style={{ color: palette.ash }}>
            Complete your profile so you can register for Innofashion Show 8 events and competitions.
          </p>

          <form onSubmit={handleSubmitParticipant} className="space-y-8 relative z-10">
            <div className="grid grid-cols-1 md:grid-cols-2 gap-8">
              <DystopianInput 
                label="FULL NAME" 
                placeholder="Your full name" 
                value={name} 
                onChange={setName} 
                error={formErrors?.name}
              />
              <DystopianInput 
                label="EMAIL ADDRESS (LOCKED)" 
                placeholder="Your email" 
                value={email} 
                onChange={() => {}} 
                disabled={true}
              />
            </div>

            {userType === 'INTERNAL' && (
              <div className="grid grid-cols-1 md:grid-cols-2 gap-8">
                <DystopianInput 
                  label="NRP" 
                  placeholder="E.g. c112xxxx" 
                  value={nrp} 
                  onChange={setNrp} 
                  error={formErrors?.nrp}
                  disabled={!!(statusData as any)?.profile_data?.nrp}
                />
                <DystopianInput 
                  label="BATCH / ANGKATAN" 
                  placeholder="E.g. 2024" 
                  value={batch} 
                  onChange={setBatch} 
                  error={formErrors?.batch}
                  disabled={!!(statusData as any)?.profile_data?.batch}
                />
              </div>
            )}
            {userType === 'EXTERNAL' && (
              <DystopianInput label="INSTITUTION / SCHOOL" placeholder="Enter your institution" value={institution} onChange={setInstitution} error={formErrors?.institution} />
            )}

            <DystopianInput label="MAJOR / JURUSAN" placeholder="Enter your major" value={major} onChange={setMajor} error={formErrors?.major} />
            
            <div className="grid grid-cols-1 md:grid-cols-2 gap-8">
                <PhoneInput label="ACTIVE WHATSAPP" value={phone} onChange={setPhone} error={formErrors?.phone} bgClass={palette.obsidian} pClass="p-4" />
                <DystopianInput label="LINE ID (OPTIONAL)" placeholder="Your Line ID" value={line} onChange={setLine} required={false} error={formErrors?.line} />
            </div>

            <div className="pt-4">
              <label className="block text-[10px] font-bold mb-4 uppercase tracking-[0.2em]" style={{ color: palette.greige }}>
                UPLOAD {userType === 'INTERNAL' ? 'KTM (STUDENT ID)' : 'ID CARD'} (JPG/PNG) *
              </label>
              <input 
                type="file" accept=".jpg,.jpeg,.png"
                onChange={handleFileUpload}
                className="w-full text-sm border p-4 cursor-pointer file:mr-6 file:py-3 file:px-6 file:border-0 file:font-bold file:uppercase file:tracking-widest transition-all focus:outline-none focus:border-white/50"
                style={{ 
                  backgroundColor: palette.obsidian, 
                  borderColor: formErrors?.ktm_path || formErrors?.id_card_path ? '#ef4444' : palette.graphite, 
                  color: palette.ash,
                }}
              />
              {formErrors?.ktm_path && <p className="text-red-500 text-[10px] mt-3 font-bold uppercase tracking-[0.2em]">⚠️ {getErrorMsg(formErrors.ktm_path)}</p>}
              {formErrors?.id_card_path && <p className="text-red-500 text-[10px] mt-3 font-bold uppercase tracking-[0.2em]">⚠️ {getErrorMsg(formErrors.id_card_path)}</p>}
            </div>

            <button 
              type="submit" disabled={isLoading || isCompressing}
              className="w-full py-5 font-black text-sm uppercase tracking-[0.2em] transition-all hover:scale-[1.02] disabled:opacity-50 disabled:hover:scale-100 mt-6 cursor-pointer"
              style={{ backgroundColor: palette.stucco, color: palette.onyx, boxShadow: `0 0 15px ${palette.greige}40` }}
            >
              {isCompressing ? 'COMPRESSING FILE...' : isLoading ? 'SYNCING DATA...' : 'SUBMIT & CONTINUE'}
            </button>
          </form>
        </div>
      </div>
    );
  }

  // GUEST FORM
  return (
    <div className="relative z-10 w-full max-w-3xl mx-auto px-4 my-10">
      <div 
        className="p-10 md:p-14 border bg-black/40 backdrop-blur-md relative overflow-hidden transition-all duration-700 ease-[cubic-bezier(0.25,1,0.5,1)]"
        style={{ borderColor: palette.walnut, boxShadow: `0 10px 30px -10px ${palette.walnut}40` }}
      >
        <div className="absolute top-0 right-0 p-8 opacity-[0.03] pointer-events-none">
          <span className="text-9xl font-black italic" style={{ color: palette.stucco }}>G</span>
        </div>
        <div className="absolute top-0 left-0 w-full h-[2px]" style={{ background: `linear-gradient(90deg, ${palette.walnut}, transparent)` }}></div>

        <div className="flex items-center gap-4 mb-6 relative z-10">
            <button onClick={() => { setRegType(null); setFormErrors(null); }} className="text-[10px] font-bold tracking-[0.3em] uppercase transition-colors hover:text-white cursor-pointer" style={{ color: palette.ash }}>← BACK</button>
            <span style={{ color: palette.graphite }}>|</span>
            <span className="w-2 h-2 rounded-full animate-pulse" style={{ backgroundColor: palette.walnut, boxShadow: `0 0 10px ${palette.walnut}` }}></span>
            <p className="text-[10px] font-bold tracking-[0.4em] uppercase" style={{ color: palette.ash }}>TAMU UMUM / UNDANGAN</p>
        </div>

        <h1 className="text-4xl md:text-5xl font-black mb-6 uppercase tracking-widest relative z-10" style={{ color: palette.stucco }}>
          AKSES TAMU
        </h1>
        <p className="mb-10 text-sm font-medium tracking-wide leading-relaxed relative z-10" style={{ color: palette.ash }}>
          Isi nomor WhatsApp Anda untuk konfirmasi RSVP tiket acara.
        </p>

        <form onSubmit={handleSubmitGuest} className="space-y-8 relative z-10">
          <div className="grid grid-cols-1 md:grid-cols-2 gap-8">
            <DystopianInput 
              label="FULL NAME" 
              placeholder="Your full name" 
              value={name} 
              onChange={setName} 
            />
            <DystopianInput 
              label="EMAIL ADDRESS (LOCKED)" 
              placeholder="Your email" 
              value={email} 
              onChange={() => {}} 
              disabled={true}
            />
          </div>

          <div className="grid grid-cols-1 md:grid-cols-1 gap-8">
            <PhoneInput 
              label="ACTIVE WHATSAPP" 
              value={guestPhone} 
              onChange={setGuestPhone} 
              error={formErrors?.phone} 
              bgClass={palette.obsidian} 
              pClass="p-4" 
            />
          </div>

          <button 
            type="submit" disabled={isLoading}
            className="w-full py-5 font-black text-sm uppercase tracking-[0.2em] transition-all hover:scale-[1.02] disabled:opacity-50 disabled:hover:scale-100 mt-6 cursor-pointer"
            style={{ backgroundColor: palette.stucco, color: palette.onyx, boxShadow: `0 0 15px ${palette.greige}40` }}
          >
            {isLoading ? 'SYNCING DATA...' : 'SUBMIT & CONTINUE'}
          </button>
        </form>
      </div>
    </div>
  );
}

function DystopianInput({ label, placeholder, value, onChange, required = true, error, disabled = false }: any) {
  const errorMsg = getErrorMsg(error);
  return (
    <div className="w-full">
      <label className="block text-[10px] font-bold mb-3 uppercase tracking-[0.2em]" style={{ color: palette.greige }}>
        {label} {required && '*'}
      </label>
      <input 
        type="text" 
        required={required} 
        placeholder={placeholder} 
        value={value} 
        onChange={(e) => onChange(e.target.value)} 
        disabled={disabled}
        className="w-full text-sm border p-4 transition-all focus:outline-none focus:border-white/50 bg-transparent font-medium tracking-widest placeholder:text-white/20 disabled:opacity-50 disabled:cursor-not-allowed"
        style={{ 
          backgroundColor: palette.obsidian, 
          borderColor: errorMsg ? '#ef4444' : palette.graphite, 
          color: palette.stucco 
        }}
      />
      {errorMsg && <p className="text-red-500 text-[10px] mt-3 font-bold tracking-[0.2em] uppercase">⚠️ {errorMsg}</p>}
    </div>
  );
}
