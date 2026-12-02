'use client';

import { useEffect, useMemo, useState } from 'react';
import { createPortal } from 'react-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { toast } from 'react-toastify';
import {
  ArrowDown, ArrowUp, Edit, Eye, EyeOff, ListChecks, Plus, RotateCcw, Save, SlidersHorizontal, Trash2, X,
} from 'lucide-react';
import Button from '@/components/ui/Button';
import { masterFieldApi } from '@/lib/api/masterData';
import { apiErrorMessage } from '@/lib/api/accountRequests';
import { fieldConfigKey, type FieldConfig } from '@/hooks/usePermitFieldConfig';
import { formListApi, formListsKey, type FormInfo, type FormListRow } from '@/lib/formLists';

const inputClass = 'w-full px-3 py-2 bg-gray-50 dark:bg-[#1A1A2E] border border-gray-300 dark:border-gray-700 rounded-xl text-sm text-gray-800 dark:text-white placeholder-gray-400 focus:ring-2 focus:ring-[#1A365D] focus:border-transparent';
const labelClass = 'block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1';
const badge = 'inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-medium border whitespace-nowrap';
const iconButton = 'p-1.5 rounded-md text-gray-400 hover:text-gray-700 dark:hover:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-800 disabled:opacity-30 disabled:hover:bg-transparent';

/** Forms that take extra fields. The HSE verification is a tick list, not a form. */
const hasFields = (form: string) => form !== 'hse_verification';

const tidy = (text: string) => text.trim().replace(/\s+/g, ' ');
const sameItems = (a: string[], b: string[]) => a.length === b.length && a.every((item, i) => item === b[i]);

/**
 * Admin HSE changes the forms here: the items of each checklist, the
 * categories of the two safety forms, and extra fields on any form.
 * Documents already filled keep the lists they were filled against.
 */
export default function FormCustomizationTab() {
  const [form, setForm] = useState<string>('safety_patrol');
  const { data: forms = [] } = useQuery({ queryKey: ['form-list-forms'], queryFn: formListApi.forms });
  const info = forms.find((f) => f.form === form);

  return (
    <div className="space-y-5 animate-fade-in-up">
      <div>
        <h2 className="text-xl font-bold text-gray-800 dark:text-white flex items-center gap-2">
          <span className="w-8 h-8 rounded-lg bg-[#1A365D]/10 text-[#1A365D] dark:text-blue-400 flex items-center justify-center"><SlidersHorizontal size={16} /></span>
          Kustomisasi Form
        </h2>
        <p className="text-xs text-gray-500 dark:text-gray-400 mt-1">
          Ubah butir checklist dan tambah field pada form. Perubahan berlaku untuk dokumen yang diisi setelahnya;
          dokumen yang sudah diisi tetap menampilkan daftar seperti saat diisi.
        </p>
      </div>

      <div>
        <label htmlFor="form-pick" className={labelClass}>Form</label>
        <select id="form-pick" value={form} onChange={(e) => setForm(e.target.value)} className={`${inputClass} sm:max-w-sm`}>
          {forms.map((f) => <option key={f.form} value={f.form}>{f.label}</option>)}
        </select>
      </div>

      {info && <ListsSection key={`lists-${form}`} info={info} />}
      {info && hasFields(form) && <FieldsSection key={`fields-${form}`} info={info} />}
    </div>
  );
}

// ---------------------------------------------------------------------------------
// Checklists
// ---------------------------------------------------------------------------------

