import api from '../axios';

export type AccountRequestState = 'pending' | 'approved' | 'rejected';

/** How the induction number a contractor typed compares with the register. */
export type InductionState = 'valid' | 'expired' | 'nik_mismatch' | 'not_found';

export const REQUEST_STATUS_LABELS: Record<AccountRequestState, string> = {
  pending: 'Menunggu persetujuan',
  approved: 'Disetujui',
  rejected: 'Ditolak',
};

export const INDUCTION_STATE_LABELS: Record<InductionState, string> = {
  valid: 'Induction berlaku',
  expired: 'Induction kedaluwarsa',
  nik_mismatch: 'No. Reg milik orang lain',
  not_found: 'No. Reg tidak ditemukan',
};

/** What a contractor sees when looking a request up. */
export interface AccountRequestStatus {
  request_number: string;
  status: AccountRequestState;
  status_label: string;
  nama: string;
  perusahaan: string;
  email: string;
  diajukan_pada: string | null;
  diproses_pada: string | null;
  alasan_tolak: string | null;
}

export interface AccountRequestFile {
  id: number;
  jenis: 'kontrak' | 'lainnya';
  nama_asli: string;
  mime: string | null;
  ukuran: number;
}

export interface InductionRecord {
  id: number;
  no_reg: string;
  nama: string;
  nik: string;
  kontraktor: string | null;
  tanggal_induction: string;
  berlaku_sampai: string;
  keterangan?: string | null;
  status: 'berlaku' | 'segera_habis' | 'kedaluwarsa';
  /** Which induction of this person the record is (1 = first). */
  urutan?: number;
  /** How many inductions this person has. */
  jumlah?: number;
}

export interface AccountRequest {
  id: number;
  request_number: string;
  status: AccountRequestState;
  nama: string;
  email: string;
  username: string | null;
  perusahaan: string;
  nik: string;
  tempat_lahir: string | null;
  tanggal_lahir: string | null;
  jabatan: string | null;
  no_hp: string;
  no_reg_induction: string;
  alasan_tolak: string | null;
  reviewed_at: string | null;
  created_at: string;
  files_count?: number;
  induction_state: InductionState;
  // Detail only.
  files?: AccountRequestFile[];
  reviewer?: { id: number; name: string } | null;
  user?: { id: number; name: string; email: string; is_active: boolean } | null;
  induction_record?: InductionRecord | null;
  induction_history?: InductionRecord[];
}

// ---- The contractor (no login) ---------------------------------------------

export const submitAccountRequest = async (form: FormData) => {
  const res = await api.post('/account-requests', form, { headers: { 'Content-Type': 'multipart/form-data' } });
  return res.data as { success: boolean; message: string; data: AccountRequestStatus };
};

export const checkAccountRequest = async (requestNumber: string, email: string) => {
  const res = await api.post('/account-requests/status', { request_number: requestNumber, email });
  return res.data as { success: boolean; data: AccountRequestStatus };
};

// ---- Admin HSE ---------------------------------------------------------------

export const getAccountRequests = async (params: { status?: string; search?: string; page?: number; per_page?: number }) => {
  const res = await api.get('/account-requests', { params });
  return res.data as {
    success: boolean;
    data: AccountRequest[];
    pagination: { total: number; per_page: number; current_page: number; last_page: number };
  };
};

export const getAccountRequestCounts = async () => {
  const res = await api.get('/account-requests/counts');
  return res.data.data as Record<AccountRequestState, number>;
};

export const getAccountRequest = async (id: number) => {
  const res = await api.get(`/account-requests/${id}`);
  return res.data.data as AccountRequest;
};

export const approveAccountRequest = async (id: number) => {
  const res = await api.post(`/account-requests/${id}/approve`);
  return res.data as { success: boolean; message: string; data: AccountRequest };
};

export const rejectAccountRequest = async (id: number, alasan: string) => {
  const res = await api.post(`/account-requests/${id}/reject`, { alasan });
  return res.data as { success: boolean; message: string; data: AccountRequest };
};

/**
 * Open an attachment in a new tab. The file needs the login token, so it is
 * fetched here and handed to the browser as a local object, not as a link.
 */
export const openAccountRequestFile = async (id: number, fileId: number) => {
  const res = await api.get(`/account-requests/${id}/files/${fileId}`, { responseType: 'blob' });
  const url = URL.createObjectURL(res.data as Blob);
  window.open(url, '_blank', 'noopener');
  setTimeout(() => URL.revokeObjectURL(url), 60_000);
};

/** The message a failed request carries, with the first field error when there is one. */
export const apiErrorMessage = (err: unknown, fallback: string) => {
  const data = (err as { response?: { data?: { message?: string; errors?: Record<string, string[]> } } })?.response?.data;
  const first = data?.errors ? Object.values(data.errors)[0]?.[0] : undefined;
  return first || data?.message || fallback;
};

export const apiFieldErrors = (err: unknown): Record<string, string> => {
  const errors = (err as { response?: { data?: { errors?: Record<string, string[]> } } })?.response?.data?.errors || {};
  return Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field.split('.')[0], messages[0]]));
};
