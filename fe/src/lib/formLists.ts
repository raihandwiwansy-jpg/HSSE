import { useMemo } from 'react';
import { useQuery } from '@tanstack/react-query';
import api from './axios';

/**
 * The checklists of the forms live in the database (Master Data > Kustomisasi
 * Form) and are read from here. Nothing in the frontend lists the items.
 *
 * A document stores the LABELS that were ticked, and the server adds a copy of
 * the lists the document was filled against (`_lists`). Drawing a document
 * therefore follows one rule, in listItems(): the copy when there is one,
 * today's list otherwise, plus any stored label that is in neither.
 */

export interface FormListRow {
  id: number;
  /** gwp, hwp, cse, elp, ewp, rwp, whp, hse_verification, safety_patrol, safety_behavior */
  form: string;
  key: string;
  title: string;
  items: string[];
  meta?: Record<string, unknown> | null;
  urutan: number;
  is_active: boolean;
  /** False for a category an admin added. */
  is_default: boolean;
  /** True when the list differs from what the application ships with. */
  is_changed: boolean;
}

/** The lists a document was filled against, as the server stored them: key -> list. */
export type ListSnapshot = Record<string, { title?: string; items: string[]; meta?: Record<string, unknown> | null }>;

/** An extra field (Konfigurasi Field) as it was when a document was filled. */
export interface FieldSnapshot {
  name: string;
  label: string;
  type: string;
}

export interface FormInfo {
  form: string;
  label: string;
  /** True when whole categories can be added, renamed, reordered and switched off. */
  categories: boolean;
}

// ---- API -----------------------------------------------------------------------

export const formListApi = {
  async list(form?: string, all = false): Promise<FormListRow[]> {
    const res = await api.get('/form-lists', { params: { form, all: all ? 1 : undefined } });
    return res.data.data;
  },
  async forms(): Promise<FormInfo[]> {
    return (await api.get('/form-lists/forms')).data.data;
  },
  async create(payload: { form: string; title: string; items: string[] }): Promise<FormListRow> {
    return (await api.post('/form-lists', payload)).data.data;
  },
  async update(id: number, payload: { items?: string[]; title?: string; is_active?: boolean }): Promise<FormListRow> {
    return (await api.put(`/form-lists/${id}`, payload)).data.data;
  },
  async reset(id: number): Promise<FormListRow> {
    return (await api.post(`/form-lists/${id}/reset`)).data.data;
  },
  async remove(id: number): Promise<void> {
    await api.delete(`/form-lists/${id}`);
  },
  async reorder(form: string, ids: number[]): Promise<FormListRow[]> {
    return (await api.put('/form-lists/order', { form, ids })).data.data;
  },
};

export const formListsKey = (form: string | null, all = false) => ['form-lists', form, all ? 'all' : 'active'];

/**
 * The active lists of one form, in order, and by key.
 * `loading` is true until the first answer: draw nothing list-shaped before that.
 */
export function useFormLists(form: string | null) {
  const { data, isLoading, isError } = useQuery({
    queryKey: formListsKey(form),
    queryFn: () => formListApi.list(form as string),
    enabled: Boolean(form),
    staleTime: 5 * 60 * 1000,
  });

  return useMemo(() => {
    const lists = data ?? [];
    return {
      lists,
      byKey: Object.fromEntries(lists.map((list) => [list.key, list])) as Record<string, FormListRow | undefined>,
      loading: Boolean(form) && isLoading,
      failed: isError,
    };
  }, [data, form, isLoading, isError]);
}

// ---- Drawing a document -----------------------------------------------------------

/** The `_lists` copy inside a document's data, when the document has one. */
export function snapshotOf(data: Record<string, unknown> | null | undefined): ListSnapshot | undefined {
  const lists = data?._lists;
  return lists && typeof lists === 'object' && !Array.isArray(lists) ? (lists as ListSnapshot) : undefined;
}

/** The `_fields` copy inside a document's data: the extra fields it was filled with. */
export function fieldSnapshotOf(data: Record<string, unknown> | null | undefined): FieldSnapshot[] {
  return Array.isArray(data?._fields) ? (data._fields as FieldSnapshot[]) : [];
}

interface ListItemsOptions {
  /** Today's list (from useFormLists). */
  current?: FormListRow;
  /** The document's own copy of the lists. */
  snapshot?: ListSnapshot;
  /** Labels the document stores for this list (ticked items, answered rows). */
  stored?: string[];
  /**
   * True while the document is being filled: it is then filled against today's
   * list, and the server takes a new copy on save. Otherwise the copy wins.
   */
  filling?: boolean;
}

/**
 * The items to draw for one list of one document, in order.
 *
 * - filling: today's list;
 * - otherwise: the list the document was filled against, or today's list when
 *   the document has no copy (it predates them);
 * - in both cases, stored labels that are not in that list are added at the end,
 *   so something that was ticked never disappears from the screen or the print.
 */
export function listItems(key: string, { current, snapshot, stored = [], filling = false }: ListItemsOptions): string[] {
  const copied = snapshot?.[key]?.items;
  const base = (!filling && Array.isArray(copied) ? copied : current?.items) ?? [];
  const extra = stored.filter((label) => typeof label === 'string' && label !== '' && !base.includes(label));
  return [...base, ...Array.from(new Set(extra))];
}

export interface FormCategory {
  key: string;
  title: string;
  items: string[];
  /** Whether the category has a free-text "kondisi lainnya" line. */
  lainnya: boolean;
}

/**
 * The categories of a Safety Patrol or Safety Behavior report, in order.
 *
 * `observation` is the report's observation_data (or nothing for a new report);
 * `storedLabels(key)` returns the labels the report holds for a category.
 * A category the report has data for but that is in neither list is still
 * returned, titled by its key, so old answers stay visible.
 */
export function formCategories(
  lists: FormListRow[],
  observation: Record<string, unknown> | null | undefined,
  storedLabels: (key: string) => string[],
  filling = false,
): FormCategory[] {
  const snapshot = snapshotOf(observation);
  const source: { key: string; title: string; items: string[]; meta?: Record<string, unknown> | null }[] =
    !filling && snapshot
      ? Object.entries(snapshot).map(([key, list]) => ({ key, title: list.title ?? key, items: list.items ?? [], meta: list.meta }))
      : lists.map((list) => ({ key: list.key, title: list.title, items: list.items, meta: list.meta }));

  const categories: FormCategory[] = source.map((list) => {
    const stored = storedLabels(list.key);
    return {
      key: list.key,
      title: list.title,
      items: [...list.items, ...Array.from(new Set(stored.filter((label) => label && !list.items.includes(label))))],
      lainnya: list.meta?.lainnya !== false,
    };
  });

  // Data under a category that no list describes (switched off or removed since).
  const known = new Set(categories.map((category) => category.key));
  for (const key of Object.keys(observation ?? {})) {
    const value = (observation as Record<string, unknown>)[key];
    const looksLikeCategory = value && typeof value === 'object' && !Array.isArray(value) && Array.isArray((value as { items?: unknown }).items);
    if (!key.startsWith('_') && looksLikeCategory && !known.has(key)) {
      categories.push({ key, title: key.replace(/_/g, ' '), items: Array.from(new Set(storedLabels(key))), lainnya: true });
    }
  }

  return categories;
}

/** "A. Reactions of People": the letter comes from the position, not from the stored title. */
export const categoryHeading = (index: number, title: string) => `${String.fromCharCode(65 + index)}. ${title}`;
