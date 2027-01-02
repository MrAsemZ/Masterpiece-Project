<?php

namespace Tests\Feature;

use App\Jobs\SyncPlaidConnection;
use App\Models\AuditLog;
use App\Models\PlaidConnection;
use App\Models\User;
use App\Services\Banking\PlaidSync;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\WithPaidBookkeeping;
use Tests\TestCase;

class PlaidSandboxTest extends TestCase
{
    use RefreshDatabase, WithPaidBookkeeping;

    protected function setUp(): void
    {
        parent::setUp();
        config(['rasin.plaid.client_id' => 'fixture-client', 'rasin.plaid.secret' => 'fixture-secret']);
        Http::preventStrayRequests();
    }

    public function test_link_and_sync_requests_are_scoped_and_access_tokens_stay_private(): void
    {
        Queue::fake();
        Http::fake([
            'sandbox.plaid.com/link/token/create' => Http::response(['link_token' => 'fixture-link', 'expiration' => '2026-12-04T01:00:00Z']),
            'sandbox.plaid.com/item/public_token/exchange' => Http::response(['item_id' => 'fixture-item', 'access_token' => 'fixture-access']),
        ]);
        $customer = User::factory()->create();
        $other = User::factory()->create();
        $admin = User::factory()->create(['is_admin' => true]);

        $this->postJson('/api/bank-connections/plaid/link-token')->assertUnauthorized();
        $this->actingAs($admin)->postJson('/api/bank-connections/plaid/link-token')->assertForbidden();
        $this->actingAs($customer)->postJson('/api/bank-connections/plaid/link-token')->assertOk()->assertJsonPath('link_token', 'fixture-link');
        $auditCount = AuditLog::count();
        $id = $this->postJson('/api/bank-connections/plaid', ['public_token' => 'fixture-public'])
            ->assertCreated()->assertJsonMissingPath('connection.access_token')->json('connection.id');
        $connection = PlaidConnection::findOrFail($id);
        $this->assertNotSame('fixture-access', $connection->getRawOriginal('access_token'));
        $this->assertArrayNotHasKey('access_token', $connection->toArray());
        $this->assertSame($auditCount + 1, AuditLog::count());
        $this->assertSame(['status' => 'pending'], AuditLog::latest('id')->first()->after_values);
        $this->getJson('/api/bank-connections')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->actingAs($other)->getJson('/api/bank-connections')->assertExactJson(['data' => []]);
        $this->postJson("/api/bank-connections/{$id}/sync")->assertNotFound();
        Queue::assertPushed(SyncPlaidConnection::class, 1);
    }

    public function test_sync_restarts_from_original_cursor_and_never_rewrites_approved_values(): void
    {
        $this->seed(CategorySeeder::class);
        $customer = User::factory()->create();
        $connection = $this->connection($customer, 'start');
        $account = ['account_id' => 'bank-account', 'name' => 'Checking', 'type' => 'depository'];
        $coffee = [
            'account_id' => 'bank-account', 'transaction_id' => 'posted-coffee', 'name' => 'Starbucks',
            'merchant_name' => 'Starbucks', 'iso_currency_code' => 'USD', 'amount' => 5.25, 'date' => '2026-11-30', 'pending' => false,
        ];
        $pending = array_replace($coffee, ['transaction_id' => 'bank-pending', 'pending' => true]);
        $second = array_replace($coffee, ['transaction_id' => 'posted-second']);

        Http::fake(['sandbox.plaid.com/transactions/sync' => Http::sequence()
            ->push(['accounts' => [$account], 'added' => [$coffee], 'next_cursor' => 'discard', 'has_more' => true])
            ->push(['error_code' => 'TRANSACTIONS_SYNC_MUTATION_DURING_PAGINATION'], 400)
            ->push(['accounts' => [$account], 'added' => [$coffee, $pending], 'next_cursor' => 'page-two', 'has_more' => true])
            ->push(['added' => [$second], 'next_cursor' => 'committed', 'has_more' => false])
            ->push(['added' => [$coffee, $second], 'next_cursor' => 'replay', 'has_more' => false])
            ->push([
                'modified' => [array_replace($coffee, ['amount' => 10.25])],
                'removed' => [['transaction_id' => 'posted-second']],
                'next_cursor' => 'updated', 'has_more' => false,
            ])]);

        $sync = app(PlaidSync::class);
        $sync->run($connection->id);
        $cursors = Http::recorded()->map(fn ($pair) => $pair[0]['cursor'])->all();
        $this->assertSame(['start', 'discard', 'start', 'page-two'], $cursors);
        $this->assertSame('committed', $connection->fresh()->cursor);
        $this->assertSame(2, $customer->transactions()->count());
        $this->assertSame(1, $customer->accounts()->count());
        $this->assertFalse($customer->accounts()->first()->canImport());

        $this->actingAs($customer)->getJson('/api/review-queue')->assertOk()
            ->assertJsonPath('counts.pending', 2)->assertJsonPath('data.0.suggestion.category.name', 'Meals');
        $auditCount = AuditLog::count();
        $sync->run($connection->id);
        $this->assertSame($auditCount, AuditLog::count());

        $transaction = $customer->transactions()->where('plaid_transaction_id', 'posted-coffee')->firstOrFail();
        $meals = $transaction->pendingSuggestion->suggestedCategory;
        $customer->accounts()->create([
            'category_id' => $meals->id, 'code' => $meals->account_code,
            'type' => 'expense', 'name' => $meals->name, 'is_system' => true,
        ]);
        $this->postJson("/api/review-queue/{$transaction->id}/approve", [
            'revision' => $this->revision($transaction),
            'category_id' => $transaction->pendingSuggestion->suggested_category_id,
        ])->assertOk();
        $entry = $transaction->journalEntries()->sole();
        $this->assertSame(525, $entry->lines()->where('account_id', $transaction->account_id)->sole()->credit_cents);
        $sync->run($connection->id);
        $this->assertSame(-525, $transaction->fresh()->amount_cents);
        $this->assertSame('approved', $transaction->fresh()->status);
        $this->assertSame('needs_attention', $transaction->fresh()->bank_feed_state);
        $this->assertSame($entry->id, $transaction->journalEntries()->sole()->id);
        $this->assertSame(525, $entry->lines()->where('account_id', $transaction->account_id)->sole()->credit_cents);
        $this->travelTo(now()->setDate(2026, 12, 11));
        $this->getJson('/api/dashboard?year=2026')->assertConflict();
        $this->getJson('/api/chart-of-accounts?year=2026')->assertConflict();
        $this->getJson('/api/bank-connections')->assertJsonPath('data.0.needs_attention_count', 1);
        $this->getJson('/api/review-queue')->assertJsonPath('counts.pending', 0);
        $this->getJson('/api/transactions')->assertJsonPath('total', 1);
        $this->getJson('/api/transactions?bank_attention='.$connection->id)->assertJsonPath('data.0.needs_attention', true);
        $removed = $customer->transactions()->where('plaid_transaction_id', 'posted-second')->firstOrFail();
        $this->postJson("/api/review-queue/{$removed->id}/approve", [
            'revision' => $this->revision($removed),
            'category_id' => $transaction->fresh()->category_id,
        ])->assertConflict();
    }

