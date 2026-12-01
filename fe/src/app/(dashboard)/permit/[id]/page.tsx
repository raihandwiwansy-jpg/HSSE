'use client';

import { useEffect, useState } from 'react';
import dynamic from 'next/dynamic';
import { useParams, useRouter } from 'next/navigation';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { toast } from 'react-toastify';
import {
  ArrowLeft, FileText, MapPin, Calendar, Clock, User, ClipboardList, AlertTriangle, Printer, X, Trash2,
  Activity, ClipboardCheck, PenLine, Stamp, Shield, HardHat, CircleCheck, Eye, History, Save,
} from 'lucide-react';
import { deletePermit, getPermitById, savePermitForm } from '@/lib/api/permit';
import { Permit, PermitSignature } from '@/types';
import Button from '@/components/ui/Button';
import StatusBadge from '@/components/ui/StatusBadge';
import WifiLoader from '@/components/ui/WifiLoader';
import Portal from '@/components/ui/Portal';
import PermitActionPanel from '@/components/permit/PermitActionPanel';
import PermitForm from '@/components/permit/PermitForm';
import PermitModal from '@/components/permit/PermitModal';
import JsaForm from '@/components/permit/JsaForm';
import { PermitFormMode } from '@/components/permit/PermitFormContext';
import { PERMIT_TYPES } from '@/components/permit/hseChecklists';

const PermitPrintView = dynamic(() => import('@/components/permit/PermitPrintView'), { ssr: false });
const JsaPrintView = dynamic(() => import('@/components/permit/JsaPrintView'), { ssr: false });

// INLHO/HSE-DP/011. finish_reported and hse_closed are both "pengesahan selesai".
const STAGES = [
  { label: 'Permintaan', who: 'Pemohon', icon: FileText, statuses: ['draft'] },
  { label: 'Pemeriksaan', who: 'HSSE', icon: ClipboardCheck, statuses: ['submitted'] },
  { label: 'Isi Form', who: 'Pemohon', icon: PenLine, statuses: ['need_forms'] },
  { label: 'Verifikasi', who: 'HSSE', icon: Stamp, statuses: ['forms_submitted'] },
  { label: 'Persetujuan', who: 'Pemilik lokasi', icon: Shield, statuses: ['hse_approved'] },
  { label: 'Izin Berlaku', who: 'Pekerjaan berjalan', icon: HardHat, statuses: ['active'] },
  { label: 'Pengesahan Selesai', who: 'HSSE, pemilik lokasi', icon: ClipboardList, statuses: ['finish_reported', 'hse_closed'] },
  { label: 'Selesai', who: 'Arsip', icon: CircleCheck, statuses: ['completed'] },
];

const HISTORY_LABELS: Record<string, string> = {
  submit: 'Permintaan diajukan ke HSSE',
  hse_return_request: 'HSSE mengembalikan permintaan',
  hse_reject: 'HSSE menolak izin',
  hse_require: 'HSSE menetapkan persyaratan izin',
  submit_forms: 'Form dikirim ke HSSE',
  hse_return_forms: 'HSSE mengembalikan form',
  hse_approve: 'HSSE menyetujui (pemberi izin)',
  owner_reject: 'Pemilik lokasi menolak izin',
  owner_return: 'Pemilik lokasi mengembalikan izin',
  owner_approve: 'Pemilik lokasi menyetujui',
  revalidation_request: 'Pemohon meminta validasi ulang',
  revalidation_approve: 'Validasi ulang disahkan',
  report_finish: 'Pemohon melaporkan pekerjaan selesai',
  close_return: 'Penyelesaian dikembalikan, izin kembali berlaku',
  hse_close: 'HSSE mengesahkan penyelesaian',
  owner_close: 'Pemilik lokasi mengesahkan penyelesaian',
};

