<?php

declare(strict_types=1);

namespace App\Services\Portal;

use App\Models\Portal;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Contexto firmado y cifrado (parámetro bx_ctx) que identifica el portal en la UI embebida.
 *
 * Se emite solo después de comprobar con Bitrix24 que el usuario abrió la app desde su portal
 * y viaja en enlaces y formularios. Sustituye a member_id / portal_domain en la query, que
 * cualquiera podía escribir a mano. No depende de cookies (el iframe y la pestaña nueva no
 * siempre las comparten).
 */
class EmbeddedPortalContext
{
    public const PARAM = 'bx_ctx';

    public const REQUEST_PORTAL = 'bitrix_portal';

    public const REQUEST_TOKEN = 'bitrix_ctx_token';

    public function issue(Portal $portal): string
    {
        return Crypt::encryptString(json_encode([
            'p' => $portal->id,
            'm' => $portal->member_id,
            'e' => now()->addMinutes($this->ttlMinutes())->getTimestamp(),
        ], JSON_THROW_ON_ERROR));
    }

    public function resolve(string $token): ?Portal
    {
        if ($token === '') {
            return null;
        }

        try {
            $data = json_decode(Crypt::decryptString($token), true, 4, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            return null;
        }

        if (! is_array($data) || (int) ($data['e'] ?? 0) < now()->getTimestamp()) {
            return null;
        }

        $portal = Portal::query()->find((int) ($data['p'] ?? 0));

        // El member_id ata el token al portal: si el id se reutilizara, el token deja de valer.
        if ($portal === null || $portal->member_id !== ($data['m'] ?? null) || $portal->uninstalled_at !== null) {
            return null;
        }

        return $portal;
    }

    private function ttlMinutes(): int
    {
        return max(5, (int) config('bitrix24.embedded_context_ttl_minutes', 480));
    }
}
