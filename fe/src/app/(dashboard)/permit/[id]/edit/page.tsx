'use client';

import { useEffect } from 'react';
import { useParams, useRouter } from 'next/navigation';
import { useQuery } from '@tanstack/react-query';
import { getPermitById } from '@/lib/api/permit';
import { Permit } from '@/types';
import PermitRequestForm from '@/components/permit/PermitRequestForm';
import WifiLoader from '@/components/ui/WifiLoader';

/**
 * Editing is only for a request that is still a draft. Once it is with HSE,
 * the forms are filled from the permit page, stage by stage.
 */
export default function EditPermitPage() {
  const params = useParams();
  const router = useRouter();
  const { data, isLoading } = useQuery({
    queryKey: ['permit', params.id],
    queryFn: () => getPermitById(Number(params.id)),
  });
  const permit: Permit | undefined = data?.data?.data;
  const canEdit = !!permit?.abilities?.edit_request;

  useEffect(() => {
    if (!isLoading && !canEdit) {
      router.replace(`/permit/${params.id}`);
    }
  }, [isLoading, canEdit, router, params.id]);

  if (isLoading || !permit || !canEdit) {
    return (
      <div className="flex items-center justify-center min-h-[400px]">
        <WifiLoader text="Memuat permintaan izin..." />
      </div>
    );
  }

  return <PermitRequestForm permit={permit} />;
}
