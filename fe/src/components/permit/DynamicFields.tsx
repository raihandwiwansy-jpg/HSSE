'use client';

import { usePermitFieldConfig, type FieldConfig } from '@/hooks/usePermitFieldConfig';
import MasterSelect from '@/components/ui/MasterSelect';
import Combobox from '@/components/ui/Combobox';

interface Props {
  /** The form the fields belong to: gwp, hwp, ..., safety_patrol, safety_behavior. */
  permitType: string;
  data: Record<string, unknown>;
  onChange: (data: Record<string, unknown>) => void;
  /** Field names the form already draws itself; a configured field of the same name is skipped. */
  hardcodedFields?: string[];
}

const labelClass = 'block text-xs font-medium text-gray-700 dark:text-gray-300';

/**
 * The extra fields admin HSE added to a form (Master Data > Kustomisasi Form).
 * Draws nothing when the form has none. Values go into `data` under the
 * field's name; a checkbox stores true/false, everything else a string.
 */
export default function DynamicFields({ permitType, data, onChange, hardcodedFields = [] }: Props) {
  const { configs, loading } = usePermitFieldConfig(permitType);

  if (loading) return null;
  const fields = configs.filter((c) => !hardcodedFields.includes(c.field_name));
  if (!fields.length) return null;

  const update = (key: string, value: unknown) => onChange({ ...data, [key]: value });

  const label = (field: FieldConfig, htmlFor?: string) => (
    <label htmlFor={htmlFor} className={labelClass}>
      {field.field_label}
      {field.is_required && <span className="text-red-500 ml-0.5">*</span>}
    </label>
  );

  const control = (field: FieldConfig) => {
    const id = `df-${permitType}-${field.field_name}`;
    const value = typeof data[field.field_name] === 'string' || typeof data[field.field_name] === 'number'
      ? String(data[field.field_name])
      : '';
    const options = Array.isArray(field.options) ? field.options.filter(Boolean) : [];

    if (field.field_type === 'checkbox') {
      return (
        <div key={field.id} className="flex items-center gap-2 sm:pt-5">
          <input
            type="checkbox"
            id={id}
            checked={data[field.field_name] === true}
            onChange={(e) => update(field.field_name, e.target.checked)}
            className="w-4 h-4 rounded border-gray-300 dark:border-gray-600 text-blue-600 focus:ring-blue-500 disabled:opacity-50"
            disabled={field.is_locked}
          />
          {label(field, id)}
        </div>
      );
    }

    if (field.field_type === 'radio' && options.length) {
      return (
        <div key={field.id} className="space-y-1 sm:col-span-2">
          {label(field)}
          <div className="flex flex-wrap gap-x-4 gap-y-1.5">
            {options.map((option) => (
              <label key={option} className="inline-flex items-center gap-1.5 text-xs text-gray-700 dark:text-gray-300 cursor-pointer">
                <input
                  type="radio"
                  name={id}
                  checked={value === option}
                  onChange={() => update(field.field_name, option)}
                  className="w-3.5 h-3.5 text-blue-600 focus:ring-blue-500 disabled:opacity-50"
                  disabled={field.is_locked}
                />
                {option}
              </label>
            ))}
          </div>
        </div>
      );
    }

    // A dropdown reads a master list, or has choices of its own.
    if (field.source_master) {
      return (
        <div key={field.id} className="space-y-1">
          {label(field)}
          <MasterSelect
            masterType={field.source_master}
            value={value}
            onChange={(v) => update(field.field_name, v)}
            placeholder={`Pilih ${field.field_label.toLowerCase()}...`}
            disabled={field.is_locked}
            required={field.is_required}
          />
        </div>
      );
    }
    if ((field.field_type === 'dropdown' || field.field_type === 'radio') && options.length) {
      return (
        <div key={field.id} className="space-y-1">
          {label(field)}
          <Combobox
            options={options.map((option) => ({ value: option, label: option }))}
            value={value}
            onChange={(v) => update(field.field_name, v)}
            placeholder={`Pilih ${field.field_label.toLowerCase()}...`}
            fallbackLabel={value}
            disabled={field.is_locked}
            required={field.is_required}
          />
        </div>
      );
    }

    if (field.field_type === 'textarea') {
      return (
        <div key={field.id} className="space-y-1 sm:col-span-2">
          {label(field, id)}
          <textarea
            id={id}
            value={value}
            onChange={(e) => update(field.field_name, e.target.value)}
            className="hse-input text-xs resize-y min-h-[60px]"
            rows={2}
            disabled={field.is_locked}
            required={field.is_required}
          />
        </div>
      );
    }

    return (
      <div key={field.id} className="space-y-1">
        {label(field, id)}
        <input
          id={id}
          type={field.field_type === 'number' ? 'number' : field.field_type === 'date' ? 'date' : 'text'}
          value={value}
          onChange={(e) => update(field.field_name, e.target.value)}
          className="hse-input text-xs"
          disabled={field.is_locked}
          required={field.is_required}
        />
      </div>
    );
  };

  return (
    <div className="bg-blue-50/50 dark:bg-blue-900/10 rounded-xl p-4 space-y-3 border border-blue-200/50 dark:border-blue-800/30">
      <h4 className="font-bold text-gray-800 dark:text-white text-xs sm:text-sm uppercase tracking-wide flex items-center gap-2">
        <span className="w-1.5 h-1.5 rounded-full bg-blue-500" />
        Informasi Tambahan
      </h4>
      <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">{fields.map(control)}</div>
    </div>
  );
}
