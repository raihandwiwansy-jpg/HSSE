'use client';

import { useEffect, useState } from 'react';
import { useRouter } from 'next/navigation';
import { useMutation } from '@tanstack/react-query';
import { toast } from 'react-toastify';
import { CheckCircle, XCircle, Undo2, Send, Edit, Clock, ClipboardCheck, CircleCheck, RefreshCw } from 'lucide-react';
import {
  approveRevalidation, closePermit, hseReviewPermit, hseVerifyPermit, ownerApprovePermit,
  reportPermitFinish, requestRevalidation, submitPermit, submitPermitForms, Decision,
} from '@/lib/api/permit';
import { Permit, PermitJenis } from '@/types';
import { useAuth } from '@/hooks/useAuth';
import Button from '@/components/ui/Button';
import Checkbox from '@/components/ui/Checkbox';
import PermitCompletionForm from './PermitCompletionForm';
import { PERMIT_TYPES, SPECIAL_PERMITS } from './hseChecklists';
import { useFormLists } from '@/lib/formLists';

interface Props {
  /** The GWP (root) of the package, as returned by the API with `abilities`. */
  permit: Permit;
  onChanged: () => void;
}

type Run = (call: () => Promise<unknown>) => void;

const WAITING: Record<string, string> = {
  draft: 'Permintaan masih draft dan belum dikirim ke HSSE.',
  submitted: 'Menunggu HSSE memeriksa permintaan dan menentukan izin yang diperlukan.',
  need_forms: 'Menunggu pemohon melengkapi form.',
  forms_submitted: 'Menunggu HSSE memverifikasi form.',
  hse_approved: 'Menunggu persetujuan pemilik lokasi.',
  active: 'Izin berlaku. Pekerjaan sedang berjalan.',
  finish_reported: 'Pekerjaan dilaporkan selesai. Menunggu pengesahan HSSE.',
  hse_closed: 'Menunggu pengesahan pemilik lokasi.',
  completed: 'Izin kerja selesai dan diarsipkan.',
  rejected: 'Izin kerja ditolak.',
};

/**
 * The one place on the permit page where the current user acts. What it shows
 * follows `permit.abilities`, which the backend derives from the stage and
 * from who the user is (pemohon, HSSE, pemilik lokasi).
 */
export default function PermitActionPanel({ permit, onChanged }: Props) {
  const router = useRouter();
  const can = permit.abilities;

  const mutation = useMutation({
    mutationFn: (call: () => Promise<any>) => call(),
    onSuccess: (res) => {
      toast.success(res?.data?.message || 'Berhasil disimpan');
      onChanged();
    },
    onError: (e: any) => toast.error(e?.response?.data?.message || 'Gagal memproses'),
  });
  const run: Run = (call) => mutation.mutate(call as () => Promise<any>);
  const busy = mutation.isPending;

  if (!can) return null;

  const owners = permit.location?.owners?.map((o) => o.nama).join(', ');
  let body: React.ReactNode = null;

  if (can.submit) {
    body = (
      <Shell title="Kirim permintaan ke HSSE" hint="Periksa lagi data pekerjaan. Setelah dikirim, permintaan tidak bisa diubah kecuali dikembalikan HSSE.">
        <div className="flex flex-wrap gap-2">
          <Button size="sm" onClick={() => run(() => submitPermit(permit.id))} isLoading={busy}><Send size={14} /> Ajukan ke HSSE</Button>
          <Button variant="outline" size="sm" onClick={() => router.push(`/permit/${permit.id}/edit`)}><Edit size={14} /> Ubah Permintaan</Button>
        </div>
      </Shell>
    );
  } else if (can.hse_review) {
    body = <HseReview permit={permit} run={run} busy={busy} />;
  } else if (can.submit_forms) {
    body = (
      <Shell title="Lengkapi form, lalu kirim ke HSSE" hint="Isi semua dokumen pada daftar Dokumen Izin di bawah. Tombol kirim memeriksa kelengkapannya.">
        <Button size="sm" onClick={() => run(() => submitPermitForms(permit.id))} isLoading={busy}><Send size={14} /> Kirim Form ke HSSE</Button>
      </Shell>
    );
  } else if (can.hse_verify) {
    body = <HseVerify permit={permit} run={run} busy={busy} />;
  } else if (can.owner_approve) {
    body = (
      <Shell title="Persetujuan pemilik lokasi" hint="Dengan menyetujui, Anda menyatakan telah memeriksa lokasi ini dan pekerjaan dapat dilakukan.">
        <DecisionForm busy={busy} onDecide={(decision, catatan) => run(() => ownerApprovePermit(permit.id, { decision, catatan }))} />
      </Shell>
    );
  } else if (permit.status === 'active' && (can.report_finish || can.request_revalidation || can.hse_revalidate || can.owner_revalidate)) {
    body = <ActiveWork permit={permit} run={run} busy={busy} />;
  } else if (can.hse_close || can.owner_close) {
    body = <Closing permit={permit} role={can.hse_close ? 'admin' : 'supervisor'} run={run} busy={busy} />;
  }

  if (body) return <>{body}</>;

  return (
    <div className="flex items-start gap-2.5 bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-800 rounded-2xl p-4 text-sm text-gray-600 dark:text-gray-300">
      <Clock size={16} className="mt-0.5 shrink-0 text-gray-400" />
      <p>
        {WAITING[permit.status] || permit.status}
        {(permit.status === 'hse_approved' || permit.status === 'hse_closed') && owners ? ` Pemilik lokasi: ${owners}.` : ''}
        {permit.status === 'active' && permit.pending_revalidation ? ` Validasi ulang shift ${permit.pending_revalidation.shift} menunggu tanda tangan.` : ''}
      </p>
    </div>
  );
}

