import api from '../axios';
import { PermitJenis } from '@/types';

export interface PermitParams {
  status?: string;
  jenis?: string;
  search?: string;
  page?: number;
  per_page?: number;
  date_from?: string;
  date_to?: string;
}

/** Stage 1: what the pemohon writes when asking for a work permit (GWP section A and B). */
export interface PermitRequestPayload {
  judul: string;
  location_id: number;
  tanggal: string;
  pukul_mulai?: string;
  pukul_selesai?: string;
  departemen?: string;
  deskripsi_pekerjaan?: string;
  peralatan?: string;
  submit?: boolean;
}

export type Decision = 'approve' | 'return' | 'reject';

export const getPermits = (params?: PermitParams) => api.get('/permit', { params });

export const getPermitById = (id: number) => api.get(`/permit/${id}`);

export const createPermit = (data: PermitRequestPayload) => api.post('/permit', data);

export const updatePermitRequest = (id: number, data: PermitRequestPayload) => api.put(`/permit/${id}`, data);

/** Save a form (GWP, JSA or a special permit). Keys the user may not write are ignored by the server. */
export const savePermitForm = (id: number, detailData: Record<string, unknown>) =>
  api.put(`/permit/${id}`, { detail_data: detailData });

export const deletePermit = (id: number) => api.delete(`/permit/${id}`);

export const submitPermit = (id: number) => api.post(`/permit/${id}/submit`);

/** Stage 2: HSE decides which special permits and whether a JSA are needed. */
export const hseReviewPermit = (
  id: number,
  data: { decision: 'require' | 'return' | 'reject'; required_permits?: PermitJenis[]; jsa_required?: boolean; catatan?: string },
) => api.post(`/permit/${id}/hse-review`, data);

export const submitPermitForms = (id: number) => api.post(`/permit/${id}/submit-forms`);

export const hseVerifyPermit = (
  id: number,
  data: { decision: Decision; catatan?: string; hse_data?: Record<string, unknown>; required_permits?: PermitJenis[] },
) => api.post(`/permit/${id}/hse-verify`, data);

export const ownerApprovePermit = (id: number, data: { decision: Decision; catatan?: string }) =>
  api.post(`/permit/${id}/owner-approve`, data);

export const requestRevalidation = (id: number, data: { shift: string; tanggal: string; pukul: string }) =>
  api.post(`/permit/${id}/revalidation`, data);

export const approveRevalidation = (id: number) => api.post(`/permit/${id}/revalidation/approve`);

export const reportPermitFinish = (id: number, completionData?: Record<string, unknown>) =>
  api.post(`/permit/${id}/report-finish`, { completion_data: completionData });

export const closePermit = (
  id: number,
  data: { decision?: 'approve' | 'return'; catatan?: string; completion_data?: Record<string, unknown> },
) => api.post(`/permit/${id}/close`, data);

export const getPermitStatusCounts = () => api.get('/permit/status-counts');

export const getNextSequence = (field: string, jenis?: string) => {
  const params: Record<string, string> = { field };
  if (jenis) params.jenis = jenis;
  return api.get('/permit/next-sequence', { params });
};

export const getLocations = () => api.get('/locations');