const formatDateTime = (value?: string | null) =>
  value
    ? new Date(value).toLocaleString('id-ID', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' })
    : '-';

type OpenForm = { permit: Permit; mode: PermitFormMode };

export default function PermitDetailPage() {
  const params = useParams();
  const router = useRouter();
  const qc = useQueryClient();

  const [openForm, setOpenForm] = useState<OpenForm | null>(null);
  const [formData, setFormData] = useState<Record<string, unknown>>({});
  const [jsaMode, setJsaMode] = useState<'edit' | 'view' | null>(null);
  const [jsaRows, setJsaRows] = useState<any[]>([]);
  const [printPermit, setPrintPermit] = useState<Permit | null>(null);
  const [printJsa, setPrintJsa] = useState(false);
  const [confirmDelete, setConfirmDelete] = useState(false);

  const { data, isLoading } = useQuery({
    queryKey: ['permit', params.id],
    queryFn: () => getPermitById(Number(params.id)),
  });
  const p: Permit | undefined = data?.data?.data;

  // A special permit has no page of its own: it is handled inside its GWP.
  useEffect(() => {
    if (p?.parent_id) router.replace(`/permit/${p.parent_id}`);
  }, [p?.parent_id, router]);

  const refresh = () => {
    qc.invalidateQueries({ queryKey: ['permit', params.id] });
    qc.invalidateQueries({ queryKey: ['permits'] });
  };

  const saveForm = useMutation({
    mutationFn: ({ id, detail }: { id: number; detail: Record<string, unknown> }) => savePermitForm(id, detail),
    onSuccess: () => {
      refresh();
      toast.success('Form disimpan');
      setOpenForm(null);
      setJsaMode(null);
    },
    onError: (e: any) => toast.error(e?.response?.data?.message || 'Gagal menyimpan form'),
  });

  const remove = useMutation({
    mutationFn: deletePermit,
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['permits'] });
      toast.success('Permit dihapus');
      router.push('/permit');
    },
    onError: (e: any) => toast.error(e?.response?.data?.message || 'Gagal menghapus permit'),
  });

  if (isLoading || p?.parent_id) {
    return (
      <div className="flex items-center justify-center min-h-[400px]">
        <WifiLoader text="Memuat detail izin..." />
      </div>
    );
  }

  if (!p) {
    return (
      <div className="text-center py-16">
        <div className="w-20 h-20 mx-auto mb-4 rounded-2xl bg-gray-100 dark:bg-gray-900 flex items-center justify-center">
          <FileText size={36} className="text-gray-300" />
        </div>
        <p className="text-gray-500 font-medium mb-1">Permit tidak ditemukan</p>
        <p className="text-xs text-gray-400 mb-4">Permit sudah dihapus, atau Anda tidak punya akses ke permit ini.</p>
        <Button variant="outline" size="sm" onClick={() => router.push('/permit')}><ArrowLeft size={14} /> Ke daftar permit</Button>
      </div>
    );
  }

  const can = p.abilities;
  const detail = p.detail?.detail_data || {};
  const children = p.children || [];
  const workflow = p.workflow_data || {};
  const jsa = Array.isArray(detail.jsa_tahapan) ? (detail.jsa_tahapan as any[]) : [];
  const stageIndex = STAGES.findIndex((s) => s.statuses.includes(p.status));
  const rejected = p.status === 'rejected';
  // HSE has reviewed the request, so the list of required documents is known.
  const reviewed = !!p.hse_reviewed_at || children.length > 0 || !['draft', 'submitted', 'rejected'].includes(p.status);

  // Which way a document opens for this user at this stage.
  const formMode: PermitFormMode = can?.fill_forms ? 'fill' : can?.edit_hse_fields ? 'hse' : 'view';
  const canEditForms = formMode !== 'view';

  const openPermitForm = (permit: Permit) => {
    setFormData({ ...(permit.detail?.detail_data || {}) });
    setOpenForm({ permit, mode: formMode });
  };
  const openJsa = () => {
    setJsaRows(jsa);
    setJsaMode(canEditForms ? 'edit' : 'view');
  };
  // Closure sign-offs and the pemohon live on the GWP; the printed special permit needs them too.
  const printable = (permit: Permit): Permit =>
    permit.id === p.id ? p : { ...permit, user: p.user, completion_data: p.completion_data };

  const documents = [
    { key: 'gwp', permit: p, filled: !!workflow.filled },
    ...children.map((child) => ({ key: `child-${child.id}`, permit: child, filled: !!child.workflow_data?.filled })),
  ];

  return (
    <>
      <div className="max-w-5xl mx-auto space-y-4 sm:space-y-6 animate-fade-in-up">
        {/* Header */}
        <div className="flex items-start gap-3">
          <button onClick={() => router.push('/permit')} className="p-2 text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-xl" aria-label="Kembali ke daftar permit">
            <ArrowLeft size={20} />
          </button>
          <div className="min-w-0">
            <div className="flex items-center gap-2 flex-wrap">
              <h1 className="text-lg sm:text-2xl font-bold text-gray-800 dark:text-white">{p.permit_number}</h1>
              <StatusBadge status={p.status} size="md" />
            </div>
            <p className="text-sm text-gray-700 dark:text-gray-300 mt-0.5">{p.judul}</p>
            <div className="flex items-center gap-1.5 flex-wrap mt-1.5">
              {[p, ...children].map((permit) => (
                <span key={permit.id} className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-gray-100 dark:bg-gray-700 ${PERMIT_TYPES[permit.jenis]?.color || ''}`}>
                  {PERMIT_TYPES[permit.jenis]?.icon} {PERMIT_TYPES[permit.jenis]?.short || permit.jenis}
                </span>
              ))}
              {reviewed && p.jsa_required && (
                <span className="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300">JSA</span>
              )}
            </div>
          </div>
        </div>

        {/* Stage timeline */}
        <Card title="Tahapan Izin Kerja" icon={<Activity size={14} />}>
          <div className="overflow-x-auto -mx-2 px-2 pb-1">
            <ol className="flex items-start min-w-[720px]">
              {STAGES.map((stage, i) => {
                const Icon = stage.icon;
                const done = !rejected && i < stageIndex;
                const current = !rejected && i === stageIndex;
                return (
                  <li key={stage.label} className="flex-1 flex flex-col items-center relative">
                    {i > 0 && (
                      <span className={`absolute top-[18px] right-1/2 w-full h-0.5 -z-0 ${done || current ? 'bg-blue-500' : 'bg-gray-200 dark:bg-gray-700'}`} />
                    )}
                    <span className={`relative z-10 w-9 h-9 rounded-full flex items-center justify-center border-2 ${
                      current ? 'bg-blue-600 border-blue-600 text-white ring-4 ring-blue-500/20'
                        : done ? 'bg-blue-50 dark:bg-blue-900/40 border-blue-500 text-blue-600 dark:text-blue-300'
                        : 'bg-white dark:bg-gray-900 border-gray-200 dark:border-gray-700 text-gray-400'
                    }`}>
                      <Icon size={16} />
                    </span>
                    <span className={`mt-2 text-[11px] font-semibold text-center leading-tight ${current ? 'text-blue-700 dark:text-blue-300' : done ? 'text-gray-700 dark:text-gray-300' : 'text-gray-400'}`}>{stage.label}</span>
                    <span className="text-[10px] text-gray-400 text-center leading-tight">{stage.who}</span>
                  </li>
                );
              })}
            </ol>
          </div>
          {rejected && (
            <p className="mt-3 p-2.5 rounded-lg bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 text-xs text-red-700 dark:text-red-300 flex items-start gap-1.5">
              <AlertTriangle size={14} className="mt-0.5 shrink-0" />
              <span>Izin kerja ditolak{p.catatan_reject ? `: ${p.catatan_reject}` : '.'}</span>
            </p>
          )}
        </Card>

        {/* A note from whoever sent the permit back */}
        {!rejected && p.catatan_reject && (
          <div className="bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 rounded-2xl p-4 text-sm text-amber-900 dark:text-amber-100">
            <p className="font-semibold flex items-center gap-1.5"><AlertTriangle size={14} /> Dikembalikan untuk diperbaiki</p>
            <p className="whitespace-pre-wrap mt-1">{p.catatan_reject}</p>
          </div>
        )}

        <PermitActionPanel key={`${p.status}-${p.updated_at}`} permit={p} onChanged={refresh} />

        {/* Documents of the package */}
        <Card title="Dokumen Izin" icon={<ClipboardList size={14} />}>
          {!reviewed && (
            <p className="text-xs text-gray-500 dark:text-gray-400">
              Izin khusus dan JSA yang perlu dilengkapi akan muncul di sini setelah HSSE memeriksa permintaan.
            </p>
          )}
          <ul className="divide-y divide-gray-100 dark:divide-gray-800">
            {documents.map(({ key, permit, filled }) => {
              const type = PERMIT_TYPES[permit.jenis];
              return (
                <DocumentRow
                  key={key}
                  icon={type?.icon || '📋'}
                  title={`${type?.label || permit.jenis} (${type?.short || permit.jenis})`}
                  subtitle={`${permit.permit_number} · ${type?.doc || ''}`}
                  state={!reviewed ? null : filled ? 'Sudah diisi' : 'Belum diisi'}
                  filled={filled}
                  actionLabel={formMode === 'fill' ? (filled ? 'Ubah' : 'Isi Form') : formMode === 'hse' ? 'Periksa' : 'Lihat'}
                  primary={formMode === 'fill' && !filled}
                  onOpen={() => openPermitForm(permit)}
                  onPrint={() => setPrintPermit(printable(permit))}
                />
              );
            })}
            {reviewed && p.jsa_required && (
              <DocumentRow
                icon="📝"
                title="Job Safety Analysis (JSA)"
                subtitle={jsa.length ? `${jsa.length} tahapan pekerjaan` : 'Analisis bahaya tiap tahapan pekerjaan'}
                state={jsa.length ? 'Sudah diisi' : 'Belum diisi'}
                filled={jsa.length > 0}
                actionLabel={formMode === 'fill' ? (jsa.length ? 'Ubah' : 'Isi JSA') : formMode === 'hse' ? 'Periksa' : 'Lihat'}
                primary={formMode === 'fill' && jsa.length === 0}
                onOpen={openJsa}
                onPrint={jsa.length ? () => setPrintJsa(true) : undefined}
              />
            )}
          </ul>
        </Card>

        {/* Request data */}
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4">
          <Card title="Data Pekerjaan" icon={<FileText size={14} />}>
            <Row icon={<MapPin size={12} />} label="Lokasi" value={p.lokasi} />
            <Row icon={<Calendar size={12} />} label="Tanggal" value={new Date(p.tanggal).toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })} />
            <Row icon={<Clock size={12} />} label="Waktu" value={p.pukul_mulai ? `${p.pukul_mulai.slice(0, 5)} - ${p.pukul_selesai?.slice(0, 5) || '?'}` : '-'} />
            <Row label="Pekerjaan" value={(detail.deskripsi_pekerjaan as string) || p.deskripsi || '-'} wrap />
            <Row label="Peralatan" value={(detail.peralatan as string) || '-'} wrap />
          </Card>
          <Card title="Pihak Terkait" icon={<User size={14} />}>
            <Row label="Pemohon" value={p.user?.name || '-'} />
            <Row label="Dept / CV" value={p.departemen || p.user?.perusahaan || '-'} />
            <Row
              label="Pemilik lokasi"
              value={p.location?.owners?.length ? p.location.owners.map((o) => o.nama).join(', ') : 'Belum ditetapkan (disetujui Supervisor)'}
              wrap
            />
            <Row label="Dibuat" value={formatDateTime(p.created_at)} />
          </Card>
        </div>

        {/* Approvals */}
        {(workflow.signatures || workflow.hse_review) && (
          <Card title="Persetujuan" icon={<Stamp size={14} />}>
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
              <SignatureBox role="A. Pemohon Izin" signature={workflow.signatures?.pemohon} />
              <SignatureBox role="B. Pemilik Lokasi" signature={workflow.signatures?.pemilik} />
              <SignatureBox role="C. Pemberi Izin (HSSE)" signature={workflow.signatures?.hse} />
            </div>
            {p.catatan && (
              <p className="text-xs text-gray-600 dark:text-gray-400 whitespace-pre-wrap"><span className="font-semibold">Catatan:</span> {p.catatan}</p>
            )}
          </Card>
        )}

        {/* GWP section F */}
        {!!workflow.revalidations?.length && (
          <Card title="Validasi Ulang per Shift" icon={<Clock size={14} />}>
            <div className="overflow-x-auto">
              <table className="w-full text-xs text-left min-w-[520px]">
                <thead>
                  <tr className="text-[10px] uppercase tracking-wider text-gray-500 border-b border-gray-200 dark:border-gray-700">
                    <th className="py-2 pr-3">No</th><th className="py-2 pr-3">Shift</th><th className="py-2 pr-3">Tanggal</th>
                    <th className="py-2 pr-3">Pemohon</th><th className="py-2 pr-3">Pemilik Lokasi</th><th className="py-2">Pemberi Izin</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-gray-100 dark:divide-gray-800 text-gray-700 dark:text-gray-300">
                  {workflow.revalidations.map((row) => (
                    <tr key={row.no}>
                      <td className="py-2 pr-3">{row.no}</td>
                      <td className="py-2 pr-3">{row.shift}</td>
                      <td className="py-2 pr-3">{row.tanggal} {row.pukul}</td>
                      <td className="py-2 pr-3">{row.pemohon?.nama}</td>
                      <td className="py-2 pr-3">{row.pemilik?.nama || <span className="text-amber-600">Menunggu</span>}</td>
                      <td className="py-2">{row.hse?.nama || <span className="text-amber-600">Menunggu</span>}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </Card>
        )}

        {/* Closure sign-offs */}
        {!!p.completion_data?.role_completion && ['finish_reported', 'hse_closed', 'completed'].includes(p.status) && (
          <Card title="Pengesahan Setelah Selesai Bekerja" icon={<CircleCheck size={14} />}>
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
              <ClosureBox role="A. Pemohon" nama={p.completion_data.user_nama} at={p.completion_data.user_completed_at} />
              <ClosureBox role="B. HSSE" nama={p.completion_data.admin_hse_nama} at={p.completion_data.admin_completed_at} />
              <ClosureBox role="C. Pemilik Lokasi" nama={p.completion_data.supervisor_nama} at={p.completion_data.supervisor_completed_at} />
            </div>
          </Card>
        )}

        {/* History */}
        {!!workflow.history?.length && (
          <Card title="Riwayat" icon={<History size={14} />}>
            <ol className="space-y-2.5">
              {workflow.history.map((entry, i) => (
                <li key={i} className="flex gap-3 text-xs">
                  <span className="w-32 shrink-0 text-gray-400">{formatDateTime(entry.at)}</span>
                  <span className="text-gray-700 dark:text-gray-300">
                    <span className="font-semibold">{HISTORY_LABELS[entry.action] || entry.action}</span>
                    <span className="text-gray-500"> · {entry.by}</span>
                    {entry.catatan && <span className="block text-gray-500 whitespace-pre-wrap">{entry.catatan}</span>}
                  </span>
                </li>
              ))}
            </ol>
          </Card>
        )}

        {can?.delete && (
          <div className="flex justify-end pt-2">
            <Button variant="danger" size="sm" onClick={() => setConfirmDelete(true)}><Trash2 size={14} /> Hapus Permit</Button>
          </div>
        )}
      </div>

      {/* A permit form (GWP or special permit) */}
      <PermitModal
        isOpen={openForm !== null}
        onClose={() => setOpenForm(null)}
        title={openForm ? `${PERMIT_TYPES[openForm.permit.jenis]?.label} · ${openForm.permit.permit_number}` : ''}
        docNo={openForm ? PERMIT_TYPES[openForm.permit.jenis]?.doc : ''}
      >
        {openForm && (
          <>
            <PermitForm
              jenis={openForm.permit.jenis}
              data={formData}
              onChange={setFormData}
              mode={openForm.mode}
              // The pemohon may type the name on their own approval row (the system fills it
              // if left blank); the rows of HSSE and pemilik lokasi are always signed in the app.
              autoFields={openForm.mode === 'fill' ? openForm.permit.protected_fields : openForm.permit.signature_fields}
            />
            <ModalFooter
              onClose={() => setOpenForm(null)}
              onSave={openForm.mode === 'view' ? undefined : () => saveForm.mutate({ id: openForm.permit.id, detail: formData })}
              saving={saveForm.isPending}
            />
          </>
        )}
      </PermitModal>

      {/* JSA of the package */}
      <PermitModal isOpen={jsaMode !== null} onClose={() => setJsaMode(null)} title={`Job Safety Analysis · ${p.permit_number}`} docNo="JSA">
        {jsaMode && (
          <>
            <fieldset disabled={jsaMode === 'view'} className="min-w-0 border-0 p-0 m-0">
              <JsaForm value={jsaRows} onChange={setJsaRows} />
            </fieldset>
            <ModalFooter
              onClose={() => setJsaMode(null)}
              onSave={jsaMode === 'view' ? undefined : () => saveForm.mutate({ id: p.id, detail: { jsa_tahapan: jsaRows } })}
              saving={saveForm.isPending}
            />
          </>
        )}
      </PermitModal>

      {printPermit && (
        <PrintOverlay title={`Cetak ${PERMIT_TYPES[printPermit.jenis]?.short || ''} ${printPermit.permit_number}`} onClose={() => setPrintPermit(null)}>
          <PermitPrintView permit={printPermit} />
        </PrintOverlay>
      )}
      {printJsa && (
        <PrintOverlay title="Cetak JSA" onClose={() => setPrintJsa(false)}>
          <JsaPrintView permit={p} />
        </PrintOverlay>
      )}

      {confirmDelete && (
        <Portal>
          <div className="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4 animate-fade-in" onClick={() => setConfirmDelete(false)}>
            <div className="absolute inset-0 bg-black/50 backdrop-blur-sm" />
            <div className="relative bg-white dark:bg-gray-900 rounded-2xl p-5 sm:p-6 max-w-sm w-full shadow-2xl space-y-4" onClick={(e) => e.stopPropagation()}>
              <div>
                <h3 className="font-bold text-gray-800 dark:text-white">Hapus permit {p.permit_number}?</h3>
                <p className="text-xs text-gray-500 mt-1">
                  GWP ini{children.length ? `, ${children.length} izin khusus di dalamnya,` : ''} dan seluruh isinya dihapus permanen.
                </p>
              </div>
              <div className="flex items-center gap-2 justify-end">
                <Button variant="outline" size="sm" onClick={() => setConfirmDelete(false)}>Batal</Button>
                <Button variant="danger" size="sm" onClick={() => remove.mutate(p.id)} isLoading={remove.isPending}><Trash2 size={14} /> Ya, Hapus</Button>
              </div>
            </div>
          </div>
        </Portal>
      )}
    </>
  );
}

function Card({ title, icon, children }: { title: string; icon?: React.ReactNode; children: React.ReactNode }) {
  return (
    <section className="bg-white dark:bg-gray-900/50 rounded-2xl p-4 sm:p-5 border border-gray-200/80 dark:border-gray-800 shadow-sm space-y-3">
      <h2 className="font-bold text-gray-800 dark:text-white text-sm flex items-center gap-2 pb-2 border-b border-gray-100 dark:border-gray-800">
        {icon && <span className="p-1.5 rounded-lg bg-blue-50 dark:bg-blue-950/40 text-blue-600 dark:text-blue-400">{icon}</span>}
        {title}
      </h2>
      {children}
    </section>
  );
}

function Row({ label, value, icon, wrap }: { label: string; value: string; icon?: React.ReactNode; wrap?: boolean }) {
  return (
    <div className="flex items-start gap-2 text-xs py-1">
      <span className="w-28 shrink-0 text-gray-500 dark:text-gray-400 flex items-center gap-1.5">{icon}{label}</span>
      <span className={`font-semibold text-gray-800 dark:text-white min-w-0 ${wrap ? 'whitespace-pre-wrap break-words' : 'truncate'}`}>{value}</span>
    </div>
  );
}

function DocumentRow({ icon, title, subtitle, state, filled, actionLabel, primary, onOpen, onPrint }: {
  icon: string; title: string; subtitle: string; state: string | null; filled: boolean;
  actionLabel: string; primary: boolean; onOpen: () => void; onPrint?: () => void;
}) {
  return (
    <li className="flex items-center gap-3 py-2.5">
      <span className="w-9 h-9 shrink-0 rounded-lg bg-gray-100 dark:bg-gray-800 flex items-center justify-center text-base" aria-hidden>{icon}</span>
      <div className="min-w-0 flex-1">
        <p className="text-sm font-semibold text-gray-800 dark:text-white truncate">{title}</p>
        <p className="text-[11px] text-gray-500 truncate">{subtitle}</p>
      </div>
      {state && (
        <span className={`hidden sm:inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold ${filled ? 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400' : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-400'}`}>
          {state}
        </span>
      )}
      <div className="flex items-center gap-1.5 shrink-0">
        <Button variant={primary ? 'primary' : 'outline'} size="sm" onClick={onOpen}>
          {actionLabel === 'Lihat' ? <Eye size={14} /> : <PenLine size={14} />} {actionLabel}
        </Button>
        {onPrint && (
          <button onClick={onPrint} title="Cetak" aria-label={`Cetak ${title}`} className="p-2 text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-800 rounded-lg">
            <Printer size={15} />
          </button>
        )}
      </div>
    </li>
  );
}

function SignatureBox({ role, signature }: { role: string; signature?: PermitSignature | null }) {
  return (
    <div className={`rounded-xl p-3 border ${signature ? 'border-green-200 dark:border-green-900/50 bg-green-50/60 dark:bg-green-900/10' : 'border-gray-200 dark:border-gray-800 bg-gray-50 dark:bg-gray-900/40'}`}>
      <p className="text-[10px] font-bold uppercase tracking-wider text-gray-500">{role}</p>
      {signature ? (
        <>
          <p className="text-sm font-semibold text-gray-800 dark:text-white mt-1">{signature.nama}</p>
          {signature.jabatan && <p className="text-[11px] text-gray-500">{signature.jabatan}</p>}
          <p className="text-[11px] text-gray-500 mt-0.5">{formatDateTime(signature.at)}</p>
        </>
      ) : (
        <p className="text-xs text-gray-400 mt-1">Belum disetujui</p>
      )}
    </div>
  );
}

function ClosureBox({ role, nama, at }: { role: string; nama?: unknown; at?: unknown }) {
  return (
    <div className={`rounded-xl p-3 border ${at ? 'border-green-200 dark:border-green-900/50 bg-green-50/60 dark:bg-green-900/10' : 'border-gray-200 dark:border-gray-800 bg-gray-50 dark:bg-gray-900/40'}`}>
      <p className="text-[10px] font-bold uppercase tracking-wider text-gray-500">{role}</p>
      {at ? (
        <>
          <p className="text-sm font-semibold text-gray-800 dark:text-white mt-1">{String(nama || '-')}</p>
          <p className="text-[11px] text-gray-500 mt-0.5">{String(at)}</p>
        </>
      ) : (
        <p className="text-xs text-gray-400 mt-1">Belum disahkan</p>
      )}
    </div>
  );
}

function ModalFooter({ onClose, onSave, saving }: { onClose: () => void; onSave?: () => void; saving: boolean }) {
  return (
    // Negative bottom offset: stick to the modal edge, over the scroll area's padding.
    <div className="sticky -bottom-3 sm:-bottom-6 z-20 bg-white dark:bg-gray-900 border-t border-gray-200 dark:border-gray-700 -mx-3 sm:-mx-6 -mb-3 sm:-mb-6 px-3 sm:px-6 py-3 flex items-center justify-between mt-4 rounded-b-2xl">
      <Button variant="outline" size="sm" onClick={onClose}><X size={14} /> {onSave ? 'Batal' : 'Tutup'}</Button>
      {onSave && <Button size="sm" onClick={onSave} isLoading={saving}><Save size={14} /> Simpan</Button>}
    </div>
  );
}

function PrintOverlay({ title, onClose, children }: { title: string; onClose: () => void; children: React.ReactNode }) {
  return (
    <Portal>
      <div className="fixed inset-0 z-[9999] bg-white overflow-y-auto" id="print-preview-container">
        <div id="print-toolbar" className="sticky top-0 z-10 flex items-center justify-between px-6 py-3 bg-white border-b border-gray-200 shadow-sm">
          <h2 className="text-lg font-bold text-gray-800">{title}</h2>
          <div className="flex items-center gap-2">
            <Button size="sm" onClick={() => window.print()}><Printer size={14} /> Cetak</Button>
            <Button variant="outline" size="sm" onClick={onClose}><X size={14} /> Tutup</Button>
          </div>
        </div>
        <div className="max-w-[210mm] mx-auto p-6">{children}</div>
      </div>
    </Portal>
  );
}
