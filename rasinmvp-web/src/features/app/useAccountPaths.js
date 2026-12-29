import { accountPathLabel } from './accountPaths';
import { useAppData } from './data';

export function useAccountPaths(options) {
  const accounts = useAppData('accounts', undefined, options);
  const byId = new Map(accounts.data?.data.map(account => [account.id, account]));

  function pathFor(id) {
    const account = byId.get(id);
    return account ? accountPathLabel(account, byId) : null;
  }

  return { ...accounts, pathFor };
}
