'use client';

import { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import { redirect } from 'next/navigation';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { toast } from 'react-toastify';
import {
  ChevronLeft, ChevronRight, Edit, FileSpreadsheet, GraduationCap, History, Plus, Search, Trash2, Upload, X,
} from 'lucide-react';
import Button from '@/components/ui/Button';
import { useAuth } from '@/hooks/useAuth';
import { apiErrorMessage, apiFieldErrors } from '@/lib/api/accountRequests';
import {
  createInduction, deleteInduction, getInductionHistory, getInductions, getInductionSummary, getNextInductionNumber,
  importInductions, INDUCTION_STATUS_LABELS, updateInduction, type InductionPayload, type InductionRecord,
} from '@/lib/api/safetyInductions';

const statusTone: Record<InductionRecord['status'], string> = {
  berlaku: 'bg-green-100 text-green-700 border-green-200 dark:bg-green-900/30 dark:text-green-400 dark:border-green-800/40',
  segera_habis: 'bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800/40',
  kedaluwarsa: 'bg-red-100 text-red-700 border-red-200 dark:bg-red-900/30 dark:text-red-400 dark:border-red-800/40',
};
const badge = 'inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-medium border whitespace-nowrap';
const inputClass = 'w-full px-3 py-2 bg-gray-50 dark:bg-[#1A1A2E] border border-gray-300 dark:border-gray-700 rounded-xl text-sm text-gray-800 dark:text-white placeholder-gray-400 focus:ring-2 focus:ring-[#1A365D] focus:border-transparent';
const labelClass = 'block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1';

const formatDate = (date?: string | null) =>
  date ? new Date(date).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '-';
const todayIso = () => new Date().toISOString().split('T')[0];
/** The register counts the day after the period as the last valid day (17 Jul + 6 months = 18 Jan). */
const addMonths = (iso: string, months: number) => {
  const date = new Date(`${iso}T00:00:00`);
  date.setMonth(date.getMonth() + months);
  date.setDate(date.getDate() + 1);
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
};

const emptyForm: InductionPayload = { no_reg: '', nama: '', nik: '', kontraktor: '', tanggal_induction: '', berlaku_sampai: '', keterangan: '' };

function Modal({ title, onClose, children, footer, wide = false }: {
  title: string; onClose: () => void; children: React.ReactNode; footer?: React.ReactNode; wide?: boolean;
}) {
  if (typeof document === 'undefined') return null;
  return createPortal(
    <div className="fixed inset-0 z-[9999] flex items-center justify-center bg-black/60 backdrop-blur-md p-3 sm:p-4" onClick={(e) => e.target === e.currentTarget && onClose()}>
      <div className={`bg-white dark:bg-[#12121E] rounded-2xl shadow-2xl w-full ${wide ? 'max-w-2xl' : 'max-w-lg'} max-h-[92vh] flex flex-col border border-gray-200 dark:border-gray-800 overflow-hidden`}>
        <div className="border-b border-gray-100 dark:border-gray-800 px-5 py-4 flex items-center justify-between shrink-0">
          <h3 className="text-lg font-bold text-gray-800 dark:text-white">{title}</h3>
          <button onClick={onClose} aria-label="Tutup" className="p-1.5 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 rounded-lg"><X size={20} /></button>
        </div>
        <div className="p-5 overflow-y-auto flex-1">{children}</div>
        {footer && <div className="border-t border-gray-100 dark:border-gray-800 px-5 py-3.5 flex items-center justify-end gap-2 shrink-0 bg-gray-50/80 dark:bg-[#161626]/80">{footer}</div>}
      </div>
    </div>,
    document.body,
  );
}

/** The safety induction register: who was inducted, under which number, and until when it is valid. */
export default function SafetyInductionPage() {
  const { user, loading } = useAuth();
  const qc = useQueryClient();
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState('');
  const [page, setPage] = useState(1);
  const [editing, setEditing] = useState<InductionRecord | 'new' | null>(null);
  const [deleting, setDeleting] = useState<InductionRecord | null>(null);
  const [historyOf, setHistoryOf] = useState<InductionRecord | null>(null);
  const [importing, setImporting] = useState(false);

  const isAdmin = user?.role === 'admin';
  const { data: summary } = useQuery({ queryKey: ['induction-summary'], queryFn: getInductionSummary, enabled: isAdmin });
  const { data, isLoading } = useQuery({
    queryKey: ['inductions', search, status, page],
    queryFn: () => getInductions({ search: search || undefined, status: status || undefined, page, per_page: 15 }),
    enabled: isAdmin,
  });

  const refresh = () => {
    qc.invalidateQueries({ queryKey: ['inductions'] });
    qc.invalidateQueries({ queryKey: ['induction-summary'] });
    qc.invalidateQueries({ queryKey: ['induction-history'] });
  };

  const remove = useMutation({
    mutationFn: (id: number) => deleteInduction(id),
    onSuccess: () => { toast.success('Catatan safety induction dihapus'); setDeleting(null); refresh(); },
    onError: (err) => toast.error(apiErrorMessage(err, 'Gagal menghapus')),
  });

  if (loading) return <div className="text-sm text-gray-400 p-6">Memuat...</div>;
  if (!user || !isAdmin) redirect('/dashboard');

  const rows = data?.data || [];
  const pagination = data?.pagination;
  const cards: { label: string; value?: number; filter: string }[] = [
    { label: 'Total induction', value: summary?.total, filter: '' },
    { label: 'Masih berlaku', value: summary?.aktif, filter: 'aktif' },
    { label: 'Habis dalam 30 hari', value: summary?.segera_habis, filter: 'segera_habis' },
    { label: 'Kedaluwarsa', value: summary?.kedaluwarsa, filter: 'kedaluwarsa' },
  ];

  return (
    <div className="space-y-5">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold text-gray-800 dark:text-white flex items-center gap-2">
            <span className="w-9 h-9 rounded-xl bg-[#1A365D]/10 text-[#1A365D] dark:text-blue-400 flex items-center justify-center"><GraduationCap size={18} /></span>
            Safety Induction
          </h1>
          <p className="text-xs text-gray-500 dark:text-gray-400 mt-1">
            Register safety induction kontraktor{typeof summary?.orang === 'number' ? `: ${summary.orang} orang tercatat` : ''}. Satu baris untuk tiap kali induction.
          </p>
        </div>
        <div className="flex gap-2 shrink-0">
          <Button size="sm" variant="outline" onClick={() => setImporting(true)} className="whitespace-nowrap"><FileSpreadsheet size={16} /> Impor Excel</Button>
          <Button size="sm" onClick={() => setEditing('new')} className="whitespace-nowrap"><Plus size={16} /> Catat Induction</Button>
        </div>
      </div>

      <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
        {cards.map((card) => (
          <button key={card.label} onClick={() => { setStatus(card.filter); setPage(1); }}
            className={`text-left p-3.5 rounded-xl border transition-colors ${status === card.filter
              ? 'border-[#1A365D] bg-[#1A365D]/5 dark:border-blue-500 dark:bg-blue-900/15'
              : 'border-gray-200 dark:border-gray-800 bg-white dark:bg-[#12121E] hover:border-gray-300 dark:hover:border-gray-700'}`}>
            <p className="text-2xl font-bold text-gray-800 dark:text-white">{card.value ?? '-'}</p>
            <p className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{card.label}</p>
          </button>
        ))}
      </div>

      <div className="relative">
        <Search size={15} className="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none" />
        <input value={search} onChange={(e) => { setSearch(e.target.value); setPage(1); }}
          placeholder="Cari nama, NIK, No. Reg, atau kontraktor..." className={`${inputClass} pl-9`} />
      </div>

      <div className="bg-white dark:bg-[#12121E] rounded-xl border border-gray-200 dark:border-gray-800 overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full text-xs">
            <thead>
              <tr className="bg-gray-50 dark:bg-[#1A1A2E] border-b border-gray-200 dark:border-gray-800 text-left text-[11px] uppercase tracking-wider text-gray-600 dark:text-gray-400">
                <th className="px-3 py-2 font-bold">No. Reg</th>
                <th className="px-3 py-2 font-bold">Nama / NIK</th>
                <th className="px-3 py-2 font-bold hidden lg:table-cell">Kontraktor</th>
                <th className="px-3 py-2 font-bold hidden md:table-cell">Tanggal Induction</th>
                <th className="px-3 py-2 font-bold">Berlaku sampai</th>
                <th className="px-3 py-2 font-bold">Induction ke</th>
                <th className="px-3 py-2 font-bold text-right">Aksi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
              {isLoading ? (
                <tr><td colSpan={7} className="px-4 py-8 text-center text-gray-400">Memuat data...</td></tr>
              ) : rows.length === 0 ? (
                <tr><td colSpan={7} className="px-4 py-10 text-center text-gray-400">
                  {search || status ? 'Tidak ada catatan yang cocok.' : 'Register masih kosong. Catat induction pertama atau impor dari Excel.'}
                </td></tr>
              ) : rows.map((row) => (
                <tr key={row.id} className="hover:bg-gray-50 dark:hover:bg-[#1A1A2E]">
                  <td className="px-3 py-2 font-semibold text-gray-800 dark:text-white whitespace-nowrap">{row.no_reg}</td>
                  <td className="px-3 py-2">
                    <p className="font-semibold text-gray-800 dark:text-white">{row.nama}</p>
                    <p className="text-[11px] text-gray-500 dark:text-gray-400">{row.nik}</p>
                    {row.kontraktor && <p className="text-[11px] text-gray-500 dark:text-gray-400 lg:hidden">{row.kontraktor}</p>}
                  </td>
                  <td className="px-3 py-2 hidden lg:table-cell text-gray-700 dark:text-gray-200">{row.kontraktor || '-'}</td>
                  <td className="px-3 py-2 hidden md:table-cell text-gray-500 dark:text-gray-400 whitespace-nowrap">{formatDate(row.tanggal_induction)}</td>
                  <td className="px-3 py-2 whitespace-nowrap">
                    <p className="text-gray-700 dark:text-gray-200">{formatDate(row.berlaku_sampai)}</p>
                    <span className={`${badge} ${statusTone[row.status]} mt-0.5`}>{INDUCTION_STATUS_LABELS[row.status]}</span>
                  </td>
                  <td className="px-3 py-2">
                    <button onClick={() => setHistoryOf(row)} title="Lihat riwayat induction orang ini"
                      className="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-xs font-medium text-[#1A365D] dark:text-blue-300 hover:bg-[#1A365D]/10 whitespace-nowrap">
                      <History size={13} /> {row.urutan ?? 1} dari {row.jumlah ?? 1}
                    </button>
                  </td>
                  <td className="px-3 py-2 text-right whitespace-nowrap">
                    <button onClick={() => setEditing(row)} title="Ubah" aria-label={`Ubah ${row.no_reg}`} className="p-1.5 text-gray-400 hover:text-amber-600 rounded-md"><Edit size={14} /></button>
                    <button onClick={() => setDeleting(row)} title="Hapus" aria-label={`Hapus ${row.no_reg}`} className="p-1.5 text-gray-400 hover:text-red-600 rounded-md"><Trash2 size={14} /></button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>

        {pagination && pagination.last_page > 1 && (
          <div className="flex items-center justify-between px-4 py-3 border-t border-gray-200 dark:border-gray-800 text-xs text-gray-500 dark:text-gray-400">
            <span>Halaman {pagination.current_page} dari {pagination.last_page} · {pagination.total} catatan</span>
            <div className="flex gap-1">
              <button onClick={() => setPage((p) => Math.max(1, p - 1))} disabled={pagination.current_page === 1} aria-label="Halaman sebelumnya" className="p-1.5 disabled:opacity-30"><ChevronLeft size={18} /></button>
              <button onClick={() => setPage((p) => Math.min(pagination.last_page, p + 1))} disabled={pagination.current_page === pagination.last_page} aria-label="Halaman berikutnya" className="p-1.5 disabled:opacity-30"><ChevronRight size={18} /></button>
            </div>
          </div>
        )}
      </div>

      {editing && <InductionForm record={editing === 'new' ? null : editing} onClose={() => setEditing(null)} onSaved={() => { setEditing(null); refresh(); }} />}
      {historyOf && <InductionHistory record={historyOf} onClose={() => setHistoryOf(null)} />}
      {importing && <ImportInductions onClose={() => setImporting(false)} onDone={refresh} />}

      {deleting && (
        <Modal title="Hapus catatan induction" onClose={() => setDeleting(null)} footer={(
          <>
            <Button variant="outline" size="sm" onClick={() => setDeleting(null)} disabled={remove.isPending}>Batal</Button>
            <Button size="sm" onClick={() => remove.mutate(deleting.id)} isLoading={remove.isPending} variant="danger">Ya, hapus</Button>
          </>
        )}>
          <p className="text-sm text-gray-600 dark:text-gray-300">
            Hapus catatan <span className="font-semibold">{deleting.no_reg}</span> atas nama {deleting.nama}? Catatan yang dihapus tidak bisa dikembalikan.
          </p>
        </Modal>
      )}
    </div>
  );
}

function InductionForm({ record, onClose, onSaved }: { record: InductionRecord | null; onClose: () => void; onSaved: () => void }) {
  const [form, setForm] = useState<InductionPayload>(record ? {
    no_reg: record.no_reg, nama: record.nama, nik: record.nik, kontraktor: record.kontraktor || '',
    tanggal_induction: record.tanggal_induction, berlaku_sampai: record.berlaku_sampai, keterangan: record.keterangan || '',
  } : { ...emptyForm, tanggal_induction: todayIso(), berlaku_sampai: addMonths(todayIso(), 6) });
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [numberTouched, setNumberTouched] = useState(Boolean(record));

  const set = (key: keyof InductionPayload, value: string) => {
    setForm((f) => ({ ...f, [key]: value }));
    setErrors((e) => ({ ...e, [key]: '' }));
  };

  // A new record gets the next number of the register, until the admin types one.
  useEffect(() => {
    if (record || numberTouched || !form.tanggal_induction) return;
    let active = true;
    getNextInductionNumber(form.tanggal_induction)
      .then((noReg) => { if (active) setForm((f) => ({ ...f, no_reg: noReg })); })
      .catch(() => {});
    return () => { active = false; };
  }, [record, numberTouched, form.tanggal_induction]);

  const save = useMutation({
    mutationFn: () => (record ? updateInduction(record.id, form) : createInduction(form)),
    onSuccess: () => { toast.success(record ? 'Catatan diperbarui' : 'Safety induction dicatat'); onSaved(); },
    onError: (err) => { setErrors(apiFieldErrors(err)); toast.error(apiErrorMessage(err, 'Gagal menyimpan')); },
  });

  const field = (key: keyof InductionPayload, label: string, props: React.InputHTMLAttributes<HTMLInputElement> = {}) => (
    <div>
      <label htmlFor={`ind-${key}`} className={labelClass}>{label}</label>
      <input id={`ind-${key}`} value={form[key] || ''} onChange={(e) => set(key, e.target.value)} className={inputClass} disabled={save.isPending} {...props} />
      {errors[key] && <p className="text-red-500 text-xs mt-1">{errors[key]}</p>}
    </div>
  );

  return (
    <Modal title={record ? 'Ubah catatan induction' : 'Catat safety induction'} onClose={onClose} footer={(
      <>
        <Button variant="outline" size="sm" onClick={onClose} disabled={save.isPending}>Batal</Button>
        <Button size="sm" onClick={() => save.mutate()} isLoading={save.isPending}>Simpan</Button>
      </>
    )}>
      <div className="space-y-4">
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          {field('nama', 'Nama', { placeholder: 'Nama peserta' })}
          {field('nik', 'NIK', { placeholder: '16 angka', inputMode: 'numeric' })}
        </div>
        {field('kontraktor', 'Kontraktor', { placeholder: 'Nama perusahaan' })}
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          {field('tanggal_induction', 'Tanggal Induction', { type: 'date' })}
          <div>
            {field('berlaku_sampai', 'Berlaku sampai', { type: 'date' })}
            <div className="flex gap-1.5 mt-1.5">
              {[6, 12].map((months) => (
                <button key={months} type="button" disabled={!form.tanggal_induction || save.isPending}
                  onClick={() => set('berlaku_sampai', addMonths(form.tanggal_induction, months))}
                  className="px-2 py-1 rounded-lg text-[11px] font-medium border border-gray-300 dark:border-gray-700 text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-800 disabled:opacity-40">
                  {months === 6 ? '6 bulan' : '1 tahun'}
                </button>
              ))}
            </div>
          </div>
        </div>
        <div>
          <label htmlFor="ind-no_reg" className={labelClass}>No. Reg</label>
          <input id="ind-no_reg" value={form.no_reg} onChange={(e) => { setNumberTouched(true); set('no_reg', e.target.value); }}
            placeholder="112/INL/ID-SI/VII/2025" className={inputClass} disabled={save.isPending} />
          {errors.no_reg
            ? <p className="text-red-500 text-xs mt-1">{errors.no_reg}</p>
            : !record && !numberTouched && <p className="text-[11px] text-gray-500 dark:text-gray-400 mt-1">Nomor berikutnya menurut register. Bisa diganti.</p>}
        </div>
        {field('keterangan', 'Keterangan (opsional)', { placeholder: 'Catatan tambahan' })}
      </div>
    </Modal>
  );
}

function InductionHistory({ record, onClose }: { record: InductionRecord; onClose: () => void }) {
  const { data: history, isLoading } = useQuery({ queryKey: ['induction-history', record.nik], queryFn: () => getInductionHistory(record.nik) });

  return (
    <Modal wide title={`Riwayat induction: ${record.nama}`} onClose={onClose} footer={<Button variant="outline" size="sm" onClick={onClose}>Tutup</Button>}>
      <p className="text-xs text-gray-500 dark:text-gray-400 mb-3">NIK {record.nik}{history ? ` · ${history.length} kali safety induction` : ''}</p>
      {isLoading ? <p className="text-sm text-gray-400 text-center py-6">Memuat...</p> : (
        <ol className="space-y-2">
          {(history || []).map((row) => (
            <li key={row.id} className={`rounded-xl border p-3 ${row.id === record.id ? 'border-[#1A365D] dark:border-blue-500 bg-[#1A365D]/5 dark:bg-blue-900/15' : 'border-gray-200 dark:border-gray-700'}`}>
              <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <span className="text-sm font-bold text-gray-800 dark:text-white">Induction ke-{row.urutan}</span>
                <span className="text-sm font-semibold text-[#1A365D] dark:text-blue-300">{row.no_reg}</span>
                <span className={`${badge} ${statusTone[row.status]} ml-auto`}>{INDUCTION_STATUS_LABELS[row.status]}</span>
              </div>
              <p className="text-xs text-gray-500 dark:text-gray-400 mt-1">
                {formatDate(row.tanggal_induction)} s.d. {formatDate(row.berlaku_sampai)} · {row.kontraktor || 'Kontraktor tidak dicatat'}
              </p>
            </li>
          ))}
        </ol>
      )}
    </Modal>
  );
}

function ImportInductions({ onClose, onDone }: { onClose: () => void; onDone: () => void }) {
  const [file, setFile] = useState<File | null>(null);
  const [problems, setProblems] = useState<string[]>([]);
  const [summary, setSummary] = useState('');

  const run = useMutation({
    mutationFn: () => importInductions(file as File),
    onSuccess: (res) => {
      toast.success(res.message);
      setSummary(res.message);
      setProblems(res.errors || []);
      onDone();
      if (!res.errors?.length) onClose();
    },
    onError: (err) => toast.error(apiErrorMessage(err, 'Impor gagal')),
  });

  const downloadTemplate = () => {
    const rows = [
      ['No. Reg', 'Nama', 'NIK', 'Kontraktor', 'Tanggal Induction', 'Berlaku sampai'],
      ['001/INL/ID-SI/I/2026', 'Nama Peserta', '1208000000000001', 'Nama Kontraktor', '2026-01-05', '2026-07-06'],
    ];
    const link = document.createElement('a');
    link.href = URL.createObjectURL(new Blob([rows.map((r) => r.join(',')).join('\n')], { type: 'text/csv' }));
    link.download = 'template_safety_induction.csv';
    link.click();
    URL.revokeObjectURL(link.href);
  };

  return (
    <Modal title="Impor register dari Excel" onClose={onClose} footer={(
      <>
        <Button variant="outline" size="sm" onClick={onClose} disabled={run.isPending}>Tutup</Button>
        <Button size="sm" onClick={() => run.mutate()} isLoading={run.isPending} disabled={!file}>Mulai impor</Button>
      </>
    )}>
      <div className="space-y-4">
        <div className="rounded-xl border border-blue-200 dark:border-blue-900/40 bg-blue-50 dark:bg-blue-950/20 p-3.5 text-xs text-blue-800 dark:text-blue-300 space-y-1.5">
          <p>Kolom yang dibaca: <strong>No. Reg, Nama, NIK, Kontraktor, Tanggal Induction, Berlaku sampai</strong>. Urutan kolom bebas, dan baris judul boleh berada di bawah judul lembar.</p>
          <p>No. Reg yang sudah ada di register diperbarui, yang belum ada ditambahkan.</p>
          <p>Tanggal paling aman berupa sel bertipe tanggal atau teks YYYY-MM-DD.</p>
          <button type="button" onClick={downloadTemplate} className="font-bold underline">Unduh template CSV</button>
        </div>

        <label className="flex flex-col items-center gap-2 border-2 border-dashed border-gray-300 dark:border-gray-700 rounded-2xl p-6 text-center cursor-pointer hover:border-[#1A365D]">
          <Upload size={28} className="text-gray-400" />
          <span className="text-sm font-semibold text-gray-700 dark:text-gray-200">{file ? file.name : 'Pilih file .xlsx, .xls, atau .csv'}</span>
          <span className="text-xs text-gray-500 dark:text-gray-400">Paling besar 5 MB</span>
          <input type="file" accept=".xlsx,.xls,.csv" className="hidden" onChange={(e) => { setFile(e.target.files?.[0] || null); setProblems([]); setSummary(''); }} />
        </label>

        {summary && <p className="text-sm font-medium text-gray-700 dark:text-gray-200">{summary}</p>}
        {problems.length > 0 && (
          <div className="rounded-xl border border-amber-200 dark:border-amber-900/40 bg-amber-50 dark:bg-amber-950/20 p-3.5 text-xs text-amber-800 dark:text-amber-300">
            <p className="font-semibold mb-1">Baris yang dilewati:</p>
            <ul className="max-h-40 overflow-y-auto space-y-0.5 list-disc pl-4">{problems.map((p, i) => <li key={i}>{p}</li>)}</ul>
          </div>
        )}
      </div>
    </Modal>
  );
}
