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
 * @property int $bitrix_entity_type_id
 * @property int $bitrix_entity_id
 * @property string $campaign_id
 * @property string $phone_number
 * @property string $status
 * @property array<string, mixed>|null $payload
 * @property array<string, mixed>|null $response_payload
 * @property-read Portal|null $portal
 * @property-read SipCallerAccount|null $sipCallerAccount
 */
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
