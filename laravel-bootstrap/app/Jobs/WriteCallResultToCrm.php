<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\CampaignDispatch;
use App\Services\Integration\CallResult;
use App\Services\Integration\WriteCallResultToCrmService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Lleva al lead/negocio el resultado de la llamada. Va en cola para responder rápido
 * a SipCaller y reintentar si Bitrix24 falla, sin que SipCaller reenvíe el webhook.
 */
class WriteCallResultToCrm implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 120];

    /** @param  array<string, mixed>  $payload */
    public function __construct(public CampaignDispatch $dispatch, public array $payload) {}

    public function handle(WriteCallResultToCrmService $service): void
    {
        $result = CallResult::fromPayload($this->payload);

        if ($result !== null) {
            $service->write($this->dispatch, $result);
        }
    }
}
