/**
 * @typedef {Object} SessionResponse
 * @property {Object} user
 * @property {number} user.id
 * @property {string} user.name
 * @property {string} user.email
 * @property {string|null} user.business_name
 * @property {boolean} user.is_admin
 * @property {Object|null} impersonating
 */

/**
 * @typedef {Object} DashboardResponse
 * @property {'new'|'active'} state
 * @property {Object} period
 * @property {Object} onboarding
 * @property {number} pending_review_count
 * @property {Object|null} totals
 * @property {Object[]} monthly_profit
 * @property {Object|null} next_tax_payment
 */

/**
 * @typedef {Object} CategoriesResponse
 * @property {Object[]} data
 */

/**
 * @typedef {Object} AccountsResponse
 * @property {Object[]} data
 */

/**
 * @typedef {Object} ChartOfAccountsResponse
 * @property {Object} period
 * @property {number} account_count
 * @property {number} revenue_cents
 * @property {number} expenses_cents
 * @property {number} deductible_expenses_cents
 * @property {Object[]} groups
 */

/**
 * @typedef {Object} ImportBatchResponse
 * @property {Object} batch
 */

/**
 * @typedef {Object} Page
 * @property {number} current_page
 * @property {number} last_page
 * @property {number} per_page
 * @property {number} total
 * @property {Object[]} data
 */

/**
 * @typedef {Object} ReviewQueueResponse
 * @property {number} current_page
 * @property {number} last_page
 * @property {number} per_page
 * @property {number} total
 * @property {Object[]} data
 * @property {Object} counts
 * @property {string|null} updated_at
 */

/**
 * @typedef {Object} Transaction
 * @property {number} id
 * @property {number} account_id
 * @property {string} transacted_at
 * @property {string} description
 * @property {string|null} merchant
 * @property {number} amount_cents
 * @property {number|null} category_id
 * @property {Object|null} category
 * @property {'pending'|'approved'} status
 */

/**
 * @typedef {Object} TaxEstimateResponse
 * @property {boolean} is_placeholder
 * @property {Object} profile
 * @property {Object[]} payments
 * @property {Object|null} estimate
 */

/**
 * @typedef {Object} AssistantHistoryResponse
 * @property {number} current_page
 * @property {number} last_page
 * @property {number} per_page
 * @property {number} total
 * @property {Object[]} data
 * @property {boolean} available
 */

/**
 * @typedef {Object} BillingResponse
 * @property {Object|null} subscription
 * @property {Page} invoices
 */

export const sampleSession = {
  user: { id: 84, name: 'Jordan Ellis', email: 'jordan@example.test', business_name: 'Juniper Print Studio', is_admin: false },
  impersonating: null,
};

export const sampleAdminSession = {
  user: { id: 1, name: 'Admin User', email: 'admin@rasin.test', business_name: 'Rasin Admin', is_admin: true },
  impersonating: null,
};

const period = { from: '2026-01-01', to: '2026-10-15' };
const nextPayment = { due_on: '2027-01-15', amount_cents: 173900 };

export const sampleDashboard = {
  state: 'active',
  period,
  onboarding: { first_import: true, first_approval: true, estimate_ready: true },
  pending_review_count: 2,
  totals: { revenue_cents: 3200000, expenses_cents: 800000, net_profit_cents: 2400000, tax_set_aside_cents: 473900 },
  monthly_profit: [
    { month: '2026-08', net_profit_cents: 860000 },
    { month: '2026-09', net_profit_cents: 1035000 },
    { month: '2026-10', net_profit_cents: 505000 },
  ],
  next_tax_payment: nextPayment,
};

export const newCustomerDashboard = {
  state: 'new',
  period,
  onboarding: { first_import: false, first_approval: false, estimate_ready: false },
  pending_review_count: 0,
  totals: null,
  monthly_profit: [],
  next_tax_payment: null,
};

export const sampleCategories = {
  data: [
    { id: 1, name: 'Service income', kind: 'income', created_by: 'system', is_reviewed: true, deductible_percentage: 100 },
    { id: 3, name: 'Software & subscriptions', kind: 'expense', created_by: 'system', is_reviewed: true, deductible_percentage: 100 },
    { id: 52, name: 'Print proofs', kind: 'expense', created_by: 'ai', is_reviewed: false, deductible_percentage: 0 },
  ],
};

export const sampleAccounts = {
  data: [
    { id: 11, code: '1000', name: 'Business Checking', type: 'asset', category_id: null, is_system: true, is_active: true, can_import: true },
    { id: 12, code: '4000', name: 'Service income', type: 'income', category_id: 1, is_system: true, is_active: true, can_import: false },
    { id: 13, code: '5000', name: 'Software & subscriptions', type: 'expense', category_id: 3, is_system: true, is_active: true, can_import: false },
    { id: 14, code: '3000', name: "Owner's equity", type: 'equity', category_id: null, is_system: true, is_active: true, can_import: false },
  ],
};

export const sampleChartOfAccounts = {
  period,
  account_count: 4,
  revenue_cents: 3200000,
  expenses_cents: 800000,
  deductible_expenses_cents: 800000,
  groups: [
    { type: 'asset', total_cents: 1900000, accounts: [{ ...sampleAccounts.data[0], balance_cents: 1900000 }] },
    { type: 'income', total_cents: 3200000, accounts: [{ ...sampleAccounts.data[1], balance_cents: 3200000 }] },
    { type: 'expense', total_cents: 800000, accounts: [{ ...sampleAccounts.data[2], balance_cents: 800000 }] },
    { type: 'equity', total_cents: -500000, accounts: [{ ...sampleAccounts.data[3], balance_cents: -500000 }] },
  ],
};

