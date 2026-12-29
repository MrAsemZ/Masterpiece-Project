<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\AccountParentRequest;
use App\Http\Requests\Api\BookStatusRequest;
use App\Http\Requests\Api\ManualAccountRequest;
use App\Http\Resources\Api\AccountResource;
use App\Http\Resources\Api\BookReferenceResource;
use App\Services\AccountHierarchy;
use App\Services\BookStatus;
use App\Services\ManualAccounts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    public function status(BookStatusRequest $request, BookStatus $status): JsonResponse
    {
        $filters = $request->validated();
        $result = $status->for($request->user(), $filters['scope'] === 'all',
            $filters['issue'] ?? null, (int) ($filters['page'] ?? 1));
        if (isset($result['data'])) {
            $result['data'] = BookReferenceResource::collection($result['data']);
        }

        return response()->json($result);
    }

    public function store(ManualAccountRequest $request, ManualAccounts $accounts): JsonResponse
    {
        $account = $accounts->create($request->user(), $request->validated());

        return response()->json(['account' => AccountResource::make($account)], 201);
    }

    public function update(ManualAccountRequest $request, int $account, ManualAccounts $accounts): JsonResponse
    {
        $record = $accounts->update($request->user(), $account, $request->validated());

        return response()->json(['account' => AccountResource::make($record)]);
    }

    public function move(AccountParentRequest $request, int $account, AccountHierarchy $hierarchy): JsonResponse
    {
        $record = $hierarchy->move($request->user(), $account, $request->parentId());

        return response()->json(['account' => AccountResource::make($record)]);
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate(['importable' => ['sometimes', 'in:true,false,1,0']]);
        $accounts = $request->user()->accounts()
            ->when(filter_var($filters['importable'] ?? false, FILTER_VALIDATE_BOOLEAN), fn ($query) => $query->importable())
            ->orderBy('code')->get();

        return response()->json(['data' => AccountResource::collection($accounts)]);
    }
}
