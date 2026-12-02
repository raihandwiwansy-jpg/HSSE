'use client';

import { useState } from 'react';
import { createPortal } from 'react-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { toast } from 'react-toastify';
import {
  AlertTriangle, Check, CheckCircle2, ChevronLeft, ChevronRight, Eye, FileText, Search, ShieldCheck, UserPlus, X, XCircle,
} from 'lucide-react';
import Button from '@/components/ui/Button';
import {
  apiErrorMessage, approveAccountRequest, getAccountRequest, getAccountRequestCounts, getAccountRequests,
  INDUCTION_STATE_LABELS, openAccountRequestFile, rejectAccountRequest, REQUEST_STATUS_LABELS,
  type AccountRequestState, type InductionState,
} from '@/lib/api/accountRequests';
import { INDUCTION_STATUS_LABELS } from '@/lib/api/safetyInductions';

const statusTone: Record<AccountRequestState, string> = {
  pending: 'bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800/40',
  approved: 'bg-green-100 text-green-700 border-green-200 dark:bg-green-900/30 dark:text-green-400 dark:border-green-800/40',
  rejected: 'bg-red-100 text-red-700 border-red-200 dark:bg-red-900/30 dark:text-red-400 dark:border-red-800/40',
};

const inductionTone: Record<InductionState, string> = {
  valid: 'bg-green-100 text-green-700 border-green-200 dark:bg-green-900/30 dark:text-green-400 dark:border-green-800/40',
  expired: 'bg-red-100 text-red-700 border-red-200 dark:bg-red-900/30 dark:text-red-400 dark:border-red-800/40',
  nik_mismatch: 'bg-red-100 text-red-700 border-red-200 dark:bg-red-900/30 dark:text-red-400 dark:border-red-800/40',
  not_found: 'bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800/40',
};

/** What the induction check means for the decision admin HSE is about to make. */
const inductionAdvice: Record<InductionState, string> = {
  valid: 'Nomor registrasi ada di register, atas NIK yang sama, dan masih berlaku.',
  expired: 'Nomor registrasi ada di register atas NIK yang sama, tetapi masa berlakunya sudah habis.',
  nik_mismatch: 'Nomor registrasi ini tercatat atas NIK orang lain.',
  not_found: 'Nomor registrasi ini tidak ada di register Safety Induction. Bila pemohon memang sudah induction, catat dulu di menu Safety Induction.',
};

const badge = 'inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-medium border whitespace-nowrap';

const formatDateTime = (iso?: string | null) =>
  iso ? new Date(iso).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' }) : '-';
const formatDate = (date?: string | null) =>
  date ? new Date(date).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '-';
