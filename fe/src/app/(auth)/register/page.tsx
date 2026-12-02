'use client';

import { useState } from 'react';
import Link from 'next/link';
import { ArrowLeft, CheckCircle2, Copy, FileText, Paperclip, Send, X } from 'lucide-react';
import { toast } from 'react-toastify';
import AuthShell, { authInputClass, authLabelClass } from '@/components/auth/AuthShell';
import { apiErrorMessage, apiFieldErrors, submitAccountRequest, type AccountRequestStatus } from '@/lib/api/accountRequests';

const MAX_FILE_MB = 5;
const MAX_EXTRA_FILES = 5;
const FILE_TYPES = ['application/pdf', 'image/jpeg', 'image/png'];
const ACCEPT = '.pdf,.jpg,.jpeg,.png';

const emptyForm = {
  perusahaan: '', nama: '', nik: '', email: '', username: '', password: '', password_confirmation: '',
  tempat_lahir: '', tanggal_lahir: '', jabatan: '', no_hp: '', no_reg_induction: '',
};

const fileProblem = (file: File) => {
  if (!FILE_TYPES.includes(file.type)) return `${file.name}: harus PDF, JPG, atau PNG.`;
  if (file.size > MAX_FILE_MB * 1024 * 1024) return `${file.name}: lebih dari ${MAX_FILE_MB} MB.`;
  return null;
};

/**
 * A contractor asks for an account. Nothing is created here: admin HSE reads
 * the request and accepts or declines it.
 */