function Shell({ title, hint, children }: { title: string; hint?: string; children: React.ReactNode }) {
  return (
    <div className="bg-amber-50 dark:bg-amber-900/15 rounded-2xl p-4 sm:p-5 border border-amber-200 dark:border-amber-800/60 space-y-3">
      <div>
        <p className="text-[10px] font-bold uppercase tracking-widest text-amber-700 dark:text-amber-400">Tindakan Anda</p>
        <h3 className="text-sm sm:text-base font-bold text-gray-800 dark:text-white">{title}</h3>
        {hint && <p className="text-xs text-gray-600 dark:text-gray-400 mt-0.5">{hint}</p>}
      </div>
      {children}
    </div>
  );
}

/** Note plus approve / send back / reject. Sending back or rejecting needs a reason. */
function DecisionForm({ busy, onDecide, approveLabel = 'Setujui', canApprove = true, approveBlockedMessage }: {
  busy: boolean;
  onDecide: (decision: Decision, catatan?: string) => void;
  approveLabel?: string;
  canApprove?: boolean;
  approveBlockedMessage?: string;
}) {
  const [catatan, setCatatan] = useState('');

  const decide = (decision: Decision) => {
    if (decision === 'approve' && !canApprove) {
      toast.warning(approveBlockedMessage || 'Belum bisa disetujui');
      return;
    }
    if (decision !== 'approve' && !catatan.trim()) {
      toast.warning('Tulis alasannya di kolom catatan');
      return;
    }
    onDecide(decision, catatan.trim() || undefined);
  };

  return (
    <div className="space-y-3">
      <textarea
        className="hse-input min-h-[70px] text-sm"
        value={catatan}
        onChange={(e) => setCatatan(e.target.value)}
        placeholder="Catatan. Wajib diisi bila dikembalikan atau ditolak."
      />
      <div className="flex flex-wrap gap-2">
        <Button variant="success" size="sm" onClick={() => decide('approve')} isLoading={busy}><CheckCircle size={14} /> {approveLabel}</Button>
        <Button variant="outline" size="sm" onClick={() => decide('return')} disabled={busy}><Undo2 size={14} /> Kembalikan ke Pemohon</Button>
        <Button variant="danger" size="sm" onClick={() => decide('reject')} disabled={busy}><XCircle size={14} /> Tolak</Button>
      </div>
    </div>
  );
}

function SpecialPermitPicker({ value, onChange }: { value: PermitJenis[]; onChange: (v: PermitJenis[]) => void }) {
  const toggle = (jenis: PermitJenis) =>
    onChange(value.includes(jenis) ? value.filter((j) => j !== jenis) : [...value, jenis]);

  return (
    <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
      {SPECIAL_PERMITS.map((jenis) => (
        <Checkbox
          key={jenis}
          checked={value.includes(jenis)}
          onChange={() => toggle(jenis)}
          label={`${PERMIT_TYPES[jenis].short} · ${PERMIT_TYPES[jenis].label}`}
          size="md"
        />
      ))}
    </div>
  );
}