const formatSize = (bytes: number) => (bytes >= 1024 * 1024 ? `${(bytes / 1024 / 1024).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);

type Filter = AccountRequestState | '';

/** Contractor account requests: read the data and the attachments, then accept or decline. */
export default function AccountRequestsTab() {
  const qc = useQueryClient();
  const [filter, setFilter] = useState<Filter>('pending');
  const [search, setSearch] = useState('');
  const [page, setPage] = useState(1);
  const [openId, setOpenId] = useState<number | null>(null);

  const { data: counts } = useQuery({ queryKey: ['account-request-counts'], queryFn: getAccountRequestCounts });
  const { data, isLoading } = useQuery({
    queryKey: ['account-requests', filter, search, page],
    queryFn: () => getAccountRequests({ status: filter || undefined, search: search || undefined, page, per_page: 10 }),
  });

  const rows = data?.data || [];
  const pagination = data?.pagination;
  const refresh = () => {
    qc.invalidateQueries({ queryKey: ['account-requests'] });
    qc.invalidateQueries({ queryKey: ['account-request-counts'] });
    qc.invalidateQueries({ queryKey: ['master-users'] });
  };

  const filters: { key: Filter; label: string; count?: number }[] = [
    { key: 'pending', label: 'Menunggu', count: counts?.pending },
    { key: 'approved', label: 'Disetujui', count: counts?.approved },
    { key: 'rejected', label: 'Ditolak', count: counts?.rejected },
    { key: '', label: 'Semua' },
  ];

  return (
    <div className="space-y-4 animate-fade-in-up">
      <div>
        <h2 className="text-xl font-bold text-gray-800 dark:text-white flex items-center gap-2">
          <span className="w-8 h-8 rounded-lg bg-[#1A365D]/10 text-[#1A365D] dark:text-blue-400 flex items-center justify-center"><UserPlus size={16} /></span>
          Permintaan Akun Kontraktor
        </h2>
        <p className="text-xs text-gray-500 dark:text-gray-400 mt-1">
          Kontraktor mendaftar sendiri di halaman login. Akun baru dibuat setelah permintaannya disetujui di sini.
        </p>
      </div>

      <div className="flex flex-col sm:flex-row gap-3">
        <div className="flex gap-1 overflow-x-auto">
          {filters.map((f) => (
            <button key={f.key || 'all'} onClick={() => { setFilter(f.key); setPage(1); }}
              className={`px-3 py-1.5 rounded-lg text-xs font-medium whitespace-nowrap border transition-colors ${filter === f.key
                ? 'bg-[#1A365D] text-white border-[#1A365D]'
                : 'bg-white dark:bg-[#12121E] text-gray-600 dark:text-gray-300 border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-800'}`}>
              {f.label}{typeof f.count === 'number' ? ` (${f.count})` : ''}
            </button>
          ))}
        </div>
        <div className="relative flex-1">
          <Search size={15} className="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none" />
          <input value={search} onChange={(e) => { setSearch(e.target.value); setPage(1); }}
            placeholder="Cari nama, perusahaan, NIK, email, atau nomor permintaan..."
            className="w-full pl-9 pr-3 py-2 bg-gray-50 dark:bg-[#1A1A2E] border border-gray-300 dark:border-gray-700 rounded-xl text-sm text-gray-800 dark:text-white placeholder-gray-400 focus:ring-2 focus:ring-[#1A365D] focus:border-transparent" />
        </div>
      </div>

      <div className="bg-white dark:bg-[#12121E] rounded-xl border border-gray-200 dark:border-gray-800 overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full text-xs">
            <thead>
              <tr className="bg-gray-50 dark:bg-[#1A1A2E] border-b border-gray-200 dark:border-gray-800 text-left text-[11px] uppercase tracking-wider text-gray-600 dark:text-gray-400">
                <th className="px-3 py-2 font-bold">No. Permintaan</th>
                <th className="px-3 py-2 font-bold">Pemohon</th>
                <th className="px-3 py-2 font-bold hidden md:table-cell">Safety Induction</th>
                <th className="px-3 py-2 font-bold hidden sm:table-cell">Status</th>
                <th className="px-3 py-2 font-bold text-right">Aksi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
              {isLoading ? (
                <tr><td colSpan={5} className="px-4 py-8 text-center text-gray-400">Memuat data...</td></tr>
              ) : rows.length === 0 ? (
                <tr><td colSpan={5} className="px-4 py-10 text-center text-gray-400">
                  {filter === 'pending' && !search ? 'Tidak ada permintaan yang menunggu.' : 'Tidak ada permintaan ditemukan.'}
                </td></tr>
              ) : rows.map((row) => (
                <tr key={row.id} className="hover:bg-gray-50 dark:hover:bg-[#1A1A2E]">
                  <td className="px-3 py-2 whitespace-nowrap">
                    <p className="font-semibold text-gray-800 dark:text-white">{row.request_number}</p>
                    <p className="text-[11px] text-gray-500 dark:text-gray-400">{formatDateTime(row.created_at)}</p>
                    <span className={`${badge} ${statusTone[row.status]} mt-0.5 sm:hidden`}>{REQUEST_STATUS_LABELS[row.status]}</span>
                  </td>
                  <td className="px-3 py-2">
                    <p className="font-semibold text-gray-800 dark:text-white">{row.nama}</p>
                    <p className="text-[11px] text-gray-500 dark:text-gray-400">{row.perusahaan}</p>
                    <p className="text-[11px] text-gray-500 dark:text-gray-400 break-all">{row.email}</p>
                  </td>
                  <td className="px-3 py-2 hidden md:table-cell">
                    <p className="text-gray-700 dark:text-gray-200 whitespace-nowrap">{row.no_reg_induction}</p>
                    <span className={`${badge} ${inductionTone[row.induction_state]} mt-0.5`}>{INDUCTION_STATE_LABELS[row.induction_state]}</span>
                  </td>
                  <td className="px-3 py-2 hidden sm:table-cell"><span className={`${badge} ${statusTone[row.status]}`}>{REQUEST_STATUS_LABELS[row.status]}</span></td>
                  <td className="px-3 py-2 text-right whitespace-nowrap">
                    <button onClick={() => setOpenId(row.id)}
                      className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-medium text-[#1A365D] dark:text-blue-300 hover:bg-[#1A365D]/10">
                      <Eye size={14} /> {row.status === 'pending' ? 'Periksa' : 'Lihat'}
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>

        {pagination && pagination.last_page > 1 && (
          <div className="flex items-center justify-between px-4 py-3 border-t border-gray-200 dark:border-gray-800 text-xs text-gray-500 dark:text-gray-400">
            <span>Halaman {pagination.current_page} dari {pagination.last_page} · {pagination.total} permintaan</span>
            <div className="flex gap-1">
              <button onClick={() => setPage((p) => Math.max(1, p - 1))} disabled={pagination.current_page === 1} aria-label="Halaman sebelumnya" className="p-1.5 disabled:opacity-30"><ChevronLeft size={18} /></button>
              <button onClick={() => setPage((p) => Math.min(pagination.last_page, p + 1))} disabled={pagination.current_page === pagination.last_page} aria-label="Halaman berikutnya" className="p-1.5 disabled:opacity-30"><ChevronRight size={18} /></button>
            </div>
          </div>
        )}
      </div>

      {openId !== null && <RequestDetail id={openId} onClose={() => setOpenId(null)} onDecided={refresh} />}
    </div>
  );
}

function RequestDetail({ id, onClose, onDecided }: { id: number; onClose: () => void; onDecided: () => void }) {
  const qc = useQueryClient();
  const [mode, setMode] = useState<'view' | 'approve' | 'reject'>('view');
  const [alasan, setAlasan] = useState('');
  const [openingFile, setOpeningFile] = useState<number | null>(null);

  const { data: request, isLoading } = useQuery({ queryKey: ['account-request', id], queryFn: () => getAccountRequest(id) });

  const done = (message: string) => {
    toast.success(message);
    qc.invalidateQueries({ queryKey: ['account-request', id] });
    onDecided();
    setMode('view');
  };
  const approve = useMutation({
    mutationFn: () => approveAccountRequest(id),
    onSuccess: (res) => done(res.message),
    onError: (err) => toast.error(apiErrorMessage(err, 'Gagal menyetujui permintaan')),
  });
  const reject = useMutation({
    mutationFn: () => rejectAccountRequest(id, alasan.trim()),
    onSuccess: (res) => done(res.message),
    onError: (err) => toast.error(apiErrorMessage(err, 'Gagal menolak permintaan')),
  });
  const busy = approve.isPending || reject.isPending;

  const openFile = async (fileId: number) => {
    setOpeningFile(fileId);
    try {
      await openAccountRequestFile(id, fileId);
    } catch (err) {
      toast.error(apiErrorMessage(err, 'Lampiran tidak bisa dibuka'));
    } finally {
      setOpeningFile(null);
    }
  };

  const item = (label: string, value?: string | null) => (
    <div>
      <dt className="text-[11px] uppercase tracking-wide text-gray-500 dark:text-gray-400">{label}</dt>
      <dd className="text-sm font-medium text-gray-800 dark:text-gray-100 break-words">{value || '-'}</dd>
    </div>
  );

  if (typeof document === 'undefined') return null;

  return createPortal(
    <div className="fixed inset-0 z-[9999] flex items-center justify-center bg-black/60 backdrop-blur-md p-3 sm:p-4" onClick={(e) => e.target === e.currentTarget && !busy && onClose()}>
      <div className="bg-white dark:bg-[#12121E] rounded-2xl shadow-2xl w-full max-w-2xl max-h-[92vh] flex flex-col border border-gray-200 dark:border-gray-800 overflow-hidden">
        <div className="border-b border-gray-100 dark:border-gray-800 px-5 py-4 flex items-center justify-between shrink-0">
          <div>
            <h3 className="text-lg font-bold text-gray-800 dark:text-white">Permintaan {request?.request_number || ''}</h3>
            {request && <span className={`${badge} ${statusTone[request.status]} mt-1`}>{REQUEST_STATUS_LABELS[request.status]}</span>}
          </div>
          <button onClick={onClose} disabled={busy} aria-label="Tutup" className="p-1.5 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 rounded-lg"><X size={20} /></button>
        </div>

        <div className="p-5 space-y-5 overflow-y-auto flex-1">
          {isLoading || !request ? (
            <p className="text-sm text-gray-400 text-center py-8">Memuat data...</p>
          ) : (
            <>
              <dl className="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-3">
                {item('Nama lengkap', request.nama)}
                {item('Perusahaan', request.perusahaan)}
                {item('NIK', request.nik)}
                {item('Jabatan', request.jabatan)}
                {item('Email', request.email)}
                {item('No. HP', request.no_hp)}
                {item('Tempat, tanggal lahir', [request.tempat_lahir, request.tanggal_lahir ? formatDate(request.tanggal_lahir) : null].filter(Boolean).join(', '))}
                {item('Username', request.username)}
                {item('Diajukan', formatDateTime(request.created_at))}
              </dl>

              {/* Safety induction check */}
              <section className={`rounded-xl border p-4 ${inductionTone[request.induction_state]}`}>
                <div className="flex items-start gap-2.5">
                  {request.induction_state === 'valid' ? <ShieldCheck size={18} className="shrink-0 mt-0.5" /> : <AlertTriangle size={18} className="shrink-0 mt-0.5" />}
                  <div className="min-w-0">
                    <p className="text-sm font-bold">{INDUCTION_STATE_LABELS[request.induction_state]}</p>
                    <p className="text-xs mt-0.5">No. Reg yang diisi pemohon: <span className="font-semibold">{request.no_reg_induction}</span></p>
                    <p className="text-xs mt-1 leading-relaxed">{inductionAdvice[request.induction_state]}</p>
                    {request.induction_record && (
                      <p className="text-xs mt-1">
                        Di register: {request.induction_record.nama} · NIK {request.induction_record.nik} · {request.induction_record.kontraktor || '-'} ·
                        berlaku sampai {formatDate(request.induction_record.berlaku_sampai)}
                      </p>
                    )}
                  </div>
                </div>
              </section>

              {(request.induction_history?.length ?? 0) > 0 && (
                <section>
                  <h4 className="text-xs font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400 mb-2">
                    Riwayat safety induction NIK ini ({request.induction_history!.length} kali)
                  </h4>
                  <ul className="space-y-1.5">
                    {request.induction_history!.map((record, index) => (
                      <li key={record.id} className="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2 rounded-lg border border-gray-200 dark:border-gray-700 text-xs text-gray-700 dark:text-gray-200">
                        <span className="font-semibold">Ke-{index + 1}</span>
                        <span>{record.no_reg}</span>
                        <span className="text-gray-500 dark:text-gray-400">{formatDate(record.tanggal_induction)} s.d. {formatDate(record.berlaku_sampai)}</span>
                        <span className="ml-auto">{INDUCTION_STATUS_LABELS[record.status]}</span>
                      </li>
                    ))}
                  </ul>
                </section>
              )}

              {/* Attachments */}
              <section>
                <h4 className="text-xs font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400 mb-2">Lampiran</h4>
                <ul className="space-y-1.5">
                  {(request.files || []).map((file) => (
                    <li key={file.id}>
                      <button onClick={() => openFile(file.id)} disabled={openingFile === file.id}
                        className="w-full flex items-center gap-2.5 px-3 py-2.5 rounded-lg border border-gray-200 dark:border-gray-700 text-left hover:bg-gray-50 dark:hover:bg-gray-800 disabled:opacity-60">
                        <FileText size={16} className="shrink-0 text-[#1A365D] dark:text-blue-300" />
                        <span className="flex-1 min-w-0">
                          <span className="block text-sm font-medium text-gray-800 dark:text-gray-100 truncate">{file.nama_asli}</span>
                          <span className="block text-[11px] text-gray-500 dark:text-gray-400">
                            {file.jenis === 'kontrak' ? 'Halaman depan & pengesahan kontrak/SPK/WO' : 'Lampiran lain'} · {formatSize(file.ukuran)}
                          </span>
                        </span>
                        <span className="text-xs font-medium text-[#1A365D] dark:text-blue-300">{openingFile === file.id ? 'Membuka...' : 'Buka'}</span>
                      </button>
                    </li>
                  ))}
                </ul>
              </section>

              {/* Decision already made */}
              {request.status !== 'pending' && (
                <section className="rounded-xl border border-gray-200 dark:border-gray-700 p-4 text-sm text-gray-700 dark:text-gray-200">
                  <p className="flex items-center gap-2 font-semibold">
                    {request.status === 'approved' ? <CheckCircle2 size={16} className="text-green-600" /> : <XCircle size={16} className="text-red-600" />}
                    {REQUEST_STATUS_LABELS[request.status]} oleh {request.reviewer?.name || 'Admin HSE'} pada {formatDateTime(request.reviewed_at)}
                  </p>
                  {request.status === 'approved' && request.user && (
                    <p className="text-xs mt-1.5 text-gray-500 dark:text-gray-400">Akun: {request.user.email}{request.user.is_active ? '' : ' (dinonaktifkan)'}</p>
                  )}
                  {request.status === 'rejected' && (
                    <p className="text-xs mt-1.5 whitespace-pre-line"><span className="font-semibold">Alasan:</span> {request.alasan_tolak}</p>
                  )}
                </section>
              )}

              {mode === 'approve' && (
                <section className="rounded-xl border border-green-200 dark:border-green-800/50 bg-green-50/60 dark:bg-green-900/15 p-4 space-y-2">
                  <p className="text-sm font-semibold text-gray-800 dark:text-white">Setujui permintaan ini?</p>
                  <p className="text-xs text-gray-600 dark:text-gray-300">
                    Akun kontraktor dengan email {request.email} akan dibuat, dan pemohon langsung bisa login dengan password yang ia isi saat mendaftar.
                  </p>
                  {request.induction_state !== 'valid' && (
                    <p className="text-xs font-semibold text-red-600 dark:text-red-400 flex items-start gap-1.5">
                      <AlertTriangle size={14} className="shrink-0 mt-0.5" />
                      Perhatian: {INDUCTION_STATE_LABELS[request.induction_state].toLowerCase()}. Pastikan pemohon memang sudah mengikuti safety induction.
                    </p>
                  )}
                </section>
              )}

              {mode === 'reject' && (
                <section className="rounded-xl border border-red-200 dark:border-red-800/50 bg-red-50/60 dark:bg-red-900/15 p-4 space-y-2">
                  <label htmlFor="alasan" className="text-sm font-semibold text-gray-800 dark:text-white">Alasan penolakan</label>
                  <p className="text-xs text-gray-600 dark:text-gray-300">Pemohon membaca alasan ini saat mengecek status, jadi tulis apa yang harus ia perbaiki.</p>
                  <textarea id="alasan" value={alasan} onChange={(e) => setAlasan(e.target.value)} rows={3} maxLength={1000} disabled={busy}
                    placeholder="Contoh: Halaman pengesahan kontrak belum ditandatangani."
                    className="w-full px-3 py-2 bg-white dark:bg-[#1A1A2E] border border-gray-300 dark:border-gray-700 rounded-xl text-sm text-gray-800 dark:text-white placeholder-gray-400 focus:ring-2 focus:ring-red-400 focus:border-transparent" />
                </section>
              )}
            </>
          )}
        </div>

        <div className="border-t border-gray-100 dark:border-gray-800 px-5 py-3.5 flex flex-wrap items-center justify-end gap-2 shrink-0 bg-gray-50/80 dark:bg-[#161626]/80">
          {request?.status === 'pending' && mode === 'view' && (
            <>
              <Button variant="outline" size="sm" onClick={onClose}>Tutup</Button>
              <Button size="sm" onClick={() => setMode('reject')} variant="danger"><X size={15} /> Tolak</Button>
              <Button size="sm" onClick={() => setMode('approve')} variant="success"><Check size={15} /> Setujui</Button>
            </>
          )}
          {mode === 'approve' && (
            <>
              <Button variant="outline" size="sm" onClick={() => setMode('view')} disabled={busy}>Batal</Button>
              <Button size="sm" onClick={() => approve.mutate()} isLoading={approve.isPending} variant="success">Ya, buat akun</Button>
            </>
          )}
          {mode === 'reject' && (
            <>
              <Button variant="outline" size="sm" onClick={() => setMode('view')} disabled={busy}>Batal</Button>
              <Button size="sm" onClick={() => reject.mutate()} isLoading={reject.isPending} disabled={alasan.trim().length < 5} variant="danger">Tolak permintaan</Button>
            </>
          )}
          {request && request.status !== 'pending' && mode === 'view' && <Button variant="outline" size="sm" onClick={onClose}>Tutup</Button>}
        </div>
      </div>
    </div>,
    document.body,
  );
}
