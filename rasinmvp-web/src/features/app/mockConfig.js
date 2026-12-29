/** Endpoints marked as mock have no live implementation and stay disabled. */
export const MOCK_ENDPOINTS = {
  dashboard: { method: 'GET', path: '/api/dashboard', mock: false },
  bankConnections: { method: 'GET', path: '/api/bank-connections', mock: false },
  plaidLinkToken: { method: 'POST', path: '/api/bank-connections/plaid/link-token', mock: false },
  plaidConnect: { method: 'POST', path: '/api/bank-connections/plaid', mock: false },
  bankSync: { method: 'POST', path: '/api/bank-connections/:id/sync', mock: false },
  accounts: { method: 'GET', path: '/api/accounts', mock: false },
  importCreate: { method: 'POST', path: '/api/imports', mock: false },
  importStatus: { method: 'GET', path: '/api/imports/:id', mock: false },
  review: { method: 'GET', path: '/api/review-queue', mock: false },
  categories: { method: 'GET', path: '/api/categories', mock: false },
  categoryCreate: { method: 'POST', path: '/api/categories', mock: false },
  categoryUpdate: { method: 'PATCH', path: '/api/categories/:id', mock: false },
  reviewCategory: { method: 'PATCH', path: '/api/review-queue/:id/category', mock: false },
  reject: { method: 'POST', path: '/api/review-queue/:id/reject', mock: false },
  taxPayments: { method: 'GET', path: '/api/tax-payments', mock: false },
  taxPaymentCreate: { method: 'POST', path: '/api/tax-payments', mock: false },
  ruleCreate: { method: 'POST', path: '/api/rules', mock: false },
  approve: { method: 'POST', path: '/api/review-queue/:id/approve', mock: false },
  bulkApprove: { method: 'POST', path: '/api/review-queue/approve-bulk', mock: false },
  transactions: { method: 'GET', path: '/api/transactions', mock: false },
  tax: { method: 'GET', path: '/api/tax-estimate', mock: false },
  assistantHistory: { method: 'GET', path: '/api/assistant/messages', mock: false },
  assistantSend: { method: 'POST', path: '/api/assistant/messages', mock: false },
  billing: { method: 'GET', path: '/api/billing', mock: false },
  billingCheckout: { method: 'POST', path: '/api/billing/checkout', mock: false },
  billingPortal: { method: 'POST', path: '/api/billing/portal', mock: false },
  billingReceipt: { method: 'GET', path: '/api/billing/invoices/:id/receipt', mock: false },
  profileUpdate: { method: 'PATCH', path: '/api/profile', mock: false },
  dailyDigest: { method: 'GET', path: '/api/notifications/daily-digest', mock: false },
  dailyDigestUpdate: { method: 'PATCH', path: '/api/notifications/daily-digest', mock: false },
  smsSecurity: { method: 'GET', path: '/api/security/sms', mock: false },
  smsSecurityStart: { method: 'POST', path: '/api/security/sms/start', mock: false },
  smsSecurityConfirm: { method: 'POST', path: '/api/security/sms/confirm', mock: false },
  supportReportCreate: { method: 'POST', path: '/api/support-reports', mock: false },
  passwordUpdate: { method: 'PUT', path: '/user/password', mock: false },
  chart: { method: 'GET', path: '/api/chart-of-accounts', mock: false },
  accountCreate: { method: 'POST', path: '/api/accounts', mock: false },
  accountUpdate: { method: 'PATCH', path: '/api/accounts/:id', mock: false },
  accountMove: { method: 'PATCH', path: '/api/accounts/:id/parent', mock: false },
  login: { method: 'POST', path: '/login', mock: false },
  loginSmsOtp: { method: 'POST', path: '/login/sms-otp', mock: false },
  register: { method: 'POST', path: '/register', mock: false },
  forgotPassword: { method: 'POST', path: '/forgot-password', mock: false },
  resetPassword: { method: 'POST', path: '/reset-password', mock: false },
};

/**
 * @param {string} key
 * @returns {boolean}
 */
export function endpointUsesMock(key) {
  return Boolean(MOCK_ENDPOINTS[key]?.mock);
}
