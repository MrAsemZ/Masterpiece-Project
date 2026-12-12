<?php

namespace App\Providers;

use App\Models\Account;
use App\Models\Category;
use App\Models\ChatMessage;
use App\Models\ImportBatch;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Rule;
use App\Models\Suggestion;
use App\Models\TaxPayment;
use App\Models\Transaction;
use App\Models\User;
use App\Observers\AuditObserver;
use App\Services\AuditLogger;
use App\Services\Accounting\ApprovalPosting;
use App\Services\Accounting\LedgerApprovalPosting;
use App\Services\Assistant\AssistantResponder;
use App\Services\Assistant\GeminiAssistantResponder;
use App\Services\Assistant\PlaceholderAssistantResponder;
use App\Services\Billing\StripeService;
use App\Services\Categorization\Categorizer;
use App\Services\Categorization\KeywordCategorizer;
use App\Services\Gemini\GeminiClient;
use App\Services\Tax\PlaceholderTaxEstimator;
use App\Services\Tax\TaxEstimator;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\PasswordResetLinkSent;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(ApprovalPosting::class, LedgerApprovalPosting::class);
        $this->app->bind(TaxEstimator::class, PlaceholderTaxEstimator::class);
        $this->app->bind(AssistantResponder::class, fn ($app) =>
            config('rasin.assistant') === 'gemini' && $app->make(GeminiClient::class)->configured()
                ? $app->make(GeminiAssistantResponder::class)
                : $app->make(PlaceholderAssistantResponder::class));
        $this->app->bind(Categorizer::class, fn ($app) => match (config('rasin.categorizer')) {
            'rule', 'gemini' => $app->make(KeywordCategorizer::class),
            default => throw new \LogicException('The requested categorizer is unavailable.'),
        });
        $this->app->singleton(StripeService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach ([
            User::class,
            Account::class,
            Category::class,
            ImportBatch::class,
            Transaction::class,
            Suggestion::class,
            Rule::class,
            JournalEntry::class,
            JournalLine::class,
            TaxPayment::class,
            ChatMessage::class,
        ] as $model) {
            $model::observe(AuditObserver::class);
        }

        Event::listen(Registered::class, function (Registered $event): void {
            app(AuditLogger::class)->log(
                'auth.registered', $event->user, [], [], (int) $event->user->getKey(), 'user', (int) $event->user->getKey()
            );
        });

        Event::listen(Login::class, function (Login $event): void {
            if (AuditLogger::isAutomaticAuditSuppressed($event->user)) {
                return;
            }

            app(AuditLogger::class)->log(
                'auth.login', $event->user, [], [], (int) $event->user->getAuthIdentifier(), 'user', (int) $event->user->getAuthIdentifier()
            );
        });

        Event::listen(Failed::class, function (Failed $event): void {
            $email = $event->credentials['email'] ?? $event->credentials['username'] ?? null;

            app(AuditLogger::class)->log(
                'auth.login_failed',
                userId: $event->user?->getAuthIdentifier(),
                actor: 'system',
                afterValues: array_filter(['email' => $email], fn ($value) => $value !== null),
            );
        });

        Event::listen(Logout::class, function (Logout $event): void {
            app(AuditLogger::class)->log(
                'auth.logout', $event->user, [], [], (int) $event->user->getAuthIdentifier(), 'user', (int) $event->user->getAuthIdentifier()
            );
        });

        Event::listen(PasswordReset::class, function (PasswordReset $event): void {
            app(AuditLogger::class)->log(
                'auth.password_reset', $event->user, [], [], (int) $event->user->getAuthIdentifier(), 'user', (int) $event->user->getAuthIdentifier()
            );
        });

        Event::listen(PasswordResetLinkSent::class, function (PasswordResetLinkSent $event): void {
            app(AuditLogger::class)->log(
                'auth.password_reset_requested',
                userId: $event->user->getAuthIdentifier(),
                actor: 'user',
                actorId: (int) $event->user->getAuthIdentifier(),
            );
        });
    }
}
