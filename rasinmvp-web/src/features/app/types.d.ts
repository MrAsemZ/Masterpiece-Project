export type Cents = number;
export type DateOnly = string;
export type Timestamp = string;

export interface Page<T> {
  data: T[];
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
}

export interface ApiError {
  message: string;
  errors?: Record<string, string[]>;
}

export interface SessionResponse {
  user: {
    id: number;
    name: string;
    email: string;
    email_verified?: boolean;
    email_verification_available?: boolean;
    business_name: string | null;
    is_admin: boolean;
  };
  impersonating: { admin: { id: number; name: string }; read_only: true } | null;
}

export interface DashboardResponse {
  state: 'new' | 'active';
  period: { from: DateOnly; to: DateOnly };
  onboarding: {
    first_import: boolean;
    first_approval: boolean;
    estimate_ready: boolean;
  };
  pending_review_count: number;
  totals: {
    revenue_cents: Cents;
    expenses_cents: Cents;
    net_profit_cents: Cents;
    tax_set_aside_cents: Cents | null;
  } | null;
  monthly_profit: { month: string; net_profit_cents: Cents }[];
  next_tax_payment: { due_on: DateOnly; amount_cents: Cents } | null;
}

export interface Category {
  id: number;
  name: string;
  kind: 'income' | 'expense' | 'excluded';
  created_by: 'system' | 'user' | 'ai';
  is_reviewed: boolean;
  deductible_percentage: number;
  record_account_id?: number | null;
}

export interface CategoriesResponse {
  data: Category[];
}

export interface CategoryResponse { category: Category; }
export interface ProfileUpdateRequest { name: string; business_name: string; }
export interface MerchantRule {
  id: number;
  merchant: string;
  category_id: number;
  is_active: boolean;
  category: { id: number; name: string; is_active: boolean } | null;
}
export interface MerchantRuleResponse { rule: MerchantRule; }
export interface TaxPaymentsResponse { data: TaxPayment[]; }

export interface Account {
  id: number;
  parent_account_id: number | null;
  code: string;
  name: string;
  type: 'asset' | 'liability' | 'equity' | 'income' | 'expense';
  category_id: number | null;
  is_system: boolean;
  is_active: boolean;
  can_import: boolean;
  can_manage: boolean;
  origin: 'manual' | 'bank' | 'category' | 'starter';
}

export interface AccountResponse {
  account: Account;
}

export interface AccountsResponse {
  data: Account[];
}

export interface ChartOfAccountsResponse {
  period: DashboardResponse['period'];
  account_count: number;
  revenue_cents: Cents;
  expenses_cents: Cents;
  deductible_expenses_cents: Cents | null;
  groups: {
    type: Account['type'];
    total_cents: Cents;
    accounts: (Account & { balance_cents: Cents })[];
  }[];
}

export interface ImportBatch {
  id: number;
  account_id: number;
  original_filename: string;
  status: 'queued' | 'processing' | 'completed' | 'failed';
  total_rows: number;
  imported_rows: number;
  categorized_rows: number;
  pending_review_count: number;
  skipped_rows: number;
  row_issues: { line: number; description: string | null; reason: string }[];
  failure_message: string | null;
}

export interface ImportBatchResponse {
  batch: ImportBatch;
}

export type SuggestionState = 'assigned' | 'suggested' | 'queued' | 'running' | 'retrying' | 'delayed' | 'no_match' | 'unavailable' | 'manual' | 'unknown';

export interface PurchaseRule {
  id: number;
  kind: 'ai_category' | 'exact' | 'meals' | 'recurring';
  enabled: boolean;
  category: Pick<Category, 'id' | 'name'> | null;
  merchant: string | null;
  amount_cents: Cents | null;
  minimum_confidence: number | null;
  first_purchase_date: DateOnly | null;
}

export interface Transaction {
  auto_approval?: { rule_id: number; kind: PurchaseRule['kind'] };
  refund_of_transaction_id?: number;
  suggestion?: ReviewItem['suggestion'];
  suggestion_state?: SuggestionState;
  possible_overlap?: boolean;
  id: number;
  account_id: number;
  transacted_at: DateOnly;
  description: string;
  merchant: string | null;
  amount_cents: Cents;
  category_id: number | null;
  category: Pick<Category, 'id' | 'name'> | null;
  needs_attention: boolean;
  review_resolution: 'duplicate' | 'matched' | 'reconciliation' | 'zero_amount' | null;
  duplicate_of_transaction_id: number | null;
  status: 'pending' | 'approved';
}