function ListsSection({ info }: { info: FormInfo }) {
  const qc = useQueryClient();
  const [adding, setAdding] = useState(false);
  const { data: lists = [], isLoading } = useQuery({
    queryKey: formListsKey(info.form, true),
    queryFn: () => formListApi.list(info.form, true),
  });

  // Every screen that shows these lists reads them again.
  const refresh = () => qc.invalidateQueries({ queryKey: ['form-lists'] });

  const reorder = useMutation({
    mutationFn: (ids: number[]) => formListApi.reorder(info.form, ids),
    onSuccess: refresh,
    onError: (err) => toast.error(apiErrorMessage(err, 'Urutan gagal disimpan')),
  });
  const move = (index: number, delta: number) => {
    const ids = lists.map((list) => list.id);
    const target = index + delta;
    if (target < 0 || target >= ids.length) return;
    [ids[index], ids[target]] = [ids[target], ids[index]];
    reorder.mutate(ids);
  };

  return (
    <section className="space-y-3">
      <div className="flex items-center justify-between gap-3">
        <h3 className="text-sm font-bold text-gray-800 dark:text-white flex items-center gap-2">
          <ListChecks size={16} className="text-[#1A365D] dark:text-blue-400" />
          {info.categories ? 'Kategori dan butir checklist' : 'Daftar checklist'}
        </h3>
        {info.categories && (
          <Button size="sm" variant="outline" onClick={() => setAdding(true)} className="whitespace-nowrap"><Plus size={15} /> Tambah kategori</Button>
        )}
      </div>

      {isLoading ? (
        <p className="text-sm text-gray-400 py-6 text-center">Memuat daftar...</p>
      ) : lists.length === 0 ? (
        <p className="text-sm text-gray-500 dark:text-gray-400 rounded-xl border border-dashed border-gray-300 dark:border-gray-700 p-4">
          Form ini tidak punya daftar checklist yang bisa diubah. Field tambahan tetap bisa ditambahkan di bawah.
        </p>
      ) : (
        <div className="space-y-3">
          {lists.map((list, index) => (
            <ListCard
              key={list.id}
              list={list}
              categories={info.categories}
              heading={info.categories ? `${String.fromCharCode(65 + index)}. ` : ''}
              onChanged={refresh}
              onMove={info.categories ? (delta) => move(index, delta) : undefined}
              canMoveUp={index > 0}
              canMoveDown={index < lists.length - 1}
              moving={reorder.isPending}
            />
          ))}
        </div>
      )}

      {adding && <NewCategory form={info.form} onClose={() => setAdding(false)} onCreated={() => { setAdding(false); refresh(); }} />}
    </section>
  );
}

