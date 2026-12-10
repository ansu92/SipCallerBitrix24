<?php

declare(strict_types=1);

namespace App\Services\Bitrix24;

use App\Models\Portal;
use App\Repositories\PortalRepository;
use App\Support\Redactor;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

class Bitrix24InstallService
{
    public function __construct(
        private readonly PortalRepository $portalRepository,
    ) {
    }

    public function storeInstallation(array $payload): Portal
    {
        $normalized = $this->normalizePayload($payload);
        $auth = (array) Arr::get($normalized, 'auth', []);
        $memberId = (string) Arr::get($auth, 'member_id', '');
        $domain = (string) Arr::get($auth, 'domain', '');
        $languageCode = (string) (Arr::get($normalized, 'data.LANGUAGE_ID')
            ?? Arr::get($normalized, 'LANGUAGE_ID')
            ?? Arr::get($payload, 'data.LANGUAGE_ID')
            ?? Arr::get($payload, 'LANGUAGE_ID')
            ?? Arr::get($normalized, 'data.LANG')
            ?? Arr::get($normalized, 'LANG')
            ?? Arr::get($payload, 'data.LANG')
            ?? Arr::get($payload, 'LANG')
            ?? Arr::get($payload, 'LANGUAGE')
            ?? 'en');
        $languageCode = $this->sanitizeLanguageCode($languageCode);

        $attributes = [
            'member_id' => $memberId !== '' ? $memberId : $domain,
            'portal_domain' => $domain,
            'bitrix_user_id' => Arr::get($auth, 'user_id') !== null ? (int) Arr::get($auth, 'user_id') : null,
            'language_code' => $languageCode,
            'access_token' => (string) Arr::get($auth, 'access_token', ''),
            'refresh_token' => (string) Arr::get($auth, 'refresh_token', ''),
            'client_endpoint' => (string) Arr::get($auth, 'client_endpoint', ''),
            'server_endpoint' => (string) Arr::get($auth, 'server_endpoint', ''),
            'application_token' => (string) Arr::get($auth, 'application_token', Arr::get($normalized, 'application_token', Arr::get($payload, 'application_token', ''))),
            'expires_at' => $this->expiresAt($auth),
            'installed_at' => Carbon::now(),
            'uninstalled_at' => null,
            'app_status' => (string) Arr::get($auth, 'status', 'T'),
            // Sin tokens: ya están en sus columnas (cifradas) y aquí quedaban en claro (auditoría S7).
            'installation_payload' => Redactor::array($normalized),
        ];

        // La instalación desde el iframe no siempre trae application_token: no borrar el guardado.
        if ($attributes['application_token'] === '') {
            unset($attributes['application_token']);
        }

        $existing = $this->portalRepository->findByMemberIdOrDomain(
            $memberId !== '' ? $memberId : null,
            $domain !== '' ? $domain : null,
        );

        if ($existing === null) {
            return Portal::query()->create($attributes);
        }

        $sameDomain = $existing->portal_domain === $attributes['portal_domain'];
        $sameMember = $existing->member_id === $attributes['member_id'];
        // Instalaciones antiguas guardaban el dominio como member_id cuando Bitrix no lo enviaba.
        $legacyPlaceholderMember = $sameDomain && $existing->member_id === $existing->portal_domain;

        if (! ($sameDomain && ($sameMember || $legacyPlaceholderMember))) {
            // Nunca reasignar ni borrar otro portal: antes se borraban en cascada sus cuentas y envíos.
            throw new PortalInstallationConflict(sprintf(
                'Installation conflicts with portal #%d (stored domain=%s, incoming domain=%s).',
                $existing->id,
                $existing->portal_domain,
                $attributes['portal_domain'],
            ));
        }

        $existing->forceFill($attributes)->save();

        return $existing->refresh();
    }

    public function markUninstalled(Portal $portal): Portal
    {
        $portal->forceFill([
            'uninstalled_at' => Carbon::now(),
            'app_status' => 'uninstalled',
        ])->save();

        return $portal->refresh();
    }

    public function resolvePortalFromPayload(array $payload): ?Portal
    {
        $normalized = $this->normalizePayload($payload);
        $auth = (array) Arr::get($normalized, 'auth', []);

        return $this->portalRepository->findByMemberIdOrDomain(
            Arr::get($auth, 'member_id'),
            Arr::get($auth, 'domain'),
        );
    }

