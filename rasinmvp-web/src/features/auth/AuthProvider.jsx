import { useCallback, useMemo } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import axios from 'axios';
import { api } from '../../lib/api';
import { AuthContext } from './authContext';
import { customerSession, setCustomerReadOnly } from '../app/client';

const authKey = ['auth', 'user'];

export function AuthProvider({ children }) {
  const queryClient = useQueryClient();
  const authQuery = useQuery({
    queryKey: authKey,
    queryFn: async () => { const session = await customerSession(); setCustomerReadOnly(Boolean(session.impersonating)); return session; },
    retry: false,
    staleTime: Infinity,
  });
  const refresh = useCallback(async () => {
    try {
      const session = await customerSession();
      setCustomerReadOnly(Boolean(session.impersonating));
      queryClient.removeQueries({ queryKey: ['customer'] });
      queryClient.setQueryData(authKey, session);
    } catch (error) {
      if (axios.isAxiosError(error) && error.response?.status === 401) { setCustomerReadOnly(false); queryClient.removeQueries({ queryKey: ['customer'] }); queryClient.setQueryData(authKey, null); }
      else throw error;
    }
  }, [queryClient]);
  const signOut = useCallback(async () => {
    await api.post('/logout');
    setCustomerReadOnly(false);
    queryClient.removeQueries({ queryKey: ['customer'] });
    queryClient.setQueryData(authKey, null);
  }, [queryClient]);
  const value = useMemo(() => ({
    auth: authQuery.data ?? null,
    loading: authQuery.isLoading,
    refresh,
    signOut,
  }), [authQuery.data, authQuery.isLoading, refresh, signOut]);
  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}