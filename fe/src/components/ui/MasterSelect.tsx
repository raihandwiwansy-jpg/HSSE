'use client';

import { useMemo } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import Combobox from '@/components/ui/Combobox';
import { useAuth } from '@/hooks/useAuth';
import { useMasterData } from '@/hooks/useMasterData';
import { allowsFreeText, canAddMasterOption, masterDataApi, type MasterItem } from '@/lib/api/masterData';

interface Props {
  masterType: string;
  value: string;
  onChange: (val: string) => void;
  placeholder?: string;
  className?: string;
  disabled?: boolean;
  required?: boolean;
  /** 'sm' fits table cells and dense rows. */
  size?: 'sm' | 'md';
  /** Set to false where a new option must not be added from the form. */
  creatable?: boolean;
}

/** What a master row is called in a dropdown. Checklist rows have an item instead of a name. */
const labelOf = (row: MasterItem) => String(row.nama || row.name || row.item || '');

/**
 * A dropdown fed by one master list. It can be searched, and where the user
 * is allowed to (see canAddMasterOption) a missing option can be added on the
 * spot. Departments come from InTes and take free text instead (a contractor
 * types a company name). The form stores the option's name, not its id.
 */
export default function MasterSelect({
  masterType, value, onChange,
  placeholder = 'Pilih...', className,
  disabled, required, size, creatable = true,
}: Props) {
  const { options, loading, addOption } = useMasterData(masterType);
  const { user } = useAuth();
  const queryClient = useQueryClient();

  const items = useMemo(() => {
    const labels = Array.from(new Set(options.map(labelOf).filter(Boolean)));
    return labels.sort((a, b) => a.localeCompare(b, 'id')).map((label) => ({ value: label, label }));
  }, [options]);

  const create = async (label: string) => {
    try {
      const res = await masterDataApi.createOption(masterType, label);
      addOption(res.data);
      // The permit request form and the safety pages read locations from their own endpoint.
      if (masterType === 'lokasi') queryClient.invalidateQueries({ queryKey: ['locations'] });
      return labelOf(res.data);
    } catch (err) {
      const message = (err as { response?: { data?: { message?: string } } })?.response?.data?.message;
      throw new Error(message || 'Gagal menambah pilihan');
    }
  };

  // Where free text is allowed, the typed name is used as it is and nothing is saved.
  const freeText = creatable && allowsFreeText(masterType);
  const onCreate = freeText
    ? async (label: string) => label
    : creatable && canAddMasterOption(masterType, user?.role) ? create : undefined;

  return (
    <Combobox
      options={items}
      value={value}
      onChange={onChange}
      onCreate={onCreate}
      createVerb={freeText ? 'Pakai' : 'Tambah'}
      placeholder={loading ? 'Memuat...' : placeholder}
      fallbackLabel={value}
      disabled={disabled}
      loading={loading}
      required={required}
      size={size}
      className={className}
    />
  );
}
