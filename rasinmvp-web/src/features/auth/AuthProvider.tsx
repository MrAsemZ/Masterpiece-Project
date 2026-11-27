import { useCallback, useMemo, type PropsWithChildren } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import axios from 'axios';
import { api } from '../../lib/api';
import type { AuthUserResponse } from '../admin/types';
import { AuthContext } from './authContext';

const authKey = ['auth', 'user'] as const;

export function AuthProvider({ children }: PropsWithChildren) {
  const queryClient = useQueryClient();
  const authQuery = useQuery({
    queryKey: authKey,
    queryFn: async () => (await api.get<AuthUserResponse>('/api/user')).data,
    retry: false,
    staleTime: Infinity,
  });
  const refresh = useCallback(async () => {
    try {
      const response = await api.get<AuthUserResponse>('/api/user');
      queryClient.setQueryData(authKey, response.data);
    } catch (error) {
      if (axios.isAxiosError(error) && error.response?.status === 401) queryClient.setQueryData(authKey, null);
      else throw error;
    }
  }, [queryClient]);
  const signOut = useCallback(async () => {
    await api.post('/logout');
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
