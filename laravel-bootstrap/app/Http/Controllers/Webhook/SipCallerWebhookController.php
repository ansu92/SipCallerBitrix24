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
        $expectedSecret = $account?->webhook_secret ?: config('sipcaller.webhook_secret');

        if ($expectedSecret !== null && $expectedSecret !== '' && ! hash_equals($expectedSecret, (string) $signature)) {
            abort(Response::HTTP_UNAUTHORIZED, 'Invalid SipCaller webhook signature.');
        }

        $receipt = $this->webhookService->process($payload, $signature, $account);

        return response()->json([
            'status' => 'accepted',
            'receipt_id' => $receipt->id,
        ]);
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
