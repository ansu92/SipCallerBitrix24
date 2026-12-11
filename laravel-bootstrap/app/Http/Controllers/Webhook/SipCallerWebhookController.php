<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Models\SipCallerAccount;
use App\Services\Integration\ProcessSipCallerWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\Response;

class SipCallerWebhookController extends Controller
{
    public function __construct(
        private readonly ProcessSipCallerWebhookService $webhookService,
    ) {}

    public function handle(Request $request): JsonResponse
    {
        $payload = $request->all();
        $account = $this->resolveAccount($payload);
        $expectedSecret = (string) ($account?->webhook_secret ?: config('sipcaller.webhook_secret'));

        // Sin secreto configurado se rechaza todo (antes se aceptaba cualquier petición).
        if ($expectedSecret === '') {
            logger()->warning('SipCaller webhook rejected: no webhook secret configured', ['account_id' => $account?->id]);
            abort(Response::HTTP_UNAUTHORIZED, 'SipCaller webhook secret is not configured.');
        }

        $signature = $this->matchingSignature($request, $expectedSecret);

        if ($signature === null) {
            logger()->warning('SipCaller webhook rejected: signature does not match', $this->diagnostics($request, $payload, $account));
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
                || hash_equals(bin2hex($hmac), strtolower($candidate))
                || hash_equals(base64_encode($hmac), $candidate)) {
                return $value;
            }
        }

        return $this->standardWebhookSignature($request, $secret, $rawBody);
    }

    /** @return list<string> */
    private function signatureHeaders(): array
    {
        return array_values(array_unique(array_filter([
            (string) config('sipcaller.webhook_signature_header'),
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
    private function diagnostics(Request $request, array $payload, ?SipCallerAccount $account): array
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

        $shape = [];
        foreach ($payload as $key => $value) {
            $shape[$key] = is_array($value) ? 'array('.implode(',', array_slice(array_map('strval', array_keys($value)), 0, 15)).')' : get_debug_type($value);
        }

        $event = [];
        foreach (['event', 'eventType', 'type', 'version', 'status', 'outcome', 'ringResult'] as $key) {
            if (isset($payload[$key]) && is_scalar($payload[$key])) {
                $event[$key] = mb_substr((string) $payload[$key], 0, 60);
            }
        }

        return [
            'account_id' => $account?->id,
            'secret_source' => $account?->webhook_secret ? 'account' : 'env',
            'headers' => $headers,
            'payload_shape' => $shape,
            'event' => $event,
        ];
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
