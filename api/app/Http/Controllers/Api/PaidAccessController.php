<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Billing\PaidAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaidAccessController extends Controller
{
    public function __invoke(Request $request, PaidAccess $access): JsonResponse
    {
        return response()->json($access->status($request->user()->id) + ['checked_at' => now()->toISOString()])
            ->header('Cache-Control', 'no-store, private');
    }
}
