<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateSystemSettingsRequest;
use App\Models\SystemSetting;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;

class AdminSettingController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json([
            'message' => 'System settings retrieved successfully.',
            'data' => SystemSetting::allMerged(),
        ]);
    }

    public function update(UpdateSystemSettingsRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $actor = $request->user();

        foreach ($validated as $key => $value) {
            SystemSetting::updateOrCreate(
                ['key' => $key],
                [
                    'value' => ['val' => $value],
                    'updated_by' => $actor->id,
                ]
            );
        }

        SystemSetting::clearCache();

        app(AuditLogService::class)->record(
            $actor,
            'settings.updated',
            'Updated university intake and system settings.',
            'SystemSetting',
            null,
            ['updated_keys' => array_keys($validated)],
            $request
        );

        return response()->json([
            'message' => 'System settings updated successfully.',
            'data' => SystemSetting::allMerged(),
        ]);
    }
}
