"use client";

import React, { useState } from 'react';
import Navbar from '@/components/opening/navbar';
import { useRouter } from 'next/navigation';
import UserQrScanner from '@/components/user/attendance/UserQrScanner';

export default function DashboardNavigation() {
  const router = useRouter();
  const [showQrScanner, setShowQrScanner] = useState(false);
  const [isQrClosing, setIsQrClosing] = useState(false);
  const palette = {
    stucco: "#B7AC9B",
    obsidian: "#1C1C1B",
    graphite: "#494947",
    onyx: "#3A3A39",
  };

  const handleCloseQrScanner = () => {
    setIsQrClosing(true);
    setTimeout(() => {
      setShowQrScanner(false);
      setIsQrClosing(false);
    }, 200);
  };

  return (
    <>
      <Navbar isVisible={true} />

      {/* MOBILE BOTTOM NAVIGATION */}
      <div className="lg:hidden fixed bottom-0 left-0 w-full z-[45] pb-safe" style={{ backgroundColor: 'rgba(10,10,10,0.85)', backdropFilter: 'blur(12px)', borderTop: `1px solid ${palette.graphite}` }}>
        <div className="flex justify-around items-center h-16 px-4">
          <button onClick={() => router.push("/dashboard")} className="flex flex-col items-center justify-center w-16 gap-1 opacity-70 hover:opacity-100 transition-opacity text-white">
            <svg xmlns="http://www.w3.org/2000/svg" className="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
            </svg>
            <span className="text-[8px] font-bold tracking-widest uppercase">Home</span>
          </button>
          
          <div className="relative -top-5">
            <button 
              onClick={() => setShowQrScanner(true)}
              className="flex items-center justify-center w-14 h-14 rounded-full border-4 cursor-pointer hover:scale-105 transition-transform"
              style={{ backgroundColor: palette.stucco, borderColor: palette.obsidian, color: palette.obsidian, boxShadow: `0 4px 20px rgba(255,255,255,0.2)` }}
            >
              <svg xmlns="http://www.w3.org/2000/svg" className="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm14 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z" />
              </svg>
            </button>
          </div>

          <button onClick={() => router.push("/dashboard/profile")} className="flex flex-col items-center justify-center w-16 gap-1 opacity-70 hover:opacity-100 transition-opacity text-white">
            <svg xmlns="http://www.w3.org/2000/svg" className="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
            </svg>
            <span className="text-[8px] font-bold tracking-widest uppercase">Profile</span>
          </button>
        </div>
      </div>

      {/* DESKTOP FLOATING ACTION BUTTON (SCAN QR) */}
      <div className="hidden lg:block fixed bottom-8 right-8 z-[45]">
        <button
          onClick={() => setShowQrScanner(true)}
          className="group flex items-center w-16 h-16 hover:w-48 bg-[#B7AC9B] text-[#1C1C1B] rounded-full shadow-[0_4px_30px_rgba(183,172,155,0.3)] hover:shadow-[0_4px_40px_rgba(183,172,155,0.5)] transition-all duration-500 overflow-hidden cursor-pointer"
        >
          <div className="flex-shrink-0 flex items-center justify-center w-16 h-16">
            <svg xmlns="http://www.w3.org/2000/svg" className="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm14 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z" />
            </svg>
          </div>
          <span className="text-[12px] font-black tracking-widest uppercase whitespace-nowrap opacity-0 group-hover:opacity-100 transition-opacity duration-300 pr-6">
            SCAN QR
          </span>
        </button>
      </div>

      {showQrScanner && (
        <div 
          className={`fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4 bg-black/80 backdrop-blur-sm transition-opacity duration-200 ${isQrClosing ? 'opacity-0' : 'opacity-100'}`}
          onClick={handleCloseQrScanner}
        >
          <div 
            className={`relative w-full max-w-lg transition-all duration-200 ${isQrClosing ? 'scale-95 opacity-0' : 'scale-100 opacity-100'}`}
            onClick={(e) => e.stopPropagation()}
          >
            <button
              onClick={handleCloseQrScanner}
              className="absolute -top-2 -right-2 z-10 w-8 h-8 flex items-center justify-center bg-[#1C1C1B] border-2 border-[#494947] text-white font-black text-lg hover:bg-red-600 hover:border-red-600 transition-all cursor-pointer"
            >
              ×
            </button>
            <UserQrScanner />
          </div>
        </div>
      )}
    </>
  );
}
