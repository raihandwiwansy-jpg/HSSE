'use client';

import { useCallback, useEffect, useId, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { Check, ChevronDown, Loader2, Plus, Search } from 'lucide-react';
import { cn } from '@/lib/utils';

export interface ComboboxOption {
  value: string;
  label: string;
}

interface ComboboxProps {
  options: ComboboxOption[];
  value: string;
  onChange: (value: string) => void;
  /**
   * When given, a name that is not in the list can be added from the dropdown.
   * Resolves to the value to select; a rejection's message is shown in the list.
   */
  onCreate?: (label: string) => Promise<string>;
  /** The verb on the add row: "Tambah" saves a new option, "Pakai" only uses the typed text. */
  createVerb?: string;
  placeholder?: string;
  /** Shown on the button when the value is not among the options (an older, removed option). */
  fallbackLabel?: string;
  disabled?: boolean;
  loading?: boolean;
  /** A required field has no "clear" row. */
  required?: boolean;
  id?: string;
  /** 'sm' fits table cells and dense rows. */
  size?: 'sm' | 'md';
  className?: string;
}

interface Placement {
  left: number;
  width: number;
  top?: number;
  bottom?: number;
  listMaxHeight: number;
}

const normalize = (text: string) => text.trim().replace(/\s+/g, ' ').toLowerCase();

/**
 * A dropdown with a search box and, optionally, a row to add a missing option.
 *
 * The list is rendered in a portal with fixed positioning, because the forms
 * live inside modals, scroll areas and tables that would clip it.
 */
export default function Combobox({
  options, value, onChange, onCreate, createVerb = 'Tambah',
  placeholder = 'Pilih...', fallbackLabel,
  disabled, loading, required, id, size = 'md', className,
}: ComboboxProps) {
  const listId = useId();
  const triggerRef = useRef<HTMLButtonElement>(null);
  const panelRef = useRef<HTMLDivElement>(null);
  const searchRef = useRef<HTMLInputElement>(null);

  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState('');
  const [active, setActive] = useState(0);
  const [placement, setPlacement] = useState<Placement | null>(null);
  const [creating, setCreating] = useState(false);
  const [error, setError] = useState('');

  const selected = options.find((o) => o.value === value);
  const shownLabel = selected?.label ?? (value ? fallbackLabel : '') ?? '';

  const term = normalize(query);
  const filtered = useMemo(
    () => (term ? options.filter((o) => normalize(o.label).includes(term)) : options),
    [options, term],
  );
  const exactMatch = term !== '' && options.some((o) => normalize(o.label) === term);
  const canClear = !required && value !== '' && term === '';
  const canCreate = Boolean(onCreate) && term !== '' && !exactMatch;

  // Rows in the order they are drawn; the keyboard moves through this list.
  type Row = { kind: 'clear' } | { kind: 'option'; option: ComboboxOption } | { kind: 'create' };
  const rows: Row[] = useMemo(() => [
    ...(canClear ? [{ kind: 'clear' } as Row] : []),
    ...filtered.map((option) => ({ kind: 'option', option } as Row)),
    ...(canCreate ? [{ kind: 'create' } as Row] : []),
  ], [canClear, filtered, canCreate]);

  const place = useCallback(() => {
    const trigger = triggerRef.current;
    if (!trigger) return;
    const rect = trigger.getBoundingClientRect();
    const margin = 8;
    const width = Math.min(Math.max(rect.width, 224), window.innerWidth - margin * 2);
    const left = Math.min(Math.max(margin, rect.left), window.innerWidth - width - margin);
    const below = window.innerHeight - rect.bottom - margin;
    const above = rect.top - margin;
    // The search box and the padding around the list take about 56px.
    const chrome = 56;
    const openUp = below < 200 && above > below;
    const room = (openUp ? above : below) - chrome - 4;
    setPlacement({
      left,
      width,
      top: openUp ? undefined : rect.bottom + 4,
      bottom: openUp ? window.innerHeight - rect.top + 4 : undefined,
      listMaxHeight: Math.max(96, Math.min(240, room)),
    });
  }, []);

  const close = useCallback((refocus = false) => {
    setOpen(false);
    setQuery('');
    setError('');
    if (refocus) triggerRef.current?.focus();
  }, []);

  const openList = () => {
    if (disabled || loading) return;
    // Start on the current choice, or on the first option. Never on the
    // "clear" row above them: Enter right after opening must not wipe the field.
    const clearRow = !required && value !== '' ? 1 : 0;
    const current = options.findIndex((o) => o.value === value);
    setActive(options.length > 0 ? Math.max(current, 0) + clearRow : -1);
    setOpen(true);
  };

  useLayoutEffect(() => {
    if (open) place();
  }, [open, place]);

  // The panel is drawn once it has a position; only then is there a search box to focus.
  const shown = open && placement !== null;
  useEffect(() => {
    // On a phone the keyboard would cover half the list, so the search box is
    // focused only where there is a real keyboard.
    if (shown && window.matchMedia('(pointer: fine)').matches) searchRef.current?.focus();
  }, [shown]);

  useEffect(() => {
    if (!open) return;

    const onPointerDown = (e: MouseEvent | TouchEvent) => {
      const target = e.target as Node;
      if (panelRef.current?.contains(target) || triggerRef.current?.contains(target)) return;
      close();
    };
    const onScroll = (e: Event) => {
      // Scrolling the list itself must not move it.
      if (panelRef.current?.contains(e.target as Node)) return;
      place();
    };

    document.addEventListener('mousedown', onPointerDown);
    document.addEventListener('touchstart', onPointerDown);
    window.addEventListener('scroll', onScroll, true);
    window.addEventListener('resize', place);
    return () => {
      document.removeEventListener('mousedown', onPointerDown);
      document.removeEventListener('touchstart', onPointerDown);
      window.removeEventListener('scroll', onScroll, true);
      window.removeEventListener('resize', place);
    };
  }, [open, close, place]);

  // Keep the highlighted row inside the list and in view.
  useEffect(() => {
    if (active > rows.length - 1) setActive(Math.max(0, rows.length - 1));
  }, [rows.length, active]);
  useEffect(() => {
    if (!open) return;
    panelRef.current?.querySelector('[data-active="true"]')?.scrollIntoView({ block: 'nearest' });
  }, [active, open]);

  const choose = (next: string) => {
    onChange(next);
    close(true);
  };

  const create = async () => {
    if (!onCreate || creating) return;
    setCreating(true);
    setError('');
    try {
      const created = await onCreate(query.trim().replace(/\s+/g, ' '));
      onChange(created);
      close(true);
    } catch (err) {
      setError(err instanceof Error && err.message ? err.message : 'Gagal menambah pilihan');
    } finally {
      setCreating(false);
    }
  };

  const run = (row: Row | undefined) => {
    if (!row) return;
    if (row.kind === 'clear') choose('');
    else if (row.kind === 'option') choose(row.option.value);
    else void create();
  };

  const onKeyDown = (e: React.KeyboardEvent) => {
    if (e.key === 'ArrowDown') {
      e.preventDefault();
      setActive((i) => Math.min(rows.length - 1, i + 1));
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      setActive((i) => Math.max(0, i - 1));
    } else if (e.key === 'Enter') {
      e.preventDefault();
      run(rows[active]);
    } else if (e.key === 'Escape') {
      e.preventDefault();
      e.stopPropagation();
      close(true);
    } else if (e.key === 'Tab') {
      close();
    }
  };

  const rowClass = (index: number) => cn(
    'w-full flex items-center gap-2 px-2.5 py-1.5 rounded-md text-left text-xs cursor-pointer',
    index === active
      ? 'bg-blue-50 text-blue-900 dark:bg-blue-900/40 dark:text-blue-100'
      : 'text-gray-700 dark:text-gray-200',
  );

  return (
    <>
      <button
        ref={triggerRef}
        id={id}
        type="button"
        role="combobox"
        aria-haspopup="listbox"
        aria-expanded={open}
        aria-controls={open ? listId : undefined}
        aria-required={required || undefined}
        disabled={disabled || loading}
        onClick={() => (open ? close() : openList())}
        onKeyDown={(e) => {
          if (!open && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
            e.preventDefault();
            openList();
          } else if (open) {
            onKeyDown(e);
          }
        }}
        className={cn(
          'w-full flex items-center justify-between gap-2 text-left text-xs border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-800 dark:text-white outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500 disabled:opacity-50 disabled:cursor-not-allowed',
          size === 'sm' ? 'px-2 py-1' : 'px-3 py-2',
          className,
        )}
      >
        <span className={cn('truncate', !shownLabel && 'text-gray-400 dark:text-gray-400')}>
          {shownLabel || placeholder}
        </span>
        {loading
          ? <Loader2 size={14} className="shrink-0 animate-spin text-gray-400" />
          : <ChevronDown size={14} className="shrink-0 text-gray-400" />}
      </button>

      {open && placement && typeof document !== 'undefined' && createPortal(
        <div
          ref={panelRef}
          style={{ left: placement.left, width: placement.width, top: placement.top, bottom: placement.bottom }}
          className="fixed z-[100000] rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 shadow-xl shadow-black/10 dark:shadow-black/40 p-1.5"
        >
          <div className="relative mb-1">
            <Search size={13} className="absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none" />
            <input
              ref={searchRef}
              type="text"
              value={query}
              onChange={(e) => { setQuery(e.target.value); setActive(0); setError(''); }}
              onKeyDown={onKeyDown}
              placeholder={onCreate ? (createVerb === 'Tambah' ? 'Cari atau ketik pilihan baru...' : 'Cari atau ketik sendiri...') : 'Cari...'}
              aria-label="Cari pilihan"
              aria-controls={listId}
              autoComplete="off"
              className="w-full pl-8 pr-2.5 py-1.5 text-xs rounded-lg border border-gray-200 dark:border-gray-600 bg-gray-50 dark:bg-gray-700 text-gray-800 dark:text-white placeholder-gray-400 outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500"
            />
          </div>

          <div
            id={listId}
            role="listbox"
            style={{ maxHeight: placement.listMaxHeight }}
            className="overflow-y-auto overscroll-contain"
          >
            {rows.map((row, index) => {
              if (row.kind === 'clear') {
                return (
                  <div key="clear" role="option" aria-selected={false} data-active={index === active}
                    onMouseEnter={() => setActive(index)} onClick={() => run(row)}
                    className={cn(rowClass(index), 'text-gray-400 dark:text-gray-400 italic')}>
                    Kosongkan pilihan
                  </div>
                );
              }
              if (row.kind === 'create') {
                return (
                  <div key="create" role="option" aria-selected={false} data-active={index === active}
                    onMouseEnter={() => setActive(index)} onClick={() => run(row)}
                    className={cn(rowClass(index), 'font-medium text-blue-700 dark:text-blue-300', filtered.length > 0 && 'mt-1 border-t border-gray-100 dark:border-gray-700 rounded-t-none pt-2')}>
                    {creating
                      ? <Loader2 size={13} className="shrink-0 animate-spin" />
                      : <Plus size={13} className="shrink-0" />}
                    <span className="truncate">{createVerb} &ldquo;{query.trim().replace(/\s+/g, ' ')}&rdquo;</span>
                  </div>
                );
              }
              const isSelected = row.option.value === value;
              return (
                <div key={row.option.value} role="option" aria-selected={isSelected} data-active={index === active}
                  onMouseEnter={() => setActive(index)} onClick={() => run(row)}
                  className={rowClass(index)}>
                  <span className="flex-1 min-w-0 break-words">{row.option.label}</span>
                  {isSelected && <Check size={13} className="shrink-0 text-blue-600 dark:text-blue-300" />}
                </div>
              );
            })}

            {rows.length === 0 && (
              <p className="px-2.5 py-3 text-xs text-gray-400 text-center">
                {options.length === 0 ? 'Belum ada pilihan' : 'Tidak ditemukan'}
              </p>
            )}
          </div>

          {error && (
            <p role="alert" className="mt-1 px-2.5 py-1.5 text-[11px] text-red-600 dark:text-red-400 bg-red-50 dark:bg-red-900/20 rounded-md">
              {error}
            </p>
          )}
        </div>,
        document.body,
      )}
    </>
  );
}