function ListCard({
  list, categories, heading, onChanged, onMove, canMoveUp, canMoveDown, moving,
}: {
  list: FormListRow;
  /** True for the safety forms: the list is a free category (rename, switch off, remove). */
  categories: boolean;
  heading: string;
  onChanged: () => void;
  onMove?: (delta: number) => void;
  canMoveUp: boolean;
  canMoveDown: boolean;
  moving: boolean;
}) {
  const [title, setTitle] = useState(list.title);
  const [items, setItems] = useState<string[]>(list.items);
  const [draft, setDraft] = useState('');
  const [problem, setProblem] = useState('');
  const [confirming, setConfirming] = useState<'reset' | 'delete' | null>(null);

  // What the server holds changed (saved, reset, or edited elsewhere): start from it again.
  useEffect(() => { setTitle(list.title); setItems(list.items); setProblem(''); }, [list.title, list.items]);

  const dirty = tidy(title) !== list.title || !sameItems(items.map(tidy), list.items);
  const wajib = typeof list.meta?.wajib === 'number' ? (list.meta.wajib as number) : 0;

  const check = (next: string[]) => {
    const cleaned = next.map(tidy);
    if (cleaned.length === 0) return 'Daftar harus punya paling sedikit satu butir.';
    if (cleaned.some((item) => !item)) return 'Ada butir yang masih kosong.';
    const seen = new Set<string>();
    for (const item of cleaned) {
      if (seen.has(item.toLowerCase())) return `Butir "${item}" ada dua kali.`;
      seen.add(item.toLowerCase());
    }
    return '';
  };

  const save = useMutation({
    mutationFn: () => formListApi.update(list.id, { items: items.map(tidy), ...(categories ? { title: tidy(title) } : {}) }),
    onSuccess: () => { toast.success('Daftar disimpan'); onChanged(); },
    onError: (err) => toast.error(apiErrorMessage(err, 'Daftar gagal disimpan')),
  });
  const toggle = useMutation({
    mutationFn: () => formListApi.update(list.id, { is_active: !list.is_active }),
    onSuccess: () => { toast.success(list.is_active ? 'Kategori dinonaktifkan' : 'Kategori diaktifkan'); onChanged(); },
    onError: (err) => toast.error(apiErrorMessage(err, 'Gagal mengubah kategori')),
  });
  const reset = useMutation({
    mutationFn: () => formListApi.reset(list.id),
    onSuccess: () => { toast.success('Daftar dikembalikan ke bawaan'); setConfirming(null); onChanged(); },
    onError: (err) => toast.error(apiErrorMessage(err, 'Gagal mengembalikan daftar')),
  });
  const remove = useMutation({
    mutationFn: () => formListApi.remove(list.id),
    onSuccess: () => { toast.success('Kategori dihapus'); setConfirming(null); onChanged(); },
    onError: (err) => toast.error(apiErrorMessage(err, 'Gagal menghapus kategori')),
  });
  const busy = save.isPending || toggle.isPending || reset.isPending || remove.isPending;

  const change = (next: string[]) => { setItems(next); setProblem(''); };
  const moveItem = (index: number, delta: number) => {
    const target = index + delta;
    if (target < 0 || target >= items.length) return;
    const next = [...items];
    [next[index], next[target]] = [next[target], next[index]];
    change(next);
  };
  const addItem = () => {
    const value = tidy(draft);
    if (!value) return;
    if (items.some((item) => tidy(item).toLowerCase() === value.toLowerCase())) {
      setProblem(`Butir "${value}" sudah ada.`);
      return;
    }
    change([...items, value]);
    setDraft('');
  };
  const submit = () => {
    const found = check(items) || (categories && !tidy(title) ? 'Nama kategori wajib diisi.' : '');
    setProblem(found);
    if (!found) save.mutate();
  };

  return (
    <div className={`rounded-xl border p-4 ${list.is_active ? 'border-gray-200 dark:border-gray-800 bg-white dark:bg-[#12121E]' : 'border-dashed border-gray-300 dark:border-gray-700 bg-gray-50 dark:bg-[#161626]'}`}>
      <div className="flex flex-wrap items-start gap-2">
        <div className="flex-1 min-w-[200px]">
          {categories ? (
            <div className="flex items-center gap-2">
              <span className="text-sm font-bold text-gray-500 dark:text-gray-400 shrink-0">{heading}</span>
              <input value={title} onChange={(e) => { setTitle(e.target.value); setProblem(''); }} disabled={busy}
                aria-label="Nama kategori" className={`${inputClass} font-semibold`} />
            </div>
          ) : (
            <p className="text-sm font-bold text-gray-800 dark:text-white">{list.title}</p>
          )}
          <div className="flex flex-wrap gap-1.5 mt-1.5">
            {!list.is_active && <span className={`${badge} bg-gray-100 text-gray-600 border-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:border-gray-700`}>Nonaktif, tidak tampil di form</span>}
            {!list.is_default && <span className={`${badge} bg-blue-100 text-blue-700 border-blue-200 dark:bg-blue-900/30 dark:text-blue-300 dark:border-blue-800/40`}>Kategori tambahan</span>}
            {list.is_changed && list.is_active && <span className={`${badge} bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800/40`}>Sudah diubah dari bawaan</span>}
          </div>
        </div>
        <div className="flex items-center gap-0.5 shrink-0">
          {onMove && (
            <>
              <button type="button" onClick={() => onMove(-1)} disabled={!canMoveUp || moving || busy} className={iconButton} title="Naikkan kategori" aria-label="Naikkan kategori"><ArrowUp size={15} /></button>
              <button type="button" onClick={() => onMove(1)} disabled={!canMoveDown || moving || busy} className={iconButton} title="Turunkan kategori" aria-label="Turunkan kategori"><ArrowDown size={15} /></button>
            </>
          )}
          {categories && (
            <button type="button" onClick={() => toggle.mutate()} disabled={busy} className={iconButton}
              title={list.is_active ? 'Nonaktifkan kategori' : 'Aktifkan kategori'} aria-label={list.is_active ? 'Nonaktifkan kategori' : 'Aktifkan kategori'}>
              {list.is_active ? <EyeOff size={15} /> : <Eye size={15} />}
            </button>
          )}
          {list.is_default && list.is_changed && (
            <button type="button" onClick={() => setConfirming('reset')} disabled={busy} className={iconButton} title="Kembalikan ke bawaan" aria-label="Kembalikan ke bawaan"><RotateCcw size={15} /></button>
          )}
          {!list.is_default && (
            <button type="button" onClick={() => setConfirming('delete')} disabled={busy} className={`${iconButton} hover:text-red-600`} title="Hapus kategori" aria-label="Hapus kategori"><Trash2 size={15} /></button>
          )}
        </div>
      </div>

      <ol className="mt-3 space-y-1.5">
        {items.map((item, index) => (
          <li key={index} className="flex items-center gap-1.5">
            <span className="w-6 text-right text-xs text-gray-400 shrink-0">{index + 1}.</span>
            <input value={item} onChange={(e) => change(items.map((v, i) => (i === index ? e.target.value : v)))} disabled={busy}
              aria-label={`Butir ${index + 1}`} className={`${inputClass} py-1.5`} />
            {index < wajib && <span className={`${badge} bg-red-50 text-red-700 border-red-200 dark:bg-red-900/20 dark:text-red-300 dark:border-red-800/40`}>Wajib</span>}
            <button type="button" onClick={() => moveItem(index, -1)} disabled={index === 0 || busy} className={iconButton} aria-label={`Naikkan butir ${index + 1}`}><ArrowUp size={14} /></button>
            <button type="button" onClick={() => moveItem(index, 1)} disabled={index === items.length - 1 || busy} className={iconButton} aria-label={`Turunkan butir ${index + 1}`}><ArrowDown size={14} /></button>
            <button type="button" onClick={() => change(items.filter((_, i) => i !== index))} disabled={busy} className={`${iconButton} hover:text-red-600`} aria-label={`Hapus butir ${index + 1}`}><X size={14} /></button>
          </li>
        ))}
      </ol>

      <div className="mt-2 flex items-center gap-1.5 pl-[30px]">
        <input value={draft} onChange={(e) => { setDraft(e.target.value); setProblem(''); }} disabled={busy}
          onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); addItem(); } }}
          placeholder="Butir baru..." aria-label="Butir baru" className={`${inputClass} py-1.5`} />
        <Button size="sm" variant="outline" onClick={addItem} disabled={busy || !tidy(draft)} className="whitespace-nowrap"><Plus size={14} /> Tambah</Button>
      </div>

      {wajib > 0 && (
        <p className="mt-2 pl-[30px] text-[11px] text-gray-500 dark:text-gray-400">{wajib} butir teratas ditandai wajib di form. Urutan menentukan butir mana yang wajib.</p>
      )}
      {problem && <p role="alert" className="mt-2 pl-[30px] text-xs text-red-600 dark:text-red-400">{problem}</p>}

      {dirty && (
        <div className="mt-3 flex items-center justify-end gap-2">
          <span className="text-xs text-amber-700 dark:text-amber-300 mr-auto pl-[30px]">Perubahan belum disimpan</span>
          <Button size="sm" variant="outline" onClick={() => { setTitle(list.title); setItems(list.items); setProblem(''); }} disabled={busy}>Batal</Button>
          <Button size="sm" onClick={submit} isLoading={save.isPending}><Save size={14} /> Simpan</Button>
        </div>
      )}

      {confirming && (
        <Modal title={confirming === 'reset' ? 'Kembalikan ke bawaan' : 'Hapus kategori'} onClose={() => setConfirming(null)} footer={(
          <>
            <Button size="sm" variant="outline" onClick={() => setConfirming(null)} disabled={busy}>Batal</Button>
            {confirming === 'reset'
              ? <Button size="sm" onClick={() => reset.mutate()} isLoading={reset.isPending}>Ya, kembalikan</Button>
              : <Button size="sm" variant="danger" onClick={() => remove.mutate()} isLoading={remove.isPending}>Ya, hapus</Button>}
          </>
        )}>
          <p className="text-sm text-gray-600 dark:text-gray-300">
            {confirming === 'reset'
              ? <>Daftar <span className="font-semibold">{list.title}</span> kembali ke butir bawaan aplikasi. Perubahan Anda pada daftar ini hilang.</>
              : <>Kategori <span className="font-semibold">{list.title}</span> dihapus dari form. Laporan yang sudah diisi tetap menyimpan jawabannya.</>}
          </p>
        </Modal>
      )}
    </div>
  );
}