    /**
     * Comprueba que la llamada la hace Bitrix24 para este portal comparando el
     * application_token recibido con el guardado en la instalación.
     *
     * Si el portal todavía no tiene token (instalado antes del arreglo de B1), se
     * acepta el primero que llegue y se guarda (trust on first use).
     */
    public function verifyApplicationToken(Portal $portal, array $payload): bool
    {
        $incoming = (string) ($this->normalizePayload($payload)['application_token'] ?? '');

        if ($incoming === '') {
            return false;
        }

        $stored = (string) ($portal->application_token ?? '');

        if ($stored === '') {
            Log::warning('Bitrix24: portal sin application_token; se guarda el primero recibido.', [
                'portal_id' => $portal->id,
                'portal_domain' => $portal->portal_domain,
            ]);
            $portal->forceFill(['application_token' => $incoming])->save();

            return true;
        }

        return hash_equals($stored, $incoming);
    }

    public function isAllowedPortalDomain(string $domain): bool
    {
        $pattern = (string) config('bitrix24.portal_domain_pattern', '');

        return $domain !== '' && ($pattern === '' || preg_match($pattern, $domain) === 1);
    }

    /**
     * Actualiza los tokens que Bitrix24 envía en cada llamada. Debe llamarse solo
     * después de verifyApplicationToken().
     */
    public function syncRuntimeAuthorization(Portal $portal, array $auth): Portal
    {
        $normalizedAuth = $this->normalizeAuth($auth);

        if ($normalizedAuth === []) {
            return $portal;
        }

        $clientEndpoint = (string) Arr::get($normalizedAuth, 'client_endpoint', '');

        if (! $this->endpointBelongsToDomain($clientEndpoint, (string) $portal->portal_domain)) {
            $clientEndpoint = (string) $portal->client_endpoint;
        }

        $portal->forceFill([
            'access_token' => (string) Arr::get($normalizedAuth, 'access_token', $portal->access_token),
            'refresh_token' => (string) Arr::get($normalizedAuth, 'refresh_token', $portal->refresh_token),
            'client_endpoint' => $clientEndpoint,
            // server_endpoint y application_token nunca se toman de una llamada en tiempo de ejecución.
            'server_endpoint' => (string) config('bitrix24.oauth_url'),
            'expires_at' => $this->expiresAt($normalizedAuth) ?? $portal->expires_at,
        ])->save();

        return $portal->refresh();
    }

    private function endpointBelongsToDomain(string $endpoint, string $domain): bool
    {
        if ($endpoint === '' || $domain === '') {
            return false;
        }

        $parts = parse_url($endpoint);

        return is_array($parts)
            && ($parts['scheme'] ?? '') === 'https'
            && mb_strtolower((string) ($parts['host'] ?? '')) === mb_strtolower($domain)
            && ! isset($parts['user'], $parts['pass'])
            && ! isset($parts['port']);
    }

    public function normalizePayload(array $payload): array
    {
        $nestedAuth = $this->normalizeAuth((array) Arr::get($payload, 'auth', []));
        $flatAuth = $this->normalizeAuth($payload);

        $mergedAuth = array_replace($flatAuth, array_filter($nestedAuth, static fn ($value): bool => $value !== null && $value !== ''));

        $data = Arr::get($payload, 'data', []);

        if (! is_array($data)) {
            $data = [];
        }

        $flatData = [
            'LANGUAGE_ID' => Arr::get($payload, 'LANGUAGE_ID'),
            'VERSION' => Arr::get($payload, 'VERSION'),
            'LICENSE_KEY' => Arr::get($payload, 'LICENSE_KEY'),
        ];

        $mergedData = array_replace(array_filter($flatData, static fn ($value): bool => $value !== null), $data);

        return [
            'auth' => $mergedAuth,
            'data' => $mergedData === [] ? null : $mergedData,
            'application_token' => (string) (Arr::get($mergedAuth, 'application_token') ?? Arr::get($payload, 'APPLICATION_TOKEN', '')),
            'timestamp' => Arr::get($payload, 'timestamp') ?? Arr::get($payload, 'TS'),
            'check_hash' => Arr::get($payload, 'check_hash'),
            'raw' => $payload,
        ];
    }

