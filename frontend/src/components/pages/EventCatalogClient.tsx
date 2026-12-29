"use client";

import { useState } from "react";
import { useRouter } from "next/navigation";
import { useQuery } from "@tanstack/react-query";
import { eventClientService } from "@/services/client/event.client";
import { useSession } from "next-auth/react";
import palette from "@/config/palette";
import Navbar from "../opening/navbar";

export default function EventCatalogPage() {
  const router = useRouter();
  const [expandedId, setExpandedId] = useState<string | null>(null);

  const { data: session } = useSession();
  const userType = session?.user?.userType;
  const isGuest = userType === 'GUEST';

  const { data: rawEvents, isLoading } = useQuery({
    queryKey: ["events"],
    queryFn: eventClientService.getEvents,
  });

  const events = (() => {
    if (!rawEvents) return [];
    if (isGuest) {
      return rawEvents.filter((evt: any) => evt.category === 'FASHION_SHOW');
    }
    // Sort so FASHION_SHOW is always at the top
    return [...rawEvents].sort((a: any, b: any) => {
      if (a.category === 'FASHION_SHOW' && b.category !== 'FASHION_SHOW') return -1;
      if (a.category !== 'FASHION_SHOW' && b.category === 'FASHION_SHOW') return 1;
      return 0;
    });
  })();

  if (isLoading) {
    return (
      <div
        className="min-h-[60vh] flex items-center justify-center font-bold tracking-[0.3em] uppercase animate-pulse"
        style={{ color: palette.ash }}
      >
        ESTABLISHING CONNECTION...
      </div>
    );
  }

  return (
    <div 
      className="relative py-12 min-h-screen"
      onClick={() => {
        // Tutup expanded card kalau klik di luar card
        if (expandedId) setExpandedId(null);
      }}
    >
      <div className="relative z-10 max-w-6xl mx-auto px-4 pt-8">
        <div className="mb-6 font-bold text-[10px] tracking-[0.3em] uppercase flex items-center gap-2 text-gray-500">
          <span className="cursor-pointer hover:text-white transition-colors" onClick={() => router.push('/dashboard')}>DASHBOARD</span>
          <span className="opacity-50">/</span>
          <span className="text-[#B7AC9B]">EVENTS</span>
        </div>

        <div className="mb-16">
          <h1
            className="text-4xl md:text-6xl font-black mb-6 uppercase tracking-widest"
            style={{ color: palette.stucco }}
          >
            EVENTS
          </h1>
          <p
            className="text-lg font-medium tracking-widest max-w-2xl leading-relaxed uppercase"
            style={{ color: palette.ash }}
          >
            Join various exciting events, inspiring workshops, and spectacular
            exhibitions.
          </p>
        </div>

        {/* KALAU DATABASENYA KOSONG */}
        {!events || events.length === 0 ? (
          <div
            className="p-12 border text-center"
            style={{
              backgroundColor: palette.onyx,
              borderColor: palette.graphite,
            }}
          >
            <p
              className="font-bold tracking-[0.3em] uppercase"
              style={{ color: palette.ash }}
            >
              No events are available yet.
            </p>
          </div>
        ) : (
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
            {events.map((evt: any, idx: number) => {
              // LOGIKA OTOMATIS BERDASARKAN DATA ASLI LARAVEL
              const titleLower = evt.title.toLowerCase();
              const isPaid = Number(evt.price || 0) > 0;
              let badgeText = isPaid
                ? "RESTRICTED WORKSHOP"
                : "OPEN FREQUENCY (FREE)";
              let dotColor = isPaid ? palette.walnut : palette.ash;

              const isFashionShow = evt.category === 'FASHION_SHOW';

              if (titleLower.includes("show") || isFashionShow) {
                badgeText = "EXCLUSIVE EXHIBITION";
                dotColor = palette.stucco;
              }

              const isOthersExpanded =
                expandedId !== null && expandedId !== evt.slug;
              const isThisExpanded = expandedId === evt.slug;
              
              if (isFashionShow) {
                return (
                  <div
                    key={evt.id}
                    className={`group relative border p-8 transition-all duration-700 ease-[cubic-bezier(0.25,1,0.5,1)] lg:col-span-3 md:col-span-2
                      ${isOthersExpanded ? "opacity-30 scale-[0.97] blur-[2px] grayscale pointer-events-none" : "hover:-translate-y-2"}`}
                    style={{
                      backgroundColor: palette.onyx,
                      borderColor: palette.graphite,
                      boxShadow: isOthersExpanded
                        ? "none"
                        : "0 10px 30px -10px rgba(0,0,0,0.5)",
                    }}
                    onClick={(e) => e.stopPropagation()}
                    onMouseEnter={(e) => {
                      if (!isOthersExpanded)
                        e.currentTarget.style.boxShadow = `0 20px 40px -15px ${palette.walnut}60`;
                    }}
                    onMouseLeave={(e) => {
                      if (!isOthersExpanded)
                        e.currentTarget.style.boxShadow = "0 10px 30px -10px rgba(0,0,0,0.5)";
                    }}
                  >
                    <div className="flex justify-between items-center mb-8">
                      <div
                        className="flex items-center gap-3 border px-4 py-2"
                        style={{
                          borderColor: palette.graphite,
                          backgroundColor: palette.obsidian,
                        }}
                      >
                        <span
                          className="w-2 h-2 rounded-full animate-pulse"
                          style={{
                            backgroundColor: dotColor,
                            boxShadow: `0 0 10px ${dotColor}`,
                          }}
                        ></span>
                        <span
                          className="text-[9px] font-bold uppercase tracking-[0.2em]"
                          style={{ color: palette.stucco }}
                        >
                          {badgeText}
                        </span>
                      </div>
                      <span
                        className="text-sm font-black tracking-widest"
                        style={{ color: palette.ash }}
                      >
                        0{idx + 1}
                      </span>
                    </div>

                    <div className="lg:flex lg:gap-12">
                      <div className="lg:w-7/12 flex flex-col justify-between">
                        <div>
                          <h2
                            className="text-4xl lg:text-5xl font-black uppercase tracking-widest mb-6 leading-tight"
                            style={{ color: palette.stucco }}
                          >
                            {evt.title}
                          </h2>
                        </div>
                        
                        <div className="flex-grow flex flex-col justify-end mt-4">
                          {expandedId === evt.slug ? (
                            <div className="animate-in fade-in slide-in-from-bottom-4 duration-500 ease-[cubic-bezier(0.25,1,0.5,1)]">
                              <p
                                className="leading-relaxed mb-8 text-base"
                                style={{ color: palette.ash }}
                              >
                                {evt.description ||
                                  "Information classified. Join the event to decrypt the full experience."}
                              </p>

                              <button
                                onClick={() => router.push(`/dashboard/event/${evt.slug}`)}
                                disabled={!evt.is_registration_open}
                                className={`w-full py-5 font-black uppercase tracking-[0.2em] transition-all duration-300 text-sm ${evt.is_registration_open ? 'cursor-pointer hover:scale-[1.03]' : 'cursor-not-allowed opacity-50'}`}
                                style={{
                                  backgroundColor: palette.stucco,
                                  color: palette.onyx,
                                  boxShadow: evt.is_registration_open ? `0 0 15px ${palette.greige}40` : 'none',
                                }}
                              >
                                {evt.is_registration_open ? 'OBTAIN PASS' : 'REGISTRATION CLOSED'}
                              </button>

                              <button
                                onClick={() => setExpandedId(null)}
                                className="block w-full cursor-pointer text-center mt-6 font-bold uppercase tracking-widest text-[10px] transition-colors hover:text-white"
                                style={{ color: palette.gravel }}
                              >
                                Close details
                              </button>
                            </div>
                          ) : (
                            <button
                              onClick={() => setExpandedId(evt.slug)}
                              className="py-5 cursor-pointer font-bold uppercase tracking-[0.2em] text-xs border transition-all duration-300 w-full"
                              style={{
                                color: palette.greige,
                                borderColor: palette.graphite,
                                backgroundColor: "transparent",
                              }}
                              onMouseEnter={(e) => {
                                e.currentTarget.style.backgroundColor = palette.greige;
                                e.currentTarget.style.color = palette.onyx;
                              }}
                              onMouseLeave={(e) => {
                                e.currentTarget.style.backgroundColor = "transparent";
                                e.currentTarget.style.color = palette.greige;
                              }}
                            >
                              View Details
                            </button>
                          )}
                        </div>
                      </div>

                      <div className="lg:w-5/12 mt-8 lg:mt-0 lg:border-l lg:pl-12 lg:flex lg:flex-col lg:justify-center">
                        <div className="grid grid-cols-1 gap-6">
                          <div>
                            <p className="text-[9px] tracking-[0.2em] mb-2 uppercase flex items-center gap-2" style={{ color: palette.ash }}>
                              <svg xmlns="http://www.w3.org/2000/svg" className="w-4 h-4" viewBox="0 0 24 24" strokeWidth="1.5" stroke="currentColor" fill="none" strokeLinecap="round" strokeLinejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><circle cx="12" cy="12" r="9" /><polyline points="12 7 12 12 15 15" /></svg>
                              START TIME
                            </p>
                            <p className="text-lg font-bold tracking-widest mt-1 uppercase" style={{ color: palette.stucco }}>
                              {evt.start_time_human || "TBA"}
                            </p>
                          </div>
                          <div>
                            <p className="text-[9px] tracking-[0.2em] mb-2 uppercase flex items-center gap-2" style={{ color: palette.ash }}>
                              <svg xmlns="http://www.w3.org/2000/svg" className="w-4 h-4" viewBox="0 0 24 24" strokeWidth="1.5" stroke="currentColor" fill="none" strokeLinecap="round" strokeLinejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><rect x="3" y="5" width="18" height="14" rx="3" /><line x1="3" y1="10" x2="21" y2="10" /><line x1="7" y1="15" x2="7.01" y2="15" /><line x1="11" y1="15" x2="13" y2="15" /></svg>
                              CLEARANCE FEE
                            </p>
                            <p className="text-2xl font-black tracking-widest mt-1" style={{ color: isPaid ? palette.stucco : palette.greige }}>
                              {isPaid ? `Rp ${Number(evt.price).toLocaleString("id-ID")}` : "NO CHARGE"}
                            </p>
                          </div>
                          <div>
                            <p className="text-[9px] tracking-[0.2em] mb-2 uppercase flex items-center gap-2" style={{ color: palette.ash }}>
                              <svg xmlns="http://www.w3.org/2000/svg" className="w-4 h-4" viewBox="0 0 24 24" strokeWidth="1.5" stroke="currentColor" fill="none" strokeLinecap="round" strokeLinejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M9 5h-2a2 2 0 0 0 -2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2 -2v-12a2 2 0 0 0 -2 -2h-2" /><rect x="9" y="3" width="6" height="4" rx="2" /><path d="M9 14l2 2l4 -4" /></svg>
                              AVAILABLE SLOTS
                            </p>
                            <p className="text-xl font-bold tracking-widest mt-1 uppercase" style={{ color: (evt.quota_left === null || evt.quota_left === undefined || evt.quota_left > 0) ? palette.stucco : palette.ash }}>
                              {evt.quota_left !== null && evt.quota_left !== undefined ? `${evt.quota_left} SLOTS LEFT` : "UNLIMITED"}
                            </p>
                          </div>
                        </div>
                      </div>
                    </div>
                  </div>
                );
              }

              // NORMAL EVENT CARD
              return (
                <div
                  key={evt.id}
                  className={`group relative border p-8 flex flex-col transition-all duration-700 ease-[cubic-bezier(0.25,1,0.5,1)] 
                    ${isOthersExpanded ? "opacity-30 scale-[0.97] blur-[2px] grayscale pointer-events-none" : "hover:-translate-y-2"}`}
                  style={{
                    backgroundColor: palette.onyx,
                    borderColor: palette.graphite,
                    boxShadow: isOthersExpanded
                      ? "none"
                      : "0 10px 30px -10px rgba(0,0,0,0.5)",
                  }}
                  onClick={(e) => e.stopPropagation()}
                  onMouseEnter={(e) => {
                    if (!isOthersExpanded)
                      e.currentTarget.style.boxShadow = `0 20px 40px -15px ${palette.walnut}60`;
                  }}
                  onMouseLeave={(e) => {
                    if (!isOthersExpanded)
                      e.currentTarget.style.boxShadow = "0 10px 30px -10px rgba(0,0,0,0.5)";
                  }}
                >
                  <div className="flex justify-between items-center mb-8">
                    <div
                      className="flex items-center gap-3 border px-4 py-2"
                      style={{
                        borderColor: palette.graphite,
                        backgroundColor: palette.obsidian,
                      }}
                    >
                      <span
                        className="w-2 h-2 rounded-full animate-pulse"
                        style={{
                          backgroundColor: dotColor,
                          boxShadow: `0 0 10px ${dotColor}`,
                        }}
                      ></span>
                      <span
                        className="text-[9px] font-bold uppercase tracking-[0.2em]"
                        style={{ color: palette.stucco }}
                      >
                        {badgeText}
                      </span>
                    </div>
                    <span
                      className="text-sm font-black tracking-widest"
                      style={{ color: palette.ash }}
                    >
                      0{idx + 1}
                    </span>
                  </div>

                  <h2
                    className="text-2xl font-black uppercase tracking-widest mb-6 leading-tight"
                    style={{ color: palette.stucco }}
                  >
                    {evt.title}
                  </h2>

                  <div className="mb-8 grid grid-cols-2 gap-4">
                    <div className="col-span-2 mb-2">
                      <p className="text-[9px] tracking-[0.2em] mb-2 uppercase" style={{ color: palette.ash }}>
                        START TIME
                      </p>
                      <p className="text-sm font-bold tracking-widest mt-1 uppercase" style={{ color: palette.stucco }}>
                        {evt.start_time_human || "TBA"}
                      </p>
                    </div>
                    <div>
                      <p className="text-[9px] tracking-[0.2em] mb-2 uppercase" style={{ color: palette.ash }}>
                        CLEARANCE FEE
                      </p>
                      <p className="text-lg font-black tracking-widest" style={{ color: isPaid ? palette.stucco : palette.greige }}>
                        {isPaid ? `Rp ${Number(evt.price).toLocaleString("id-ID")}` : "NO CHARGE"}
                      </p>
                    </div>
                    <div>
                      <p className="text-[9px] tracking-[0.2em] mb-2 uppercase" style={{ color: palette.ash }}>
                        AVAILABLE SLOTS
                      </p>
                      <p className="text-sm font-bold tracking-widest mt-1 uppercase" style={{ color: (evt.quota_left === null || evt.quota_left === undefined || evt.quota_left > 0) ? palette.stucco : palette.ash }}>
                        {evt.quota_left !== null && evt.quota_left !== undefined ? `${evt.quota_left} SLOTS LEFT` : "UNLIMITED"}
                      </p>
                    </div>
                  </div>

                  <div className="flex-grow flex flex-col justify-end">
                    {expandedId === evt.slug ? (
                      <div className="animate-in fade-in slide-in-from-bottom-4 duration-500 ease-[cubic-bezier(0.25,1,0.5,1)]">
                        <p
                          className="text-sm leading-relaxed mb-8"
                          style={{ color: palette.ash }}
                        >
                          {evt.description || "Information classified. Join the event to decrypt the full experience."}
                        </p>

                        <button
                          onClick={() => router.push(`/dashboard/event/${evt.slug}`)}
                          disabled={!evt.is_registration_open}
                          className={`w-full py-5 font-black uppercase tracking-[0.2em] transition-all duration-300 text-sm ${evt.is_registration_open ? 'cursor-pointer hover:scale-[1.03]' : 'cursor-not-allowed opacity-50'}`}
                          style={{
                            backgroundColor: palette.stucco,
                            color: palette.onyx,
                            boxShadow: evt.is_registration_open ? `0 0 15px ${palette.greige}40` : 'none',
                          }}
                        >
                          {evt.is_registration_open ? 'OBTAIN PASS' : 'REGISTRATION CLOSED'}
                        </button>

                        <button
                          onClick={() => setExpandedId(null)}
                          className="block w-full cursor-pointer text-center mt-6 font-bold uppercase tracking-widest text-[10px] transition-colors hover:text-white"
                          style={{ color: palette.gravel }}
                        >
                          Close details
                        </button>
                      </div>
                    ) : (
                      <button
                        onClick={() => setExpandedId(evt.slug)}
                        className="w-full py-5 cursor-pointer font-bold uppercase tracking-[0.2em] text-xs border transition-all duration-300"
                        style={{
                          color: palette.greige,
                          borderColor: palette.graphite,
                          backgroundColor: "transparent",
                        }}
                        onMouseEnter={(e) => {
                          e.currentTarget.style.backgroundColor = palette.greige;
                          e.currentTarget.style.color = palette.onyx;
                        }}
                        onMouseLeave={(e) => {
                          e.currentTarget.style.backgroundColor = "transparent";
                          e.currentTarget.style.color = palette.greige;
                        }}
                      >
                        View Details
                      </button>
                    )}
                  </div>
                </div>
              );
            })}
          </div>
        )}
      </div>
    </div>
  );
}
