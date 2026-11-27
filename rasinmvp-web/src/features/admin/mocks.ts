import type { OverviewSupplement, SubscriptionsResponse } from './types';

export const overviewSupplementMock: OverviewSupplement = {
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

export const subscriptionsMock: SubscriptionsResponse = {
  total: 5,
  data: [
    { id: 'sub_1', user_id: 18, user_name: 'Priya Nair', email: 'priya@nairconsulting.io', plan: 'Rasin Plus', status: 'active', amount_cents: 1999, current_period_end: '2026-12-14' },
    { id: 'sub_2', user_id: 24, user_name: 'Daniel Ortiz', email: 'daniel@ortizmotion.com', plan: 'Rasin Plus', status: 'active', amount_cents: 1999, current_period_end: '2026-12-18' },
    { id: 'sub_3', user_id: 31, user_name: 'Maya Chen', email: 'maya@chenstudio.co', plan: 'Rasin Plus', status: 'past_due', amount_cents: 1999, current_period_end: '2026-12-22' },
    { id: 'sub_4', user_id: 39, user_name: 'Alex Rivera', email: 'alex@riverastudio.design', plan: 'Trial', status: 'trial', amount_cents: 0, current_period_end: '2026-12-02' },
    { id: 'sub_5', user_id: 46, user_name: 'Nina Patel', email: 'nina@patelcreative.com', plan: 'Rasin Plus', status: 'cancelled', amount_cents: 1999, current_period_end: '2026-11-10' },
  ],
};
