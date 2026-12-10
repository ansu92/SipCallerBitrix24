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
    ) {
    }

    public function handle(Request $request): JsonResponse
    {
        $payload = $request->all();
        $signatureHeader = config('sipcaller.webhook_signature_header');
        $signature = $request->header((string) $signatureHeader);
        $account = $this->resolveAccount($payload);
        $expectedSecret = (string) ($account?->webhook_secret ?: config('sipcaller.webhook_secret'));

        // Sin secreto configurado se rechaza todo (antes se aceptaba cualquier petición).
        if ($expectedSecret === '') {
            logger()->warning('SipCaller webhook rejected: no webhook secret configured', ['account_id' => $account?->id]);
            abort(Response::HTTP_UNAUTHORIZED, 'SipCaller webhook secret is not configured.');
        }

        if (! $this->signatureMatches($expectedSecret, (string) $signature, (string) $request->getContent())) {
            abort(Response::HTTP_UNAUTHORIZED, 'Invalid SipCaller webhook signature.');
        }

        $receipt = $this->webhookService->process($payload, $signature, $account);

        return response()->json([
            'status' => 'accepted',
            'receipt_id' => $receipt->id,
        ]);
    }

    /**
     * Acepta el secreto tal cual en la cabecera (formato actual) o un HMAC-SHA256 del cuerpo
     * en hex, con o sin prefijo "sha256=", por si SipCaller firma las peticiones.
     */
    private function signatureMatches(string $secret, string $signature, string $rawBody): bool
    {
        if ($signature === '') {
            return false;
        }

        $hmac = hash_hmac('sha256', $rawBody, $secret);
        $candidate = str_starts_with($signature, 'sha256=') ? substr($signature, 7) : $signature;

        return hash_equals($secret, $signature) || hash_equals($hmac, strtolower($candidate));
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
