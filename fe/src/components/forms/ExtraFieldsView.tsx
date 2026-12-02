'use client';

import type { FieldSnapshot } from '@/lib/formLists';

/** A stored extra-field value as text: a ticked checkbox reads "Ya". */
export function extraFieldText(value: unknown): string {
  if (value === true) return 'Ya';
  if (value === false) return 'Tidak';
  if (value === null || value === undefined || value === '') return '-';
  return Array.isArray(value) ? value.join(', ') : String(value);
}

interface Props {
  /** The extra fields the document was filled with (fieldSnapshotOf(data)). */
  fields: FieldSnapshot[];
  /** Where the answers are: detail_data for a permit form, observation_data.extra for a safety report. */
  values: Record<string, unknown> | null | undefined;
  /** 'print' draws plain black-on-white rows for the print views. */
  variant?: 'screen' | 'print';
  title?: string;
}

/**
 * The extra fields admin HSE added to a form (Master Data > Kustomisasi Form),
 * shown read-only on a detail page or a print. Draws nothing when the
 * document has none.
 */
export default function ExtraFieldsView({ fields, values, variant = 'screen', title = 'Informasi Tambahan' }: Props) {
  if (!fields.length) return null;
  const rows = fields.map((field) => ({ ...field, text: extraFieldText(values?.[field.name]) }));

  if (variant === 'print') {
    return (
      <div style={{ marginTop: 8, breakInside: 'avoid' }}>
        <div style={{ fontWeight: 700, fontSize: 11, marginBottom: 3 }}>{title}</div>
        <table style={{ width: '100%', borderCollapse: 'collapse', fontSize: 10.5 }}>
          <tbody>
            {rows.map((row) => (
              <tr key={row.name}>
                <td style={{ border: '1px solid #000', padding: '3px 6px', width: '35%', verticalAlign: 'top' }}>{row.label}</td>
                <td style={{ border: '1px solid #000', padding: '3px 6px', verticalAlign: 'top', whiteSpace: 'pre-wrap' }}>{row.text}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    );
  }

  return (
    <div className="bg-white dark:bg-gray-900 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
      <h3 className="text-sm font-semibold text-gray-800 dark:text-white mb-3">{title}</h3>
      <dl className="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-2.5">
        {rows.map((row) => (
          <div key={row.name}>
            <dt className="text-[11px] uppercase tracking-wide text-gray-500 dark:text-gray-400">{row.label}</dt>
            <dd className="text-sm text-gray-800 dark:text-gray-100 whitespace-pre-wrap break-words">{row.text}</dd>
          </div>
        ))}
      </dl>
    </div>
  );
}
