"use client";

import React, { useEffect, useState } from 'react';
import { Menu, X } from 'lucide-react';
import Link from 'next/link';
import { useRouter, usePathname } from 'next/navigation';
import { useSession, signOut } from 'next-auth/react';
import { NavLink } from '../ui/NavLink';
import { ShimmerCard } from '../ui/ShimmerCard';

interface NavbarProps {
  isVisible: boolean;
}

const Navbar: React.FC<NavbarProps> = ({ isVisible }) => {
  const [isOpen, setIsOpen] = useState(false);
  const router = useRouter();
  const pathname = usePathname();
  const { data: session, status } = useSession();

  const [showNav, setShowNav] = useState(true);
  const [lastScrollY, setLastScrollY] = useState(0);

  const navLinks = [
    { id: 'about', label: 'ABOUT US' },
    { id: 'competitions', label: 'COMPETITIONS' },
    { id: 'timeline', label: 'TIMELINE' },
    { id: 'contact', label: 'CONTACT US' },
  ];

  useEffect(() => {
    const controlNavbar = () => {
      if (typeof window !== 'undefined') {
        if (isOpen) return;

        if (window.scrollY > lastScrollY && window.scrollY > 80) {
          setShowNav(false);
        } else {
          setShowNav(true);
        }

        setLastScrollY(window.scrollY);
      }
    };

    window.addEventListener('scroll', controlNavbar);

    return () => {
      window.removeEventListener('scroll', controlNavbar);
    };
  }, [lastScrollY, isOpen]);

  const handleScroll = (id: string) => {
    setIsOpen(false);
    if (pathname !== '/') {
      router.push(`/#${id}`);
    } else {
      const target = document.getElementById(id);
      if (target) target.scrollIntoView({ behavior: 'smooth' });
    }
  };

  const handleLogout = async () => {
    setIsOpen(false);
    await signOut({ callbackUrl: '/' });
  };

  const shouldShowNavbar = isVisible && (showNav || isOpen);

  return (
    <>
      {/* DESKTOP NAVBAR */}
      <div className={`fixed top-0 left-0 w-full z-50 transition-all duration-1000 ease-in-out 
        ${shouldShowNavbar ? 'opacity-100 translate-y-0' : 'opacity-0 -translate-y-full pointer-events-none'}`}
      >
        <div className="w-full flex justify-center py-4 lg:py-6 px-4 bg-transparent">
          <nav className="relative w-full max-w-[1500px] h-16 lg:h-22 flex items-center px-4 lg:px-8">
            
            <div className="absolute inset-0 bg-black border border-white/10 rounded-full z-0 shadow-2xl" />

            <div className="relative z-10 w-full h-full flex items-center justify-between">
              {/* LOGO */}
              <div className="flex justify-start items-center ml-2 lg:ml-6">
                <Link href="/">
                  <img src="/photo/logo.png" alt="LOGO" className="h-7 md:h-12 w-auto object-contain cursor-pointer" />
                </Link>
              </div>

              {/* NAV LINKS — underline hover */}
              <div className="hidden lg:flex items-center space-x-4 xl:space-x-6">
                {navLinks.map((link) => (
                  <NavLink key={link.id} label={link.label} onClick={() => handleScroll(link.id)} />
                ))}
              </div>

              {/* CTA BUTTONS — ShimmerCard (desktop only) */}
              <div className="hidden lg:flex items-center space-x-3 mr-4">
                {status === 'authenticated' ? (
                  <div className="flex items-center gap-3">
                    {pathname !== '/dashboard' && (
                      <ShimmerCard href="/dashboard">DASHBOARD</ShimmerCard>
                    )}
                    <div className="relative group ml-2 flex items-center gap-2 cursor-pointer">
                      <div className="flex items-center justify-center w-10 h-10 rounded-full border transition-all duration-300 group-hover:scale-105" style={{ borderColor: '#B7AC9B', backgroundColor: '#1C1C1B', boxShadow: '0 0 10px rgba(183,172,155,0.2)' }}>
                        <span className="text-[16px] font-black text-[#B7AC9B] uppercase">
                          {session?.user?.name ? session.user.name.charAt(0) : 'U'}
                        </span>
                      </div>
                      <span className="text-[#B7AC9B] text-xs transition-transform duration-300 group-hover:rotate-180">
                        ▼
                      </span>
                      
                      <div className="absolute right-0 top-full mt-3 w-48 py-2 bg-[#1C1C1B] border border-[#494947] opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all flex flex-col shadow-2xl z-50">
                        <Link href="/dashboard/profile" className="px-4 py-3 text-[10px] font-bold tracking-widest uppercase hover:bg-white/10 flex items-center gap-3 transition-colors text-white">
                          PROFILE
                        </Link>
                        <button onClick={handleLogout} className="px-4 py-3 text-[10px] font-bold tracking-widest uppercase hover:bg-white/10 text-red-400 flex items-center gap-3 text-left w-full transition-colors cursor-pointer">
                          LOGOUT
                        </button>
                      </div>
                    </div>
                  </div>
                ) : (
                  <>
                    <ShimmerCard href="/login">REGISTER</ShimmerCard>
                    <ShimmerCard href="/login">SIGN IN</ShimmerCard>
                  </>
                )}
              </div>

              <button
                className="lg:hidden text-white mr-4 z-50 relative"
                onClick={() => setIsOpen(!isOpen)}
              >
                {isOpen ? <X size={28} /> : <Menu size={28} />}
              </button>
            </div>
          </nav>
        </div>
      </div>

      {/* MOBILE NAVBAR — style lama */}
      <div className={`fixed inset-0 bg-black z-[40] flex flex-col items-center justify-center transition-all duration-500 lg:hidden
        ${isOpen ? 'opacity-100 translate-x-0' : 'opacity-0 translate-x-full pointer-events-none'}`}
      >
        <div className="flex flex-col items-center space-y-6 w-full">
          {navLinks.map((link) => (
            <button
              key={link.id}
              onClick={() => handleScroll(link.id)}
              className="text-white font-black italic text-2xl tracking-tighter uppercase"
            >
              {link.label}
            </button>
          ))}

          <div className="flex flex-col space-y-4 pt-6 w-full px-12">
            {status === 'authenticated' ? (
              <>
                <button
                  onClick={handleLogout}
                  className="cursor-pointer text-red-400 text-center font-black italic text-xl border border-red-400/20 px-8 py-3 rounded-full transition-colors hover:bg-red-400/10"
                >
                  LOGOUT
                </button>
              </>
            ) : (
              <>
                <Link
                  href="/login"
                  onClick={() => setIsOpen(false)}
                  className="text-black bg-white text-center font-black italic text-xl border border-white/20 px-8 py-3 rounded-full"
                >
                  REGISTER
                </Link>
                <Link
                  href="/login"
                  onClick={() => setIsOpen(false)}
                  className="text-white text-center font-black italic text-xl border border-white/20 px-8 py-3 rounded-full"
                >
                  SIGN IN
                </Link>
              </>
            )}
          </div>
        </div>
      </div>
    </>
  );
};

export default Navbar;