    public function test_bank_activity_includes_all_linked_accounts_and_keeps_connection_details_private(): void
    {
        $customer = User::factory()->create();
        $other = User::factory()->create();
        $connection = $this->connection($customer);
        $secondConnection = $this->connection($customer, itemId: 'fixture-second-item');
        $foreignConnection = $this->connection($other, itemId: 'fixture-foreign-item');
        $accounts = [
            ['account_id' => 'bank-checking', 'name' => 'Studio Checking', 'type' => 'depository'],
            ['account_id' => 'bank-card', 'name' => 'Studio Card', 'type' => 'credit'],
        ];
        $purchase = [
            'account_id' => 'bank-checking', 'transaction_id' => 'checking-purchase', 'name' => 'Office supplies',
            'iso_currency_code' => 'USD', 'amount' => 5.25, 'date' => '2026-11-30', 'pending' => false,
        ];
        Http::fake(['sandbox.plaid.com/transactions/sync' => Http::sequence()
            ->push(['accounts' => $accounts, 'added' => [
                $purchase, array_replace($purchase, ['account_id' => 'bank-card', 'transaction_id' => 'card-purchase']),
            ], 'next_cursor' => 'current', 'has_more' => false])
            ->push(['accounts' => [$accounts[0]], 'added' => [
                array_replace($purchase, ['transaction_id' => 'other-connection-purchase']),
            ], 'next_cursor' => 'second', 'has_more' => false])]);

        $sync = app(PlaidSync::class);
        $sync->run($connection->id);
        $sync->run($secondConnection->id);
        $auditCount = AuditLog::count();

        $this->actingAs($customer)->getJson('/api/bank-connections')->assertOk()
            ->assertJsonPath('data.0.account_names', ['Studio Checking', 'Studio Card'])
            ->assertJsonMissingPath('data.0.access_token')->assertJsonMissingPath('data.0.item_id');
        $path = '/api/transactions?bank_connection_id=';
        $this->getJson($path.$connection->id)->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('total', 2);
        $this->getJson($path.$secondConnection->id)->assertOk()->assertJsonPath('total', 1);
        $this->getJson($path.$connection->id.'&status=pending&per_page=1')->assertOk()
            ->assertJsonPath('total', 2)->assertJsonCount(1, 'data');
        $this->getJson('/api/transactions?bank_attention='.$connection->id)->assertOk()->assertJsonPath('total', 0);
        $this->getJson($path.$foreignConnection->id)->assertNotFound();
        $this->actingAs($other)->getJson($path.$connection->id)->assertNotFound();
        $this->assertSame($auditCount, AuditLog::count());
    }

