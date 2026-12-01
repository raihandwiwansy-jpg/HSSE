'use client';

import { useCallback } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { masterDataApi, type MasterItem } from '@/lib/api/masterData';

export const masterDataKey = (type: string | null) => ['master-data', type];

/**
 * The rows of one master list. Every dropdown of the same list shares the
 * result, so an option added in one of them shows up in the others at once.
 */
export function useMasterData(type: string | null) {
  const queryClient = useQueryClient();

  const { data, isLoading } = useQuery({
    queryKey: masterDataKey(type),
    queryFn: async (): Promise<MasterItem[]> => (await masterDataApi.getAll(type as string)).data || [],
    enabled: Boolean(type),
    staleTime: 5 * 60 * 1000,
  });

  /** Put a row that was just created into the list without fetching it again. */
  const addOption = useCallback((item: MasterItem) => {
    queryClient.setQueryData<MasterItem[]>(masterDataKey(type), (rows = []) => (
      rows.some((row) => row.id === item.id) ? rows : [...rows, item]
    ));
  }, [queryClient, type]);

  return { options: data ?? [], loading: Boolean(type) && isLoading, addOption };
}
