<?php

use App\Http\Controllers\Admin\AdminAiAccuracyController;
use App\Http\Controllers\Admin\AdminAuditLogController;
use App\Http\Controllers\Admin\AdminOverviewController;
use App\Http\Controllers\Admin\AdminOverviewMetricsController;
use App\Http\Controllers\Admin\AdminSubscriptionsController;
use App\Http\Controllers\Admin\AdminSupportReportController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\BillingCheckoutController;
use App\Http\Controllers\Api\BillingController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ChartOfAccountsController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DailyDigestController;
use App\Http\Controllers\Api\ImportController;
use App\Http\Controllers\Api\PaidAccessController;
use App\Http\Controllers\Api\PlaidConnectionController;
use App\Http\Controllers\Api\PlaidWebhookController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ReviewQueueController;
use App\Http\Controllers\Api\RuleController;
use App\Http\Controllers\Api\PurchaseRuleController;
use App\Http\Controllers\Api\SmsSecurityController;
use App\Http\Controllers\Api\StripeWebhookController;
use App\Http\Controllers\Api\SupportReportController;
use App\Http\Controllers\Api\TaxController;
use App\Http\Controllers\Api\TaxPaymentController;
use App\Http\Controllers\Api\TransactionController;
use App\Http\Middleware\EnsureCustomer;
use App\Http\Middleware\RequirePaidBookkeeping;
use App\Models\User;
use App\Http\Controllers\Auth\AccountEmailVerificationController;
use App\Services\Auth\AccountEmailDelivery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request, AccountEmailDelivery $delivery) {
    $adminId = $request->hasSession() ? $request->session()->get('admin_impersonator_id') : null;
    if ($adminId !== null) {
        $admin = User::query()->find($adminId);
        abort_unless($admin?->is_admin, 403, 'Customer impersonation is paused.');

        return response()->json([
            'user' => ['id' => 0, 'name' => 'Customer preview', 'business_name' => '', 'email' => '', 'is_admin' => false],
            'impersonating' => [
                'admin' => ['id' => $admin->getKey(), 'name' => $admin->name],
                'read_only' => true,
            ],
        ]);
    }

    $user = $request->user();

    return response()->json([
        'user' => $user->only(['id', 'name', 'business_name', 'email', 'is_admin']) + [
            'email_verified' => $user->hasVerifiedEmail(),
            'email_verification_available' => ! $user->is_admin && $delivery->available(),
        ],
        'impersonating' => null,
    ]);
})->middleware('auth:sanctum')->name('session.user');

Route::post('/bank-connections/plaid/webhook', PlaidWebhookController::class);

