<?php

declare(strict_types=1);

namespace App\Services\Bitrix24;

use App\Models\Portal;
use App\Repositories\PortalRepository;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

class Bitrix24InstallService
{
    public function __construct(
        private readonly PortalRepository $portalRepository,
    ) {
    }

    public function storeInstallation(array $payload): Portal
    {
        $auth = (array) Arr::get($payload, 'auth', []);
        $memberId = (string) Arr::get($auth, 'member_id', '');
        $domain = (string) Arr::get($auth, 'domain', '');

        return Portal::query()->updateOrCreate(
            [
                'member_id' => $memberId !== '' ? $memberId : $domain,
            ],
            [
                'member_id' => $memberId !== '' ? $memberId : $domain,
                'portal_domain' => $domain,
                'bitrix_user_id' => Arr::get($auth, 'user_id') !== null ? (int) Arr::get($auth, 'user_id') : null,
                'language_code' => (string) Arr::get($payload, 'data.LANGUAGE_ID', Arr::get($payload, 'LANGUAGE_ID', 'en')),
                'access_token' => (string) Arr::get($auth, 'access_token', ''),
                'refresh_token' => (string) Arr::get($auth, 'refresh_token', ''),
                'client_endpoint' => (string) Arr::get($auth, 'client_endpoint', ''),
                'server_endpoint' => (string) Arr::get($auth, 'server_endpoint', ''),
                'expires_at' => $this->expiresAt($auth),
                'installed_at' => Carbon::now(),
                'uninstalled_at' => null,
                'app_status' => (string) Arr::get($auth, 'status', 'T'),
                'installation_payload' => $payload,
            ],
        );
    }

    public function markUninstalled(array $payload): ?Portal
    {
        $portal = $this->resolvePortalFromPayload($payload);

        if ($portal === null) {
            return null;
        }

        $portal->forceFill([
            'uninstalled_at' => Carbon::now(),
            'app_status' => 'uninstalled',
        ])->save();

        return $portal->refresh();
    }

    public function resolvePortalFromPayload(array $payload): ?Portal
    {
        $auth = (array) Arr::get($payload, 'auth', []);

        return $this->portalRepository->findByMemberIdOrDomain(
            Arr::get($auth, 'member_id'),
            Arr::get($auth, 'domain') ?? Arr::get($payload, 'DOMAIN'),
        );
    }

    public function syncRuntimeAuthorization(Portal $portal, array $auth): Portal
    {
        if ($auth === []) {
            return $portal;
        }

        $portal->forceFill([
            'access_token' => (string) Arr::get($auth, 'access_token', $portal->access_token),
            'refresh_token' => (string) Arr::get($auth, 'refresh_token', $portal->refresh_token),
            'client_endpoint' => (string) Arr::get($auth, 'client_endpoint', $portal->client_endpoint),
            'server_endpoint' => (string) Arr::get($auth, 'server_endpoint', $portal->server_endpoint),
            'expires_at' => $this->expiresAt($auth) ?? $portal->expires_at,
        ])->save();

        return $portal->refresh();
    }

    private function expiresAt(array $auth): ?Carbon
    {
        $expiresIn = Arr::get($auth, 'expires_in');

        if ($expiresIn === null) {
            return null;
        }

        return Carbon::now()->addSeconds((int) $expiresIn);
    }
}
