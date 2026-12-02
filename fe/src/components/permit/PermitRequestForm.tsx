'use client';

import { useEffect, useState } from 'react';
import { useRouter } from 'next/navigation';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { toast } from 'react-toastify';
import { ArrowLeft, Save, Send, MapPin, Info } from 'lucide-react';
import { createPermit, getLocations, submitPermit, updatePermitRequest, PermitRequestPayload } from '@/lib/api/permit';
import { Permit, PermitLocation } from '@/types';
import { useAuth } from '@/hooks/useAuth';
import { masterDataKey } from '@/hooks/useMasterData';
import { canAddMasterOption, masterDataApi } from '@/lib/api/masterData';
import Button from '@/components/ui/Button';
import Combobox from '@/components/ui/Combobox';
import Input from '@/components/ui/Input';

interface Props {
  /** Draft being edited; leave empty for a new request. */
  permit?: Permit;
}

const today = () => new Date().toISOString().split('T')[0];

/**
 * Stage 1 of the permit flow: the pemohon tells HSE about the job (GWP
 * section A and B). The rest of the GWP, the JSA and any special permit are
 * filled later, after HSE has decided what the job needs.
 */
export default function PermitRequestForm({ permit }: Props) {
  const router = useRouter();
  const qc = useQueryClient();
  const { user } = useAuth();
  const detail = (permit?.detail?.detail_data || {}) as Record<string, string | undefined>;

  const [form, setForm] = useState({
    judul: permit?.judul || '',
    location_id: permit?.location_id ? String(permit.location_id) : '',
    tanggal: permit?.tanggal?.slice(0, 10) || today(),
    pukul_mulai: permit?.pukul_mulai?.slice(0, 5) || '',
    pukul_selesai: permit?.pukul_selesai?.slice(0, 5) || '',
    departemen: permit?.departemen || '',
    deskripsi_pekerjaan: detail.deskripsi_pekerjaan || '',
    peralatan: detail.peralatan || '',
  });
  const [errors, setErrors] = useState<string[]>([]);
  const set = (key: keyof typeof form, value: string) => setForm((f) => ({ ...f, [key]: value }));

  // Contractors work under their company; employees under their unit.
  useEffect(() => {
    if (!permit && user && !form.departemen) {
      set('departemen', user.perusahaan || user.departemen || '');
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [user, permit]);

  const { data: locationsData, isLoading: loadingLocations } = useQuery({
    queryKey: ['locations'],
    queryFn: async () => (await getLocations()).data.data,
  });
  const locations: PermitLocation[] = locationsData || [];
  const location = locations.find((l) => String(l.id) === form.location_id);

  // Admin HSE can add a location that is missing from the list. Its pemilik
  // lokasi is set afterwards in Master Data > Lokasi.
  const createLocation = async (name: string) => {
    try {
      const { data } = await masterDataApi.createOption('lokasi', name);
      const created: PermitLocation = { id: Number(data.id), name: String(data.name), owners: [] };
      qc.setQueryData<PermitLocation[]>(['locations'], (rows = []) => (
        rows.some((l) => l.id === created.id) ? rows : [...rows, created]
      ));
      qc.invalidateQueries({ queryKey: masterDataKey('lokasi') });
      return String(created.id);
    } catch (err) {
      const message = (err as { response?: { data?: { message?: string } } })?.response?.data?.message;
      throw new Error(message || 'Gagal menambah lokasi');
    }
  };

  const mutation = useMutation({
    mutationFn: (payload: PermitRequestPayload) =>
      permit ? updatePermitRequest(permit.id, payload) : createPermit(payload),
  });

  const save = async (submit: boolean) => {
    const missing: string[] = [];
    if (!form.judul.trim()) missing.push('Judul pekerjaan');
    if (!form.location_id) missing.push('Lokasi area kerja');
    if (!form.tanggal) missing.push('Tanggal');
    if (submit) {
      if (!form.pukul_mulai) missing.push('Pukul mulai');
      if (!form.pukul_selesai) missing.push('Pukul selesai');
      if (!form.deskripsi_pekerjaan.trim()) missing.push('Deskripsi jenis pekerjaan');
      if (!form.peralatan.trim()) missing.push('Peralatan yang dipergunakan');
    }
    setErrors(missing);
    if (missing.length) return;

    try {
      const res = await mutation.mutateAsync({
        judul: form.judul.trim(),
        location_id: Number(form.location_id),
        tanggal: form.tanggal,
        pukul_mulai: form.pukul_mulai || undefined,
        pukul_selesai: form.pukul_selesai || undefined,
        departemen: form.departemen.trim() || undefined,
        deskripsi_pekerjaan: form.deskripsi_pekerjaan.trim() || undefined,
        peralatan: form.peralatan.trim() || undefined,
        // A new request is created and sent in one call; an existing draft is saved first.
        submit: submit && !permit,
      });
      const saved: Permit = res.data.data;

      if (submit && permit) {
        await submitPermit(permit.id);
      }

      qc.invalidateQueries({ queryKey: ['permits'] });
      qc.invalidateQueries({ queryKey: ['permit-status-counts'] });
      qc.invalidateQueries({ queryKey: ['permit', String(saved.id)] });
      toast.success(submit ? 'Permintaan izin dikirim ke HSSE' : 'Draft disimpan');
      router.push(`/permit/${saved.id}`);
    } catch (e: any) {
      toast.error(e?.response?.data?.message || 'Gagal menyimpan permintaan izin');
    }
  };

  const busy = mutation.isPending;

  return (
    <div className="max-w-3xl mx-auto space-y-4 sm:space-y-6">
      <div className="flex items-center gap-3">
        <button onClick={() => router.back()} className="p-2 text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg" aria-label="Kembali">
          <ArrowLeft size={20} />
        </button>
        <div>
          <h1 className="text-xl sm:text-2xl font-bold text-gray-800 dark:text-white">
            {permit ? `Ubah Permintaan ${permit.permit_number}` : 'Ajukan Izin Kerja'}
          </h1>
          <p className="text-xs sm:text-sm text-gray-500">General Work Permit (FM-BSHS-19/01), bagian A dan B</p>
        </div>
      </div>

      <div className="flex gap-2.5 bg-blue-50 dark:bg-blue-900/20 border border-blue-100 dark:border-blue-900/40 rounded-xl p-3 text-xs sm:text-sm text-blue-800 dark:text-blue-200">
        <Info size={16} className="shrink-0 mt-0.5" />
        <p>
          Isi data pekerjaan dulu. HSSE akan memeriksa lalu menentukan izin khusus (kerja panas, ruang terbatas, ketinggian, dan lainnya)
          dan JSA yang perlu Anda lengkapi sebelum izin disetujui.
        </p>
      </div>

      {permit?.catatan_reject && (
        <div className="bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 rounded-xl p-3 text-xs sm:text-sm text-amber-800 dark:text-amber-200">
          <p className="font-semibold">Catatan HSSE</p>
          <p className="whitespace-pre-wrap">{permit.catatan_reject}</p>
        </div>
      )}

      <div className="bg-white dark:bg-gray-900 rounded-xl p-4 sm:p-6 border border-gray-200 dark:border-gray-700 space-y-4">
        <Input label="Judul Pekerjaan *" name="judul" value={form.judul} onChange={(e) => set('judul', e.target.value)} placeholder="Contoh: Perbaikan pompa P-101" />

        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4">
          <Input label="Tanggal *" name="tanggal" type="date" value={form.tanggal} onChange={(e) => set('tanggal', e.target.value)} />
          <Input label="Pukul Mulai *" name="pukul_mulai" type="time" value={form.pukul_mulai} onChange={(e) => set('pukul_mulai', e.target.value)} />
          <Input label="Pukul Selesai *" name="pukul_selesai" type="time" value={form.pukul_selesai} onChange={(e) => set('pukul_selesai', e.target.value)} />
        </div>

        <Input label="Dept / Bagian / CV" name="departemen" value={form.departemen} onChange={(e) => set('departemen', e.target.value)} placeholder="Departemen atau nama perusahaan kontraktor" />

        <div className="space-y-1.5">
          <label htmlFor="location_id" className="block text-sm font-medium text-gray-700 dark:text-gray-300">Lokasi Area Kerja *</label>
          <Combobox
            id="location_id"
            className="text-base"
            options={locations.map((l) => ({ value: String(l.id), label: l.name }))}
            value={form.location_id}
            onChange={(v) => set('location_id', v)}
            onCreate={canAddMasterOption('lokasi', user?.role) ? createLocation : undefined}
            placeholder={loadingLocations ? 'Memuat lokasi...' : 'Pilih lokasi...'}
            loading={loadingLocations}
            required
          />
          {location && (
            <p className="text-xs text-gray-500 dark:text-gray-400 flex items-start gap-1.5">
              <MapPin size={12} className="mt-0.5 shrink-0" />
              {location.owners?.length
                ? <>Pemilik lokasi: {location.owners.map((o) => o.nama).join(', ')}</>
                : <>Lokasi ini belum punya pemilik lokasi. Persetujuan akan diminta ke Supervisor.</>}
            </p>
          )}
        </div>

        <div className="space-y-1.5">
          <label htmlFor="deskripsi_pekerjaan" className="block text-sm font-medium text-gray-700 dark:text-gray-300">Deskripsi Jenis Pekerjaan *</label>
          <textarea id="deskripsi_pekerjaan" className="hse-input min-h-[90px] text-sm" value={form.deskripsi_pekerjaan} onChange={(e) => set('deskripsi_pekerjaan', e.target.value)} placeholder="Jelaskan pekerjaan yang akan dilakukan" />
        </div>

        <div className="space-y-1.5">
          <label htmlFor="peralatan" className="block text-sm font-medium text-gray-700 dark:text-gray-300">Peralatan yang Akan Dipergunakan *</label>
          <textarea id="peralatan" className="hse-input min-h-[70px] text-sm" value={form.peralatan} onChange={(e) => set('peralatan', e.target.value)} placeholder="Contoh: mesin las, gerinda, scaffolding" />
        </div>

        {errors.length > 0 && (
          <p className="text-xs sm:text-sm text-red-600 dark:text-red-400">Belum diisi: {errors.join(', ')}.</p>
        )}
      </div>

      <div className="flex items-center justify-between">
        <Button variant="outline" size="sm" onClick={() => router.back()}><ArrowLeft size={16} /> Batal</Button>
        <div className="flex items-center gap-2">
          <Button variant="secondary" size="sm" onClick={() => save(false)} isLoading={busy}><Save size={16} /> Simpan Draft</Button>
          <Button size="sm" onClick={() => save(true)} isLoading={busy}><Send size={16} /> Ajukan ke HSSE</Button>
        </div>
      </div>
    </div>
  );
}
