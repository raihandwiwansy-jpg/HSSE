'use client';
import { useMemo } from 'react';
import { PermitJenis } from '@/types';
import GwpForm from './GwpForm';
import HwpForm from './HwpForm';
import CseForm from './CseForm';
import ElpForm from './ElpForm';
import EwpForm from './EwpForm';
import LwpForm from './LwpForm';
import RwpForm from './RwpForm';
import WhpForm from './WhpForm';
import { PermitFormMode, PermitFormProvider } from './PermitFormContext';

interface PermitFormProps {
  jenis: PermitJenis;
  data: Record<string, unknown>;
  onChange: (d: Record<string, unknown>) => void;
  /** fill = pemohon, hse = HSE while verifying, view = read only. */
  mode?: PermitFormMode;
  /** Approval-row fields the system fills on sign-off (from the API). */
  autoFields?: string[];
}

const JL: Record<PermitJenis,string> = {gwp:'General Work Permit (GWP)',hwp:'Hot Work Permit (HWP)',cse:'Confined Space Entry (CSE)',elp:'Electrical Work Permit (ELP)',ewp:'Excavation Work Permit (EWP)',lwp:'Lifting Work Permit (LWP)',rwp:'Radiography Work Permit (RWP)',whp:'Work at Height Permit (WHP)'};
const JD: Record<PermitJenis,string> = {gwp:'FM-BSHS-19/01',hwp:'FM-BSHS-19/03',cse:'FM-BSHS-19/02',elp:'FM-BSHS-19/05',ewp:'FM-BSHS-19/06',lwp:'FM-BSHS-19/07',rwp:'FM-BSHS-19/08',whp:'FM-BSHS-19/04'};

/**
 * One permit form. The JSA is not part of it: there is one JSA per work
 * package and it is filled next to the forms, not inside each of them.
 */
export default function PermitForm({ jenis, data, onChange, mode = 'fill', autoFields }: PermitFormProps) {
  const access = useMemo(() => ({ mode, autoFields: new Set(autoFields || []) }), [mode, autoFields]);

  const sub = (()=>{
    switch(jenis){
      case 'gwp': return <GwpForm data={data} onChange={onChange}/>;
      case 'hwp': return <HwpForm data={data} onChange={onChange}/>;
      case 'cse': return <CseForm data={data} onChange={onChange}/>;
      case 'elp': return <ElpForm data={data} onChange={onChange}/>;
      case 'ewp': return <EwpForm data={data} onChange={onChange}/>;
      case 'lwp': return <LwpForm data={data} onChange={onChange}/>;
      case 'rwp': return <RwpForm data={data} onChange={onChange}/>;
      case 'whp': return <WhpForm data={data} onChange={onChange}/>;
      default: return null;
    }
  })();

  return (
    <PermitFormProvider value={access}>
      <div className="space-y-5">
        {/* Header */}
        <div className="bg-gradient-to-r from-blue-600 to-blue-700 rounded-xl p-4 text-white">
          <h3 className="font-bold text-base sm:text-lg">{JL[jenis]}</h3>
          <p className="text-blue-100 text-xs sm:text-sm">No. Dokumen: {JD[jenis]}</p>
        </div>

        {/* A disabled fieldset locks every input inside it, so the forms need no per-field checks. */}
        <fieldset disabled={mode === 'view'} className="min-w-0 border-0 p-0 m-0">
          {sub}
        </fieldset>
      </div>
    </PermitFormProvider>
  );
}
