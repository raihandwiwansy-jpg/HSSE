'use client';

import { useEffect, useState } from 'react';
import Link from 'next/link';
import { ArrowLeft, CheckCircle2, Clock, Search, XCircle } from 'lucide-react';
import AuthShell, { authInputClass, authLabelClass } from '@/components/auth/AuthShell';
import { apiErrorMessage, checkAccountRequest, type AccountRequestStatus } from '@/lib/api/accountRequests';

const formatDate = (iso: string | null) =>
  iso ? new Date(iso).toLocaleString('id-ID', { dateStyle: 'long', timeStyle: 'short' }) : '-';

/** A contractor looks up what happened to an account request. */
export default function RegisterStatusPage() {
  const [requestNumber, setRequestNumber] = useState('');
  const [email, setEmail] = useState('');
  const [result, setResult] = useState<AccountRequestStatus | null>(null);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(false);

  const lookup = async (number: string, mail: string) => {
    if (!number.trim() || !mail.trim()) {
      setError('Isi nomor permintaan dan email yang dipakai saat mendaftar.');
      return;
    }
    setLoading(true);
    setError('');
    setResult(null);
    try {
      setResult((await checkAccountRequest(number.trim(), mail.trim())).data);
    } catch (err) {
      setError(apiErrorMessage(err, 'Status tidak bisa diambil. Coba lagi.'));
    } finally {
      setLoading(false);
    }
  };

  // Arriving from the "request sent" screen: the number and email are in the link.
  useEffect(() => {
    const params = new URLSearchParams(window.location.search);
    const number = params.get('no') || '';
    const mail = params.get('email') || '';
    setRequestNumber(number);
    setEmail(mail);
    if (number && mail) void lookup(number, mail);
  }, []);

  const view = result && {
    pending: {
      icon: <Clock size={40} className="text-amber-500" />,
      tone: 'border-amber-200 bg-amber-50/70 dark:border-amber-800/50 dark:bg-amber-900/15',
      text: 'Permintaan Anda sedang menunggu pemeriksaan Admin HSE. Belum bisa dipakai login.',
    },
    approved: {
      icon: <CheckCircle2 size={40} className="text-emerald-500" />,
      tone: 'border-emerald-200 bg-emerald-50/70 dark:border-emerald-800/50 dark:bg-emerald-900/15',
      text: 'Akun Anda sudah dibuat. Silakan login dengan email dan password yang Anda isi saat mendaftar.',
    },
    rejected: {
      icon: <XCircle size={40} className="text-red-500" />,
      tone: 'border-red-200 bg-red-50/70 dark:border-red-800/50 dark:bg-red-900/15',
      text: 'Permintaan Anda ditolak. Perbaiki sesuai alasan di bawah, lalu daftar lagi.',
    },
  }[result.status];

  return (
    <AuthShell title="Cek Status Permintaan Akun" subtitle="Isi nomor permintaan dan email yang dipakai saat mendaftar.">
      <form onSubmit={(e) => { e.preventDefault(); void lookup(requestNumber, email); }} className="space-y-4">
        <div>
          <label htmlFor="request_number" className={authLabelClass}>Nomor Permintaan</label>
          <input id="request_number" value={requestNumber} onChange={(e) => setRequestNumber(e.target.value)}
            placeholder="REQ-2026-00001" autoComplete="off" className={authInputClass} disabled={loading} />
        </div>
        <div>
          <label htmlFor="email" className={authLabelClass}>Email</label>
          <input id="email" type="email" value={email} onChange={(e) => setEmail(e.target.value)}
            placeholder="nama@perusahaan.co.id" autoComplete="email" className={authInputClass} disabled={loading} />
        </div>
        <button type="submit" disabled={loading}
          className="w-full py-3 bg-[#111111] dark:bg-[#1f2937] text-white font-bold rounded-xl text-sm flex items-center justify-center gap-2 hover:opacity-90 disabled:opacity-50">
          {loading
            ? <><span className="w-4 h-4 border-2 border-white/30 border-t-white rounded-full animate-spin" /> Memeriksa...</>
            : <><Search size={16} /> Cek Status</>}
        </button>
      </form>

      {error && (
        <p role="alert" className="mt-5 p-3.5 rounded-xl text-center text-xs font-semibold bg-red-50 border border-red-100 text-red-600 dark:bg-red-950/30 dark:border-red-900/40 dark:text-red-400">
          {error}
        </p>
      )}

      {result && view && (
        <div className={`mt-6 rounded-2xl border p-5 ${view.tone}`}>
          <div className="flex flex-col items-center text-center gap-2">
            {view.icon}
            <p className="text-lg font-bold text-slate-800 dark:text-white">{result.status_label}</p>
            <p className="text-sm text-slate-600 dark:text-slate-300 leading-relaxed">{view.text}</p>
          </div>

          <dl className="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-2 text-sm">
            {([
              ['Nomor permintaan', result.request_number],
              ['Nama', result.nama],
              ['Perusahaan', result.perusahaan],
              ['Diajukan', formatDate(result.diajukan_pada)],
              ...(result.diproses_pada ? [['Diproses', formatDate(result.diproses_pada)]] : []),
            ] as [string, string][]).map(([label, value]) => (
              <div key={label}>
                <dt className="text-[11px] uppercase tracking-wide text-slate-500 dark:text-slate-400">{label}</dt>
                <dd className="font-medium text-slate-800 dark:text-slate-100 break-words">{value}</dd>
              </div>
            ))}
          </dl>

          {result.status === 'rejected' && result.alasan_tolak && (
            <div className="mt-4 p-3 rounded-xl bg-white/70 dark:bg-slate-900/40 border border-red-200 dark:border-red-800/50">
              <p className="text-[11px] uppercase tracking-wide text-red-600 dark:text-red-400 font-semibold">Alasan penolakan</p>
              <p className="text-sm text-slate-700 dark:text-slate-200 mt-1 whitespace-pre-line">{result.alasan_tolak}</p>
            </div>
          )}

          <div className="mt-5 flex justify-center">
            {result.status === 'approved' && (
              <Link href="/login" className="px-5 py-2.5 rounded-xl text-sm font-semibold bg-[#111111] dark:bg-[#1f2937] text-white hover:opacity-90">Masuk</Link>
            )}
            {result.status === 'rejected' && (
              <Link href="/register" className="px-5 py-2.5 rounded-xl text-sm font-semibold bg-[#111111] dark:bg-[#1f2937] text-white hover:opacity-90">Daftar lagi</Link>
            )}
          </div>
        </div>
      )}

      <div className="mt-6 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs">
        <Link href="/login" className="font-medium text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-white flex items-center gap-1">
          <ArrowLeft size={14} /> Halaman login
        </Link>
        <Link href="/register" className="font-medium text-blue-600 dark:text-blue-400 hover:underline">Belum mendaftar? Daftar akun kontraktor</Link>
      </div>
    </AuthShell>
  );
}