function NewCategory({ form, onClose, onCreated }: { form: string; onClose: () => void; onCreated: () => void }) {
  const [title, setTitle] = useState('');
  const [text, setText] = useState('');
  const items = useMemo(() => text.split('\n').map(tidy).filter(Boolean), [text]);

  const create = useMutation({
    mutationFn: () => formListApi.create({ form, title: tidy(title), items }),
    onSuccess: () => { toast.success('Kategori ditambahkan'); onCreated(); },
    onError: (err) => toast.error(apiErrorMessage(err, 'Kategori gagal ditambahkan')),
  });

  return (
    <Modal title="Tambah kategori" onClose={onClose} footer={(
      <>
        <Button size="sm" variant="outline" onClick={onClose} disabled={create.isPending}>Batal</Button>
        <Button size="sm" onClick={() => create.mutate()} isLoading={create.isPending} disabled={!tidy(title) || items.length === 0}>Tambah</Button>
      </>
    )}>
      <div className="space-y-4">
        <div>
          <label htmlFor="cat-title" className={labelClass}>Nama kategori</label>
          <input id="cat-title" value={title} onChange={(e) => setTitle(e.target.value)} className={inputClass} placeholder="Contoh: Kendaraan dan Alat Berat" />
        </div>
        <div>
          <label htmlFor="cat-items" className={labelClass}>Butir checklist</label>
          <textarea id="cat-items" value={text} onChange={(e) => setText(e.target.value)} rows={6} className={inputClass} placeholder={'Satu butir per baris\nContoh: Forklift tanpa sabuk pengaman'} />
          <p className="text-[11px] text-gray-500 dark:text-gray-400 mt-1">{items.length} butir. Kategori baru muncul paling bawah; urutannya bisa diubah setelah ditambahkan.</p>
        </div>
      </div>
    </Modal>
  );
}