/** Stage 2: HSE reads the request and decides what the job needs. */
function HseReview({ permit, run, busy }: { permit: Permit; run: Run; busy: boolean }) {
  const [required, setRequired] = useState<PermitJenis[]>(permit.required_permits || []);
  const [jsaRequired, setJsaRequired] = useState(permit.jsa_required ?? true);
  const [catatan, setCatatan] = useState('');

  const send = (decision: 'require' | 'return' | 'reject') => {
    if (decision !== 'require' && !catatan.trim()) {
      toast.warning('Tulis alasannya di kolom catatan');
      return;
    }
    run(() => hseReviewPermit(permit.id, {
      decision,
      required_permits: required,
      jsa_required: jsaRequired,
      catatan: catatan.trim() || undefined,
    }));
  };

  return (
    <Shell title="Periksa permintaan dan tentukan persyaratan" hint="Pilih izin khusus yang wajib dilengkapi pemohon selain GWP. Kosongkan bila pekerjaan cukup dengan GWP.">
      <div className="bg-white dark:bg-gray-900 rounded-xl p-4 border border-gray-200 dark:border-gray-700 space-y-3">
        <SpecialPermitPicker value={required} onChange={setRequired} />
        <div className="pt-3 border-t border-gray-200 dark:border-gray-700">
          <Checkbox checked={jsaRequired} onChange={setJsaRequired} label="Job Safety Analysis (JSA) wajib diisi" size="md" />
        </div>
      </div>
      <textarea
        className="hse-input min-h-[70px] text-sm"
        value={catatan}
        onChange={(e) => setCatatan(e.target.value)}
        placeholder="Catatan untuk pemohon. Wajib diisi bila dikembalikan atau ditolak."
      />
      <div className="flex flex-wrap gap-2">
        <Button variant="success" size="sm" onClick={() => send('require')} isLoading={busy}><ClipboardCheck size={14} /> Tetapkan Persyaratan</Button>
        <Button variant="outline" size="sm" onClick={() => send('return')} disabled={busy}><Undo2 size={14} /> Kembalikan ke Pemohon</Button>
        <Button variant="danger" size="sm" onClick={() => send('reject')} disabled={busy}><XCircle size={14} /> Tolak</Button>
      </div>
    </Shell>
  );
}

