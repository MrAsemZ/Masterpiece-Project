<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SyncPlaidConnection;
use App\Models\PlaidConnection;
use App\Services\Banking\PlaidFailure;
use App\Services\Banking\PlaidWebhookSignature;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PlaidWebhookController extends Controller
{
    public function __invoke(Request $request, PlaidWebhookSignature $signature): Response
    {
        $body = $request->getContent();
        try {
            abort_unless($signature->valid((string) $request->header('Plaid-Verification'), $body), 401);
        } catch (PlaidFailure) {
            abort(503, 'Plaid verification is unavailable.');
        }

        $event = json_decode($body, true);
        if (($event['webhook_type'] ?? null) === 'TRANSACTIONS' && ($event['webhook_code'] ?? null) === 'SYNC_UPDATES_AVAILABLE') {
            $item = $event['item_id'] ?? null;
            if (is_string($item) && strlen($item) <= 255) {
                $id = PlaidConnection::query()->where('item_id', $item)->where('status', '!=', 'disconnected')->value('id');
                if ($id !== null) {
                    SyncPlaidConnection::dispatch($id);
                }
            }
        }

        return response()->noContent();
    }
}
