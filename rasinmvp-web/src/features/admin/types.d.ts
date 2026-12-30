/** API contract for the existing Laravel admin endpoints and admin UI supplements. */
export interface AdminUser {
  id: number;
  name: string;
  business_name: string | null;
  email: string;
  stripe_id?: string | null;
  payment_type?: string | null;
  payment_last_four?: string | null;
  suspended_at?: string | null;
  status: 'active' | 'suspended' | 'closed';
  last_active_at?: string | null;
  created_at: string;
  updated_at?: string;
  transactions_count?: number;
  accounts_count?: number;
}

/** Logged-in user from GET /api/user — includes is_admin (customers never have it). */
export interface AuthUser {
  id: number;
  name: string;
  business_name: string | null;
  email: string;
  is_admin: boolean;
}

export interface ImportBatch {
  id: number;
  user_id: number;
  original_filename: string | null;
  status: string;
  errors: unknown;
  created_at: string;
}

export interface AdminOverviewResponse {
  users: number;
  paying_users: number;
  suspended_users: number;
  transactions: number;
  suggestions_pending: number;
  audit_events: number;
  latest_signups: Pick<AdminUser, 'id' | 'name' | 'business_name' | 'email' | 'created_at'>[];
  recent_import_errors: ImportBatch[];
}

export interface Paginated<T> {
  current_page: number;
  data: T[];
  first_page_url: string | null;
  from: number | null;
  last_page: number;
  last_page_url: string | null;
  links: { url: string | null; label: string; active: boolean }[];
  next_page_url: string | null;
  path: string;
  per_page: number;
  prev_page_url: string | null;
  to: number | null;
  total: number;
}

export interface Account { id: number; name: string; type: string; [key: string]: unknown }
export interface Transaction { id: number; transacted_at: string; description: string; amount_cents: number; [key: string]: unknown }
export interface Suggestion { id: number; status: string; confidence: number; ai_model: string | null; created_at: string; [key: string]: unknown }
export interface JournalEntry { id: number; posted_at: string; description?: string; lines: unknown[]; [key: string]: unknown }
export interface TaxPayment { id: number; paid_on: string; amount_cents: number; [key: string]: unknown }
export interface ChatMessage { id: number; created_at: string; role: string; content: string; [key: string]: unknown }
export interface AuditEvent {
  id: number;
  user_id: number | null;
  user: { id: number; name: string; email: string; status: 'active' | 'suspended' | 'closed' } | null;
  actor: 'user' | 'ai' | 'system' | 'admin';
  actor_id: number | null;
  acting_as_admin_id: number | null;
  action: string;
  subject_type: string | null;
  subject_id: number | null;
  before_values: Record<string, unknown> | null;
  after_values: Record<string, unknown> | null;
  ip: string | null;
  created_at: string;
  [key: string]: unknown;
}

export interface AdminUserDetailResponse {
  user: AdminUser;
  accounts: Account[];
  transactions: Paginated<Transaction>;
  suggestions: Suggestion[];
  journal_entries: JournalEntry[];
  tax_payments: TaxPayment[];
  chat_messages: ChatMessage[];
  audit_log: AuditEvent[];
}

export interface AuditLogResponse extends Paginated<AuditEvent> {}
export type SupportReportStatus = 'new' | 'resolved';
export interface SupportReportSummary {
  id: number;
  description: string;
  attempted_action: string | null;
  reply_email: string;
  page: string;
  page_title: string;
  created_at: string;
  status: SupportReportStatus;
}

export interface SupportReport extends SupportReportSummary {
  reporter: Pick<AdminUser, 'id' | 'name'> | null;
  context: {
    browser: string;
    width: number;
    height: number;
    version: string;
    captured_at: string;
    recent_error?: { action: string; status: number | null; request_id?: string };
  };
}

export interface SupportReportsResponse {
  data: SupportReportSummary[];
  meta: Pick<Paginated<SupportReportSummary>, 'current_page' | 'last_page' | 'total'>;
}

export interface AccuracySummary {
  approved: number;
  approved_without_category_change: number;
  accuracy_percentage: number;
}
export interface AiAccuracyResponse {
  overall: AccuracySummary;
  by_source?: Record<string, AccuracySummary>;
  by_ai_model: Record<string, AccuracySummary>;
  by_confidence_bucket: Record<'0-49' | '50-69' | '70-89' | '90-100', AccuracySummary>;
}
export interface Impersonation {
  admin: { id: number; name: string };
  read_only: true;
}
export interface AuthUserResponse {
  user: AuthUser;
  impersonating: Impersonation | null;
}
export interface MutationUserResponse { user: AdminUser }
export interface ImpersonationStopResponse { user: AuthUserResponse['user'] }

/** Fields requested by the dashboard but not currently returned by the API. */
export interface OverviewSupplement {
  mrr_cents: number;
  signups_this_week: number;
  ai_accuracy_percentage: number;
  accuracy_approved: number;
  accuracy_total: number;
  trends: {
    users: { label: string; values: number[] };
    paying_users: { label: string; values: number[] };
    mrr: { label: string; values: number[] };
    signups: { label: string; values: number[] };
  };
}
export interface SubscriptionSummary {
  id: string;
  user_id: number;
  user_name: string;
  email: string;
  plan: string;
  status: 'trial' | 'active' | 'past_due' | 'cancelled' | 'incomplete' | 'paused' | 'unpaid';
  amount_cents: number | null;
  current_period_end: string | null;
  [key: string]: unknown;
}
export interface SubscriptionPaymentsReport {
  month: string;
  mode: 'sandbox' | 'live';
  currency: 'USD';
  payments_received_cents: number;
  active_monthly: number;
  active_yearly: number;
}

export interface SubscriptionsResponse {
  data: SubscriptionSummary[];
  total: number;
  current_page?: number;
  last_page?: number;
  report?: SubscriptionPaymentsReport | null;
}
