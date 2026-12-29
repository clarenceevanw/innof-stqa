"use client";

import React, { useState, useEffect } from "react";
import { useRouter, useSearchParams } from "next/navigation";
import { AttendanceLogItem, AttendanceLogResponse } from "@/types/attendance";
import { UniversalTable, Column } from "@/components/admin/UniversalTable";
import { UniversalPagination } from "@/components/admin/UniversalPagination";
import Link from "next/link";
import { eventClientService } from "@/services/client/event.client";

interface AttendanceLogClientProps {
  initialData: AttendanceLogResponse;
}

const TicketCodeCell = ({ code }: { code: string }) => {
  const [isExpanded, setIsExpanded] = useState(false);
  const isLong = code.length > 12;

  return (
    <div className="flex items-center gap-2">
      <span className="font-mono font-bold text-xs bg-white border-[2px] border-[#1c1c1b] px-2.5 py-1 shadow-[2px_2px_0px_#1c1c1b] whitespace-nowrap transition-all">
        {isLong && !isExpanded ? `${code.substring(0, 8)}...` : code}
      </span>
      {isLong && (
        <button
          onClick={() => setIsExpanded(!isExpanded)}
          className="text-[#1c1c1b] hover:text-[#6A5D52] hover:scale-110 transition-transform focus:outline-none"
          title={isExpanded ? "Sembunyikan" : "Lihat Full ID"}
        >
          {isExpanded ? (
            <svg xmlns="http://www.w3.org/2000/svg" className="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
              <path d="M10.585 10.587a2 2 0 0 0 2.829 2.828" />
              <path d="M16.681 16.673a8.717 8.717 0 0 1 -4.681 1.327c-3.6 0 -6.6 -2 -9 -6c1.272 -2.12 2.712 -3.678 4.32 -4.674m2.86 -1.146a9.055 9.055 0 0 1 1.82 -.18c3.6 0 6.6 2 9 6c-.666 1.11 -1.379 2.067 -2.138 2.87" />
              <path d="M3 3l18 18" />
            </svg>
          ) : (
            <svg xmlns="http://www.w3.org/2000/svg" className="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
              <path d="M10 12a2 2 0 1 0 4 0a2 2 0 0 0 -4 0" />
              <path d="M21 12c-2.4 4 -5.4 6 -9 6c-3.6 0 -6.6 -2 -9 -6c2.4 -4 5.4 -6 9 -6c3.6 0 6.6 2 9 6" />
            </svg>
          )}
        </button>
      )}
    </div>
  );
};

