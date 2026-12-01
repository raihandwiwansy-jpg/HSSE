import { useEffect, useState } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import axios from '@/lib/axios';
import { Trash2, Plus, MapPin, UserCog, Search, X, Check } from 'lucide-react';
import Button from '@/components/ui/Button';
import Input from '@/components/ui/Input';
import { toast } from 'react-toastify';
import { PermitLocation } from '@/types';

interface Employee {
  employee_id: string;
  nama: string;
  jabatan?: string | null;
  unit?: string | null;
  email?: string | null;
  nrk?: string | null;
}

/**
 * Locations and their owners. The owner (pemilik lokasi) approves work permits
 * for the location and is picked from the InTes employee list.
 */
export default function MasterLokasiTab() {
  const qc = useQueryClient();
  const [newLoc, setNewLoc] = useState('');
  const [editing, setEditing] = useState<PermitLocation | null>(null);

  const { data, isLoading } = useQuery({
    queryKey: ['locations'],
    queryFn: async () => (await axios.get('/locations')).data.data,
  });
  const locations: PermitLocation[] = data || [];

  const mutAdd = useMutation({
    mutationFn: async (name: string) => await axios.post('/locations', { name }),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['locations'] });
      setNewLoc('');
      toast.success('Lokasi berhasil ditambahkan');
    },
    onError: (e: any) => toast.error(e.response?.data?.errors?.name?.[0] || e.response?.data?.message || 'Gagal menambahkan lokasi'),
  });

  const mutDel = useMutation({
    mutationFn: async (id: number) => await axios.delete(`/locations/${id}`),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['locations'] });
      toast.success('Lokasi berhasil dihapus');
    },
    onError: () => toast.error('Gagal menghapus lokasi'),
  });

  return (
    <div className="space-y-6 animate-fade-in-up">
      <div className="flex items-center gap-3 mb-6">
        <div className="p-2.5 bg-blue-100 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 rounded-xl">
          <MapPin size={22} />
        </div>
        <div>
          <h3 className="text-xl font-bold text-gray-900 dark:text-white leading-tight">Master Data Lokasi</h3>
          <p className="text-sm text-gray-500 dark:text-gray-400">
            Lokasi untuk izin kerja, Safety Patrol dan Behavior. Pemilik lokasi menyetujui izin kerja di lokasinya.
          </p>
        </div>
      </div>

      <div className="flex gap-2 max-w-md">
        <Input
          placeholder="Nama Lokasi Baru..."
          value={newLoc}
          onChange={(e) => setNewLoc(e.target.value)}
          onKeyDown={(e) => e.key === 'Enter' && newLoc && mutAdd.mutate(newLoc)}
        />
        <Button onClick={() => newLoc && mutAdd.mutate(newLoc)} isLoading={mutAdd.isPending}>
          <Plus size={18} /> Tambah
        </Button>
      </div>

      {isLoading ? (
        <div className="py-8 text-center text-gray-500">Memuat data...</div>
      ) : (
        <div className="bg-white dark:bg-gray-800/50 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
          <table className="w-full text-xs text-left">
            <thead className="text-[11px] text-gray-500 bg-gray-50 dark:bg-gray-800/80 uppercase font-bold">
              <tr>
                <th className="px-3 py-2">Nama Lokasi</th>
                <th className="px-3 py-2">Pemilik Lokasi</th>
                <th className="px-3 py-2 text-right w-40">Aksi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
              {locations.length === 0 ? (
                <tr>
                  <td colSpan={3} className="px-3 py-6 text-center text-gray-500">Belum ada data lokasi</td>
                </tr>
              ) : (
                locations.map((loc) => (
                  <tr key={loc.id} className="hover:bg-gray-50 dark:hover:bg-gray-800/50 transition-colors align-top">
                    <td className="px-3 py-2 font-medium text-gray-900 dark:text-gray-100">{loc.name}</td>
                    <td className="px-3 py-2">
                      {loc.owners?.length ? (
                        <div className="flex flex-wrap gap-1">
                          {loc.owners.map((o) => (
                            <span key={o.employee_id} title={[o.jabatan, o.unit].filter(Boolean).join(' · ')} className="inline-flex px-2 py-0.5 rounded-full bg-blue-50 dark:bg-blue-900/30 text-blue-700 dark:text-blue-300 text-[11px] font-medium">
                              {o.nama}
                            </span>
                          ))}
                        </div>
                      ) : (
                        <span className="text-amber-600 dark:text-amber-400">Belum ada. Izin di lokasi ini disetujui role Supervisor.</span>
                      )}
                    </td>
                    <td className="px-3 py-2 text-right whitespace-nowrap">
                      <button
                        onClick={() => setEditing(loc)}
                        className="inline-flex items-center gap-1 text-blue-600 hover:text-blue-800 px-2 py-1 hover:bg-blue-50 dark:hover:bg-blue-900/20 rounded-md transition-colors font-semibold"
                      >
                        <UserCog size={14} /> Atur Pemilik
                      </button>
                      <button
                        onClick={() => { if (confirm(`Hapus lokasi "${loc.name}"?`)) mutDel.mutate(loc.id); }}
                        aria-label={`Hapus lokasi ${loc.name}`}
                        className="text-red-500 hover:text-red-700 p-1 hover:bg-red-50 dark:hover:bg-red-900/20 rounded-md transition-colors align-middle"
                      >
                        <Trash2 size={15} />
                      </button>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      )}

      {editing && <OwnerPicker location={editing} onClose={() => setEditing(null)} />}
    </div>
  );
}

function OwnerPicker({ location, onClose }: { location: PermitLocation; onClose: () => void }) {
  const qc = useQueryClient();
  const [search, setSearch] = useState('');
  const [debounced, setDebounced] = useState('');
  const [selected, setSelected] = useState<Employee[]>(
    (location.owners || []).map((o) => ({ employee_id: o.employee_id, nama: o.nama, jabatan: o.jabatan, unit: o.unit })),
  );

  useEffect(() => {
    const timer = setTimeout(() => setDebounced(search.trim()), 300);
    return () => clearTimeout(timer);
  }, [search]);

  const { data, isLoading, isError, error } = useQuery({
    queryKey: ['portal-employees', debounced],
    queryFn: async () => (await axios.get('/portal/employees', { params: { search: debounced || undefined } })).data,
    retry: false,
  });
  const employees: Employee[] = data?.data || [];

  const save = useMutation({
    mutationFn: async () => await axios.put(`/locations/${location.id}/owners`, { employee_ids: selected.map((e) => e.employee_id) }),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['locations'] });
      toast.success('Pemilik lokasi disimpan');
      onClose();
    },
    onError: (e: any) => toast.error(e.response?.data?.message || 'Gagal menyimpan pemilik lokasi'),
  });

  const isSelected = (id: string) => selected.some((e) => e.employee_id === id);
  const toggle = (employee: Employee) =>
    setSelected((prev) => (isSelected(employee.employee_id) ? prev.filter((e) => e.employee_id !== employee.employee_id) : [...prev, employee]));

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4" onClick={onClose}>
      <div className="absolute inset-0 bg-black/50 backdrop-blur-sm" />
      <div className="relative bg-white dark:bg-gray-900 rounded-2xl w-full max-w-lg max-h-[90vh] flex flex-col shadow-2xl" onClick={(e) => e.stopPropagation()}>
        <div className="flex items-start justify-between gap-3 p-4 border-b border-gray-200 dark:border-gray-800">
          <div>
            <h4 className="font-bold text-gray-900 dark:text-white">Pemilik Lokasi: {location.name}</h4>
            <p className="text-xs text-gray-500 mt-0.5">Pilih dari karyawan InTes. Boleh lebih dari satu, misalnya satu orang per shift.</p>
          </div>
          <button onClick={onClose} aria-label="Tutup" className="p-1.5 text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-800 rounded-lg"><X size={18} /></button>
        </div>

        <div className="p-4 space-y-3 overflow-y-auto">
          {selected.length > 0 && (
            <div className="flex flex-wrap gap-1.5">
              {selected.map((e) => (
                <button key={e.employee_id} onClick={() => toggle(e)} className="inline-flex items-center gap-1 px-2 py-1 rounded-full bg-blue-600 text-white text-[11px] font-medium hover:bg-blue-700">
                  {e.nama} <X size={12} />
                </button>
              ))}
            </div>
          )}

          <div className="relative">
            <Search size={15} className="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none" />
            <input
              autoFocus
              type="text"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder="Cari nama, jabatan, unit, atau NRK"
              className="hse-input text-sm"
              style={{ paddingLeft: '2.25rem' }}
            />
          </div>

          <div className="border border-gray-200 dark:border-gray-800 rounded-xl divide-y divide-gray-100 dark:divide-gray-800 max-h-72 overflow-y-auto">
            {isLoading ? (
              <p className="p-4 text-center text-xs text-gray-500">Memuat karyawan dari InTes...</p>
            ) : isError ? (
              <p className="p-4 text-center text-xs text-red-600">
                {(error as any)?.response?.data?.message || 'Data karyawan InTes tidak bisa diambil. Periksa koneksi dan konfigurasi PORTAL_API_URL / SSO_INTERNAL_TOKEN di server.'}
              </p>
            ) : employees.length === 0 ? (
              <p className="p-4 text-center text-xs text-gray-500">Tidak ada karyawan yang cocok</p>
            ) : (
              employees.map((e) => (
                <button key={e.employee_id} onClick={() => toggle(e)} className="w-full flex items-center gap-3 px-3 py-2 text-left hover:bg-gray-50 dark:hover:bg-gray-800/60">
                  <span className={`w-5 h-5 shrink-0 rounded border flex items-center justify-center ${isSelected(e.employee_id) ? 'bg-blue-600 border-blue-600 text-white' : 'border-gray-300 dark:border-gray-600'}`}>
                    {isSelected(e.employee_id) && <Check size={13} />}
                  </span>
                  <span className="min-w-0">
                    <span className="block text-sm font-medium text-gray-900 dark:text-white truncate">{e.nama}</span>
                    <span className="block text-[11px] text-gray-500 truncate">{[e.jabatan, e.unit, e.nrk].filter(Boolean).join(' · ') || '-'}</span>
                  </span>
                </button>
              ))
            )}
          </div>
          {!isLoading && !isError && employees.length === 50 && (
            <p className="text-[11px] text-gray-500">Menampilkan 50 hasil pertama. Ketik nama untuk mempersempit.</p>
          )}
        </div>

        <div className="flex items-center justify-end gap-2 p-4 border-t border-gray-200 dark:border-gray-800">
          <Button variant="outline" size="sm" onClick={onClose}>Batal</Button>
          <Button size="sm" onClick={() => save.mutate()} isLoading={save.isPending}>Simpan Pemilik Lokasi</Button>
        </div>
      </div>
    </div>
  );
}
