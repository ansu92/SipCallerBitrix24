<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CampaignDispatch extends Model
{
    use HasFactory;

    protected $table = 'campaign_dispatches';

    protected $fillable = [
        'portal_id',
        'sipcaller_account_id',
        'bitrix_entity_type_id',
        'bitrix_entity_id',
        'bitrix_document_id',
        'campaign_id',
        'phone_number',
        'contact_name',
        'status',
        'payload',
        'response_payload',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'response_payload' => 'array',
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
