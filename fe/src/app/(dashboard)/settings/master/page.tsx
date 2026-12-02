'use client';

import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { useAuth } from '@/hooks/useAuth';
import { redirect } from 'next/navigation';
import {
  Database, Users, UserPlus, ShieldCheck, MapPin, List, SlidersHorizontal,
} from 'lucide-react';
import { getAccountRequestCounts } from '@/lib/api/accountRequests';
import AccountRequestsTab from '@/components/settings/AccountRequestsTab';
import FormCustomizationTab from '@/components/settings/FormCustomizationTab';
import MasterUsersTab from '@/components/settings/MasterUsersTab';
import MasterApdTab from '@/components/settings/MasterApdTab';
import MasterLokasiTab from '@/components/settings/MasterLokasiTab';
import MasterReferensiTab from '@/components/settings/MasterReferensiTab';

// Employees are not kept here: they come from InTes and get an account on first login.
type MasterSub = 'users' | 'permintaan' | 'apd' | 'lokasi' | 'referensi' | 'form';

const masterSubTabs = [
  { key: 'users' as MasterSub, label: 'Users', icon: <Users size={16} /> },
  { key: 'permintaan' as MasterSub, label: 'Permintaan Akun', icon: <UserPlus size={16} /> },
  { key: 'apd' as MasterSub, label: 'APD', icon: <ShieldCheck size={16} /> },
  { key: 'lokasi' as MasterSub, label: 'Lokasi', icon: <MapPin size={16} /> },
  { key: 'referensi' as MasterSub, label: 'Referensi', icon: <List size={16} /> },
  { key: 'form' as MasterSub, label: 'Kustomisasi Form', icon: <SlidersHorizontal size={16} /> },
];

export default function MasterDataPage() {
  const { user, loading } = useAuth();
  const [activeMasterTab, setActiveMasterTab] = useState<MasterSub>('users');
  // Contractor account requests waiting for a decision, shown on the tab.
  const { data: requestCounts } = useQuery({
    queryKey: ['account-request-counts'],
    queryFn: getAccountRequestCounts,
    enabled: user?.role === 'admin',
  });
  const waiting = requestCounts?.pending || 0;

  if (loading) return <div>Loading...</div>;

  if (!user || user.role !== 'admin') {
    redirect('/dashboard');
  }

  return (
    <div className="max-w-5xl mx-auto pt-4">
      <div className="bg-white dark:bg-gray-900 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm p-6">
        <div className="flex items-center gap-3 mb-6">
          <div className="w-10 h-10 rounded-xl bg-gradient-to-br from-emerald-500 to-teal-500 flex items-center justify-center shadow-sm">
            <Database size={20} className="text-white" />
          </div>
          <div>
            <h1 className="text-xl font-bold text-gray-900 dark:text-white">Master Data</h1>
            <p className="text-sm text-gray-500 dark:text-gray-400">Kelola data master untuk seluruh sistem</p>
          </div>
        </div>

        {/* Sub tabs */}
        <div className="mb-6 border-b border-gray-200 dark:border-gray-800">
          <div className="flex gap-1 overflow-x-auto scrollbar-none -mb-px">
            {masterSubTabs.map((tab) => (
              <button
                key={tab.key}
                onClick={() => setActiveMasterTab(tab.key)}
                className={`flex items-center gap-1.5 px-4 py-2.5 text-sm font-medium whitespace-nowrap border-b-2 transition-all shrink-0 ${
                  activeMasterTab === tab.key
                    ? 'border-blue-500 text-blue-700 dark:text-blue-400'
                    : 'border-transparent text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200'
                }`}
              >
                <span className={activeMasterTab === tab.key ? 'text-blue-500' : 'text-gray-400'}>{tab.icon}</span>
                {tab.label}
                {tab.key === 'permintaan' && waiting > 0 && (
                  <span className="ml-0.5 min-w-[18px] h-[18px] px-1 rounded-full bg-amber-500 text-white text-[10px] font-bold flex items-center justify-center" aria-label={`${waiting} menunggu`}>
                    {waiting}
                  </span>
                )}
              </button>
            ))}
          </div>
        </div>

        <div>
          {activeMasterTab === 'users' && <MasterUsersTab />}
          {activeMasterTab === 'permintaan' && <AccountRequestsTab />}
          {activeMasterTab === 'apd' && <MasterApdTab />}
          {activeMasterTab === 'lokasi' && <MasterLokasiTab />}
          {activeMasterTab === 'referensi' && <MasterReferensiTab />}
          {activeMasterTab === 'form' && <FormCustomizationTab />}
        </div>
      </div>
    </div>
  );
}
