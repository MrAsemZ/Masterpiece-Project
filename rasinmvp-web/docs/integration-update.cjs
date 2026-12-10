const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
function edit(file, transform) { const target = path.join(root, file); fs.writeFileSync(target, transform(fs.readFileSync(target, 'utf8'))); }
if (!fs.readFileSync(path.join(root, 'src/features/app/mockConfig.ts'), 'utf8').includes('ruleCreate:')) {
edit('src/features/app/mockConfig.ts', text => text.replaceAll('mock: true', 'mock: false').replace(/((?:billing|billingPortal|billingReceipt|accountCreate): \{[^\n]+)mock: false/g, '$1mock: true').replace("profileUpdate: { method: 'PUT', path: '/user/profile-information'", "profileUpdate: { method: 'PATCH', path: '/api/profile'").replace('  approve:', `  categoryUpdate: { method: 'PATCH', path: '/api/categories/:id', mock: false },
  reviewCategory: { method: 'PATCH', path: '/api/review-queue/:id/category', mock: false },
  reject: { method: 'POST', path: '/api/review-queue/:id/reject', mock: false },
  taxPayments: { method: 'GET', path: '/api/tax-payments', mock: false },
  taxPaymentCreate: { method: 'POST', path: '/api/tax-payments', mock: false },
  ruleCreate: { method: 'POST', path: '/api/rules', mock: false },
  approve:`));
fs.writeFileSync(path.join(root, 'src/features/app/client.ts'), `import axios from 'axios';
import { api } from '../../lib/api';
import { sampleBilling } from './mocks';
import { endpointUsesMock, MOCK_ENDPOINTS } from './mockConfig';
import type { ApiError, SessionResponse } from './types';

let readOnly = false;
export function setCustomerReadOnly(value: boolean) { readOnly = value; }
export async function customerSession(): Promise<SessionResponse> {
  return (await api.get<SessionResponse>('/api/user')).data;
}

export async function appRequest<T>(key: string, body?: unknown, params: Record<string, string | number> = {}): Promise<T> {
  const endpoint = MOCK_ENDPOINTS[key];
  if (!endpoint) throw new Error('Unknown customer endpoint: ' + key);
  if (readOnly && endpoint.method !== 'GET') throw new Error('Read-only: viewing as a customer. Changes are disabled.');
  if (endpointUsesMock(key)) {
    if (key === 'billing') return structuredClone(sampleBilling) as T;
    throw new Error(key === 'accountCreate' ? 'Account creation is not available yet.' : 'Billing actions are not available yet.');
  }
  const url = endpoint.path.replace(':id', encodeURIComponent(String(params.id ?? '')));
  const query = { ...params }; delete query.id;
  try {
    if (endpoint.method !== 'GET') await api.get('/sanctum/csrf-cookie');
    return (await api.request<T>({ method: endpoint.method, url, data: body, params: query })).data;
  } catch (cause) {
    if (axios.isAxiosError<ApiError>(cause)) {
      const response = cause.response?.data;
      throw new Error(response?.errors ? Object.values(response.errors).flat().join(' ') : response?.message || 'Could not reach the API. Please try again.');
    }
    throw cause;
  }
}
`);
edit('src/features/auth/AuthProvider.tsx', text => text.replace('customerSession, hasDemoSession, clearDemoSession, setCustomerReadOnly', 'customerSession, setCustomerReadOnly').replace("    if (hasDemoSession()) clearDemoSession();\n    else await api.post('/logout');", "    await api.post('/logout');"));
fs.writeFileSync(path.join(root, 'src/features/auth/LoginPage.tsx'), `import CustomerAuthPage from '../app/CustomerAuthPage';
export default function LoginPage() { return <CustomerAuthPage mode="login" />; }
`);
edit('src/App.tsx', text => text.replace(" : '/app/login'", " : '/login'").replace('<Route path="/app/login" element={<CustomerAuthPage mode="login" />} />', '<Route path="/app/login" element={<Navigate to="/login" replace />} />'));
for (const file of ['src/features/app/CustomerAuthPage.tsx', 'src/features/app/CustomerLayout.tsx']) edit(file, text => text.replaceAll('/app/login', '/login'));
edit('src/features/app/ImportPage.tsx', text => text.replace("try { setResult(await appRequest<ImportBatchResponse>('importCreate', body)); }", "try { const response = await appRequest<ImportBatchResponse>('importCreate', body); setResult(response); if (response.batch.status === 'completed') window.dispatchEvent(new Event('customer-data-changed')); }").replace('No accounts available for imports. Add a bank account in', 'No accounts available for imports. Check your accounts in'));
edit('src/features/app/ProfilePage.tsx', text => text.replace('<input name="email" type="email" autoComplete="email" required defaultValue={auth?.user.email ?? \'\'} />', '<input type="email" autoComplete="email" readOnly value={auth?.user.email ?? \'\'} /><small>Email changes are not part of this profile form.</small>').replace('<input name="business_name" autoComplete="organization"', '<input name="business_name" required maxLength={255} autoComplete="organization"'));
edit('src/features/app/DashboardPage.tsx', text => text.replaceAll("data?.totals ?", "data?.state === 'active' ?").replace('!data.totals ?', "data.state === 'new' ?").replace('<section className="customer-kpis" aria-label="Approved totals">', '{data.totals ? <section className="customer-kpis" aria-label="Approved totals">').replace('</article>)}</section>', '</article>)}</section> : <section className="card"><h2>Totals are not available yet</h2><p>Your transactions are saved. Accounting totals are not available from the API yet.</p></section>}'));
edit('src/features/app/AccountsPage.tsx', text => text.replace("import { appRequest } from './client';", "import { appRequest } from './client';\nimport { endpointUsesMock } from './mockConfig';").replace('<ActionButton type="button">Add account</ActionButton>', '<ActionButton type="button" disabled={endpointUsesMock(\'accountCreate\')} title="Account creation is not available yet.">Add account</ActionButton>').replace('<SampleNotice endpoint="chart" />', '<SampleNotice endpoint="chart" /><p className="muted">Account balances are placeholders while accounting calculations are pending.</p>{endpointUsesMock(\'accountCreate\') && <p className="muted">Adding bank accounts is not available yet. Existing accounts can be used for imports.</p>}'));
edit('src/features/app/AssistantPage.tsx', text => text.replace('history.data?.data ?? []', '[...(history.data?.data ?? [])].reverse()').replace('messages ?? history.data.data', 'messages ?? [...history.data.data].reverse()').replace("      setQuestion('');", "      setQuestion(''); window.dispatchEvent(new Event('customer-data-changed'));" ).replace('rows={3} required', 'rows={3} maxLength={2000} required'));
edit('src/features/app/HelpPage.tsx', text => text.replace('Below 70% means please check it.', 'Low is below 50%, medium is 50–79%, and high is 80–100%. Check the suggestion before approving.'));
}
edit('src/features/app/ReviewPage.tsx', text => text.includes('>Save category</ActionButton>') ? text : text.replace('</div>{categories.data?.data.find(category => category.id === chosen(item))?.is_reviewed === false', `<ActionButton disabled={busy || !chosen(item)} onClick={() => void saveCategory(item)}>Save category</ActionButton><ActionButton disabled={busy || !item.suggestion} onClick={() => void reject(item)}>Reject suggestion</ActionButton>{categories.data?.data.find(category => category.id === chosen(item) && !category.is_reviewed && category.created_by !== 'system') && <ActionButton disabled={busy} onClick={event => { categoryTrigger.current = event.currentTarget; const category = categories.data!.data.find(row => row.id === chosen(item))!; setDeduction(String(category.deductible_percentage)); setConfirmCategory(category); }}>Confirm category settings</ActionButton>}</div>{categories.data?.data.find(category => category.id === chosen(item))?.is_reviewed === false`));
edit('src/features/app/TaxPage.tsx', text => text.includes("import TaxPayments") ? text : text.replace("import { Link }", "import TaxPayments from './TaxPayments';\nimport './support-pages.css';\nimport { Link }").replace('<p className="customer-tax-disclaimer">', '<>{data?.is_placeholder && <section className="card customer-tax-disclaimer" role="status"><h2>Placeholder estimate</h2><p>Tax calculations are not available yet. The amounts below are placeholders, not an amount to pay.</p></section>}</><p className="customer-tax-disclaimer">').replace('<p>Based on {estimate.approved_transaction_count} approved transactions.</p>', '<p>{data.is_placeholder ? \'Calculation fields are placeholders.\' : `Based on ${estimate.approved_transaction_count} approved transactions.`}</p>').replace(/<section className="card"><h2>Payments you recorded<\/h2>[\s\S]*?<\/section><\/div>/, '<section className="card"><h2>About this estimate</h2><p>Unreviewed categories do not count as deductions.</p><Link to="/app/help">Understand the terms</Link></section></div>').replace('    </>)}', '    </>)}\n    {data && <TaxPayments year={data.profile.tax_year} />}'));
edit('src/features/app/TransactionsPage.tsx', text => text.includes('MerchantRuleButton') ? text : text.replace("import { useState", "import MerchantRuleButton from './MerchantRuleButton';\nimport { useState").replace('<th>Status</th>', '<th>Status</th><th>Merchant rule</th>').replace('<td data-label="Amount"', '<td data-label="Merchant rule"><MerchantRuleButton transaction={item} /></td><td data-label="Amount"'));
edit('src/features/app/AssistantPage.tsx', text => text.replaceAll('(messages ?? history.data.data)', '(messages ?? [...history.data.data].reverse())'));
