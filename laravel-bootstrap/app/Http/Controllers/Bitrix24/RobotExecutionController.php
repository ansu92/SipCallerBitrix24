<?php

declare(strict_types=1);

namespace App\Http\Controllers\Bitrix24;

use App\Http\Controllers\Controller;
use App\Services\Bitrix24\Bitrix24InstallService;
use App\Services\Integration\DispatchContactToCampaignService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class RobotExecutionController extends Controller
{
    public function __construct(
        private readonly Bitrix24InstallService $installService,
        private readonly DispatchContactToCampaignService $dispatchService,
    ) {
    }

    public function handle(Request $request): JsonResponse
    {
        $payload = $request->all();

        validator($payload, [
            'properties.campaign_id' => ['required', 'string'],
            'properties.phone_number' => ['required', 'string'],
            'properties.bitrix_entity_type_id' => ['required', 'integer'],
            'properties.bitrix_entity_id' => ['required', 'integer'],
        ])->validate();

        $portal = $this->installService->resolvePortalFromPayload($payload);

        if ($portal === null) {
            throw new RuntimeException('Bitrix24 portal not found for robot execution.');
        }

        if (! $this->installService->verifyApplicationToken($portal, $payload)) {
            logger()->warning('Bitrix24 robot execution rejected: invalid application_token', ['portal_id' => $portal->id]);

            return response()->json(['status' => 'rejected', 'error' => 'invalid_application_token'], 401);
        }

        $portal = $this->installService->syncRuntimeAuthorization($portal, (array) $request->input('auth', []));
        $dispatch = $this->dispatchService->dispatch($portal, (array) $request->input('properties', []), (array) $payload);

        return response()->json([
            'status' => 'sent',
            'dispatch_id' => $dispatch->id,
            'campaign_id' => $dispatch->campaign_id,
        ]);
    }
}
