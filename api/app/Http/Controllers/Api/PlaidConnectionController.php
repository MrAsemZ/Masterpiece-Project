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
        $connections = PlaidConnection::query()->where('user_id', $request->user()->id)
            ->withCount([
                'transactions as needs_attention_count' => fn ($query) => $query->where('bank_feed_state', 'needs_attention'),
            ])->orderBy('id')->get();

        return response()->json(['data' => $connections->map(fn (PlaidConnection $connection) => $this->summary($connection))]);
    }

    public function linkToken(Request $request, PlaidClient $client): JsonResponse
    {
        try {
            $token = $client->createLinkToken($request->user()->id);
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
        $item = PlaidConnection::query()->where('user_id', $request->user()->id)->findOrFail($connection);
        SyncPlaidConnection::dispatch($item->id);

        return response()->json(['queued' => true], 202);
    }

    private function summary(PlaidConnection $connection): array
    {
        return [
            'id' => $connection->id,
            'status' => $connection->status,
            'last_synced_at' => $connection->last_synced_at?->toISOString(),
            'needs_attention_count' => $connection->needs_attention_count ?? 0,
        ];
    }
}
