import { PermitJenis } from '@/types';
import { CHECKLIST_HSE } from './GwpForm';

/**
 * What HSE confirms before approving each permit in a package.
 * The GWP list is section C of the form itself (the free-text "lain-lain"
 * line is left out), so the ticks show up on the printed permit.
 */
export const HSE_CHECKLISTS: Record<PermitJenis, { title: string; items: string[] }> = {
  gwp: {
    title: 'GWP: Daftar Check Untuk HSSE',
    items: CHECKLIST_HSE.slice(0, -1),
  },
  hwp: {
    title: 'HWP: Verifikasi Keselamatan Kerja Panas',
    items: [
      'Area kerja telah diperiksa dan aman untuk hot work',
      'Fire fighting equipment tersedia dan berfungsi',
      'Gas testing telah dilakukan dan hasilnya aman',
      'Fire watchman telah ditugaskan',
      'Peralatan PPE lengkap untuk pekerjaan hot work',
      'Barikade dan tanda peringatan terpasang',
    ],
  },
  cse: {
    title: 'CSE: Verifikasi Ruang Terbatas',
    items: [
      'Gas testing telah dilakukan dan hasilnya aman',
      'Ventilasi dan pencahayaan memadai',
      'Rescuer dan rescue plan telah disiapkan',
      'PPE lengkap termasuk SCBA tersedia',
      'Daftar orang yang masuk telah tercatat',
      'Alat komunikasi tersedia',
    ],
  },
  elp: {
    title: 'ELP: Verifikasi Isolasi Elektrikal',
    items: [
      'Semua isolasi telah terverifikasi dan terkunci (LOTO)',
      'Lock dan tag telah terpasang dengan benar',
      'Tanda peringatan terpasang di setiap bilik',
      'Voltase telah dipastikan nol sebelum bekerja',
      'Pembumian telah dilakukan dengan benar',
    ],
  },
  ewp: {
    title: 'EWP: Verifikasi Penggalian',
    items: [
      'Fasilitas bawah tanah telah teridentifikasi',
      'Barikade dan tanda peringatan terpasang',
      'Shoring/trench shield tersedia jika diperlukan',
      'Gas testing telah dilakukan',
      'Standby man telah ditugaskan',
    ],
  },
  lwp: {
    title: 'LWP: Verifikasi Critical Lifting',
    items: [
      'Sertifikat crane masih berlaku',
      'SIO operator crane valid',
      'Load calculation benar dan tidak melebihi 80% kapasitas',
      'Rigging equipment dalam kondisi baik',
      'Area lifting telah dibersihkan dan diamankan',
    ],
  },
  rwp: {
    title: 'RWP: Verifikasi Radiografi',
    items: [
      'Sertifikat BATAN operator valid',
      'Barikade radiasi terpasang dengan benar',
      'Survey meter dan dosimeter berfungsi',
      'Area kerja telah diinspeksi',
      'Semua pihak terkait telah diberitahu',
    ],
  },
  whp: {
    title: 'WHP: Verifikasi Kerja Ketinggian',
    items: [
      'Safety harness dalam kondisi baik dan valid',
      'Anchor point telah terverifikasi',
      'Fall protection equipment lengkap',
      'Drop zone telah ditentukan dan ditandai',
      'Rescue plan telah disiapkan',
      'Scaffolding/platform telah diinspeksi',
    ],
  },
};

export const PERMIT_TYPES: Record<PermitJenis, { short: string; label: string; doc: string; icon: string; color: string }> = {
  gwp: { short: 'GWP', label: 'General Work Permit', doc: 'FM-BSHS-19/01', icon: '📄', color: 'text-blue-600' },
  hwp: { short: 'HWP', label: 'Hot Work Permit', doc: 'FM-BSHS-19/03', icon: '🔥', color: 'text-orange-600' },
  cse: { short: 'CSE', label: 'Confined Space Entry', doc: 'FM-BSHS-19/02', icon: '🚪', color: 'text-purple-600' },
  elp: { short: 'ELP', label: 'Electrical Work Permit', doc: 'FM-BSHS-19/05', icon: '⚡', color: 'text-yellow-600' },
  ewp: { short: 'EWP', label: 'Excavation Work Permit', doc: 'FM-BSHS-19/06', icon: '🏗️', color: 'text-amber-600' },
  lwp: { short: 'LWP', label: 'Lifting Work Permit', doc: 'FM-BSHS-19/07', icon: '🏗️', color: 'text-teal-600' },
  rwp: { short: 'RWP', label: 'Radiography Work Permit', doc: 'FM-BSHS-19/08', icon: '☢️', color: 'text-red-600' },
  whp: { short: 'WHP', label: 'Work at Height Permit', doc: 'FM-BSHS-19/04', icon: '📏', color: 'text-indigo-600' },
};

/** Special permits HSE can require on top of the GWP. */
export const SPECIAL_PERMITS: PermitJenis[] = ['hwp', 'cse', 'whp', 'elp', 'ewp', 'lwp', 'rwp'];