// ---------------------------------------------------------------------------------
// Extra fields
// ---------------------------------------------------------------------------------

const FIELD_TYPES: { value: string; label: string }[] = [
  { value: 'text', label: 'Teks singkat' },
  { value: 'textarea', label: 'Teks panjang' },
  { value: 'number', label: 'Angka' },
  { value: 'date', label: 'Tanggal' },
  { value: 'checkbox', label: 'Centang (ya/tidak)' },
  { value: 'dropdown', label: 'Pilihan (dropdown)' },
  { value: 'radio', label: 'Pilihan (tombol radio)' },
];
const MASTER_SOURCES: { value: string; label: string }[] = [
  { value: 'lokasi', label: 'Lokasi' },
  { value: 'departemen', label: 'Departemen (InTes)' },
  { value: 'peralatan', label: 'Peralatan' },
  { value: 'bahaya', label: 'Bahaya' },
  { value: 'kategori-patrol', label: 'Kategori Patrol' },
  { value: 'apd', label: 'APD' },
];
const typeLabel = (type: string) => FIELD_TYPES.find((t) => t.value === type)?.label || type;

function FieldsSection({ info }: { info: FormInfo }) {
  const qc = useQueryClient();
  const [editing, setEditing] = useState<FieldConfig | 'new' | null>(null);
  const [deleting, setDeleting] = useState<FieldConfig | null>(null);
  const { data: fields = [], isLoading } = useQuery({
    queryKey: [...fieldConfigKey(info.form), 'admin'],
    queryFn: async (): Promise<FieldConfig[]> => (await masterFieldApi.getAll(info.form)).data || [],
  });

  const refresh = () => qc.invalidateQueries({ queryKey: fieldConfigKey(info.form) });
  const remove = useMutation({
    mutationFn: (id: number) => masterFieldApi.delete(id),
    onSuccess: () => { toast.success('Field dihapus'); setDeleting(null); refresh(); },
    onError: (err) => toast.error(apiErrorMessage(err, 'Field gagal dihapus')),
  });

  return (
    <section className="space-y-3">
      <div className="flex items-center justify-between gap-3">
        <div>
          <h3 className="text-sm font-bold text-gray-800 dark:text-white flex items-center gap-2">
            <Plus size={16} className="text-[#1A365D] dark:text-blue-400" /> Field tambahan
          </h3>
          <p className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Tampil di form pada bagian &ldquo;Informasi Tambahan&rdquo;, juga di halaman detail dan cetakan.</p>
        </div>
        <Button size="sm" variant="outline" onClick={() => setEditing('new')} className="whitespace-nowrap"><Plus size={15} /> Tambah field</Button>
      </div>

      {isLoading ? (
        <p className="text-sm text-gray-400 py-4 text-center">Memuat field...</p>
      ) : fields.length === 0 ? (
        <p className="text-sm text-gray-500 dark:text-gray-400 rounded-xl border border-dashed border-gray-300 dark:border-gray-700 p-4">Belum ada field tambahan untuk form ini.</p>
      ) : (
        <ul className="rounded-xl border border-gray-200 dark:border-gray-800 divide-y divide-gray-100 dark:divide-gray-800 bg-white dark:bg-[#12121E]">
          {fields.map((field) => (
            <li key={field.id} className="flex items-center gap-3 px-4 py-2.5">
              <div className="flex-1 min-w-0">
                <p className="text-sm font-semibold text-gray-800 dark:text-white truncate">
                  {field.field_label}{field.is_required && <span className="text-red-500 ml-0.5">*</span>}
                </p>
                <p className="text-[11px] text-gray-500 dark:text-gray-400 truncate">
                  {typeLabel(field.field_type)}
                  {field.source_master ? ` · dari ${MASTER_SOURCES.find((s) => s.value === field.source_master)?.label || field.source_master}` : ''}
                  {field.options?.length ? ` · ${field.options.join(', ')}` : ''}
                </p>
              </div>
              {field.is_active === false && <span className={`${badge} bg-gray-100 text-gray-600 border-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:border-gray-700`}>Nonaktif</span>}
              <button type="button" onClick={() => setEditing(field)} className={iconButton} aria-label={`Ubah ${field.field_label}`}><Edit size={15} /></button>
              <button type="button" onClick={() => setDeleting(field)} className={`${iconButton} hover:text-red-600`} aria-label={`Hapus ${field.field_label}`}><Trash2 size={15} /></button>
            </li>
          ))}
        </ul>
      )}

      {editing && (
        <FieldForm form={info.form} field={editing === 'new' ? null : editing} existing={fields}
          onClose={() => setEditing(null)} onSaved={() => { setEditing(null); refresh(); }} />
      )}
      {deleting && (
        <Modal title="Hapus field" onClose={() => setDeleting(null)} footer={(
          <>
            <Button size="sm" variant="outline" onClick={() => setDeleting(null)} disabled={remove.isPending}>Batal</Button>
            <Button size="sm" variant="danger" onClick={() => remove.mutate(deleting.id)} isLoading={remove.isPending}>Ya, hapus</Button>
          </>
        )}>
          <p className="text-sm text-gray-600 dark:text-gray-300">
            Field <span className="font-semibold">{deleting.field_label}</span> dihapus dari form. Dokumen yang sudah diisi tetap menampilkan isiannya.
          </p>
        </Modal>
      )}
    </section>
  );
}

