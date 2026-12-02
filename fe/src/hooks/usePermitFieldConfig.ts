'use client';

import { useQuery } from '@tanstack/react-query';
import { masterFieldApi } from '@/lib/api/masterData';

/** An extra field admin HSE added to a form (Master Data > Kustomisasi Form). */
export interface FieldConfig {
  id: number;
  /** The form the field belongs to: gwp, hwp, ..., safety_patrol, safety_behavior. */
  permit_type: string;
  field_name: string;
  field_label: string;
  /** text, textarea, number, date, checkbox, dropdown, radio */
  field_type: string;
  /** A master list the choices come from (dropdown), or null. */
  source_master: string | null;
  /** The field's own choices (dropdown or radio), when it does not read a master list. */
  options?: string[] | null;
  is_required: boolean;
  is_locked: boolean;
  is_active?: boolean;
  urutan: number;
}

export const fieldConfigKey = (form: string | null) => ['form-fields', form];

/** The active extra fields of one form, in order. */
export function usePermitFieldConfig(permitType: string | null) {
  const { data, isLoading } = useQuery({
    queryKey: fieldConfigKey(permitType),
    queryFn: async (): Promise<FieldConfig[]> => (await masterFieldApi.getAll(permitType as string)).data || [],
    enabled: Boolean(permitType),
    staleTime: 5 * 60 * 1000,
  });

  const configs = (data ?? []).filter((field) => field.is_active !== false);
  const getField = (fieldName: string): FieldConfig | undefined => configs.find((c) => c.field_name === fieldName);

  return {
    configs,
    loading: Boolean(permitType) && isLoading,
    getField,
    isLocked: (fieldName: string) => getField(fieldName)?.is_locked ?? false,
    isRequired: (fieldName: string) => getField(fieldName)?.is_required ?? false,
    getSourceMaster: (fieldName: string) => getField(fieldName)?.source_master ?? null,
  };
}
