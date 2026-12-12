/**
 * @typedef {Object} OverviewResponse
 * @property {number} users
 * @property {number} paying_users
 * @property {number} suspended_users
 * @property {number} transactions
 * @property {number} suggestions_pending
 * @property {number} audit_events
 * @property {Object[]} latest_signups
 * @property {Object[]} recent_import_errors
 */

export const overviewMock = {
  users: 2,
  paying_users: 1,
  suspended_users: 0,
  transactions: 150,
  suggestions_pending: 5,
  audit_events: 42,
  latest_signups: [
    { id: 2, name: 'Test Customer', email: 'customer@rasin.test', created_at: '2026-06-01T00:00:00Z' },
  ],
  recent_import_errors: [],
};

/**
 * @typedef {Object} OverviewSupplement
 * @property {number} mrr_cents
 * @property {number} signups_this_week
 * @property {number} ai_accuracy_percentage
 * @property {number} accuracy_approved
 * @property {number} accuracy_total
 * @property {Object} trends
 * @property {Object} trends.users
 * @property {string} trends.users.label
 * @property {number[]} trends.users.values
 * @property {Object} trends.paying_users
 * @property {string} trends.paying_users.label
 * @property {number[]} trends.paying_users.values
 * @property {Object} trends.mrr
 * @property {string} trends.mrr.label
 * @property {number[]} trends.mrr.values
 * @property {Object} trends.signups
 * @property {string} trends.signups.label
 * @property {number[]} trends.signups.values
 */

/**
 * @typedef {Object} SubscriptionsResponse
 * @property {number} total
 * @property {Object[]} data
 * @property {string} data[].id
 * @property {number} data[].user_id
 * @property {string} data[].user_name
 * @property {string} data[].email
 * @property {string} data[].plan
 * @property {'trial'|'active'|'past_due'|'cancelled'} data[].status
 * @property {number} data[].amount_cents
 * @property {string|null} data[].current_period_end
 */

export const overviewSupplementMock = {
  mrr_cents: 395802,
  signups_this_week: 9,
  ai_accuracy_percentage: 87,
  accuracy_approved: 1742,
  accuracy_total: 2002,
  trends: {
    users: { label: '+9 this week', values: [152, 160, 164, 177, 188, 201, 212] },
    paying_users: { label: '+4.8% this month', values: [162, 169, 175, 181, 186, 192, 198] },
    mrr: { label: '+6.2% this month', values: [3180, 3310, 3445, 3540, 3680, 3820, 3958] },
    signups: { label: '+3 vs last week', values: [3, 5, 4, 7, 6, 8, 9] },
  },
};

export const subscriptionsMock = {
  total: 5,
  data: [
    { id: 'sub_1', user_id: 18, user_name: 'Priya Nair', email: 'priya@nairconsulting.io', plan: 'Rasin Plus', status: 'active', amount_cents: 1999, current_period_end: '2026-12-14' },
    { id: 'sub_2', user_id: 24, user_name: 'Daniel Ortiz', email: 'daniel@ortizmotion.com', plan: 'Rasin Plus', status: 'active', amount_cents: 1999, current_period_end: '2026-12-18' },
    { id: 'sub_3', user_id: 31, user_name: 'Maya Chen', email: 'maya@chenstudio.co', plan: 'Rasin Plus', status: 'past_due', amount_cents: 1999, current_period_end: '2026-12-22' },
    { id: 'sub_4', user_id: 39, user_name: 'Alex Rivera', email: 'alex@riverastudio.design', plan: 'Trial', status: 'trial', amount_cents: 0, current_period_end: '2026-12-02' },
    { id: 'sub_5', user_id: 46, user_name: 'Nina Patel', email: 'nina@patelcreative.com', plan: 'Rasin Plus', status: 'cancelled', amount_cents: 1999, current_period_end: '2026-11-10' },
  ],
};