export default function RegisterPage() {
  const [form, setForm] = useState(emptyForm);
  const [kontrak, setKontrak] = useState<File | null>(null);
  const [lampiran, setLampiran] = useState<File[]>([]);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [sending, setSending] = useState(false);
  const [sent, setSent] = useState<AccountRequestStatus | null>(null);

  const set = (key: keyof typeof emptyForm, value: string) => {
    setForm((f) => ({ ...f, [key]: value }));
    setErrors((e) => ({ ...e, [key]: '' }));
  };

  const pickKontrak = (file: File | undefined) => {
    if (!file) return;
    const problem = fileProblem(file);
    setErrors((e) => ({ ...e, kontrak: problem || '' }));
    setKontrak(problem ? null : file);
  };

  const addLampiran = (files: FileList | null) => {
    if (!files) return;
    const next = [...lampiran];
    let problem = '';
    for (const file of Array.from(files)) {
      const issue = fileProblem(file);
      if (issue) problem = issue;
      else if (next.length >= MAX_EXTRA_FILES) problem = `Lampiran tambahan paling banyak ${MAX_EXTRA_FILES} file.`;
      else next.push(file);
    }
    setLampiran(next);
    setErrors((e) => ({ ...e, lampiran: problem }));
  };

  const validate = () => {
    const found: Record<string, string> = {};
    if (!form.perusahaan.trim()) found.perusahaan = 'Nama perusahaan wajib diisi.';
    if (!form.nama.trim()) found.nama = 'Nama lengkap wajib diisi.';
    if (!/^\d{16}$/.test(form.nik.replace(/\s/g, ''))) found.nik = 'NIK harus 16 angka sesuai KTP.';
    if (!/^\S+@\S+\.\S+$/.test(form.email.trim())) found.email = 'Email tidak valid.';
    if (form.password.length < 8) found.password = 'Password minimal 8 karakter.';
    else if (form.password !== form.password_confirmation) found.password_confirmation = 'Ulangi password yang sama.';
    if (!form.no_hp.trim()) found.no_hp = 'No. HP wajib diisi.';
    if (!form.no_reg_induction.trim()) found.no_reg_induction = 'Nomor registrasi safety induction wajib diisi.';
    if (!kontrak) found.kontrak = 'Lampirkan halaman depan dan halaman pengesahan kontrak/SPK/WO.';
    setErrors(found);
    return Object.keys(found).length === 0;
  };

  const submit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!validate() || !kontrak) {
      toast.error('Periksa lagi isian yang ditandai.');
      return;
    }

    const data = new FormData();
    Object.entries(form).forEach(([key, value]) => {
      if (value.trim()) data.append(key, key === 'nik' ? value.replace(/\s/g, '') : value.trim());
    });
    // The password goes as typed: a space at either end is part of it.
    data.set('password', form.password);
    data.set('password_confirmation', form.password_confirmation);
    data.append('kontrak', kontrak);
    lampiran.forEach((file) => data.append('lampiran[]', file));

    setSending(true);
    try {
      const res = await submitAccountRequest(data);
      setSent(res.data);
      window.scrollTo({ top: 0 });
    } catch (err) {
      setErrors(apiFieldErrors(err));
      toast.error(apiErrorMessage(err, 'Permintaan gagal dikirim. Coba lagi.'));
    } finally {
      setSending(false);
    }
  };

  if (sent) {
    const statusLink = `/register/status?no=${encodeURIComponent(sent.request_number)}&email=${encodeURIComponent(sent.email)}`;
    return (
      <AuthShell title="Permintaan akun terkirim" subtitle="Admin HSE akan memeriksa data dan lampiran Anda.">
        <div className="text-center space-y-5">
          <CheckCircle2 size={44} className="mx-auto text-emerald-500" />
          <div>
            <p className="text-xs text-slate-500 dark:text-slate-400">Nomor permintaan</p>
            <p className="text-2xl font-bold tracking-wide text-slate-800 dark:text-white mt-1">{sent.request_number}</p>
            <button
              type="button"
              onClick={() => navigator.clipboard?.writeText(sent.request_number).then(() => toast.success('Nomor disalin'))}
              className="mt-2 inline-flex items-center gap-1.5 text-xs font-medium text-blue-600 dark:text-blue-400 hover:underline"
            >
              <Copy size={13} /> Salin nomor
            </button>
          </div>
          <p className="text-sm text-slate-600 dark:text-slate-300 leading-relaxed">
            Simpan nomor ini. Untuk melihat status permintaan, buka halaman cek status lalu isi nomor permintaan
            dan email <span className="font-semibold">{sent.email}</span>. Akun baru bisa dipakai login setelah disetujui.
          </p>
          <div className="flex flex-col sm:flex-row gap-2 justify-center">
            <Link href={statusLink} className="px-4 py-2.5 rounded-xl text-sm font-semibold bg-[#111111] dark:bg-[#1f2937] text-white hover:opacity-90">
              Cek status permintaan
            </Link>
            <Link href="/login" className="px-4 py-2.5 rounded-xl text-sm font-semibold border border-slate-300 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800">
              Ke halaman login
            </Link>
          </div>
        </div>
      </AuthShell>
    );
  }

  const field = (
    key: keyof typeof emptyForm, label: string,
    props: React.InputHTMLAttributes<HTMLInputElement> = {}, hint?: string,
  ) => (
    <div>
      <label htmlFor={key} className={authLabelClass}>{label}</label>
      <input
        id={key}
        value={form[key]}
        onChange={(e) => set(key, e.target.value)}
        disabled={sending}
        aria-invalid={Boolean(errors[key])}
        className={`${authInputClass} ${errors[key] ? 'border-red-400 dark:border-red-500' : ''}`}
        {...props}
      />
      {errors[key]
        ? <p className="text-xs text-red-500 mt-1">{errors[key]}</p>
        : hint && <p className="text-[11px] text-slate-500 dark:text-slate-400 mt-1">{hint}</p>}
    </div>
  );

  return (
    <AuthShell
      wide
      title="Daftar Akun Kontraktor"
      subtitle="Untuk pekerja kontraktor yang sudah mengikuti safety induction. Karyawan masuk lewat Portal InTes, tidak perlu mendaftar."
    >
      <form onSubmit={submit} noValidate className="space-y-5">
        {field('perusahaan', 'Nama Perusahaan *', { placeholder: 'CV / PT kontraktor', autoComplete: 'organization' })}

        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          {field('nama', 'Nama Lengkap *', { placeholder: 'Sesuai KTP', autoComplete: 'name' })}
          {field('nik', 'NIK (No. KTP) *', { placeholder: '16 angka', inputMode: 'numeric', maxLength: 20, autoComplete: 'off' })}
          {field('email', 'Email *', { type: 'email', placeholder: 'nama@perusahaan.co.id', autoComplete: 'email' }, 'Dipakai untuk login dan cek status.')}
          {field('no_hp', 'No. HP *', { placeholder: '0812xxxxxxx', inputMode: 'tel', autoComplete: 'tel' })}
          {field('password', 'Password *', { type: 'password', placeholder: 'Minimal 8 karakter', autoComplete: 'new-password' })}
          {field('password_confirmation', 'Ulangi Password *', { type: 'password', placeholder: 'Ketik ulang password', autoComplete: 'new-password' })}
          {field('tempat_lahir', 'Tempat Lahir', { placeholder: 'Kota kelahiran' })}
          {field('tanggal_lahir', 'Tanggal Lahir', { type: 'date', max: new Date().toISOString().split('T')[0] })}
          {field('jabatan', 'Jabatan', { placeholder: 'Contoh: Foreman, Welder' })}
          {field('username', 'Username (opsional)', { placeholder: 'tanpa spasi', autoComplete: 'off' })}
        </div>

        {field(
          'no_reg_induction', 'Nomor Registrasi Safety Induction *',
          { placeholder: 'Contoh: 112/INL/ID-SI/VII/2025', autoComplete: 'off' },
          'Nomor yang Anda terima setelah mengikuti safety induction di PT. INL.',
        )}

        <div>
          <span className={authLabelClass}>Halaman Depan &amp; Pengesahan Kontrak/SPK/WO *</span>
          <p className="text-[11px] text-slate-500 dark:text-slate-400 mb-2">
            Satu file berisi halaman depan dan halaman pengesahan yang sudah ditandatangani. PDF, JPG, atau PNG, paling besar {MAX_FILE_MB} MB.
          </p>
          {kontrak ? (
            <div className="flex items-center gap-2 px-3 py-2.5 rounded-xl border border-emerald-300 dark:border-emerald-700 bg-emerald-50/60 dark:bg-emerald-900/20 text-sm text-slate-700 dark:text-slate-200">
              <FileText size={16} className="shrink-0 text-emerald-600" />
              <span className="flex-1 min-w-0 truncate">{kontrak.name}</span>
              <button type="button" onClick={() => setKontrak(null)} disabled={sending} aria-label="Hapus lampiran kontrak" className="p-1 text-slate-400 hover:text-red-500">
                <X size={16} />
              </button>
            </div>
          ) : (
            <label className={`flex items-center justify-center gap-2 px-3 py-4 rounded-xl border-2 border-dashed cursor-pointer text-sm text-slate-600 dark:text-slate-300 hover:border-blue-400 ${errors.kontrak ? 'border-red-400' : 'border-slate-300 dark:border-slate-700'}`}>
              <Paperclip size={16} /> Pilih file kontrak/SPK/WO
              <input type="file" accept={ACCEPT} className="hidden" disabled={sending} onChange={(e) => { pickKontrak(e.target.files?.[0]); e.target.value = ''; }} />
            </label>
          )}
          {errors.kontrak && <p className="text-xs text-red-500 mt-1">{errors.kontrak}</p>}
        </div>

        <div>
          <span className={authLabelClass}>Lampiran Lain (opsional)</span>
          <p className="text-[11px] text-slate-500 dark:text-slate-400 mb-2">
            Misalnya sertifikat kompetensi atau kartu identitas. Paling banyak {MAX_EXTRA_FILES} file.
          </p>
          {lampiran.length > 0 && (
            <ul className="space-y-1.5 mb-2">
              {lampiran.map((file, index) => (
                <li key={`${file.name}-${index}`} className="flex items-center gap-2 px-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-sm text-slate-700 dark:text-slate-200">
                  <FileText size={15} className="shrink-0 text-slate-400" />
                  <span className="flex-1 min-w-0 truncate">{file.name}</span>
                  <button type="button" onClick={() => setLampiran(lampiran.filter((_, i) => i !== index))} disabled={sending} aria-label={`Hapus ${file.name}`} className="p-1 text-slate-400 hover:text-red-500">
                    <X size={15} />
                  </button>
                </li>
              ))}
            </ul>
          )}
          {lampiran.length < MAX_EXTRA_FILES && (
            <label className="inline-flex items-center gap-2 px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 cursor-pointer text-xs font-medium text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800">
              <Paperclip size={14} /> Tambah lampiran
              <input type="file" accept={ACCEPT} multiple className="hidden" disabled={sending} onChange={(e) => { addLampiran(e.target.files); e.target.value = ''; }} />
            </label>
          )}
          {errors.lampiran && <p className="text-xs text-red-500 mt-1">{errors.lampiran}</p>}
        </div>

        <button
          type="submit"
          disabled={sending}
          className="w-full py-3 bg-[#111111] dark:bg-[#1f2937] text-white font-bold rounded-xl text-sm flex items-center justify-center gap-2 hover:opacity-90 disabled:opacity-50 disabled:cursor-not-allowed"
        >
          {sending
            ? <><span className="w-4 h-4 border-2 border-white/30 border-t-white rounded-full animate-spin" /> Mengirim...</>
            : <><Send size={16} /> Kirim Permintaan Akun</>}
        </button>
      </form>

      <div className="mt-6 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs">
        <Link href="/login" className="font-medium text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-white flex items-center gap-1">
          <ArrowLeft size={14} /> Sudah punya akun? Masuk
        </Link>
        <Link href="/register/status" className="font-medium text-blue-600 dark:text-blue-400 hover:underline">
          Sudah mendaftar? Cek status permintaan
        </Link>
      </div>
    </AuthShell>
  );
}