Route::middleware(['auth:sanctum', EnsureCustomer::class])->group(function (): void {
    Route::middleware(RequirePaidBookkeeping::class)->group(function (): void {
        Route::post('/bank-connections/plaid/link-token', [PlaidConnectionController::class, 'linkToken']);
        Route::post('/bank-connections/plaid', [PlaidConnectionController::class, 'store']);
        Route::post('/bank-connections/{connection}/repair', [PlaidConnectionController::class, 'linkToken'])->whereNumber('connection');
        Route::post('/bank-connections/{connection}/sync', [PlaidConnectionController::class, 'sync'])->whereNumber('connection');
        Route::post('/accounts', [AccountController::class, 'store']);
        Route::patch('/accounts/{account}', [AccountController::class, 'update'])->whereNumber('account');
        Route::patch('/accounts/{account}/parent', [AccountController::class, 'move'])->whereNumber('account');
        Route::post('/imports', [ImportController::class, 'store']);
        Route::post('/review-queue/approve-bulk', [ReviewQueueController::class, 'bulkApprove']);
        Route::patch('/review-queue/categories', [ReviewQueueController::class, 'categorizePurchases']);
        Route::patch('/review-queue/reconciliation', [ReviewQueueController::class, 'reconcileMany']);
        Route::patch('/review-queue/{transaction}/resolution', [ReviewQueueController::class, 'resolve'])->whereNumber('transaction');
        Route::patch('/review-queue/{transaction}/category', [ReviewQueueController::class, 'changeCategory'])->whereNumber('transaction');
        Route::post('/review-queue/{transaction}/approve', [ReviewQueueController::class, 'approve'])->whereNumber('transaction');
        Route::post('/review-queue/{transaction}/reject', [ReviewQueueController::class, 'reject'])->whereNumber('transaction');
        Route::post('/categories', [CategoryController::class, 'store']);
        Route::patch('/categories/{category}', [CategoryController::class, 'update'])->whereNumber('category');
        Route::post('/review-queue/{transaction}/suggest', [ReviewQueueController::class, 'suggest'])
            ->whereNumber('transaction')->middleware('throttle:10,1');
        Route::post('/rules', [RuleController::class, 'store']);
        Route::patch('/rules/{rule}', [RuleController::class, 'update'])->whereNumber('rule');
        Route::post('/purchase-rules', [PurchaseRuleController::class, 'store']);
        Route::patch('/purchase-rules/{rule}', [PurchaseRuleController::class, 'update'])->whereNumber('rule');
        Route::post('/tax-payments', [TaxPaymentController::class, 'store']);
        Route::post('/assistant/messages', [ChatController::class, 'store'])->middleware('throttle:20,1');
    });

    Route::get('/paid-access', PaidAccessController::class);
    Route::get('/bank-connections', [PlaidConnectionController::class, 'index']);
    Route::post('/bank-connections/{connection}/disconnect', [PlaidConnectionController::class, 'disconnect'])->whereNumber('connection');
    Route::get('/accounts', [AccountController::class, 'index']);
    Route::get('/imports/{batch}', [ImportController::class, 'show'])->whereNumber('batch');
    Route::get('/review-queue', [ReviewQueueController::class, 'index']);
    Route::get('/transactions', [TransactionController::class, 'index']);
    Route::get('/categories', [CategoryController::class, 'index']);
    Route::get('/book-status', [AccountController::class, 'status']);
    Route::get('/dashboard', DashboardController::class);
    Route::get('/tax-estimate', TaxController::class);
    Route::get('/rules', [RuleController::class, 'index']);
    Route::get('/purchase-rules', [PurchaseRuleController::class, 'index']);
    Route::get('/tax-payments', [TaxPaymentController::class, 'index']);
    Route::get('/chart-of-accounts', ChartOfAccountsController::class);
    Route::get('/assistant/messages', [ChatController::class, 'index']);
    Route::patch('/profile', [ProfileController::class, 'update']);
    Route::post('/profile/email-verification', [AccountEmailVerificationController::class, 'send'])
        ->middleware('throttle:6,1,email-verification-send');
    Route::get('/notifications/daily-digest', [DailyDigestController::class, 'show']);
    Route::patch('/notifications/daily-digest', [DailyDigestController::class, 'update']);
    Route::get('/security/sms', [SmsSecurityController::class, 'show']);
    Route::post('/security/sms/start', [SmsSecurityController::class, 'start'])->middleware('throttle:6,1');
    Route::post('/security/sms/confirm', [SmsSecurityController::class, 'confirm']);
    Route::post('/support-reports', [SupportReportController::class, 'store'])->middleware('throttle:6,1,support-reports');

    // Billing
    Route::get('/billing', BillingController::class);
    Route::post('/billing/checkout', BillingCheckoutController::class);
    Route::post('/billing/checkout/confirm', [BillingCheckoutController::class, 'confirm'])->middleware('throttle:10,1');
    Route::post('/billing/portal', [BillingController::class, 'portal']);
    Route::get('/billing/invoices/{invoice}/receipt', [BillingController::class, 'receipt'])->where('invoice', 'in_[A-Za-z0-9_]+');
});

// Stripe webhook (no auth session)
Route::post('/billing/webhook/stripe', StripeWebhookController::class);

Route::prefix('admin')->middleware(['auth:sanctum', 'ensure.admin'])->group(function (): void {
    Route::get('/overview', AdminOverviewController::class);
    Route::get('/overview-metrics', AdminOverviewMetricsController::class);
    Route::get('/subscriptions', AdminSubscriptionsController::class);
    Route::get('/users', [AdminUserController::class, 'index']);
    Route::get('/users/{user}', [AdminUserController::class, 'show']);
    Route::post('/users/{user}/suspend', [AdminUserController::class, 'suspend']);
    Route::post('/users/{user}/unsuspend', [AdminUserController::class, 'unsuspend']);
    Route::get('/audit-log', [AdminAuditLogController::class, 'index']);
    Route::get('/ai-accuracy', AdminAiAccuracyController::class);
    Route::get('/support-reports', [AdminSupportReportController::class, 'index']);
    Route::get('/support-reports/{supportReport}', [AdminSupportReportController::class, 'show'])->whereNumber('supportReport');
    Route::patch('/support-reports/{supportReport}', [AdminSupportReportController::class, 'update'])->whereNumber('supportReport');
    Route::post('/impersonate/{user}', [ImpersonationController::class, 'start']);
    Route::delete('/impersonate', [ImpersonationController::class, 'stop']);
});