export default function AttendanceLogClient({ initialData }: AttendanceLogClientProps) {
  const router = useRouter();
  const searchParams = useSearchParams();

  const [searchQuery, setSearchQuery] = useState(searchParams?.get("search") || "");
  const [filterUserType, setFilterUserType] = useState<string>(searchParams?.get("user_type") || "ALL");
  const [filterTicketCategory, setFilterTicketCategory] = useState<string>(searchParams?.get("ticket_category") || "ALL");
  const [filterEventId, setFilterEventId] = useState<string>(searchParams?.get("event_id") || "");
  
  const [events, setEvents] = useState<{id: string, title: string}[]>([]);
  const [showFilterModal, setShowFilterModal] = useState(false);

  useEffect(() => {
    const fetchEvents = async () => {
      try {
        const evts = await eventClientService.getEvents();
        setEvents(evts.map(e => ({ id: String(e.id), title: e.title })));
      } catch (err) {
        console.error("Failed to fetch events", err);
      }
    };
    fetchEvents();
  }, []);

  const { data: logs, meta, stats } = initialData;

  const applyFilters = (search?: string, type?: string, category?: string, eventId?: string) => {
    const params = new URLSearchParams();
    params.set("page", "1");

    const finalSearch = search !== undefined ? search : searchQuery;
    const finalType = type !== undefined ? type : filterUserType;
    const finalCategory = category !== undefined ? category : filterTicketCategory;
    const finalEventId = eventId !== undefined ? eventId : filterEventId;

    if (finalSearch) params.set("search", finalSearch);
    if (finalType && finalType !== "ALL") params.set("user_type", finalType);
    if (finalCategory && finalCategory !== "ALL") params.set("ticket_category", finalCategory);
    if (finalEventId) params.set("event_id", finalEventId);

    router.push(`?${params.toString()}`);
  };

  const handleSearchSubmit = (e?: React.FormEvent) => {
    if (e) e.preventDefault();
    applyFilters();
  };

  const handleClearSearch = () => {
    setSearchQuery("");
    applyFilters("");
  };

  const handlePageChange = (page: number) => {
    const params = new URLSearchParams();
    params.set("page", String(page));
    if (searchQuery) params.set("search", searchQuery);
    if (filterUserType && filterUserType !== "ALL") params.set("user_type", filterUserType);
    if (filterTicketCategory && filterTicketCategory !== "ALL") params.set("ticket_category", filterTicketCategory);
    if (filterEventId) params.set("event_id", filterEventId);
    router.push(`?${params.toString()}`);
  };

  const columns: Column<AttendanceLogItem>[] = [
    {
      header: "NO",
      key: "id",
      render: (_, index) => (
        <span className="font-black text-lg">
          {(meta.current_page - 1) * meta.per_page + (index + 1)}
        </span>
      ),
    },
    {
      header: "TANGGAL SCAN",
      key: "scan_date",
      render: (item) => (
        <span className="font-bold uppercase text-sm whitespace-nowrap">
          {item.scan_date}
        </span>
      ),
    },
    {
      header: "WAKTU SCAN",
      key: "scan_time",
      render: (item) => (
        <span className="font-black font-mono text-xs uppercase px-2.5 py-1 border-[2px] border-[#1c1c1b] bg-green-400 text-[#1c1c1b] shadow-[2px_2px_0px_#1c1c1b] whitespace-nowrap">
          {item.scan_time} WIB
        </span>
      ),
    },
    {
      header: "KODE TIKET",
      key: "ticket_code",
      render: (item) => <TicketCodeCell code={item.ticket_code} />,
    },
    {
      header: "NAMA USER / GUEST",
      key: "user_name",
      render: (item) => (
        <div>
          <span className="font-bold uppercase text-base block">{item.user_name}</span>
          {item.email && (
            <span className="text-xs font-medium text-[#484847] block">{item.email}</span>
          )}
        </div>
      ),
    },
    {
      header: "TICKET CATEGORY",
      key: "ticket_category",
      render: (item) => (
        <span
          className={`px-3 py-1.5 border-[3px] border-[#1c1c1b] font-bold text-xs uppercase shadow-[3px_3px_0px_#1c1c1b] tracking-wider whitespace-nowrap ${
            item.ticket_category === "dft22"
              ? "bg-yellow-400 text-[#1c1c1b]"
              : item.ticket_category === "competition_participant"
              ? "bg-blue-400 text-white"
              : "bg-[#E2E2DE] text-[#1c1c1b]"
          }`}
        >
          {item.ticket_category === 'dft22' ? 'DFT22' : item.ticket_category === 'competition_participant' ? 'PARTICIPANT' : 'GUEST'}
        </span>
      ),
    },
    {
      header: "TYPE",
      key: "user_type",
      render: (item) => (
        <span
          className={`px-3 py-1.5 border-[3px] border-[#1c1c1b] font-bold text-xs uppercase shadow-[3px_3px_0px_#1c1c1b] tracking-wider whitespace-nowrap ${
            item.user_type === "INTERNAL"
              ? "bg-[#1c1c1b] text-white"
              : item.user_type === "EXTERNAL"
              ? "bg-[#6A5D52] text-white"
              : "bg-yellow-300 text-[#1c1c1b]"
          }`}
        >
          {item.user_type}
        </span>
      ),
    },
    {
      header: "INSTITUSI",
      key: "institution",
      render: (item) => (
        <span className="text-sm font-bold block max-w-[180px] truncate">
          {item.institution || "-"}
        </span>
      ),
    },
    {
      header: "EVENT",
      key: "event_title",
      render: (item) => (
        <span className="text-sm font-bold block max-w-[200px] leading-snug">
          {item.event_title}
        </span>
      ),
    },
  ];

  const hasActiveFilter = !!searchQuery || filterUserType !== "ALL" || filterTicketCategory !== "ALL" || !!filterEventId;

  useEffect(() => {
    const handleEsc = (e: KeyboardEvent) => {
      if (e.key === 'Escape' && showFilterModal) {
        setShowFilterModal(false);
      }
    };
    window.addEventListener('keydown', handleEsc);
    return () => window.removeEventListener('keydown', handleEsc);
  }, [showFilterModal]);

  return (
    <div className="relative">
      {/* HEADER BRUTALIST */}
      <div className="mb-8 flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b-4 border-[#1c1c1b] pb-2">
        <div>
          <h1 className="text-3xl md:text-4xl font-black font-creato-title uppercase tracking-tight text-[#1C1C1B]">
            Attendance Log
          </h1>
          <p className="mt-2 text-sm font-bold text-[#6A5D52] uppercase tracking-wider">
            Riwayat Scan QR Presensi / Real-Time Check-In History
          </p>
        </div>
        <div>
          <Link
            href="/admin/scan-attendance"
            className="px-4 py-2.5 border-[3px] border-[#1c1c1b] bg-[#1c1c1b] text-white font-black text-xs uppercase hover:bg-[#6A5D52] hover:border-[#6A5D52] transition-all shadow-[4px_4px_0px_#1c1c1b] active:shadow-none active:translate-x-1 active:translate-y-1 inline-block tracking-wider"
          >
            + QR SCANNER
          </Link>
        </div>
      </div>

      {/* QUICK STATS DASHBOARD */}
      <div className="grid grid-cols-1 lg:grid-cols-7 gap-4 mb-6">
        
        {/* BIG TOTAL BLOCK */}
        <div className="lg:col-span-1 p-4 bg-[#1c1c1b] text-white border-[3px] border-[#1c1c1b] shadow-[4px_4px_0px_#1c1c1b] flex flex-col justify-center items-center text-center">
          <p className="text-[10px] font-black uppercase text-[#6A5D52] tracking-widest mb-1">TOTAL SCANNED</p>
          <p className="text-4xl md:text-5xl font-black font-creato-title">{stats?.total_scanned ?? 0}</p>
        </div>

        {/* USER TYPES SUB-GRID */}
        <div className="lg:col-span-3 bg-white border-[3px] border-[#1c1c1b] shadow-[4px_4px_0px_#1c1c1b] p-3 md:p-4 flex flex-col">
          <h3 className="text-[11px] font-black uppercase tracking-wider text-[#1c1c1b] mb-3 pb-2 border-b-2 border-[#1c1c1b]">LOGS BY USER TYPE</h3>
          <div className="grid grid-cols-3 gap-2 flex-grow">
            <div className="bg-[#E2E2DE] p-3 flex flex-col justify-center border-2 border-[#1c1c1b] shadow-[2px_2px_0px_#1c1c1b]">
              <p className="text-[10px] font-black uppercase text-[#6A5D52] tracking-wider">INTERNAL</p>
              <p className="text-xl md:text-2xl font-black text-[#1c1c1b]">{stats?.internal ?? 0}</p>
            </div>
            <div className="bg-[#E2E2DE] p-3 flex flex-col justify-center border-2 border-[#1c1c1b] shadow-[2px_2px_0px_#1c1c1b]">
              <p className="text-[10px] font-black uppercase text-[#6A5D52] tracking-wider">EXTERNAL</p>
              <p className="text-xl md:text-2xl font-black text-[#1c1c1b]">{stats?.external ?? 0}</p>
            </div>
            <div className="bg-[#E2E2DE] p-3 flex flex-col justify-center border-2 border-[#1c1c1b] shadow-[2px_2px_0px_#1c1c1b]">
              <p className="text-[10px] font-black uppercase text-[#6A5D52] tracking-wider">GUEST</p>
              <p className="text-xl md:text-2xl font-black text-[#1c1c1b]">{stats?.guest ?? 0}</p>
            </div>
          </div>
        </div>

        {/* TICKET CATEGORIES SUB-GRID */}
        <div className="lg:col-span-3 bg-white border-[3px] border-[#1c1c1b] shadow-[4px_4px_0px_#1c1c1b] p-3 md:p-4 flex flex-col">
          <h3 className="text-[11px] font-black uppercase tracking-wider text-[#1c1c1b] mb-3 pb-2 border-b-2 border-[#1c1c1b]">LOGS BY TICKET CATEGORY</h3>
          <div className="grid grid-cols-3 gap-2 flex-grow">
            <div className="bg-yellow-400 p-3 flex flex-col justify-center border-2 border-[#1c1c1b] shadow-[2px_2px_0px_#1c1c1b]">
              <p className="text-[10px] font-black uppercase text-[#1c1c1b] tracking-wider">DFT22</p>
              <p className="text-xl md:text-2xl font-black text-[#1c1c1b]">{stats?.total_dft22 ?? 0}</p>
            </div>
            <div className="bg-blue-400 text-white p-3 flex flex-col justify-center border-2 border-[#1c1c1b] shadow-[2px_2px_0px_#1c1c1b]">
              <p className="text-[10px] font-black uppercase text-white tracking-wider">PARTICIPANT</p>
              <p className="text-xl md:text-2xl font-black">{stats?.total_participant ?? 0}</p>
            </div>
            <div className="bg-[#E2E2DE] p-3 flex flex-col justify-center border-2 border-[#1c1c1b] shadow-[2px_2px_0px_#1c1c1b]">
              <p className="text-[10px] font-black uppercase text-[#6A5D52] tracking-wider">GUEST</p>
              <p className="text-xl md:text-2xl font-black text-[#1c1c1b]">{stats?.total_guest_ticket ?? 0}</p>
            </div>
          </div>
        </div>

      </div>

      <div className="mb-6">
        <div className="flex flex-col md:flex-row gap-3 mb-3">
          <form onSubmit={handleSearchSubmit} className="flex-1 relative w-full">
            <input
              type="text"
              placeholder="Cari berdasarkan nama, email, institusi, atau kode tiket..."
              value={searchQuery}
              onChange={(e) => setSearchQuery(e.target.value)}
              className="w-full px-4 py-3 border-[3px] border-[#1c1c1b] bg-white font-bold text-[#1c1c1b] placeholder:text-[#6A5D52] placeholder:font-medium focus:outline-none shadow-[4px_4px_0px_#1c1c1b]"
            />
            <button type="submit" className="hidden" />
            {searchQuery && (
              <button
                type="button"
                onClick={handleClearSearch}
                className="absolute right-3 top-1/2 -translate-y-1/2 text-[#1c1c1b] hover:text-[#6A5D52] font-black text-xl"
              >
                ×
              </button>
            )}
          </form>

          <div className="flex w-full md:w-auto">
            <button
              onClick={() => setShowFilterModal(true)}
              className="w-full md:w-auto px-6 py-3 border-[3px] border-[#1c1c1b] bg-[#6A5D52] text-white font-black uppercase cursor-pointer hover:bg-[#1c1c1b] transition-all shadow-[4px_4px_0px_#1c1c1b] tracking-wider flex items-center justify-center gap-2"
            >
              <svg xmlns="http://www.w3.org/2000/svg" className="w-5 h-5" viewBox="0 0 24 24" strokeWidth="2" stroke="currentColor" fill="none" strokeLinecap="round" strokeLinejoin="round">
                <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                <path d="M4 4h16v2.172a2 2 0 0 1 -.586 1.414l-4.414 4.414v7l-6 2v-8.5l-4.48 -4.928a2 2 0 0 1 -.52 -1.345v-2.227z" />
              </svg>
              FILTER
              {(filterUserType !== 'ALL' || filterEventId || filterTicketCategory !== 'ALL') && (
                <span className="bg-red-500 text-white rounded-full w-5 h-5 flex items-center justify-center text-xs font-black">!</span>
              )}
            </button>
          </div>
        </div>

        {hasActiveFilter && (
          <div className="flex items-center gap-2 flex-wrap mt-4">
            <span className="text-xs font-bold uppercase text-[#6A5D52]">Active Filters:</span>
            {searchQuery && (
              <span className="px-2.5 py-1 bg-white border-[2px] border-[#1c1c1b] text-xs font-bold text-[#1c1c1b] shadow-[2px_2px_0px_#1c1c1b] flex items-center gap-1">
                Search: &quot;{searchQuery}&quot;
                <button onClick={handleClearSearch} className="hover:text-red-600 font-black">×</button>
              </span>
            )}
            {filterEventId && (
              <span className="px-2.5 py-1 bg-white border-[2px] border-[#1c1c1b] text-xs font-bold text-[#1c1c1b] shadow-[2px_2px_0px_#1c1c1b] flex items-center gap-1">
                Event: {events.find(e => e.id === filterEventId)?.title || filterEventId}
                <button onClick={() => { setFilterEventId(""); applyFilters(undefined, undefined, undefined, ""); }} className="hover:text-red-600 font-black">×</button>
              </span>
            )}
            {filterTicketCategory !== "ALL" && (
              <span className="px-2.5 py-1 bg-white border-[2px] border-[#1c1c1b] text-xs font-bold text-[#1c1c1b] shadow-[2px_2px_0px_#1c1c1b] flex items-center gap-1">
                Category: {filterTicketCategory}
                <button onClick={() => { setFilterTicketCategory("ALL"); applyFilters(undefined, undefined, "ALL", undefined); }} className="hover:text-red-600 font-black">×</button>
              </span>
            )}
            {filterUserType !== "ALL" && (
              <span className="px-2.5 py-1 bg-white border-[2px] border-[#1c1c1b] text-xs font-bold text-[#1c1c1b] shadow-[2px_2px_0px_#1c1c1b] flex items-center gap-1">
                Type: {filterUserType}
                <button onClick={() => { setFilterUserType("ALL"); applyFilters(undefined, "ALL", undefined, undefined); }} className="hover:text-red-600 font-black">×</button>
              </span>
            )}
          </div>
        )}
      </div>

      <div className="bg-[#E2E2DE] p-6 border-[3px] border-[#1c1c1b] shadow-[6px_6px_0px_#1c1c1b] mb-6">
        {logs.length === 0 ? (
          <div className="flex flex-col items-center justify-center py-20 px-4">
            <div className="mb-6 text-[#1c1c1b]">
              <svg xmlns="http://www.w3.org/2000/svg" className="w-24 h-24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                <path d="M9 11l3 3l8 -8" /><path d="M20 12v6a2 2 0 0 1 -2 2h-12a2 2 0 0 1 -2 -2v-12a2 2 0 0 1 2 -2h9" />
              </svg>
            </div>
            <h3 className="text-2xl font-black font-creato-title uppercase text-[#1c1c1b] mb-3">{searchQuery ? 'No results found' : 'No attendance data'}</h3>
            <p className="text-[#6A5D52] font-bold text-center">{searchQuery ? 'Try a different search term' : 'No attendance logs found'}</p>
          </div>
        ) : (
          <UniversalTable columns={columns} data={logs} />
        )}
      </div>

      <UniversalPagination meta={meta} onPageChange={handlePageChange} />

      {showFilterModal && (
        <div
          className="fixed inset-0 bg-black/60 z-50 flex items-center justify-center p-4 transition-opacity duration-200"
          onClick={() => setShowFilterModal(false)}
        >
          <div
            className="bg-[#E2E2DE] border-4 border-[#1c1c1b] shadow-[12px_12px_0px_#1c1c1b] w-full max-w-md p-8 relative"
            onClick={(e) => e.stopPropagation()}
          >
            <button
              onClick={() => setShowFilterModal(false)}
              className="absolute top-4 right-6 text-4xl font-black text-[#1c1c1b] hover:scale-110 transition-transform cursor-pointer"
            >
              &times;
            </button>

            <h2 className="text-2xl md:text-3xl font-black font-creato-title uppercase border-b-4 border-[#1c1c1b] pb-4 mb-6">
              Filter Options
            </h2>

            <div className="space-y-6">
              <div>
                <label className="text-sm font-black text-[#6A5D52] uppercase block mb-2 tracking-wider">Event Name</label>
                <select
                  value={filterEventId}
                  onChange={(e) => setFilterEventId(e.target.value)}
                  className="w-full px-4 py-3 border-[3px] border-[#1c1c1b] bg-white font-black text-[#1c1c1b] cursor-pointer focus:outline-none shadow-[4px_4px_0px_#1c1c1b] uppercase"
                >
                  <option value="">ALL EVENTS</option>
                  {events.map(evt => (
                    <option key={evt.id} value={evt.id}>{evt.title}</option>
                  ))}
                </select>
              </div>

              <div>
                <label className="text-sm font-black text-[#6A5D52] uppercase block mb-2 tracking-wider">Ticket Category</label>
                <select
                  value={filterTicketCategory}
                  onChange={(e) => setFilterTicketCategory(e.target.value)}
                  className="w-full px-4 py-3 border-[3px] border-[#1c1c1b] bg-white font-black text-[#1c1c1b] cursor-pointer focus:outline-none shadow-[4px_4px_0px_#1c1c1b] uppercase"
                >
                  <option value="ALL">ALL CATEGORIES</option>
                  <option value="dft22">DFT22</option>
                  <option value="competition_participant">PARTICIPANT</option>
                  <option value="guest">GUEST / UMUM</option>
                </select>
              </div>

              <div>
                <label className="text-sm font-black text-[#6A5D52] uppercase block mb-2 tracking-wider">User Type</label>
                <select
                  value={filterUserType}
                  onChange={(e) => setFilterUserType(e.target.value)}
                  className="w-full px-4 py-3 border-[3px] border-[#1c1c1b] bg-white font-black text-[#1c1c1b] cursor-pointer focus:outline-none shadow-[4px_4px_0px_#1c1c1b] uppercase"
                >
                  <option value="ALL">ALL TYPES</option>
                  <option value="INTERNAL">INTERNAL (PCU)</option>
                  <option value="EXTERNAL">EXTERNAL</option>
                  <option value="GUEST">GUEST / UMUM</option>
                </select>
              </div>
            </div>

            <div className="flex gap-3 mt-8">
              <button
                onClick={() => {
                  setFilterUserType('ALL');
                  setFilterTicketCategory('ALL');
                  setFilterEventId('');
                  setShowFilterModal(false);
                  router.push('?page=1');
                }}
                className="flex-1 py-3 px-4 border-[3px] border-[#1c1c1b] bg-white text-[#1c1c1b] font-black uppercase hover:bg-[#1c1c1b] hover:text-white transition-all shadow-[4px_4px_0px_#1c1c1b] cursor-pointer tracking-wider"
              >
                Reset
              </button>
              <button
                onClick={() => {
                  setShowFilterModal(false);
                  applyFilters();
                }}
                className="flex-1 py-3 px-4 border-[3px] border-[#1c1c1b] bg-[#6A5D52] text-white font-black uppercase hover:bg-[#1c1c1b] transition-all shadow-[4px_4px_0px_#1c1c1b] cursor-pointer tracking-wider"
              >
                Apply
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
