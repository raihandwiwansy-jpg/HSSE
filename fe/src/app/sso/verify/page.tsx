'use client';

import { useEffect, useRef, useState } from 'react';
import { ssoLogin, storeSession } from '@/lib/api/auth';

const PORTAL_URL = process.env.NEXT_PUBLIC_PORTAL_URL || 'https://portal.inl.co.id';

/**
 * Landing page for logins from the InTes portal. The portal sends a one-time
 * token in the URL; the backend checks it with the portal and returns a session.
 */
export default function SsoVerifyPage() {
  const [error, setError] = useState<string | null>(null);
  // The token works once. React StrictMode runs effects twice in development.
  const started = useRef(false);

  useEffect(() => {
    if (started.current) return;
    started.current = true;

    const params = new URLSearchParams(window.location.search);
    const token = params.get('token');

    if (!token) {
      setError('Token SSO tidak ada di alamat ini. Buka aplikasi HSSE dari portal InTes.');
      return;
    }

    ssoLogin(token, params.get('appId'))
      .then((result) => {
        storeSession(result.data);
        // Full reload so the middleware sees the new cookie.
        window.location.replace('/dashboard');
      })
      .catch((err) => {
        setError(err?.response?.data?.message || 'Gagal memverifikasi login dari portal InTes.');
      });
  }, []);

  return (
    <div className="min-h-screen flex items-center justify-center bg-gray-50 dark:bg-[#0B0F19] p-4">
      <div className="max-w-md w-full p-8 bg-white dark:bg-gray-900 rounded-2xl border border-gray-200 dark:border-gray-800 shadow-sm text-center">
        {error ? (
          <>
            <h1 className="text-lg font-bold text-red-600 mb-2">Login gagal</h1>
            <p className="text-sm text-gray-600 dark:text-gray-400 mb-6">{error}</p>
            <div className="flex flex-col sm:flex-row gap-2 justify-center">
              <a href={PORTAL_URL} className="px-4 py-2 text-sm font-semibold bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                Kembali ke portal InTes
              </a>
              <a href="/login" className="px-4 py-2 text-sm font-semibold border border-gray-300 dark:border-gray-700 text-gray-700 dark:text-gray-300 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-800 transition-colors">
                Login akun kontraktor
              </a>
            </div>
          </>
        ) : (
          <>
            <div className="w-8 h-8 mx-auto mb-4 border-2 border-blue-200 border-t-blue-600 rounded-full animate-spin" />
            <p className="text-sm text-gray-600 dark:text-gray-400">Memverifikasi login dari portal InTes...</p>
          </>
        )}
      </div>
    </div>
  );
}
