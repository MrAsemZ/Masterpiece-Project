import { useCallback, useEffect, useMemo } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '../../lib/api';
import { AuthContext } from './authContext';
import { customerSession, setCustomerReadOnly } from '../app/client';
import { ToastProvider } from '../../components/ui/ToastProvider';
import { clearReportContext } from '../support/reportContext';

const authKey = ['auth', 'user'];
const identity = auth => [auth?.user.id, auth?.user.is_admin, auth?.impersonating?.admin.id].join('/');

export function AuthProvider({ children }) {
  const queryClient = useQueryClient();
  const applySession = useCallback(session => {
    const previous = queryClient.getQueryData(authKey);
    if (identity(session) !== identity(previous)) {
      clearReportContext();
      queryClient.removeQueries({ queryKey: ['customer'] });
      queryClient.removeQueries({ queryKey: ['admin'] });
    }
    setCustomerReadOnly(Boolean(session?.impersonating));
    return session;
  }, [queryClient]);

  const authQuery = useQuery({
    queryKey: authKey,
    queryFn: async ({ signal }) => {
      try {
        const session = await customerSession(signal);
        signal.throwIfAborted();
        return applySession(session);
      } catch (error) {
        if (error.response?.status === 401) return applySession(null);
        throw error;
      }
    },
    retry: false,
    refetchOnWindowFocus: true,
  });

  const clearSession = useCallback(() => {
    void queryClient.cancelQueries({ queryKey: authKey });
    queryClient.setQueryData(authKey, applySession(null));
  }, [applySession, queryClient]);

  useEffect(() => {
    const handler = api.interceptors.response.use(undefined, error => {
      if (error.response?.status === 401 && error.config?.url !== '/api/user') clearSession();
      return Promise.reject(error);
    });
    return () => api.interceptors.response.eject(handler);
  }, [clearSession]);

  const { refetch } = authQuery;
  const refresh = useCallback(async () => {
    const { data } = await refetch({ throwOnError: true });
    if (!data) throw new Error('Could not confirm your session. Please sign in again.');
    return data;
  }, [refetch]);

  const signOut = useCallback(async () => {
    await api.post('/logout');
    clearSession();
  }, [clearSession]);

  const value = useMemo(() => ({
    auth: authQuery.data ?? null,
    loading: authQuery.isLoading,
    error: authQuery.error,
    retry: refetch,
    refresh,
    signOut,
  }), [authQuery.data, authQuery.isLoading, authQuery.error, refetch, refresh, signOut]);
  return <AuthContext.Provider value={value}>
    <ToastProvider key={identity(value.auth)}>{children}</ToastProvider>
  </AuthContext.Provider>;
}
