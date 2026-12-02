import api from '../axios';
import type { InductionRecord } from './accountRequests';

export type { InductionRecord };

export const INDUCTION_STATUS_LABELS: Record<InductionRecord['status'], string> = {
  berlaku: 'Berlaku',
  segera_habis: 'Segera habis',
  kedaluwarsa: 'Kedaluwarsa',
};

export interface InductionPayload {
  no_reg: string;
  nama: string;
  nik: string;
  kontraktor: string;
  tanggal_induction: string;
  berlaku_sampai: string;
  keterangan?: string;
}

export interface InductionSummary {
  total: number;
  orang: number;
  aktif: number;
  segera_habis: number;
  kedaluwarsa: number;
}

export const getInductions = async (params: { search?: string; status?: string; page?: number; per_page?: number }) => {
  const res = await api.get('/safety-inductions', { params });
  return res.data as {
    success: boolean;
    data: InductionRecord[];
    pagination: { total: number; per_page: number; current_page: number; last_page: number };
  };
};

export const getInductionSummary = async () => (await api.get('/safety-inductions/summary')).data.data as InductionSummary;

/** Every induction of one person, oldest first. */
export const getInductionHistory = async (nik: string) =>
  (await api.get(`/safety-inductions/history/${encodeURIComponent(nik)}`)).data.data as InductionRecord[];

export const getNextInductionNumber = async (tanggal?: string) =>
  (await api.get('/safety-inductions/next-number', { params: { tanggal } })).data.data.no_reg as string;

export const createInduction = async (payload: InductionPayload) => (await api.post('/safety-inductions', payload)).data;

export const updateInduction = async (id: number, payload: InductionPayload) =>
  (await api.put(`/safety-inductions/${id}`, payload)).data;

export const deleteInduction = async (id: number) => (await api.delete(`/safety-inductions/${id}`)).data;

export const importInductions = async (file: File) => {
  const form = new FormData();
  form.append('file', file);
  const res = await api.post('/safety-inductions/import', form, { headers: { 'Content-Type': 'multipart/form-data' } });
  return res.data as { success: boolean; message: string; data: { created: number; updated: number }; errors: string[] };
};
