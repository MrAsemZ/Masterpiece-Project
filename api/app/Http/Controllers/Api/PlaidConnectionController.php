<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SyncPlaidConnection;
use App\Models\PlaidConnection;
use App\Services\AuditLogger;
use App\Services\Banking\PlaidClient;
use App\Services\Banking\PlaidFailure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PlaidConnectionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $ownerId = $request->user()->id;
        $connections = PlaidConnection::query()->where('user_id', $ownerId)
            ->with(['accounts' => fn ($query) => $query->where('user_id', $ownerId)
                ->orderBy('id')->select(['id', 'plaid_connection_id', 'name'])])
            ->withCount([
                'transactions as needs_attention_count' => fn ($query) => $query->where('bank_feed_state', 'needs_attention'),
            ])->orderBy('id')->get();

        return response()->json(['data' => $connections->map(fn (PlaidConnection $connection) => $this->summary($connection))]);
    }

    public function linkToken(Request $request, PlaidClient $client, ?int $connection = null): JsonResponse
    {
        $item = $connection === null ? null : $this->owned($request, $connection);
        abort_if($item && $item->status !== 'reconnect_required', 409, 'This connection does not need repair.');
        try {
            $token = $client->createLinkToken($request->user()->id, $item?->access_token);
        } catch (PlaidFailure) {
            abort(503, 'Plaid Sandbox is unavailable.');
        }
        abort_unless(is_string($token['link_token'] ?? null) && is_string($token['expiration'] ?? null), 502);

        return response()->json(['link_token' => $token['link_token'], 'expiration' => $token['expiration']]);
    }

    public function store(Request $request, PlaidClient $client, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate(['public_token' => ['required', 'string', 'max:512']]);
        try {
            $item = $client->exchange($data['public_token']);
        } catch (PlaidFailure $failure) {
            abort_if(in_array($failure->providerCode, ['INVALID_PUBLIC_TOKEN', 'INVALID_INPUT'], true), 422, 'The Plaid Link token is invalid or expired.');
            abort(503, 'Plaid Sandbox is unavailable.');
        }
        abort_unless(is_string($item['item_id'] ?? null) && is_string($item['access_token'] ?? null), 502);

        $connection = DB::transaction(function () use ($request, $audit, $item): PlaidConnection {
            $connection = PlaidConnection::query()->firstOrCreate(
                ['item_id' => $item['item_id']],
                ['user_id' => $request->user()->id, 'access_token' => $item['access_token'], 'status' => 'pending'],
            );
            abort_unless($connection->user_id === $request->user()->id, 409, 'This connection could not be linked.');
            abort_if($connection->status === 'disconnected', 409, 'Start a new bank connection.');
            if ($connection->wasRecentlyCreated) {
                $audit->log('model.created', $connection, afterValues: ['status' => 'pending']);
            }

            return $connection;
        });
        SyncPlaidConnection::dispatch($connection->id);

        return response()->json(['connection' => $this->summary($connection)], $connection->wasRecentlyCreated ? 201 : 200);
    }

    public function sync(Request $request, int $connection): JsonResponse
    {
        $item = $this->owned($request, $connection);
        abort_if($item->status === 'disconnected', 409, 'This bank is disconnected.');
        SyncPlaidConnection::dispatch($item->id);

        return response()->json(['queued' => true], 202);
    }

    public function disconnect(Request $request, int $connection, PlaidClient $client, AuditLogger $audit): JsonResponse
    {
        $item = $this->owned($request, $connection);
        if ($item->status !== 'disconnected') {
            try {
                $client->remove($item->access_token);
            } catch (PlaidFailure $failure) {
                abort_unless($failure->providerCode === 'ITEM_NOT_FOUND', 503, 'Disconnect could not be confirmed. Try again.');
            }
            DB::transaction(function () use ($item, $audit) {
                $current = PlaidConnection::query()->lockForUpdate()->findOrFail($item->id);
                if ($current->status !== 'disconnected') {
                    $before = ['status' => $current->status];
                    $current->update(['status' => 'disconnected', 'access_token' => '', 'cursor' => null]);
                    $audit->log('bank.disconnected', $current, $before, ['status' => 'disconnected']);
                }
            });
        }

        return response()->json(['connection' => $this->summary($item->refresh())]);
    }

    private function owned(Request $request, int $id): PlaidConnection
    {
        return PlaidConnection::where('user_id', $request->user()->id)->findOrFail($id);
    }

    private function summary(PlaidConnection $connection): array
    {
        return [
            'id' => $connection->id,
            'status' => $connection->status,
            'catch_up_configured' => (bool) config('rasin.plaid.catch_up') && config('queue.default') !== 'sync',
            'webhook_configured' => filled(config('rasin.plaid.webhook_url')),
            'last_synced_at' => $connection->last_synced_at?->toISOString(),
            'needs_attention_count' => $connection->needs_attention_count ?? 0,
            'account_names' => $connection->relationLoaded('accounts')
                ? $connection->accounts->pluck('name')->unique()->values()->all()
                : $connection->accounts()->where('user_id', $connection->user_id)->orderBy('id')->pluck('name')->unique()->values()->all(),
        ];
    }
}