export interface ReviewItem {
  refund_review?: { purchases: { id: number; date: DateOnly; description: string; category: string }[] };
  suggestion_state: SuggestionState;
  can_request_suggestion: boolean;
  can_change_source: boolean;
  approval_blocker: string | null;
  duplicate_match: (Pick<Transaction, 'id' | 'account_id' | 'merchant' | 'description' | 'status'> & { has_posting: boolean }) | null;
  possible_overlap: boolean;
  revision: string;
  transaction: Transaction;
  suggestion: {
    source: 'rule' | 'ai';
    origin: 'saved_merchant' | 'built_in' | 'ai' | null;
    id: number;
    category: Pick<Category, 'id' | 'name'> | null;
    confidence: number;
    confidence_band: 'low' | 'medium' | 'high';
    reason: string | null;
  } | null;
}

export interface ReviewQueueResponse extends Page<ReviewItem> {
  ai_suggestions_enabled: boolean;
  source_counts: { ai: number; rule: number; none: number };
  counts: { pending: number; reconciliation: number; excluded: number; low: number; medium: number; high: number };
  updated_at: Timestamp | null;
}

export interface ReviewActionResponse {
  transaction: Transaction;
}

export interface BulkReviewResponse {
  approved_transaction_ids: number[];
  skipped_transaction_ids: number[];
}

export interface TaxProfile {
  tax_year: number;
  filing_status: 'single';
  jurisdiction: 'US federal';
}

export interface TaxPayment {
  id: number;
  tax_year: number;
  paid_on: DateOnly;
  amount_cents: Cents;
}

export interface TaxEstimateResponse {
  is_placeholder: boolean;
  profile: TaxProfile;
  payments: TaxPayment[];
  estimate: {
    approved_transaction_count: number;
    net_business_profit_cents: Cents;
    deductible_expenses_cents: Cents;
    self_employment_tax_cents: Cents;
    self_employment_tax_deduction_cents: Cents;
    standard_deduction_cents: Cents;
    taxable_income_cents: Cents;
    federal_income_tax_cents: Cents;
    total_tax_cents: Cents;
    recorded_payments_cents: Cents;
    remaining_tax_cents: Cents;
    next_payment: DashboardResponse['next_tax_payment'];
  } | null;
}

export interface TaxPaymentResponse {
  payment: TaxPayment;
}

export interface AssistantMessage {
  provider: 'gemini' | 'demo' | null;
  id: number;
  role: 'user' | 'assistant';
  content: string;
  created_at: Timestamp;
  source: {
    from: DateOnly;
    to: DateOnly;
    approved_transaction_count: number;
  } | null;
}

export interface AssistantHistoryResponse extends Page<AssistantMessage> {
  provider: 'gemini' | 'demo';
  available: boolean;
}

export interface AssistantReplyResponse {
  messages: [AssistantMessage, AssistantMessage];
}

export interface PaidAccessResponse {
  state: 'locked' | 'active' | 'expired' | 'unavailable';
  paid_until: string | null;
  checked_at: string;
}

export interface BillingResponse {
  billing_configured: boolean;
  checkout_configured: boolean;
  payment_recorded: boolean;
  plans: Record<'monthly' | 'yearly', { name: string; amount_cents: Cents; currency: 'USD'; interval: 'month' | 'year' }>;
  subscriptions_available: boolean;
  invoices_available: boolean;
  subscription: {
    name: string;
    status: 'trial' | 'active' | 'past_due' | 'cancelled' | 'incomplete' | 'paused' | 'unpaid';
    amount_cents: Cents | null;
    currency: 'USD' | null;
    interval: 'month' | 'year' | null;
    next_charge_on: DateOnly | null;
    ends_on: DateOnly | null;
    payment_method: { brand: string; last_four: string } | null;
  } | null;
  invoices: Page<{
    id: string;
    issued_on: DateOnly;
    amount_cents: Cents;
    status: 'open' | 'paid' | 'void' | 'uncollectible';
    downloadable: boolean;
  }>;
}

export type BillingCheckoutResponse = { url: string } | { subscription_exists: true };

export interface BillingConfirmResponse {
  active: boolean;
}

export interface BillingPortalResponse {
  url: string;
}
