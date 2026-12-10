<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $portal_id
 * @property int|null $sipcaller_account_id
 * @property string $status
 * @property string|null $signature
 * @property array<string, mixed> $payload
 * @property-read Portal|null $portal
 * @property-read SipCallerAccount|null $sipCallerAccount
 */
class WebhookReceipt extends Model
{
    use HasFactory;

    protected $table = 'webhook_receipts';

    protected $fillable = [
        'portal_id',
        'sipcaller_account_id',
        'source',
        'external_event_id',
        'signature',
        'status',
        'payload',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'processed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Portal, $this> */
    public function portal(): BelongsTo
    {
        return $this->belongsTo(Portal::class);
    }

    /** @return BelongsTo<SipCallerAccount, $this> */
    public function sipCallerAccount(): BelongsTo
    {
        return $this->belongsTo(SipCallerAccount::class, 'sipcaller_account_id');
    }
}
