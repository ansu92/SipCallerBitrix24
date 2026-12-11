<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Models\SipCallerAccount;
use App\Services\Integration\ProcessSipCallerWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class SipCallerWebhookController extends Controller
{
    public const LAST_REJECTED_KEY = 'sipcaller:webhook:last_rejected';

    public function __construct(
        private readonly ProcessSipCallerWebhookService $webhookService,
    ) {}

    public function handle(Request $request): JsonResponse
    {
        $payload = $request->all();
        $candidates = $this->secretCandidates($payload);

        // Sin secreto configurado se rechaza todo (antes se aceptaba cualquier petición).
        if ($candidates === []) {
            logger()->warning('SipCaller webhook rejected: no webhook secret configured');
            abort(Response::HTTP_UNAUTHORIZED, 'SipCaller webhook secret is not configured.');
        }

        $account = null;
        $signature = null;
        foreach ($candidates as [$candidateAccount, $secret]) {
            $signature = $this->matchingSignature($request, $secret);
            if ($signature !== null) {
                $account = $candidateAccount;
                break;
            }
        }

        if ($signature === null) {
            logger()->warning('SipCaller webhook rejected: signature does not match', $this->diagnostics($request, $payload, count($candidates)));
            // Se guarda el último rechazo (cuerpo y cabecera de firma, nunca el secreto) para poder
            // comprobar el esquema de firma después sin pedir otra llamada de prueba.
            Cache::put(self::LAST_REJECTED_KEY, [
                'received_at' => now()->toIso8601String(),
                'headers' => array_map(
                    fn (array $values): string => (string) ($values[0] ?? ''),
                    array_diff_key($request->headers->all(), array_flip(['cookie', 'authorization'])),
                ),
                'body' => mb_substr((string) $request->getContent(), 0, 65535),
            ], now()->addDay());
            abort(Response::HTTP_UNAUTHORIZED, 'Invalid SipCaller webhook signature.');
        }

        $receipt = $this->webhookService->process($payload, $signature, $account);

        return response()->json([
            'status' => 'accepted',
            'receipt_id' => $receipt->id,
        ]);
    }

    /**
     * Devuelve la cabecera que valida la petición, o null. El formato de firma de SipCaller
     * no está documentado, así que se aceptan los esquemas habituales con el mismo secreto:
     *  - el secreto tal cual (cabecera configurada, X-Signature... o "Authorization: Bearer <secreto>");
     *  - HMAC-SHA256 del cuerpo en hex o base64, con o sin prefijo "sha256=";
     *  - Standard Webhooks (webhook-id, webhook-timestamp, webhook-signature: "v1,<base64>").
     */
    private function matchingSignature(Request $request, string $secret): ?string
    {
        $rawBody = (string) $request->getContent();
        $hmac = hash_hmac('sha256', $rawBody, $secret, true);

        foreach ($this->signatureHeaders() as $header) {
            $value = trim((string) $request->header($header));
            if ($value === '') {
                continue;
            }

            if (strcasecmp($header, 'Authorization') === 0) {
                $value = preg_replace('/^Bearer\s+/i', '', $value) ?? $value;
            }

            $candidate = str_starts_with(strtolower($value), 'sha256=') ? substr($value, 7) : $value;

            if (hash_equals($secret, $value)
                || $this->timestampedSignatureMatches($value, $secret, $rawBody)
                || hash_equals(bin2hex($hmac), strtolower($candidate))
                || hash_equals(base64_encode($hmac), $candidate)) {
                return $value;
            }
        }

        return $this->standardWebhookSignature($request, $secret, $rawBody);
    }

    /**
     * Secretos con los que puede venir firmada la petición, con la cuenta a la que pertenecen.
     * Los webhooks v2 de SipCaller no traen el id de cuenta, así que la cuenta se identifica
     * por el secreto que valida la firma. Si el cuerpo sí nombra una cuenta con secreto
     * propio, solo vale ese.
     *
     * @return list<array{0: ?SipCallerAccount, 1: string}>
     */
    private function secretCandidates(array $payload): array
    {
        $named = $this->resolveAccount($payload);
        if ($named !== null && (string) $named->webhook_secret !== '') {
            return [[$named, (string) $named->webhook_secret]];
        }

        $candidates = [];
        foreach (SipCallerAccount::query()->where('is_active', true)->get() as $account) {
            if ((string) $account->webhook_secret !== '') {
                $candidates[] = [$account, (string) $account->webhook_secret];
            }
        }

        $global = (string) config('sipcaller.webhook_secret');
        if ($global !== '') {
            $candidates[] = [$named, $global];
        }

        return $candidates;
    }

    /**
     * Firma con marca de tiempo, como la de SipCaller: "t=<unix>,v1=<hex HMAC-SHA256 de "t.cuerpo">".
     * Se rechaza si la marca tiene más de 5 minutos (evita reenviar peticiones capturadas).
     */
    private function timestampedSignatureMatches(string $value, string $secret, string $rawBody): bool
    {
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $value) as $part) {
            [$key, $item] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key === 't' && ctype_digit($item)) {
                $timestamp = $item;
            } elseif ($key === 'v1' && $item !== '') {
                $signatures[] = strtolower($item);
            }
        }

        if ($timestamp === null || $signatures === [] || abs(time() - (int) $timestamp) > 300) {
            return false;
        }

        foreach ($this->secretKeys($secret) as $key) {
            // "t.cuerpo" es el esquema habitual (Stripe); también "tcuerpo" y solo el cuerpo.
            foreach ([$timestamp.'.'.$rawBody, $timestamp.$rawBody, $rawBody] as $content) {
                $expected = hash_hmac('sha256', $content, $key);
                foreach ($signatures as $signature) {
                    if (hash_equals($expected, $signature)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * El secreto tal cual y, si lo parece, decodificado: "whsec_<base64>", hex o base64.
     *
     * @return list<string>
     */
    private function secretKeys(string $secret): array
    {
        $keys = [$secret];

        if (str_starts_with($secret, 'whsec_')) {
            $keys[] = (string) base64_decode(substr($secret, 6), true);
        } elseif (strlen($secret) % 2 === 0 && ctype_xdigit($secret)) {
            $keys[] = (string) hex2bin($secret);
        } elseif (preg_match('/^[A-Za-z0-9+\/]+={0,2}$/', $secret) === 1 && strlen($secret) % 4 === 0) {
            $keys[] = (string) base64_decode($secret, true);
        }

        return array_values(array_unique(array_filter($keys, fn (string $key): bool => $key !== '')));
    }

    /** @return list<string> */
    private function signatureHeaders(): array
    {
        return array_values(array_unique(array_filter([
            (string) config('sipcaller.webhook_signature_header'),
            'Sip-Caller-Signature',
            'X-SipCaller-Signature',
            'X-Signature',
            'X-Webhook-Signature',
            'X-Hub-Signature-256',
            'X-Webhook-Secret',
            'Signature',
            'Authorization',
        ])));
    }

    private function standardWebhookSignature(Request $request, string $secret, string $rawBody): ?string
    {
        $id = (string) $request->header('webhook-id');
        $timestamp = (string) $request->header('webhook-timestamp');
        $header = (string) $request->header('webhook-signature');

        if ($id === '' || ! ctype_digit($timestamp) || $header === '' || abs(time() - (int) $timestamp) > 300) {
            return null;
        }

        $key = str_starts_with($secret, 'whsec_') ? (string) base64_decode(substr($secret, 6), true) : $secret;
        $expected = base64_encode(hash_hmac('sha256', $id.'.'.$timestamp.'.'.$rawBody, $key, true));

        foreach (preg_split('/\s+/', trim($header)) ?: [] as $part) {
            [$version, $value] = array_pad(explode(',', $part, 2), 2, '');
            if ($version === 'v1' && hash_equals($expected, $value)) {
                return $header;
            }
        }

        return null;
    }

    /**
     * Qué envió SipCaller, sin valores sensibles: nombres de cabeceras, forma de las que
     * parecen firmas y estructura del cuerpo. Sirve para ajustar la verificación.
     *
     * @return array<string, mixed>
     */
    private function diagnostics(Request $request, array $payload, int $candidates): array
    {
        $headers = [];
        foreach ($request->headers->all() as $name => $values) {
            if (in_array($name, ['cookie', 'x-forwarded-for', 'x-real-ip'], true)) {
                continue;
            }
            $value = (string) ($values[0] ?? '');
            $headers[$name] = preg_match('/sign|secret|auth|token|hmac|webhook|key/i', $name) === 1
                ? sprintf('<%d chars, %s, prefix "%s">', strlen($value), $this->charset($value), $this->prefix($value))
                : mb_substr($value, 0, 80);
        }

        $shape = $this->shape($payload, 3);

        $event = [];
        foreach (['event', 'eventType', 'type', 'version', 'status', 'outcome', 'ringResult'] as $key) {
            if (isset($payload[$key]) && is_scalar($payload[$key])) {
                $event[$key] = mb_substr((string) $payload[$key], 0, 60);
            }
        }

        return [
            'secrets_tried' => $candidates,
            'headers' => $headers,
            'payload_shape' => $shape,
            'event' => $event,
        ];
    }

    /**
     * Claves y tipos (sin valores) hasta la profundidad indicada.
     *
     * @return array<string, mixed>|string
     */
    private function shape(mixed $value, int $depth): array|string
    {
        if (! is_array($value)) {
            return get_debug_type($value);
        }

        if ($depth <= 0) {
            return 'array('.implode(',', array_slice(array_map('strval', array_keys($value)), 0, 15)).')';
        }

        $out = [];
        foreach (array_slice($value, 0, 25, true) as $key => $item) {
            $out[(string) $key] = $this->shape($item, $depth - 1);
        }

        return $out;
    }

    private function charset(string $value): string
    {
        return match (true) {
            $value === '' => 'empty',
            ctype_xdigit($value) => 'hex',
            preg_match('/^[A-Za-z0-9+\/=_-]+$/', $value) === 1 => 'base64-like',
            default => 'other',
        };
    }

    private function prefix(string $value): string
    {
        return preg_match('/^([A-Za-z0-9_]{1,12})[=,: ]/', $value, $m) === 1 ? $m[1] : '';
    }

    private function resolveAccount(array $payload): ?SipCallerAccount
    {
        $accountId = Arr::get($payload, 'accountId')
            ?? Arr::get($payload, 'account.id')
            ?? Arr::get($payload, 'data.accountId');

        if ($accountId === null) {
            return null;
        }

        return SipCallerAccount::query()->where('account_id', (string) $accountId)->first();
    }
}