export const sampleImportComplete = {
  batch: {
    id: 71, account_id: 11, original_filename: 'october-checking.csv', status: 'completed',
    total_rows: 3, imported_rows: 2, categorized_rows: 2, pending_review_count: 2, skipped_rows: 1,
    row_issues: [{ line: 4, description: 'Print supply order', reason: 'Missing date' }],
    failure_message: null,
  },
};

export const sampleImportProcessing = {
  batch: {
    ...sampleImportComplete.batch, status: 'processing', categorized_rows: 1, pending_review_count: 0,
  },
};

const pendingSoftware = {
  id: 551, account_id: 11, transacted_at: '2026-10-14', description: 'Layout app monthly subscription',
  merchant: 'Layout App', amount_cents: -2499, category_id: null, category: null, status: 'pending',
};

const pendingPrint = {
  id: 552, account_id: 11, transacted_at: '2026-10-13', description: 'Proof copies batch 3',
  merchant: 'Neighborhood Print Shop', amount_cents: -4250, category_id: null, category: null, status: 'pending',
};

const approvedIncome = {
  id: 553, account_id: 11, transacted_at: '2026-10-10', description: 'October packaging design invoice',
  merchant: 'Cedar Supply Co.', amount_cents: 450000, category_id: 1,
  category: { id: 1, name: 'Service income' }, status: 'approved',
};

const emptyPage = { current_page: 1, last_page: 1, per_page: 25, total: 0, data: [] };

export const emptyTransactions = emptyPage;
export const sampleTransactions = {
  ...emptyPage, last_page: 7, per_page: 3, total: 21, data: [pendingSoftware, pendingPrint, approvedIncome],
};

export const emptyReviewQueue = {
  ...emptyPage, counts: { pending: 0, low: 0, medium: 0, high: 0 }, updated_at: null,
};

export const sampleReviewQueue = {
  ...emptyPage,
  total: 2,
  ai_suggestions_enabled: false,
  counts: { pending: 2, low: 0, medium: 1, high: 1 },
  updated_at: '2026-10-15T10:22:00Z',
  data: [
    { transaction: pendingSoftware, suggestion: { source: 'rule', id: 112, category: { id: 3, name: 'Software & subscriptions' }, confidence: 96, confidence_band: 'high', reason: 'Description indicates a recurring subscription.' } },
    { transaction: pendingPrint, suggestion: { source: 'rule', id: 113, category: { id: 52, name: 'Print proofs' }, confidence: 61, confidence_band: 'medium', reason: 'Description mentions proof copies.' } },
  ],
};

const taxProfile = { tax_year: 2026, filing_status: 'single', jurisdiction: 'US federal' };

export const emptyTaxEstimate = { profile: taxProfile, payments: [], estimate: null, is_placeholder: false };

export const sampleTaxEstimate = {
  is_placeholder: false,
  profile: taxProfile,
  payments: [{ id: 1, tax_year: 2026, paid_on: '2026-09-15', amount_cents: 300000 }],
  estimate: {
    approved_transaction_count: 19,
    net_business_profit_cents: 2400000,
    deductible_expenses_cents: 800000,
    self_employment_tax_cents: 339100,
    self_employment_tax_deduction_cents: 169550,
    standard_deduction_cents: 1600000,
    taxable_income_cents: 630450,
    federal_income_tax_cents: 134800,
    total_tax_cents: 473900,
    recorded_payments_cents: 300000,
    remaining_tax_cents: 173900,
    next_payment: nextPayment,
  },
};

export const emptyAssistantHistory = { ...emptyPage, provider: 'demo', available: false };

export const sampleAssistantHistory = {
  ...emptyPage, provider: 'demo', available: true, total: 2,
  data: [
    { id: 72, role: 'user', provider: null, content: 'How do I review a software subscription?', created_at: '2026-10-15T10:25:00Z', source: null },
    { id: 73, role: 'assistant', provider: 'demo', content: 'Open Review, select the subscription and check its category. Correct the category if needed, then approve the transaction.', created_at: '2026-10-15T10:25:04Z', source: null },
  ],
};

export const sampleBilling = {
  subscription: {
    name: 'Rasin plan', status: 'active', amount_cents: 1999, currency: 'USD', interval: 'month',
    next_charge_on: '2026-11-03', ends_on: null, payment_method: { brand: 'Visa', last_four: '4242' },
  },
  invoices: {
    ...emptyPage, total: 2,
    data: [
      { id: 'fixture-oct', issued_on: '2026-10-03', amount_cents: 1999, status: 'paid', downloadable: true },
      { id: 'fixture-sep', issued_on: '2026-09-03', amount_cents: 1999, status: 'paid', downloadable: true },
    ],
  },
};

export const sampleTaxPayments = { data: sampleTaxEstimate.payments };
export const sampleRules = { data: [] };
export const sampleApprove = { success: true };
export const sampleBulkApprove = { approved_transaction_ids: [pendingSoftware.id], skipped_transaction_ids: [] };
export const sampleAssistantSend = { messages: sampleAssistantHistory.data };
export const sampleBillingCheckout = { url: 'https://checkout.stripe.com/mock' };
export const sampleBillingPortal = { url: 'https://billing.stripe.com/mock' };
export const sampleBillingReceipt = { url: 'https://receipt.stripe.com/mock' };
export const sampleProfileUpdate = { success: true };
export const sampleDailyDigest = { enabled: false, timezone: 'America/New_York' };
export const sampleSmsSecurity = { enabled: false };
export const samplePasswordUpdate = { success: true };
export const sampleBankConnections = { data: [] };
export const samplePlaidLinkToken = { link_token: 'mock-link-token' };
export const samplePlaidConnect = { success: true };
export const sampleBankSync = { success: true };
