<?php

namespace Tests\Feature;

use App\Mail\DailyDigestMail;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\DailyDigestPreference;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class DailyDigestTest extends TestCase
{
    use RefreshDatabase;

    public function test_customers_can_manage_their_own_opt_in_without_sending_mail(): void
    {
        Mail::fake();
        config(['rasin.daily_digest.enabled' => false]);
        $customer = User::factory()->create();
        $other = User::factory()->create();

        $this->getJson('/api/notifications/daily-digest')->assertUnauthorized();
        $this->actingAs($customer)->getJson('/api/notifications/daily-digest')
            ->assertExactJson(['enabled' => false, 'timezone' => 'UTC', 'delivery_available' => false]);
        $this->patchJson('/api/notifications/daily-digest', ['enabled' => true, 'timezone' => 'Not/AZone'])
            ->assertUnprocessable()->assertJsonValidationErrors('timezone');

        $before = AuditLog::query()->count();
        $settings = ['enabled' => true, 'timezone' => 'America/Los_Angeles'];
        $this->patchJson('/api/notifications/daily-digest', $settings)
            ->assertExactJson($settings + ['delivery_available' => false]);
        $this->patchJson('/api/notifications/daily-digest', $settings)->assertOk();
        $this->assertSame($before + 1, AuditLog::query()->count());
        $this->actingAs($other)->getJson('/api/notifications/daily-digest')->assertJsonPath('enabled', false);
        Mail::assertNothingSent();
    }

    public function test_digest_counts_the_previous_local_day_and_sends_once_only_to_an_active_opted_in_customer(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-02 08:05:00', 'UTC'));
        Mail::fake();
        config(['rasin.daily_digest.enabled' => true, 'mail.default' => 'smtp']);

        $eligible = User::factory()->create();
        $suspended = User::factory()->create(['suspended_at' => now()]);
        $closed = User::factory()->create(['anonymized_at' => now()]);
        $admin = User::factory()->create(['is_admin' => true]);
        $unsubscribed = User::factory()->create();
        $optedOut = User::factory()->create();
        $idle = User::factory()->create();
        foreach ([$eligible, $suspended, $closed, $admin, $optedOut, $idle] as $user) {
            $this->optIn($user);
        }

        $ruleRow = $this->transaction($eligible, '2026-11-01 07:00:00');
        $pendingRow = $this->transaction($eligible, '2026-11-01 12:00:00');
        $aiRow = $this->transaction($eligible, '2026-11-02 07:59:59');
        $this->transaction($eligible, '2026-11-01 06:59:59');
        $this->transaction($eligible, '2026-11-02 08:00:00');
        foreach ([$suspended, $closed, $admin, $unsubscribed, $optedOut] as $user) {
            $this->transaction($user, '2026-11-01 07:00:00');
        }

        $this->actingAs($optedOut)->patchJson('/api/notifications/daily-digest', [
            'enabled' => false, 'timezone' => 'America/Los_Angeles',
        ])->assertOk()->assertJsonPath('enabled', false);

        $meals = Category::query()->create(['name' => 'Meals', 'kind' => 'expense']);
        $travel = Category::query()->create(['name' => 'Travel', 'kind' => 'expense']);
        $ruleRow->suggestions()->forceCreate([
            'user_id' => $eligible->id, 'source' => 'rule', 'confidence' => 100, 'status' => 'approved',
            'suggested_category_id' => $meals->id, 'approved_category_id' => $meals->id,
            'approved_at' => '2026-11-01 08:00:00', 'created_at' => '2026-11-01 07:00:00',
        ]);
        $aiRow->suggestions()->forceCreate([
            'user_id' => $eligible->id, 'source' => 'ai', 'confidence' => 85, 'status' => 'approved',
            'suggested_category_id' => $meals->id, 'approved_category_id' => $travel->id,
            'approved_at' => '2026-11-02 07:59:59', 'created_at' => '2026-11-02 07:59:59',
        ]);
        $pendingRow->suggestions()->forceCreate([
            'user_id' => $eligible->id, 'source' => 'ai', 'confidence' => 82, 'status' => 'pending',
            'suggested_category_id' => $meals->id, 'created_at' => '2026-11-01 12:00:00',
        ]);

        $this->artisan('rasin:digest')->assertSuccessful();
        $this->artisan('rasin:digest')->assertSuccessful();

        Mail::assertSentCount(1);
        Mail::assertSent(DailyDigestMail::class, function (DailyDigestMail $message) use ($eligible) {
            $message->assertHasTo($eligible->email);
            $message->assertSeeInText('Transactions added: 3');
            $message->assertSeeInText('Category suggestions created: 3 (AI: 2, rules: 1)');
            $message->assertSeeInText('Approved with the suggested category: 1');
            $message->assertSeeInText('Approved with a different category: 1');
            $message->assertDontSeeInText('Private merchant');
            $message->assertDontSeeInText('98765');

            return $message->day === '2026-11-01';
        });
        $this->assertDatabaseHas('daily_digest_deliveries', [
            'user_id' => $eligible->id, 'digest_on' => '2026-11-01', 'status' => 'sent',
        ]);
        $this->assertDatabaseHas('daily_digest_deliveries', [
            'user_id' => $idle->id, 'digest_on' => '2026-11-01', 'status' => 'skipped',
        ]);
        $this->assertDatabaseMissing('daily_digest_deliveries', ['user_id' => $optedOut->id]);
    }

    public function test_an_ambiguous_send_failure_is_recorded_without_an_automatic_retry(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-02 08:05:00', 'UTC'));
        config(['rasin.daily_digest.enabled' => true, 'mail.default' => 'smtp']);
        $customer = User::factory()->create();
        $this->optIn($customer);
        $this->transaction($customer, '2026-11-01 07:00:00');
        Mail::shouldReceive('to')->once()->with($customer->email)->andThrow(new RuntimeException('Fixture SMTP failure'));

        $this->artisan('rasin:digest')->assertExitCode(1);
        $this->artisan('rasin:digest')->assertSuccessful();
        $this->assertDatabaseHas('daily_digest_deliveries', [
            'user_id' => $customer->id, 'digest_on' => '2026-11-01', 'status' => 'failed',
        ]);
    }

    public function test_delivery_gate_skips_non_smtp_mailers_and_the_wrong_local_hours(): void
    {
        Mail::fake();
        $customer = User::factory()->create();
        $this->optIn($customer);
        $this->transaction($customer, '2026-11-01 07:00:00');

        $this->travelTo(CarbonImmutable::parse('2026-11-02 08:05:00', 'UTC'));
        config(['rasin.daily_digest.enabled' => true, 'mail.default' => 'log']);
        $this->artisan('rasin:digest')->assertSuccessful();
        $this->travelTo(CarbonImmutable::parse('2026-11-02 11:00:00', 'UTC'));
        config(['mail.default' => 'smtp']);
        $this->artisan('rasin:digest')->assertSuccessful();

        Mail::assertNothingSent();
        $this->assertDatabaseCount('daily_digest_deliveries', 0);
    }

    private function optIn(User $user): void
    {
        DailyDigestPreference::query()->create([
            'user_id' => $user->id,
            'enabled' => true,
            'timezone' => 'America/Los_Angeles',
            'enabled_since' => '2026-11-01 06:00:00',
        ]);
    }

    private function transaction(User $user, string $createdAt): Transaction
    {
        $account = $user->accounts()->firstOrCreate(
            ['code' => '1000'],
            ['name' => 'Checking', 'type' => 'asset'],
        );

        return $user->transactions()->forceCreate([
            'account_id' => $account->id,
            'description' => 'Private merchant',
            'transacted_at' => '2026-10-30',
            'amount_cents' => -98765,
            'fingerprint' => hash('sha256', $createdAt),
            'created_at' => $createdAt,
        ]);
    }
}
