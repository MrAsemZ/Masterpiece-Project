<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\UpdateDailyDigestRequest;
use App\Http\Resources\Api\DailyDigestPreferenceResource;
use App\Models\DailyDigestPreference;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DailyDigestController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $preference = DailyDigestPreference::query()->where('user_id', $request->user()->id)->first();

        return response()->json(DailyDigestPreferenceResource::make($preference));
    }

    public function update(UpdateDailyDigestRequest $request, AuditLogger $audit): JsonResponse
    {
        $preference = DB::transaction(function () use ($request, $audit) {
            $userId = $request->user()->id;
            User::query()->lockForUpdate()->findOrFail($userId);
            $preference = DailyDigestPreference::query()->firstOrNew(['user_id' => $userId]);
            $before = $preference->only(['enabled', 'timezone']);
            $enabled = $request->boolean('enabled');
            $preference->fill([
                'enabled' => $enabled,
                'timezone' => $request->validated('timezone'),
                'enabled_since' => $enabled ? ($preference->enabled_since ?? now()) : null,
            ]);
            if ($preference->isDirty()) {
                $preference->save();
                $audit->log('notifications.daily_digest.updated', $preference, $before, $preference->only(['enabled', 'timezone']));
            }

            return $preference;
        });

        return response()->json(DailyDigestPreferenceResource::make($preference));
    }
}
