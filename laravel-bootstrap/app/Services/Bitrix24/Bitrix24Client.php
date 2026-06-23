<?php

declare(strict_types=1);

namespace App\Services\Bitrix24;

use App\Models\Portal;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class Bitrix24Client
{
    public function call(Portal $portal, string $method, array $params = []): array
    {
        $endpoint = $this->resolveEndpoint($portal, $method);
        $response = Http::acceptJson()->post($endpoint, array_merge($params, [
            'auth' => $portal->access_token,
        ]));

        if (! $response->successful()) {
            throw new RuntimeException('Bitrix24 request failed with HTTP '.$response->status().'.');
        }

        $data = $response->json();

        if (is_array($data) && array_key_exists('error', $data)) {
            throw new RuntimeException((string) ($data['error_description'] ?? $data['error']));
        }

        return is_array($data) ? $data : ['result' => $data];
    }

    public function updateCrmItem(Portal $portal, int $entityTypeId, int $itemId, array $fields): array
    {
        return $this->call($portal, 'crm.item.update', [
            'entityTypeId' => $entityTypeId,
            'id' => $itemId,
            'fields' => $fields,
        ]);
    }

    private function resolveEndpoint(Portal $portal, string $method): string
    {
        $base = rtrim((string) ($portal->server_endpoint ?: 'https://'.$portal->portal_domain.'/rest'), '/');

        return $base.'/'.$method.'.json';
    }
}
