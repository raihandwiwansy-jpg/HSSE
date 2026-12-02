/**
 * What the Safety Patrol and Safety Behavior pages share when they read a
 * report: the rows a report stores per category, its extra-field answers, and
 * the notice shown while the categories are not there.
 *
 * The categories themselves come from formCategories() in lib/formLists.
 */

export type Observation = Record<string, unknown> | null | undefined;

/** One stored row: Safety Patrol stores `checked`, Safety Behavior stores `value`. */
export interface StoredItem {
  label: string;
  checked?: boolean;
  value?: 'safe' | 'at_risk';
}

const isRecord = (value: unknown): value is Record<string, unknown> =>
  Boolean(value) && typeof value === 'object' && !Array.isArray(value);

/** The rows a report holds under observation_data[key].items. Some old rows are plain strings. */
export function storedItems(observation: Observation, key: string): StoredItem[] {
  const category = observation?.[key];
  const items = isRecord(category) ? category.items : null;
  if (!Array.isArray(items)) return [];

  const rows: StoredItem[] = [];
  for (const item of items) {
    if (typeof item === 'string' && item !== '') rows.push({ label: item });
    else if (isRecord(item) && typeof item.label === 'string' && item.label !== '') rows.push(item as unknown as StoredItem);
  }
  return rows;
}

/** The `storedLabels` argument of formCategories(): the labels a report holds for a category. */
export const storedLabelsOf = (observation: Observation) => (key: string) =>
  storedItems(observation, key).map((item) => item.label);

/** The free-text "kondisi lainnya" a report holds for a category. */
export function storedLainnya(observation: Observation, key: string): string {
  const category = observation?.[key];
  return isRecord(category) && typeof category.lainnya === 'string' ? category.lainnya : '';
}

/** The keys of observation_data that hold a category, whatever today's categories are. */
export function storedCategoryKeys(observation: Observation): string[] {
  return Object.keys(observation ?? {}).filter((key) => {
    const category = observation?.[key];
    return !key.startsWith('_') && isRecord(category) && Array.isArray(category.items);
  });
}

/** The answers to the extra fields (Konfigurasi Field): observation_data.extra. */
export function storedExtra(observation: Observation): Record<string, unknown> {
  const extra = observation?.extra;
  return isRecord(extra) ? extra : {};
}

/** What to show where the checklist goes while the categories are loading or could not be read. */
export function checklistNotice({ loading, failed }: { loading: boolean; failed: boolean }): string | null {
  if (failed) return 'Daftar checklist gagal dimuat. Muat ulang halaman.';
  return loading ? 'Memuat daftar...' : null;
}
