<?php

declare(strict_types=1);

namespace App\Http\Controllers\Bitrix24;

use App\Http\Controllers\Controller;
use App\Services\Bitrix24\Bitrix24InstallService;
use App\Services\Bitrix24\Bitrix24RobotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class AppLifecycleController extends Controller
{
    public function __construct(
        private readonly Bitrix24InstallService $installService,
        private readonly Bitrix24RobotService $robotService,
    ) {
    }

    public function install(Request $request): JsonResponse
    {
        $payload = $request->all();
        $this->validateLifecyclePayload($payload);

        $portal = $this->installService->storeInstallation($payload);
        $registration = [];

        if (config('bitrix24.auto_register_robot')) {
            $registration['robot'] = $this->robotService->registerRobot($portal);
        }

        if (config('bitrix24.auto_register_activity')) {
            $registration['activity'] = $this->robotService->registerActivity($portal);
        }

        return response()->json([
            'status' => 'installed',
            'portal_id' => $portal->id,
            'portal_domain' => $portal->portal_domain,
            'registration' => $registration,
        ]);
    }

    public function uninstall(Request $request): JsonResponse
    {
        $portal = $this->installService->markUninstalled($request->all());

        return response()->json([
            'status' => 'uninstalled',
            'portal_id' => $portal?->id,
        ]);
    }

    private function validateLifecyclePayload(array $payload): void
    {
        validator($payload, [
            'auth.access_token' => ['required', 'string'],
            'auth.member_id' => ['nullable', 'string'],
            'auth.domain' => ['required', 'string'],
        ])->validate();
    }
}