    private function normalizeAuth(array $source): array
    {
        $accessToken = trim((string) (
            Arr::get($source, 'access_token')
            ?? Arr::get($source, 'AUTH_ID')
            ?? Arr::get($source, 'auth.access_token')
            ?? Arr::get($source, 'auth.AUTH_ID')
            ?? Arr::get($source, 'accessToken')
            ?? Arr::get($source, 'auth.accessToken')
            ?? ''
        ));
        $refreshToken = trim((string) (
            Arr::get($source, 'refresh_token')
            ?? Arr::get($source, 'REFRESH_ID')
            ?? Arr::get($source, 'auth.refresh_token')
            ?? Arr::get($source, 'auth.REFRESH_ID')
            ?? Arr::get($source, 'refreshToken')
            ?? Arr::get($source, 'auth.refreshToken')
            ?? ''
        ));
        $memberId = trim((string) (
            Arr::get($source, 'member_id')
            ?? Arr::get($source, 'MEMBER_ID')
            ?? Arr::get($source, 'auth.member_id')
            ?? Arr::get($source, 'auth.MEMBER_ID')
            ?? ''
        ));
        $domain = mb_strtolower(trim((string) (
            Arr::get($source, 'domain')
            ?? Arr::get($source, 'DOMAIN')
            ?? Arr::get($source, 'auth.domain')
            ?? Arr::get($source, 'auth.DOMAIN')
            ?? Arr::get($source, 'portal_domain')
            ?? Arr::get($source, 'auth.portal_domain')
            ?? ''
        ), " \t\n\r\0\x0B,./"));
        $applicationToken = trim((string) (
            Arr::get($source, 'application_token')
            ?? Arr::get($source, 'APPLICATION_TOKEN')
            ?? Arr::get($source, 'auth.application_token')
            ?? Arr::get($source, 'auth.APPLICATION_TOKEN')
            ?? ''
        ));
        $clientEndpoint = trim((string) (
            Arr::get($source, 'client_endpoint')
            ?? Arr::get($source, 'CLIENT_ENDPOINT')
            ?? Arr::get($source, 'auth.client_endpoint')
            ?? Arr::get($source, 'auth.CLIENT_ENDPOINT')
            ?? ''
        ));
        $userId = Arr::get($source, 'user_id')
            ?? Arr::get($source, 'USER_ID')
            ?? Arr::get($source, 'auth.user_id')
            ?? Arr::get($source, 'auth.USER_ID');
        $expiresIn = Arr::get($source, 'expires_in')
            ?? Arr::get($source, 'AUTH_EXPIRES')
            ?? Arr::get($source, 'AUTH_EXPIRES_IN')
            ?? Arr::get($source, 'auth.expires_in')
            ?? Arr::get($source, 'auth.AUTH_EXPIRES')
            ?? Arr::get($source, 'auth.AUTH_EXPIRES_IN');

        // El host del client_endpoint debe ser exactamente el dominio del portal (antes bastaba con
        // que la URL "contuviera" el dominio, p. ej. https://evil.com/?x=portal.bitrix24.com).
        if (! $this->endpointBelongsToDomain($clientEndpoint, $domain)) {
            $clientEndpoint = $domain !== '' ? sprintf('https://%s/rest/', $domain) : '';
        }

        if ($clientEndpoint !== '') {
            $clientEndpoint = rtrim($clientEndpoint, '/').'/';
        }

        // El server_endpoint recibido se ignora siempre: es donde se envía el client_secret.
        $serverEndpoint = $domain !== '' ? (string) config('bitrix24.oauth_url') : '';

        $auth = [
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'member_id' => $memberId,
            'domain' => $domain,
            'application_token' => $applicationToken,
            'client_endpoint' => $clientEndpoint,
            'server_endpoint' => $serverEndpoint,
            'user_id' => $userId !== null ? (int) $userId : null,
            'expires_in' => $expiresIn !== null ? (int) $expiresIn : null,
            'status' => (string) (Arr::get($source, 'status') ?? 'T'),
        ];

        return array_filter(
            $auth,
            static fn ($value): bool => $value !== null && $value !== ''
        );
    }

    private function expiresAt(array $auth): ?Carbon
    {
        $expiresIn = Arr::get($auth, 'expires_in');

        if ($expiresIn === null) {
            return null;
        }

        return Carbon::now()->addSeconds((int) $expiresIn);
    }

    private function sanitizeLanguageCode(string $rawCode): string
    {
        $map = [
            'la' => 'es',
            'br' => 'pt_BR',
            'ua' => 'uk',
            'sc' => 'zh_CN',
            'tc' => 'zh_TW',
            'vn' => 'vi',
            'tr' => 'tr',
            'de' => 'de',
            'fr' => 'fr',
            'it' => 'it',
            'es' => 'es',
            'en' => 'en',
        ];

        $l = mb_strtolower(trim($rawCode));

        if (isset($map[$l])) {
            return $map[$l];
        }

        $l = (string) preg_replace('/[^a-z_]/', '', $l);

        if ($l === '' || mb_strlen($l) < 2) {
            return 'en';
        }

        if (mb_strlen($l) > 10) {
            $l = mb_substr($l, 0, 10);
        }

        return $l;
    }
}
