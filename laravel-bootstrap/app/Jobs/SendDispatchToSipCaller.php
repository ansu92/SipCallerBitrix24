<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\CampaignDispatch;
use App\Services\Integration\DispatchContactToCampaignService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Envía a SipCaller un envío ya creado en "pending" (auditoría M1).
 *
 * Solo se encola si QUEUE_CONNECTION no es "sync"; con "sync" el robot llama a SipCaller
 * dentro de la misma petición, como antes.
 */
class SendDispatchToSipCaller implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 120];

    public function __construct(public CampaignDispatch $dispatch) {}

    public function handle(DispatchContactToCampaignService $service): void
    {
        if ($this->dispatch->status === 'sent') {
            return;
        }

        $service->send($this->dispatch);
    }
}
