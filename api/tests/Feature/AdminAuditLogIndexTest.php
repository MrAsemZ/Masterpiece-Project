<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminAuditLogIndexTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/admin/audit-log';

    public function test_guest_gets_401(): void
    {
        $this->getJson(self::ENDPOINT)->assertUnauthorized();
    }

    public function test_non_admin_gets_403(): void
    {
        $user = $this->createUser();

        $this->actingAs($user)->getJson(self::ENDPOINT)->assertForbidden();
    }

    public function test_admin_gets_paginator_and_explicit_resource_fields(): void
    {
        $admin = $this->createUser(['is_admin' => true]);
        $user = $this->createUser(['name' => 'Audit User', 'email' => 'audit@example.test']);
        $this->createLog($user, [
            'action' => 'test.resource',
            'before_values' => ['api_key' => 'hidden-value', 'category' => 'old'],
            'after_values' => ['password' => 'hidden-password', 'category' => 'new'],
        ]);

        $response = $this->actingAs($admin)->getJson(self::ENDPOINT);

        $response->assertOk()->assertJsonStructure([
            'data' => [[
                'id', 'user_id', 'user' => ['id', 'name', 'email'], 'actor', 'actor_id',
                'acting_as_admin_id', 'action', 'subject_type', 'subject_id', 'before_values',
                'after_values', 'ip', 'created_at',
            ]],
            'current_page', 'last_page', 'per_page', 'total',
        ]);

        $row = $response->json('data.0');
        $this->assertSame([
            'id', 'user_id', 'user', 'actor', 'actor_id', 'acting_as_admin_id', 'action',
            'subject_type', 'subject_id', 'before_values', 'after_values', 'ip', 'created_at',
        ], array_keys($row));
        $this->assertSame(['id', 'name', 'email', 'status'], array_keys($row['user']));
        $this->assertSame('Audit User', $row['user']['name']);
        $this->assertSame('audit@example.test', $row['user']['email']);
        $this->assertSame(['category' => 'old'], $row['before_values']);
        $this->assertSame(['category' => 'new'], $row['after_values']);
        $this->assertArrayNotHasKey('user_agent', $row);
        $this->assertArrayNotHasKey('request_id', $row);
        $this->assertSame(25, $response->json('per_page'));
        $this->assertSame(1, $response->json('total'));
    }

    public function test_user_id_filter_returns_only_matching_user_events(): void
    {
        $admin = $this->createUser(['is_admin' => true]);
        $matchingUser = $this->createUser();
        $otherUser = $this->createUser();
        $matchingLog = $this->createLog($matchingUser, ['action' => 'matching.user']);
        $this->createLog($otherUser, ['action' => 'other.user']);

        $response = $this->actingAs($admin)->getJson(self::ENDPOINT.'?user_id='.$matchingUser->getKey());

        $response->assertOk()->assertJsonPath('data.0.id', $matchingLog->getKey());
        $this->assertSame(1, $response->json('total'));
    }

    #[DataProvider('userSearchTerms')]
    public function test_q_filter_matches_user_name_or_email(string $term): void
    {
        $admin = $this->createUser(['is_admin' => true]);
        $matchingUser = $this->createUser(['name' => 'Quinn Searchable', 'email' => 'lookup@example.test']);
        $otherUser = $this->createUser(['name' => 'Unrelated Person', 'email' => 'other@example.test']);
        $matchingLog = $this->createLog($matchingUser, ['action' => 'search.match']);
        $this->createLog($otherUser, ['action' => 'search.other']);

        $response = $this->actingAs($admin)->getJson(self::ENDPOINT.'?q='.urlencode($term));

        $response->assertOk()->assertJsonPath('data.0.id', $matchingLog->getKey());
        $this->assertSame(1, $response->json('total'));
    }

    public static function userSearchTerms(): array
    {
        return [
            'matches by name' => ['Quinn Search'],
            'matches by email' => ['lookup@example.test'],
        ];
    }

    public function test_actor_filter_returns_only_matching_actor(): void
    {
        $admin = $this->createUser(['is_admin' => true]);
        $matchingLog = $this->createLog(null, ['actor' => 'ai', 'action' => 'actor.ai']);
        $this->createLog(null, ['actor' => 'system', 'action' => 'actor.system']);

        $response = $this->actingAs($admin)->getJson(self::ENDPOINT.'?actor=ai');

        $response->assertOk()->assertJsonPath('data.0.id', $matchingLog->getKey());
        $this->assertSame(1, $response->json('total'));
    }

    public function test_action_filter_returns_only_matching_action(): void
    {
        $admin = $this->createUser(['is_admin' => true]);
        $matchingLog = $this->createLog(null, ['action' => 'billing.updated']);
        $this->createLog(null, ['action' => 'billing.created']);

        $response = $this->actingAs($admin)->getJson(self::ENDPOINT.'?action=billing.updated');

        $response->assertOk()->assertJsonPath('data.0.id', $matchingLog->getKey());
        $this->assertSame(1, $response->json('total'));
    }

    public function test_from_and_to_filters_include_both_full_days(): void
    {
        $admin = $this->createUser(['is_admin' => true]);
        $start = $this->createLog(null, ['action' => 'date.start', 'created_at' => '2026-04-01 00:00:00']);
        $end = $this->createLog(null, ['action' => 'date.end', 'created_at' => '2026-04-02 23:59:59']);
        $this->createLog(null, ['action' => 'date.before', 'created_at' => '2026-03-31 23:59:59']);
        $this->createLog(null, ['action' => 'date.after', 'created_at' => '2026-04-03 00:00:00']);

        $response = $this->actingAs($admin)->getJson(self::ENDPOINT.'?from=2026-04-01&to=2026-04-02');

        $response->assertOk();
        $this->assertSame([$end->getKey(), $start->getKey()], array_column($response->json('data'), 'id'));
        $this->assertSame(2, $response->json('total'));
    }

    public function test_invalid_actor_returns_422(): void
    {
        $admin = $this->createUser(['is_admin' => true]);

        $this->actingAs($admin)->getJson(self::ENDPOINT.'?actor=banana')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('actor');
    }

    public function test_to_before_from_returns_422(): void
    {
        $admin = $this->createUser(['is_admin' => true]);

        $this->actingAs($admin)->getJson(self::ENDPOINT.'?from=2026-04-02&to=2026-04-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');
    }

    public function test_per_page_above_maximum_returns_422(): void
    {
        $admin = $this->createUser(['is_admin' => true]);

        $this->actingAs($admin)->getJson(self::ENDPOINT.'?per_page=500')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('per_page');
    }

    public function test_eager_loaded_user_queries_stay_constant_as_result_rows_grow(): void
    {
        $admin = $this->createUser(['is_admin' => true]);
        $users = collect(range(1, 4))->map(fn (int $number): User => $this->createUser([
            'name' => "Query User {$number}",
            'email' => "query{$number}@example.test",
        ]));
        $this->createLog($users[0]);

        $connection = DB::connection();
        $connection->enableQueryLog();
        $connection->flushQueryLog();
        $singleRowResponse = $this->actingAs($admin)->getJson(self::ENDPOINT);
        $singleRowQueryCount = count($connection->getQueryLog());
        $connection->flushQueryLog();

        foreach ($users->slice(1) as $user) {
            $this->createLog($user);
        }
        $connection->flushQueryLog();

        $multipleRowsResponse = $this->actingAs($admin)->getJson(self::ENDPOINT);
        $multipleRowsQueryCount = count($connection->getQueryLog());
        $connection->disableQueryLog();

        $singleRowResponse->assertOk();
        $multipleRowsResponse->assertOk();
        $this->assertSame($singleRowQueryCount, $multipleRowsQueryCount);
        $this->assertSame(4, $multipleRowsResponse->json('total'));
        foreach ($multipleRowsResponse->json('data') as $row) {
            $this->assertNotEmpty($row['user']['name']);
            $this->assertNotEmpty($row['user']['email']);
        }
    }

    public function test_viewing_audit_log_does_not_create_an_audit_row(): void
    {
        $admin = $this->createUser(['is_admin' => true]);
        $this->createLog(null, ['action' => 'existing.event']);
        $auditCountBeforeRequest = AuditLog::query()->count();

        $this->actingAs($admin)->getJson(self::ENDPOINT)->assertOk();

        $this->assertSame($auditCountBeforeRequest, AuditLog::query()->count());
    }

    /** @param array<string, mixed> $attributes */
    private function createUser(array $attributes = []): User
    {
        return User::withoutEvents(function () use ($attributes): User {
            $isAdmin = $attributes['is_admin'] ?? false;
            unset($attributes['is_admin']);

            $user = User::factory()->create($attributes);

            if ($isAdmin) {
                $user->forceFill(['is_admin' => true])->save();
            }

            return $user;
        });
    }

    /** @param array<string, mixed> $attributes */
    private function createLog(?User $user, array $attributes = []): AuditLog
    {
        return AuditLog::query()->create(array_merge([
            'user_id' => $user?->getKey(),
            'actor' => 'user',
            'actor_id' => $user?->getKey(),
            'acting_as_admin_id' => null,
            'action' => 'fixture.event',
            'subject_type' => null,
            'subject_id' => null,
            'before_values' => [],
            'after_values' => [],
            'ip' => '127.0.0.1',
            'user_agent' => 'fixture user agent',
            'request_id' => 'e5a934d0-0952-4e82-85ca-148a3c61a125',
            'created_at' => '2026-04-01 12:00:00',
        ], $attributes));
    }
}
