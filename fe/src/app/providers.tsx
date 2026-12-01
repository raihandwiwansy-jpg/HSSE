'use client';

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { useEffect, useState } from 'react';

/**
 * The InTes portal opens the app as <url>?token=...&appId=... . Whatever page
 * it landed on, hand the one-time token to /sso/verify to open a session.
 * Done here because the app has no active Next middleware.
 */
function useSsoTokenRedirect() {
  useEffect(() => {
    const { pathname, search } = window.location;
    if (pathname !== '/sso/verify' && new URLSearchParams(search).has('token')) {
      window.location.replace(`/sso/verify${search}`);
    }
  }, []);
}

export function Providers({ children }: { children: React.ReactNode }) {
  useSsoTokenRedirect();

  const [queryClient] = useState(
    () =>
      new QueryClient({
        defaultOptions: {
          queries: {
            staleTime: 60 * 1000,
            refetchOnWindowFocus: false,
          },
        },
      })
  );

  return (
    <QueryClientProvider client={queryClient}>
      {children}
    </QueryClientProvider>
  );
}
