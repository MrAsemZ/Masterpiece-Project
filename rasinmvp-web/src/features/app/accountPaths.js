export const accountTypes = {
  asset: 'Assets',
  liability: 'Liabilities',
  equity: 'Equity',
  income: 'Income',
  expense: 'Expenses',
};

export function accountPath(account, byId) {
  const path = [];
  const visited = new Set();
  for (let current = account; current && !visited.has(current.id); current = byId.get(current.parent_account_id)) {
    visited.add(current.id);
    path.push(current);
  }
  return path.reverse();
}

export function accountPathLabel(account, byId) {
  return [accountTypes[account.type], ...accountPath(account, byId).map(item => item.name)].join(' › ');
}

export function categoryAccountLabel(category, pathFor) {
  const path = pathFor(category?.record_account_id);
  if (!path) return category?.name ?? 'Unavailable category';
  return path.endsWith(` › ${category.name}`) ? path : `${category.name} · ${path}`;
}
