import { version } from '../../../package.json';

export const supportPages = {
  '/app': 'Dashboard',
  '/app/bank-connections': 'Bank connections',
  '/app/import': 'Import',
  '/app/review': 'Review Queue',
  '/app/transactions': 'Transactions',
  '/app/rules': 'Rules',
  '/app/accounts': 'Chart of Accounts',
  '/app/tax': 'Tax Estimate',
  '/app/assistant': 'AI Assistant',
  '/app/profile': 'Profile',
  '/app/help': 'Help',
};

export const supportActions = {
  dashboard: 'Open dashboard', accounts: 'Load accounts', chart: 'Open Chart of Accounts',
  bankConnections: 'Load bank connections', plaidLinkToken: 'Connect a bank', bankSync: 'Sync transactions',
  importCreate: 'Upload CSV', importStatus: 'Check import status', review: 'Load Review Queue',
  reviewCategory: 'Save category', approve: 'Approve transaction', bulkApprove: 'Approve selected transactions',
  suggest: 'Request a suggestion', transactions: 'Load transactions', categoryCreate: 'Create category',
  merchantRules: 'Load merchant rules', purchaseRules: 'Load auto-approval rules', tax: 'Load tax estimate',
  assistantHistory: 'Load assistant messages', assistantSend: 'Send assistant message', profileUpdate: 'Save profile',
  billing: 'Load billing', billingCheckout: 'Open Checkout',
};

let generation = 0;
let failure = null;

export function supportPage(pathname) {
  const path = pathname.toLowerCase().replace(/\/+$/, '');
  return Object.hasOwn(supportPages, path) ? path : '/app';
}

export function clearReportContext() {
  generation += 1;
  failure = null;
}

export function trackSupportRequest(action) {
  const pathname = window.location.pathname;
  if (!Object.hasOwn(supportActions, action) || !/^\/app(?:\/|$)/i.test(pathname)) return null;
  return { action, page: supportPage(pathname), generation };
}

export function recordSupportFailure(request, status, requestId) {
  if (!request || request.generation !== generation || request.page !== supportPage(window.location.pathname)) return;
  const safeId = typeof requestId === 'string' && /^[\da-f]{8}(?:-[\da-f]{4}){3}-[\da-f]{12}$/i.test(requestId);
  failure = {
    page: request.page,
    at: Date.now(),
    error: { action: request.action, status: Number.isInteger(status) && status >= 400 && status <= 599 ? status : null,
      ...(safeId ? { request_id: requestId } : {}) },
  };
}

function browserName() {
  const agent = navigator.userAgent;
  if (/Edg(?:e|A|iOS)?\//.test(agent)) return 'Edge';
  if (/OPR\//.test(agent)) return 'Opera';
  if (/(Firefox|FxiOS)\//.test(agent)) return 'Firefox';
  if (/(Chrome|CriOS)\//.test(agent)) return 'Chrome';
  return /Safari\//.test(agent) ? 'Safari' : 'Other';
}

export function readReportContext(page) {
  const recent = failure?.page === page && Date.now() - failure.at <= 120_000 ? failure.error : null;
  return {
    browser: browserName(), width: window.innerWidth, height: window.innerHeight,
    version, captured_at: new Date().toISOString(),
    ...(recent ? { recent_error: recent } : {}),
  };
}
