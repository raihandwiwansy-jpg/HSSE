'use client';

import { listItems, snapshotOf, useFormLists } from '@/lib/formLists';

type Data = Record<string, unknown>;

const isString = (value: unknown): value is string => typeof value === 'string';
const has = (object: Data, key: string) => Object.prototype.hasOwnProperty.call(object, key);
const record = (value: unknown): Data => (value && typeof value === 'object' && !Array.isArray(value) ? (value as Data) : {});

/** The labels a document stores under `key`, or nothing when the value is not a list. */
const storedLabels =(data: Data, key: string): string[] => (Array.isArray(data[key]) ? (data[key] as unknown[]).filter(isString) : []);

/** The labels that have an answer in the object a document stores under `key` ({ [label]: answer }). */
export const answeredLabels = (data: Data, key: string): string[] =>
  Object.entries(record(data[key])).filter(([, answer]) => answer !== null && answer !== undefined && answer !== '').map(([label]) => label);

/**
 * The checklists of one permit form, drawn for one document.
 *
 * `filling` is true only while the pemohon fills the form: the lists are then
 * today's. When HSE verifies, in read-only mode and on every print the
 * document's own copy (`_lists`) wins. See listItems().
 */
export function usePermitLists(form: string, data: Data, filling = false) {
  const { byKey, loading, failed } = useFormLists(form);
  const snapshot = snapshotOf(data);

  /** The items of one list, plus stored labels that are no longer in it. */
  const items = (key: string, stored: string[] = []) => listItems(key, { current: byKey[key], snapshot, stored, filling });

  /**
   * Lists that share one stored array (HWP bahaya, WHP checklist), by key.
   * A stored label that is in none of them is added to the first list.
   */
  const groupItems = (keys: string[], stored: string[] = []): Record<string, string[]> => {
    const rest = keys.slice(1).map((key) => items(key));
    const taken = new Set(rest.flat());
    const first = items(keys[0], stored.filter((label) => !taken.has(label)));
    return Object.fromEntries([first, ...rest].map((list, i) => [keys[i], list]));
  };

  /** One value of a list's meta: today's list first, then the document's copy. */
  const meta = (key: string, name: string): unknown => byKey[key]?.meta?.[name] ?? snapshot?.[key]?.meta?.[name];

  /** Old short key -> label for the given lists (`meta.legacy_keys`), so old answers can still be read. */
  const legacyKeys = (...keys: string[]): Record<string, string> => {
    const map: Record<string, string> = {};
    for (const key of keys) {
      for (const source of [snapshot?.[key]?.meta?.legacy_keys, byKey[key]?.meta?.legacy_keys]) {
        for (const [old, label] of Object.entries(record(source))) {
          if (isString(label)) map[old] = label;
        }
      }
    }
    return map;
  };

  /**
   * Text to draw instead of the given lists while there is nothing to draw
   * them from: today's lists are needed (the form is being filled, or the
   * document has no copy of its own) and are not here yet or could not be
   * read. Null when the lists can be drawn.
   */
  const note = (...keys: string[]): string | null => {
    const needsCurrent = keys.some((key) => filling || !Array.isArray(snapshot?.[key]?.items));
    if (!needsCurrent) return null;
    if (loading) return 'Memuat daftar...';
    return failed && keys.some((key) => !byKey[key]) ? 'Daftar tidak dapat dimuat. Muat ulang halaman.' : null;
  };

  return { items, groupItems, meta, legacyKeys, note };
}

// ---- Answers that are not a plain list of ticked labels --------------------------

/**
 * CSE: the initials next to a persyaratan row. Stored by label in
 * `checklist_inisial`; older documents stored them by row number
 * (`checklist_inisial_<index>`), read when the label has no entry.
 */
export function cseInisial(data: Data, label: string, index: number): string {
  const byLabel = record(data.checklist_inisial);
  const value = has(byLabel, label) ? byLabel[label] : data[`checklist_inisial_${index}`];
  return value === null || value === undefined ? '' : String(value);
}

/**
 * ELP: the answer of an isolasi row. Stored by label in `checklist_isolasi`
 * as 'ya' or 'tidak'; older documents stored true/false by row number
 * (`checklist_<index>`), read when the label has no entry.
 */
export function elpIsolasi(data: Data, label: string, index: number): 'ya' | 'tidak' | undefined {
  const byLabel = record(data.checklist_isolasi);
  if (has(byLabel, label)) {
    const value = byLabel[label];
    return value === 'ya' || value === 'tidak' ? value : undefined;
  }
  const legacy = data[`checklist_${index}`];
  return legacy === true ? 'ya' : legacy === false ? 'tidak' : undefined;
}

/**
 * WHP: the rows answered "Ya", as labels. Older documents stored a short key
 * per row; `legacy` (usePermitLists().legacyKeys) turns those into labels.
 */
export function whpAnswers(data: Data, legacy: Record<string, string>): string[] {
  const labels = storedLabels(data, 'checklist_whp').map((value) => (has(legacy, value) ? legacy[value] : value));
  return Array.from(new Set(labels));
}