    public function test_repair_keeps_the_same_item_and_disconnect_prevents_late_jobs(): void
    {
        $user = User::factory()->create();
        $connection = PlaidConnection::create([
            'user_id' => $user->id, 'item_id' => fake()->uuid(), 'access_token' => fake()->uuid(),
            'status' => 'reconnect_required',
        ]);
        Http::fake([
            'sandbox.plaid.com/link/token/create' => Http::response(['link_token' => fake()->uuid(), 'expiration' => now()->addMinutes(10)->toISOString()]),
            'sandbox.plaid.com/item/remove' => Http::response(['request_id' => fake()->uuid()]),
        ]);
        $path = '/api/bank-connections/'.$connection->id;
        $this->actingAs(User::factory()->create())->postJson($path.'/repair')->assertNotFound();
        $this->postJson($path.'/disconnect')->assertNotFound();
        Http::assertNothingSent();
        $this->actingAs($user)->postJson($path.'/repair')->assertOk()->assertJsonMissingPath('access_token');
        Http::assertSent(fn ($request) => $request['access_token'] === $connection->access_token && ! isset($request['products']));
        $this->postJson($path.'/disconnect')->assertOk()->assertJsonPath('connection.status', 'disconnected');
        $this->postJson($path.'/disconnect')->assertOk();
        $this->postJson($path.'/sync')->assertConflict();
        $this->assertSame('', $connection->fresh()->access_token);
        app(PlaidSync::class)->run($connection->id);
        Http::assertSentCount(2);
        $this->assertSame(1, AuditLog::where('action', 'bank.disconnected')->count());
        $this->assertDatabaseCount('plaid_connections', 1);
    }

    public function test_webhook_requires_a_current_signature_over_the_exact_body(): void
    {
        Queue::fake();
        $this->freezeSecond();
        $connection = $this->connection(User::factory()->create());
        $options = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'];
        $bundledConfig = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        if (is_file($bundledConfig)) {
            $options['config'] = $bundledConfig;
        }
        $key = openssl_pkey_new($options);
        $this->assertNotFalse($key);
        $point = openssl_pkey_get_details($key)['ec'];
        Http::fake(['sandbox.plaid.com/webhook_verification_key/get' => Http::response(['key' => [
            'kid' => 'fixture-key', 'alg' => 'ES256', 'kty' => 'EC', 'crv' => 'P-256',
            'x' => $this->base64(str_pad($point['x'], 32, "\0", STR_PAD_LEFT)),
            'y' => $this->base64(str_pad($point['y'], 32, "\0", STR_PAD_LEFT)), 'expired_at' => null,
        ]])]);
        $body = json_encode([
            'webhook_type' => 'TRANSACTIONS', 'webhook_code' => 'SYNC_UPDATES_AVAILABLE', 'item_id' => $connection->item_id,
        ]);
        $jwt = $this->jwt($key, $body, now()->timestamp);
        $this->webhook($body.' ', $jwt)->assertUnauthorized();
        $this->webhook($body, $this->jwt($key, $body, now()->subMinutes(6)->timestamp))->assertUnauthorized();
        $pieces = explode('.', $jwt);
        $pieces[2] = $this->base64(str_repeat("\0", 64));
        $this->webhook($body, implode('.', $pieces))->assertUnauthorized();
        $unrelatedBody = '{"webhook_type":"TRANSACTIONS","webhook_code":"SYNC_UPDATES_AVAILABLE"}';
        $this->webhook($unrelatedBody, $this->jwt($key, $unrelatedBody, now()->timestamp), '?item_id=fixture-item')->assertNoContent();
        Queue::assertNothingPushed();
        $this->webhook($body, $jwt)->assertNoContent();
        Queue::assertPushed(SyncPlaidConnection::class, 1);
    }

    private function connection(User $customer, ?string $cursor = null, string $itemId = 'fixture-item'): PlaidConnection
    {
        return PlaidConnection::create([
            'user_id' => $customer->id, 'item_id' => $itemId, 'access_token' => 'fixture-access', 'cursor' => $cursor,
        ]);
    }

    private function webhook(string $body, string $jwt, string $query = '')
    {
        return $this->call('POST', '/api/bank-connections/plaid/webhook'.$query, [], [], [], [
            'HTTP_PLAID_VERIFICATION' => $jwt, 'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json',
        ], $body);
    }

    private function jwt(\OpenSSLAsymmetricKey $key, string $body, int $time): string
    {
        $header = $this->base64(json_encode(['alg' => 'ES256', 'kid' => 'fixture-key']));
        $claims = $this->base64(json_encode(['iat' => $time, 'request_body_sha256' => hash('sha256', $body)]));
        $this->assertTrue(openssl_sign("$header.$claims", $der, $key, OPENSSL_ALGO_SHA256));
        $firstLength = ord($der[3]);
        $r = substr($der, 4, $firstLength);
        $s = substr($der, 6 + $firstLength);
        $compact = str_pad(ltrim($r, "\0"), 32, "\0", STR_PAD_LEFT).str_pad(ltrim($s, "\0"), 32, "\0", STR_PAD_LEFT);

        return "$header.$claims.".$this->base64($compact);
    }

    private function base64(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
