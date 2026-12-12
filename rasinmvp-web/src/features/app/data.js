import { useQuery } from '@tanstack/react-query';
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
 * @returns {{data: T|null, loading: boolean, error: Error|null, reload: Function}}
 */
export function useAppData(key, params, options) {
  const query = useQuery({
    queryKey: ['customer', key, params],
    queryFn: () => appRequest(key, undefined, params),
    retry: false,
    ...options,
  });
  return { data: query.data, loading: query.isLoading, error: query.error, reload: query.refetch };
}
