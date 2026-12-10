<?php

declare(strict_types=1);

namespace App\Http\Controllers\Bitrix24;

use App\Http\Controllers\Controller;
use App\Jobs\SendDispatchToSipCaller;
use App\Services\Bitrix24\Bitrix24InstallService;
use App\Services\Integration\DispatchContactToCampaignService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Throwable;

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
            // El robot no declara estas propiedades: si no llegan, se deducen de document_id (auditoría B2).
            'properties.bitrix_entity_type_id' => ['nullable', 'integer'],
            'properties.bitrix_entity_id' => ['nullable', 'integer'],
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

        try {
            $dispatch = $this->dispatchService->createPending($portal, (array) $request->input('properties', []), (array) $payload);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['status' => 'failed', 'error' => $e->getMessage()], 422);
        }

        // Con una cola real, Bitrix24 recibe respuesta al momento y los fallos se reintentan.
        if (config('queue.default') !== 'sync') {
            SendDispatchToSipCaller::dispatch($dispatch);

            return response()->json([
                'status' => 'queued',
                'dispatch_id' => $dispatch->id,
                'campaign_id' => $dispatch->campaign_id,
            ], 202);
        }

        try {
            $dispatch = $this->dispatchService->send($dispatch);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['status' => 'failed', 'error' => $e->getMessage()], 502);
        }

        return response()->json([
            'status' => 'sent',
            'dispatch_id' => $dispatch->id,
            'campaign_id' => $dispatch->campaign_id,
        ]);
    }
}
