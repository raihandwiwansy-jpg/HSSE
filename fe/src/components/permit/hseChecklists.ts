import { PermitJenis } from '@/types';

// What HSE confirms before approving each permit is no longer listed here: it
// comes from the database (gwp.checklist_hse and the hse_verification lists),
// read in PermitActionPanel through useFormLists.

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
