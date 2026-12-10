<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\AccountResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate(['importable' => ['sometimes', 'in:true,false,1,0']]);
        $accounts = $request->user()->accounts()
            ->when(filter_var($filters['importable'] ?? false, FILTER_VALIDATE_BOOLEAN), fn ($query) => $query->importable())
            ->orderBy('code')->get();

        return response()->json(['data' => AccountResource::collection($accounts)]);
    }
}