/** Stage 4: HSE checks the filled forms and approves as pemberi izin. */
function HseVerify({ permit, run, busy }: { permit: Permit; run: Run; busy: boolean }) {
  const jenisList: PermitJenis[] = [permit.jenis, ...(permit.children || []).map((c) => c.jenis)];
  const [checked, setChecked] = useState<Record<string, string[]>>({});
  const [required, setRequired] = useState<PermitJenis[]>(permit.required_permits || []);
  const [changeRequired, setChangeRequired] = useState(false);

  // What HSE confirms per permit type comes from the database: the GWP's own
  // section C (gwp.checklist_hse), and one hse_verification list per special permit.
  const gwpLists = useFormLists(jenisList.includes('gwp') ? 'gwp' : null);
  const verificationLists = useFormLists(jenisList.some((jenis) => jenis !== 'gwp') ? 'hse_verification' : null);
  const listsLoading = gwpLists.loading || verificationLists.loading;
  // A failed refetch keeps the lists read earlier; only a read that left nothing blocks the panel.
  const listsFailed = [gwpLists, verificationLists].some((query) => query.failed && query.lists.length === 0);
  const sections = jenisList.map((jenis) => {
    const list = jenis === 'gwp' ? gwpLists.byKey.checklist_hse : verificationLists.byKey[jenis];
    const short = PERMIT_TYPES[jenis]?.short || jenis.toUpperCase();
    return { jenis, title: list ? `${short}: ${list.title}` : short, items: list?.items ?? [] };
  });

  const toggle = (jenis: string, item: string) => setChecked((prev) => {
    const list = prev[jenis] || [];
    return { ...prev, [jenis]: list.includes(item) ? list.filter((i) => i !== item) : [...list, item] };
  });
  // The server checks the same thing and answers 422 with what is missing.
  const allChecked = sections.every(({ jenis, items }) => items.every((item) => (checked[jenis] || []).includes(item)));
  const listsReady = !listsLoading && !listsFailed;

  return (
    <Shell title="Verifikasi form dan beri izin" hint="Buka tiap dokumen di daftar Dokumen Izin untuk memeriksa isian pemohon dan melengkapi bagian HSSE. Semua butir di bawah harus terpenuhi sebelum menyetujui.">
      <div className="bg-white dark:bg-gray-900 rounded-xl p-4 border border-gray-200 dark:border-gray-700 space-y-4">
        {listsLoading && <p className="text-xs text-gray-500 dark:text-gray-400">Memuat daftar...</p>}
        {!listsLoading && listsFailed && <p className="text-xs text-red-600 dark:text-red-400">Daftar verifikasi tidak dapat dimuat. Muat ulang halaman.</p>}
        {listsReady && sections.map(({ jenis, title, items }) => (
          <div key={jenis} className="space-y-2">
            <p className="text-xs font-semibold text-gray-700 dark:text-gray-300">{title}</p>
            <div className="space-y-1.5">
              {items.map((item) => (
                <Checkbox key={item} checked={(checked[jenis] || []).includes(item)} onChange={() => toggle(jenis, item)} label={item} size="md" />
              ))}
              {items.length === 0 && <p className="text-xs text-gray-500 dark:text-gray-400">Tidak ada butir verifikasi untuk izin ini.</p>}
            </div>
          </div>
        ))}
      </div>

      <div className="space-y-2">
        <Checkbox checked={changeRequired} onChange={setChangeRequired} label="Ubah izin khusus yang diwajibkan (berlaku bila form dikembalikan)" size="sm" />
        {changeRequired && (
          <div className="bg-white dark:bg-gray-900 rounded-xl p-4 border border-gray-200 dark:border-gray-700">
            <SpecialPermitPicker value={required} onChange={setRequired} />
          </div>
        )}
      </div>

      <DecisionForm
        busy={busy}
        canApprove={listsReady && allChecked}
        approveBlockedMessage={
          listsLoading ? 'Daftar verifikasi masih dimuat'
            : listsFailed ? 'Daftar verifikasi tidak dapat dimuat. Muat ulang halaman.'
              : 'Centang semua butir verifikasi HSSE lebih dulu'
        }
        onDecide={(decision, catatan) => run(() => hseVerifyPermit(permit.id, {
          decision,
          catatan,
          hse_data: decision === 'approve' ? { checklist: checked } : undefined,
          required_permits: decision === 'return' && changeRequired ? required : undefined,
        }))}
      />
    </Shell>
  );
}

/**
 * Closure sign-off data, with the signer's own name filled in as the default.
 * The logged-in user loads after the first render, hence the effect.
 */
function useCompletion(permit: Permit, nameField: string) {
  const { user } = useAuth();
  const state = useState<Record<string, unknown>>({ ...(permit.completion_data || {}) });
  const [, setCompletion] = state;

  useEffect(() => {
    if (user?.name) {
      setCompletion((data) => (data[nameField] ? data : { ...data, [nameField]: user.name }));
    }
  }, [user?.name, nameField, setCompletion]);

  return state;
}

