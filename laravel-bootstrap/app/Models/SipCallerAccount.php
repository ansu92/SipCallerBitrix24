<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SipCallerAccount extends Model
{
    use HasFactory;

    protected $table = 'sipcaller_accounts';

    protected $fillable = [
        'portal_id',
        'account_id',
        'api_key_token',
        'default_campaign_id',
        'webhook_secret',
        'is_active',
        'metadata',
    ];

    protected $hidden = [
        'api_key_token',
        'webhook_secret',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            // Cifrados con APP_KEY (auditoría S8).
            'api_key_token' => 'encrypted',
            'webhook_secret' => 'encrypted',
            'metadata' => 'array',
        ];
    }

    public function portal(): BelongsTo
    {
        return $this->belongsTo(Portal::class);
    }
}
