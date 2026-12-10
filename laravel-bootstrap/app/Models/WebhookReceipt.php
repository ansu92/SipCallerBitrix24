<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    public function portal(): BelongsTo
    {
        return $this->belongsTo(Portal::class);
    }

    public function sipCallerAccount(): BelongsTo
    {
        return $this->belongsTo(SipCallerAccount::class, 'sipcaller_account_id');
    }
}
