<?php

declare(strict_types=1);

namespace App\Http\Controllers\Bitrix24;

use App\Http\Controllers\Controller;
use App\Services\Bitrix24\Bitrix24Client;
use App\Services\Bitrix24\Bitrix24InstallService;
use App\Services\Bitrix24\Bitrix24RobotService;
use App\Services\Bitrix24\PortalInstallationConflict;
use App\Services\Portal\EmbeddedPortalContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class AppLifecycleController extends Controller
{
    public function __construct(
        private readonly Bitrix24InstallService $installService,
        private readonly Bitrix24RobotService $robotService,
        private readonly Bitrix24Client $bitrix24Client,
        private readonly EmbeddedPortalContext $portalContext,
    ) {
    }

    public function install(Request $request): JsonResponse|Response
    {
        $payload = $request->all();
        logger()->channel('daily')->info('BITRIX INSTALL INCOMING (method='.$request->method().')', [
            'request_all' => $payload,
            'query_all' => $request->query->all(),
            'post_all' => $request->request->all(),
            'json_all' => $request->json()->all(),
            'content_raw' => substr((string) $request->getContent(), 0, 2000),
            'headers' => array_filter($request->headers->all(), fn ($k) => in_array(strtolower($k), ['content-type','user-agent','accept','x-requested-with']), ARRAY_FILTER_USE_KEY),
        ]);
        try {
            $this->validateLifecyclePayload($payload);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $normalized = app(\App\Services\Bitrix24\Bitrix24InstallService::class)->normalizePayload($payload);
            logger()->channel('daily')->error('BITRIX INSTALL VALIDATION FAILED', [
                'errors' => $e->errors(),
                'normalized_auth' => $normalized['auth'] ?? null,
                'payload_top_level_keys' => array_keys($payload),
                'auth_keys_if_array' => is_array($payload['auth'] ?? null) ? array_keys($payload['auth']) : null,
            ]);
            throw $e;
        }

        $auth = (array) ($this->installService->normalizePayload($payload)['auth'] ?? []);
        $domain = (string) ($auth['domain'] ?? '');

        if (! $this->installService->isAllowedPortalDomain($domain)) {
            logger()->warning('Bitrix24 install rejected: domain not allowed', ['domain' => $domain]);

            return response()->json(['status' => 'rejected', 'error' => 'portal_domain_not_allowed'], 403);
        }

        if (config('bitrix24.verify_install_token')
            && ! $this->bitrix24Client->isValidAccessToken($domain, (string) ($auth['access_token'] ?? ''))) {
            logger()->warning('Bitrix24 install rejected: access_token not valid for portal', ['domain' => $domain]);

            return response()->json(['status' => 'rejected', 'error' => 'invalid_access_token'], 403);
        }

        try {
            $portal = $this->installService->storeInstallation($payload);
        } catch (PortalInstallationConflict $e) {
            logger()->warning('Bitrix24 install rejected: '.$e->getMessage());

            return response()->json(['status' => 'rejected', 'error' => 'portal_conflict'], 409);
        }

        $registration = [];
        $registrationErrors = [];

        if (config('bitrix24.auto_register_robot')) {
            try {
                $robotCode = (string) config('bitrix24.default_robot_code');
                try {
                    app(\App\Services\Bitrix24\Bitrix24Client::class)->call($portal, 'bizproc.robot.delete', ['CODE' => $robotCode]);
                } catch (\Throwable) {
                }
                try {
                    $activityCode = (string) config('bitrix24.default_activity_code');
                    if ($activityCode !== '') {
                        app(\App\Services\Bitrix24\Bitrix24Client::class)->call($portal, 'bizproc.activity.delete', ['CODE' => $activityCode]);
                    }
                } catch (\Throwable) {
                }

                $registration['robot'] = $this->robotService->registerRobot($portal);
            } catch (\Throwable $e) {
                report($e);
                $registrationErrors['robot'] = [
                    'message' => $e->getMessage(),
                    'code' => $e->getCode(),
                ];
            }
        }

        if (config('bitrix24.auto_register_activity')) {
            try {
                $registration['activity'] = $this->robotService->registerActivity($portal);
            } catch (\Throwable $e) {
                report($e);
                $registrationErrors['activity'] = [
                    'message' => $e->getMessage(),
                    'code' => $e->getCode(),
                ];
            }
        }

        if ($this->shouldRedirectToEmbeddedDashboard($request)) {
            $rawPlacement = (string) ($request->input('PLACEMENT') ?? 'DEFAULT');
            $robotPlacements = ['ROBOT_ACTIVITY', 'ROBOT', 'CRM_ROBOT_ACTIVITY', 'TASK_ROBOT_ACTIVITY', 'BIZPROC_ROBOT_ACTIVITY'];
            $targetParams = [
                // Contexto firmado: la UI embebida ya no confía en member_id / portal_domain.
                EmbeddedPortalContext::PARAM => $this->portalContext->issue($portal),
                'portal_domain' => $portal->portal_domain,
                'member_id' => $portal->member_id,
                'DOMAIN' => $portal->portal_domain,
                'MEMBER_ID' => $portal->member_id,
                'LANG' => $request->input('LANG') ?? $request->input('LANGUAGE_ID') ?? app()->getLocale(),
                'PLACEMENT' => $rawPlacement !== '' ? $rawPlacement : 'DEFAULT',
            ];

            if (in_array(strtoupper(trim($rawPlacement)), $robotPlacements, true)) {
                if ($request->filled('PLACEMENT_OPTIONS')) {
                    $targetParams['PLACEMENT_OPTIONS'] = $request->input('PLACEMENT_OPTIONS');
                }

                $dashboardUrl = route('bitrix24.placement.robot').'?'.http_build_query($targetParams);
            } else {
                $dashboardUrl = route('dashboard').'?'.http_build_query($targetParams);
            }

            return response()->view('bitrix24.install-bridge', [
                'dashboardUrl' => $dashboardUrl,
                'portal' => $portal,
            ])->withHeaders([
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                'Pragma' => 'no-cache',
            ]);
        }

        return response()->json([
            'status' => 'installed',
            'portal_id' => $portal->id,
            'portal_domain' => $portal->portal_domain,
            'registration' => $registration,
            'registration_errors' => $registrationErrors === [] ? null : $registrationErrors,
        ], $registrationErrors === [] ? 200 : 202);
    }

    private function shouldRedirectToEmbeddedDashboard(Request $request): bool
    {
        $accept = strtolower(implode(',', (array) $request->getAcceptableContentTypes()));

        if ($request->method() === 'GET') {
            return true;
        }

        if (Str::contains($accept, ['text/html', 'application/xhtml+xml'])) {
            return true;
        }

        if (Str::contains((string) $request->userAgent(), ['Bitrix24 Desktop', 'Bitrix Desktop', 'Bitrix24', 'MobileApp'])) {
            return true;
        }

        return false;
    }

    public function uninstall(Request $request): JsonResponse
    {
        $payload = $request->all();
        $portal = $this->installService->resolvePortalFromPayload($payload);

        if ($portal === null) {
            return response()->json(['status' => 'ignored'], 404);
        }

        if (! $this->installService->verifyApplicationToken($portal, $payload)) {
            logger()->warning('Bitrix24 uninstall rejected: invalid application_token', ['portal_id' => $portal->id]);

            return response()->json(['status' => 'rejected', 'error' => 'invalid_application_token'], 401);
        }

        $this->installService->markUninstalled($portal);

        return response()->json(['status' => 'uninstalled']);
    }

    private function validateLifecyclePayload(array $payload): void
    {
        $auth = (array) app(Bitrix24InstallService::class)->normalizePayload($payload)['auth'] ?? [];

        validator(array_merge($payload, ['__normalized_auth' => $auth]), [
            '__normalized_auth.access_token' => ['required', 'string'],
            '__normalized_auth.member_id' => ['nullable', 'string'],
            '__normalized_auth.domain' => ['required', 'string'],
        ], [
            '__normalized_auth.access_token.required' => 'The auth.access token field is required.',
            '__normalized_auth.domain.required' => 'The auth.domain field is required.',
        ])->validate();
    }
}
