export function bankConnectionLabel(connection) {
  const names = connection?.account_names?.filter(name => name.trim());
  return names?.length ? names.join(' · ') : 'Linked bank';
}
