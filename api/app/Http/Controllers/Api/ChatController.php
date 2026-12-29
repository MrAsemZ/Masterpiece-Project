<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\AssistantMessageResource;
use App\Http\Resources\Api\CustomerPage;
use App\Services\Assistant\AssistantResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ChatController extends Controller
{
    public function index(Request $request, AssistantResponder $assistant): JsonResponse
    {
        $data = $request->validate([
            'before_id' => ['sometimes', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $user = $request->user();
        $available = $user->transactions()->where('status', 'approved')->exists();
        $messages = $user->chatMessages()->whereIn('role', ['user', 'assistant'])
            ->when($data['before_id'] ?? null, fn ($query, $before) => $query->where('id', '<', $before))
            ->orderByDesc('id')->paginate($data['per_page'] ?? 25);

        return response()->json(CustomerPage::make($messages, AssistantMessageResource::make(...)) + [
            'available' => $available,
            'provider' => $assistant->model() === null ? 'demo' : 'gemini',
        ]);
    }

    public function store(Request $request, AssistantResponder $assistant): JsonResponse
    {
        $data = $request->validate(['question' => ['required', 'string', 'max:2000']]);
        $user = $request->user();
        abort_unless($user->transactions()->where('status', 'approved')->exists(), 409, 'Approve a transaction before using the assistant.');

        $reply = $assistant->reply($data['question']);
        $messages = DB::transaction(function () use ($user, $data, $assistant, $reply): array {
            return [
                $user->chatMessages()->create(['role' => 'user', 'content' => $data['question']]),
                $user->chatMessages()->create(['role' => 'assistant', 'content' => $reply, 'ai_model' => $assistant->model()]),
            ];
        });

        return response()->json(['messages' => AssistantMessageResource::collection(collect($messages))], 201);
    }
}