/** Stage 6: the permit is in force. Revalidation per shift and the report that the work is done. */
function ActiveWork({ permit, run, busy }: { permit: Permit; run: Run; busy: boolean }) {
  const can = permit.abilities!;
  const pending = permit.pending_revalidation;
  const now = new Date();
  const [reval, setReval] = useState({
    shift: '1',
    tanggal: new Date(now.getTime() - now.getTimezoneOffset() * 60000).toISOString().slice(0, 10),
    pukul: now.toTimeString().slice(0, 5),
  });
  const [showFinish, setShowFinish] = useState(false);
  const [completion, setCompletion] = useCompletion(permit, 'user_nama');

  return (
    <Shell title="Izin berlaku" hint="GWP berlaku satu hari (3 shift). Pekerjaan yang berlanjut ke shift berikutnya perlu validasi ulang dari HSSE dan pemilik lokasi.">
      {pending && (can.hse_revalidate || can.owner_revalidate) && (
        <div className="bg-white dark:bg-gray-900 rounded-xl p-4 border border-gray-200 dark:border-gray-700 flex flex-wrap items-center justify-between gap-3">
          <p className="text-sm text-gray-700 dark:text-gray-300">
            {pending.pemohon.nama} meminta validasi ulang untuk <strong>shift {pending.shift}</strong>, {pending.tanggal} pukul {pending.pukul}.
          </p>
          <Button variant="success" size="sm" onClick={() => run(() => approveRevalidation(permit.id))} isLoading={busy}><CheckCircle size={14} /> Sahkan Validasi Ulang</Button>
        </div>
      )}

      {can.request_revalidation && !showFinish && (
        <div className="bg-white dark:bg-gray-900 rounded-xl p-4 border border-gray-200 dark:border-gray-700 space-y-3">
          <p className="text-xs font-semibold text-gray-700 dark:text-gray-300">Validasi ulang untuk shift berikutnya</p>
          <div className="flex flex-wrap items-end gap-2">
            <label className="text-xs text-gray-600 dark:text-gray-400 space-y-1">
              <span className="block">Shift</span>
              <select className="hse-input text-sm !w-auto" value={reval.shift} onChange={(e) => setReval({ ...reval, shift: e.target.value })}>
                <option value="1">1</option><option value="2">2</option><option value="3">3</option>
              </select>
            </label>
            <label className="text-xs text-gray-600 dark:text-gray-400 space-y-1">
              <span className="block">Tanggal</span>
              <input type="date" className="hse-input text-sm !w-auto" value={reval.tanggal} onChange={(e) => setReval({ ...reval, tanggal: e.target.value })} />
            </label>
            <label className="text-xs text-gray-600 dark:text-gray-400 space-y-1">
              <span className="block">Pukul</span>
              <input type="time" className="hse-input text-sm !w-auto" value={reval.pukul} onChange={(e) => setReval({ ...reval, pukul: e.target.value })} />
            </label>
            <Button variant="outline" size="sm" onClick={() => run(() => requestRevalidation(permit.id, reval))} disabled={busy || !reval.tanggal || !reval.pukul}>
              <RefreshCw size={14} /> Minta Validasi Ulang
            </Button>
          </div>
        </div>
      )}

      {pending && can.report_finish && !can.hse_revalidate && !can.owner_revalidate && (
        <p className="text-xs text-gray-600 dark:text-gray-400">
          Validasi ulang shift {pending.shift} menunggu {[!pending.hse && 'HSSE', !pending.pemilik && 'pemilik lokasi'].filter(Boolean).join(' dan ')}.
        </p>
      )}

      {can.report_finish && !showFinish && (
        <Button size="sm" onClick={() => setShowFinish(true)}><CircleCheck size={14} /> Lapor Pekerjaan Selesai</Button>
      )}
      {can.report_finish && showFinish && (
        <PermitCompletionForm
          jenis={permit.jenis}
          userRole="user"
          completionData={completion}
          onChange={setCompletion}
          onCancel={() => setShowFinish(false)}
          onSubmit={(data) => run(() => reportPermitFinish(permit.id, data))}
          isPending={busy}
        />
      )}
    </Shell>
  );
}

/** Stage 7: HSE, then pemilik lokasi, confirm the area is safe and close the permit. */
function Closing({ permit, role, run, busy }: { permit: Permit; role: 'admin' | 'supervisor'; run: Run; busy: boolean }) {
  const [completion, setCompletion] = useCompletion(permit, role === 'admin' ? 'admin_hse_nama' : 'supervisor_nama');
  const [catatan, setCatatan] = useState('');

  return (
    <Shell title="Sahkan penyelesaian pekerjaan" hint="Periksa area kerja. Sahkan bila pekerjaan selesai dan area sudah aman dan bersih.">
      <PermitCompletionForm
        jenis={permit.jenis}
        userRole={role}
        completionData={completion}
        onChange={setCompletion}
        onSubmit={(data) => run(() => closePermit(permit.id, { decision: 'approve', completion_data: data }))}
        isPending={busy}
      />
      <div className="bg-white dark:bg-gray-900 rounded-xl p-4 border border-gray-200 dark:border-gray-700 space-y-2">
        <p className="text-xs font-semibold text-gray-700 dark:text-gray-300">Area belum aman atau belum bersih?</p>
        <textarea className="hse-input min-h-[60px] text-sm" value={catatan} onChange={(e) => setCatatan(e.target.value)} placeholder="Tulis yang harus dibereskan pemohon" />
        <Button
          variant="outline"
          size="sm"
          disabled={busy}
          onClick={() => {
            if (!catatan.trim()) {
              toast.warning('Tulis yang harus dibereskan pemohon');
              return;
            }
            run(() => closePermit(permit.id, { decision: 'return', catatan: catatan.trim() }));
          }}
        >
          <Undo2 size={14} /> Kembalikan ke Izin Berlaku
        </Button>
      </div>
    </Shell>
  );
}
