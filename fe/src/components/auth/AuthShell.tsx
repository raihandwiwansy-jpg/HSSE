'use client';

import Image from 'next/image';
import { useTheme } from '@/context/ThemeContext';

/** The page frame of the screens outside the dashboard: logos, a title, and a card. */
export default function AuthShell({
  title, subtitle, wide = false, children,
}: {
  title: string;
  subtitle?: string;
  wide?: boolean;
  children: React.ReactNode;
}) {
  const { resolvedTheme } = useTheme();
  const isDark = resolvedTheme === 'dark';

  return (
    <div className={`min-h-screen flex items-start sm:items-center justify-center p-4 sm:p-6 lg:p-8 theme-transition ${isDark ? 'bg-[#0B0F19]' : 'bg-[#F8F9FA]'}`}>
      <div className={`w-full ${wide ? 'max-w-2xl' : 'max-w-lg'} my-4`}>
        <div className={`rounded-2xl p-6 sm:p-10 border theme-transition ${isDark ? 'bg-[#111827] border-slate-800/80' : 'bg-white border-slate-100 shadow-[0_8px_30px_rgb(0,0,0,0.02)]'}`}>
          <div className="text-center">
            <div className="flex items-center justify-center gap-3 sm:gap-4 mb-5">
              <div className="relative w-24 sm:w-28 h-9 sm:h-11">
                <Image src="/logo-hsse.png" alt="Logo HSSE" fill className="object-contain" priority />
              </div>
              <div className="h-7 w-px bg-gray-200 dark:bg-slate-700/80 shrink-0" />
              <div className="relative w-32 sm:w-36 h-9 sm:h-11">
                <Image src="/Picture1.png" alt="PT Industri Nabati Lestari" fill className="object-contain" priority />
              </div>
            </div>
            <h1 className={`text-lg sm:text-xl font-bold tracking-tight ${isDark ? 'text-white' : 'text-slate-800'}`}>{title}</h1>
            {subtitle && <p className={`text-xs sm:text-sm mt-1.5 ${isDark ? 'text-slate-400' : 'text-slate-500'}`}>{subtitle}</p>}
          </div>

          <div className={`border-b my-6 ${isDark ? 'border-slate-800/80' : 'border-slate-100'}`} />

          {children}
        </div>
      </div>
    </div>
  );
}

/** Input and label styling shared by the forms inside AuthShell. */
export const authInputClass =
  'w-full px-3.5 py-2.5 border rounded-xl text-sm transition-all placeholder:text-slate-400 focus:outline-none focus:ring-1 focus:ring-blue-500/50 focus:border-blue-500 '
  + 'bg-slate-50/50 border-slate-200 text-slate-800 focus:bg-white dark:bg-slate-800/40 dark:border-slate-700 dark:text-white disabled:opacity-60';

export const authLabelClass = 'block text-xs sm:text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1.5';