export const usersMock = {
  current_page: 1,
  last_page: 1,
  per_page: 25,
  total: 2,
  data: [
    { id: 1, name: 'Admin User', email: 'admin@rasin.test', business_name: null, is_admin: true, created_at: '2026-01-01T00:00:00Z', subscription_status: 'active', last_active_at: '2026-12-12T10:00:00Z' },
    { id: 2, name: 'Test Customer', email: 'customer@rasin.test', business_name: 'Test Business', is_admin: false, created_at: '2026-06-01T00:00:00Z', subscription_status: 'active', last_active_at: '2026-12-11T15:30:00Z' },
  ],
};

export const userDetailMock = {
  user: { id: 2, name: 'Test Customer', email: 'customer@rasin.test', business_name: 'Test Business', is_admin: false, status: 'active', stripe_id: 'cus_test123', payment_type: 'active', created_at: '2026-06-01T00:00:00Z', subscription_status: 'active', last_active_at: '2026-12-11T15:30:00Z', transactions_count: 3, accounts_count: 2 },
  accounts: [
    { id: 11, name: 'Business Checking', type: 'asset', balance_cents: 1900000 },
    { id: 14, name: "Owner's Equity", type: 'equity', balance_cents: -500000 },
  ],
  journal_entries: [
    { id: 1, description: 'Software & subscriptions', debit_cents: 10000, credit_cents: 0, account_name: 'Software & subscriptions', posted_at: '2026-10-15T10:00:00Z' },
    { id: 2, description: 'Software & subscriptions', debit_cents: 0, credit_cents: 10000, account_name: 'Business Checking', posted_at: '2026-10-15T10:00:00Z' },
  ],
  transactions: { current_page: 1, last_page: 1, per_page: 25, total: 3, data: [
    { id: 1, description: 'GitHub', amount_cents: -10000, category_name: 'Software & subscriptions', status: 'approved', transacted_at: '2026-10-15' },
    { id: 2, description: 'Corner Cafe', amount_cents: -2500, category_name: 'Meals', status: 'approved', transacted_at: '2026-10-14' },
    { id: 3, description: 'Corner Cafe', amount_cents: -3000, category_name: 'Meals', status: 'pending', transacted_at: '2026-10-13' },
  ]},
  suggestions: { current_page: 1, last_page: 1, per_page: 25, total: 1, data: [
    { id: 1, transaction_id: 3, suggested_category: 'Meals', confidence: 90, reason: 'Keyword: coffee', status: 'pending' },
  ]},
  tax_payments: [],
  chat_messages: [],
  audit_log: { current_page: 1, last_page: 1, per_page: 25, total: 4, data: [
    { id: 1, action: 'transaction.approved', description: 'Approved GitHub transaction', created_at: '2026-10-15T10:00:00Z' },
    { id: 2, action: 'import.completed', description: 'Imported 4 transactions', created_at: '2026-10-15T09:30:00Z' },
    { id: 3, action: 'user.created', description: 'User registered', created_at: '2026-06-01T00:00:00Z' },
    { id: 4, action: 'account.created', description: 'Created checking account', created_at: '2026-06-01T00:05:00Z' },
  ]},
};

export const auditLogMock = {
  current_page: 1,
  last_page: 1,
  per_page: 25,
  total: 2,
  from: 1,
  to: 2,
  data: [
    { id: 1, user_id: 1, user: { name: 'Admin User', email: 'admin@rasin.test' }, actor: 'admin', action: 'user.created', description: 'Created user', metadata: {}, created_at: '2026-12-12T10:00:00Z' },
    { id: 2, user_id: 2, user: { name: 'Test Customer', email: 'customer@rasin.test' }, actor: 'user', action: 'transaction.approved', description: 'Approved GitHub', metadata: { transaction_id: 1 }, created_at: '2026-10-15T10:00:00Z' },
  ],
};

export const accuracyMock = {
  overall: {
    accuracy_percentage: 87,
    approved_without_category_change: 1742,
    approved: 2002,
  },
  by_confidence_bucket: {
    high: { accuracy_percentage: 95, approved: 1140 },
    medium: { accuracy_percentage: 76, approved: 380 },
    low: { accuracy_percentage: 73, approved: 222 },
  },
  by_ai_model: {
    'KeywordCategorizer': { accuracy_percentage: 87, approved: 1742 },
  },
};