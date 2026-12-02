'use client';

import { useState } from 'react';
import { Wrench, AlertTriangle, Eye } from 'lucide-react';
import MasterDataTable from '@/components/master-data/MasterDataTable';

// Only the lists a form still reads. Departments come from InTes, locations and
// APD have their own tabs, and the other lists were not used by any form.
const referensiTypes = [
  { key: 'peralatan', label: 'Peralatan', icon: Wrench, desc: 'Pilihan peralatan di form RWP (radiografi)' },
  { key: 'bahaya', label: 'Bahaya', icon: AlertTriangle, desc: 'Pilihan tipe bahaya di JSA' },
  { key: 'kategori-patrol', label: 'Kategori Patrol', icon: Eye, desc: 'Pilihan kategori di form Safety Patrol' },
];

export default function MasterReferensiTab() {
  const [selectedType, setSelectedType] = useState<string | null>(null);

  if (selectedType) {
    const info = referensiTypes.find(t => t.key === selectedType);
    return (
      <div className="animate-fade-in-up">
        <MasterDataTable
          type={selectedType}
          onBack={() => setSelectedType(null)}
          title={info?.label}
        />
      </div>
    );
  }

  return (
    <div className="animate-fade-in-up">
      <div className="flex items-center justify-between mb-6">
        <div>
          <h3 className="text-lg font-bold text-gray-900 dark:text-white">Data Referensi</h3>
          <p className="text-sm text-gray-500 mt-0.5">Pilihan dropdown di form. Pengisi form juga bisa menambah pilihan langsung dari dropdown.</p>
        </div>
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4">
        {referensiTypes.map((type) => {
          const Icon = type.icon;
          return (
            <button
              key={type.key}
              onClick={() => setSelectedType(type.key)}
              className="flex items-center gap-4 p-5 bg-white dark:bg-[#12121E] rounded-2xl border border-gray-100 dark:border-gray-800 hover:border-blue-200 dark:hover:border-blue-800 hover:shadow-md hover:shadow-blue-500/5 transition-all text-left group"
            >
              <div className="w-11 h-11 rounded-xl bg-gradient-to-br from-blue-50 to-violet-50 dark:from-blue-900/20 dark:to-violet-900/20 flex items-center justify-center shrink-0 group-hover:scale-110 group-hover:shadow-md transition-all duration-300">
                <Icon size={20} className="text-blue-600 dark:text-blue-400" />
              </div>
              <div className="flex-1 min-w-0">
                <h4 className="font-semibold text-gray-900 dark:text-white text-sm">{type.label}</h4>
                <p className="text-xs text-gray-400 mt-0.5 truncate">{type.desc}</p>
              </div>
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className="text-gray-300 dark:text-gray-600 group-hover:text-blue-500 transition-colors shrink-0">
                <path d="M9 18l6-6-6-6"/>
              </svg>
            </button>
          );
        })}
      </div>
    </div>
  );
}