function FieldForm({ form, field, existing, onClose, onSaved }: {
  form: string; field: FieldConfig | null; existing: FieldConfig[]; onClose: () => void; onSaved: () => void;
}) {
  const [label, setLabel] = useState(field?.field_label || '');
  const [type, setType] = useState(field?.field_type || 'text');
  const [source, setSource] = useState(field?.source_master || '');
  const [choices, setChoices] = useState((field?.options || []).join('\n'));
  const [required, setRequired] = useState(field?.is_required ?? false);
  const [active, setActive] = useState(field?.is_active ?? true);
  const [problem, setProblem] = useState('');

  const isChoice = type === 'dropdown' || type === 'radio';
  const options = useMemo(() => Array.from(new Set(choices.split('\n').map(tidy).filter(Boolean))), [choices]);

  const save = useMutation({
    mutationFn: async () => {
      const payload: Record<string, unknown> = {
        permit_type: form,
        field_label: tidy(label),
        field_type: type,
        source_master: type === 'dropdown' && source ? source : null,
        options: isChoice && !(type === 'dropdown' && source) ? options : null,
        is_required: required,
        is_locked: false,
        is_active: active,
      };
      if (field) return masterFieldApi.update(field.id, payload);

      // The name is what the answer is stored under. It is made from the label,
      // with a prefix so it can never collide with a field the form already has.
      const base = `extra_${tidy(label).toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 60) || 'field'}`;
      const taken = new Set(existing.map((f) => f.field_name));
      let name = base;
      for (let n = 2; taken.has(name); n++) name = `${base}_${n}`;
      return masterFieldApi.create({ ...payload, field_name: name, urutan: existing.reduce((max, f) => Math.max(max, f.urutan), 0) + 1 });
    },
    onSuccess: () => { toast.success(field ? 'Field diperbarui' : 'Field ditambahkan'); onSaved(); },
    onError: (err) => toast.error(apiErrorMessage(err, 'Field gagal disimpan')),
  });

  const submit = () => {
    if (!tidy(label)) return setProblem('Nama field wajib diisi.');
    if (isChoice && !(type === 'dropdown' && source) && options.length < 2) return setProblem('Isi paling sedikit dua pilihan, satu per baris.');
    setProblem('');
    save.mutate();
  };

  return (
    <Modal title={field ? 'Ubah field' : 'Tambah field'} onClose={onClose} footer={(
      <>
        <Button size="sm" variant="outline" onClick={onClose} disabled={save.isPending}>Batal</Button>
        <Button size="sm" onClick={submit} isLoading={save.isPending}>Simpan</Button>
      </>
    )}>
      <div className="space-y-4">
        <div>
          <label htmlFor="field-label" className={labelClass}>Nama field</label>
          <input id="field-label" value={label} onChange={(e) => setLabel(e.target.value)} className={inputClass} placeholder="Contoh: Kondisi cuaca" />
        </div>
        <div>
          <label htmlFor="field-type" className={labelClass}>Jenis isian</label>
          <select id="field-type" value={type} onChange={(e) => setType(e.target.value)} className={inputClass}>
            {FIELD_TYPES.map((t) => <option key={t.value} value={t.value}>{t.label}</option>)}
          </select>
        </div>
        {type === 'dropdown' && (
          <div>
            <label htmlFor="field-source" className={labelClass}>Sumber pilihan</label>
            <select id="field-source" value={source} onChange={(e) => setSource(e.target.value)} className={inputClass}>
              <option value="">Pilihan sendiri (isi di bawah)</option>
              {MASTER_SOURCES.map((s) => <option key={s.value} value={s.value}>Master data: {s.label}</option>)}
            </select>
          </div>
        )}
        {isChoice && !(type === 'dropdown' && source) && (
          <div>
            <label htmlFor="field-choices" className={labelClass}>Pilihan</label>
            <textarea id="field-choices" value={choices} onChange={(e) => setChoices(e.target.value)} rows={4} className={inputClass} placeholder={'Satu pilihan per baris\nCerah\nHujan'} />
          </div>
        )}
        <div className="flex flex-wrap gap-x-6 gap-y-2">
          <label className="inline-flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300 cursor-pointer">
            <input type="checkbox" checked={required} onChange={(e) => setRequired(e.target.checked)} className="w-4 h-4 rounded" /> Tandai wajib diisi
          </label>
          <label className="inline-flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300 cursor-pointer">
            <input type="checkbox" checked={active} onChange={(e) => setActive(e.target.checked)} className="w-4 h-4 rounded" /> Tampil di form
          </label>
        </div>
        {problem && <p role="alert" className="text-xs text-red-600 dark:text-red-400">{problem}</p>}
      </div>
    </Modal>
  );
}

// ---------------------------------------------------------------------------------

function Modal({ title, onClose, children, footer }: { title: string; onClose: () => void; children: React.ReactNode; footer?: React.ReactNode }) {
  if (typeof document === 'undefined') return null;
  return createPortal(
    <div className="fixed inset-0 z-[9999] flex items-center justify-center bg-black/60 backdrop-blur-md p-3 sm:p-4" onClick={(e) => e.target === e.currentTarget && onClose()}>
      <div className="bg-white dark:bg-[#12121E] rounded-2xl shadow-2xl w-full max-w-lg max-h-[92vh] flex flex-col border border-gray-200 dark:border-gray-800 overflow-hidden">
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
