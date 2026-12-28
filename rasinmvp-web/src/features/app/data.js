import { useState } from 'react';
import { useAuth } from '../auth/useAuth';
import { hashKey, useQuery } from '@tanstack/react-query';
import { appRequest } from './client';

/**
 * Formats cents as USD currency string.
 * @param {number} cents
 * @returns {string}
 */
export function money(cents) {
  return new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' }).format(cents / 100);
}

/**
 * @template T
 * @param {string} key
 * @param {Record<string, string|number>} [params]
 * @returns {{data: T|null, loading: boolean, error: Error|null, reload: Function, queryKey: Array}}
 */
export function useAppData(key, params, options) {
  const { auth } = useAuth();
  const owner = [auth?.user?.id, !!auth?.impersonating];
  const queryKey = ['customer', key, params, owner];
  const query = useQuery({
    queryKey,
    queryFn: ({ signal }) => appRequest(key, undefined, params, signal),
    retry: false,
    ...options,
  });
  return { data: query.data, loading: query.isLoading, error: query.error, reload: query.refetch,
    isFetching: query.isFetching, placeholder: query.isPlaceholderData, queryKey };
}

// Retain a page only across page-number changes for the same customer and filters.
// A failed fetch leaves the old rows readable with actions locked until recovery.
export function usePagedData(key, params, options) {
  const { auth } = useAuth();
  const owner = [auth?.user?.id, !!auth?.impersonating];
  const scope = (filters, identity) => hashKey([key, { ...filters, page: undefined }, identity]);
  const current = scope(params, owner);
  const [last, setLast] = useState(null);
  const result = useAppData(key, params, {
    ...options,
    placeholderData: (data, previous) => previous && previous.queryKey[1] === key &&
      scope(previous.queryKey[2], previous.queryKey[3]) === current ? data : undefined,
  });
  if (last && last.scope !== current) setLast(null);
  else if (result.data && !result.placeholder && result.data !== last?.data) {
    setLast({ scope: current, data: result.data });
  }
  const retained = last?.scope === current ? last.data : undefined;
  const data = result.data ?? retained;
  return { ...result, data, loading: !data && result.loading,
    changing: !!data && (result.placeholder || (!result.data && result.isFetching)) };
}
