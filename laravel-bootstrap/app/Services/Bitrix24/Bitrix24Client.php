<?php

declare(strict_types=1);

namespace App\Services\Bitrix24;

use App\Models\Portal;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class Bitrix24Client
{
    public function call(Portal $portal, string $method, array $params = []): array
    {
        $this->ensureFreshToken($portal);

        $endpoint = $this->resolveEndpoint($portal, $method);
        $response = Http::acceptJson()->post($endpoint, array_merge($params, [
            'auth' => $portal->access_token,
        ]));

        if (! $response->successful()) {
            $body = (string) $response->body();
            $hint = $this->extractErrorFromBody($body);

            if (str_contains($body, 'expired') || str_contains($body, 'invalid_token')) {
                $this->refreshToken($portal);

                $retryEndpoint = $this->resolveEndpoint($portal, $method);
                $retryResponse = Http::acceptJson()->post($retryEndpoint, array_merge($params, [
                    'auth' => $portal->access_token,
                ]));

                if ($retryResponse->successful()) {
                    return $this->processResponse($retryResponse->json());
                }

                $hint = $this->extractErrorFromBody((string) $retryResponse->body());

                throw new RuntimeException('Bitrix24 request failed (after token refresh) with HTTP '.$retryResponse->status().'.'.$hint);
            }

            throw new RuntimeException('Bitrix24 request failed with HTTP '.$response->status().'.'.$hint);
        }

        return $this->processResponse($response->json());
    }

    /**
     * Comprueba con app.info que el access_token es válido en ese portal.
     * Se usa antes de guardar una instalación, cuando aún no hay Portal.
     */
    public function isValidAccessToken(string $domain, string $accessToken): bool
    {
        if ($domain === '' || $accessToken === '') {
            return false;
        }

        try {
            $response = Http::acceptJson()
                ->asForm()
                ->timeout(15)
                ->withoutRedirecting()
                ->post('https://'.$domain.'/rest/app.info.json', ['auth' => $accessToken]);
        } catch (\Throwable $e) {
            Log::warning('Bitrix24Client: app.info no respondió al verificar la instalación', [
                'domain' => $domain,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        $data = $response->json();

        return $response->successful()
            && is_array($data)
            && ! array_key_exists('error', $data)
            && is_array($data['result'] ?? null);
    }

    public function updateCrmItem(Portal $portal, int $entityTypeId, int $itemId, array $fields): array
    {
        return $this->call($portal, 'crm.item.update', [
            'entityTypeId' => $entityTypeId,
            'id' => $itemId,
            'fields' => $fields,
        ]);
    }

    private function ensureFreshToken(Portal $portal): void
    {
        if (! ($portal->expires_at instanceof \Illuminate\Support\Carbon)) {
            return;
        }

        if ($portal->expires_at->isFuture()) {
            return;
        }

        $this->refreshToken($portal);
    }

    private function refreshToken(Portal $portal): void
    {
        $refresh = (string) ($portal->refresh_token ?? '');
        // Siempre la URL fija de config: aquí viaja el client_secret y el valor guardado
        // en el portal pudo venir de una petición manipulada.
        $serverEndpoint = (string) config('bitrix24.oauth_url');

        if ($refresh === '') {
            Log::warning('Bitrix24Client: no refresh_token para portal id='.$portal->id.', no se puede refrescar access_token.');

            return;
        }

        try {
            $response = Http::acceptJson()->asForm()->timeout(20)->post($serverEndpoint, [
                'grant_type' => 'refresh_token',
                'refresh_token' => $refresh,
                'client_id' => (string) config('bitrix24.client_id'),
                'client_secret' => (string) config('bitrix24.client_secret'),
            ]);

            if (! $response->successful()) {
                Log::warning('Bitrix24Client: refresh token failed HTTP '.$response->status(), ['body' => mb_substr((string) $response->body(), 0, 500)]);

                return;
            }

            $data = $response->json();

            if (! is_array($data) || empty($data['access_token'])) {
                Log::warning('Bitrix24Client: refresh token no devolvió access_token', ['response' => is_array($data) ? \App\Support\Redactor::array($data) : $data]);

                return;
            }

            $expiresIn = (int) ($data['expires'] ?? $data['expires_in'] ?? 3600);
            $newRefresh = (string) ($data['refresh_token'] ?? $refresh);
            $newClientEndpoint = (string) ($data['client_endpoint'] ?? '');

            $portal->forceFill([
                'access_token' => (string) $data['access_token'],
                'refresh_token' => $newRefresh,
                'expires_at' => now()->addSeconds(max($expiresIn, 60)),
                'client_endpoint' => $newClientEndpoint !== '' ? rtrim($newClientEndpoint, '/').'/' : $portal->client_endpoint,
            ])->save();

            Log::info('Bitrix24Client: access_token refrescado OK para portal id='.$portal->id);
        } catch (\Throwable $e) {
            Log::warning('Bitrix24Client: error exception refrescando token', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
        }
    }

    private function processResponse(mixed $json): array
    {
        $data = is_array($json) ? $json : ['result' => $json];

        if (array_key_exists('error', $data)) {
            throw new RuntimeException((string) ($data['error_description'] ?? $data['error']));
        }

        return $data;
    }

    private function resolveEndpoint(Portal $portal, string $method): string
    {
        $candidate = trim((string) $portal->client_endpoint);
        $domain = mb_strtolower(trim((string) $portal->portal_domain, '/'));
        $host = mb_strtolower((string) (parse_url($candidate, PHP_URL_HOST) ?? ''));

        // Un client_endpoint guardado que no apunte al dominio del portal no se usa:
        // se le enviaría el access_token del portal.
        if ($candidate === '' || $host !== $domain || ! str_starts_with($candidate, 'https://')) {
            $candidate = 'https://'.trim((string) $portal->portal_domain, '/').'/rest/';
        }

        $base = rtrim($candidate, '/');

        return $base.'/'.$method.'.json';
    }

    private function extractErrorFromBody(string $rawBody): string
    {
        if ($rawBody === '') {
            return '';
        }

        $json = json_decode($rawBody, true);

        if (! is_array($json)) {
            $short = mb_substr($rawBody, 0, 160);

            return ' Body: '.$short;
        }

        $error = (string) ($json['error_description'] ?? $json['error'] ?? '');

        if ($error === '') {
            return '';
        }

        return ' Bitrix error: '.$error;
    }
}
