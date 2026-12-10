<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Portal extends Model
{
    use HasFactory;

    protected $fillable = [
        'member_id',
        'portal_domain',
        'bitrix_user_id',
        'language_code',
        'access_token',
        'refresh_token',
        'client_endpoint',
        'server_endpoint',
        'application_token',
        'expires_at',
        'installed_at',
        'uninstalled_at',
        'app_status',
        'installation_payload',
    ];

    protected $hidden = [
        'access_token',
        'refresh_token',
        'application_token',
        'installation_payload',
    ];

    protected function casts(): array
    {
        return [
            // Cifrados con APP_KEY (auditoría S8).
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'application_token' => 'encrypted',
            'installation_payload' => 'array',
            'expires_at' => 'datetime',
            'installed_at' => 'datetime',
            'uninstalled_at' => 'datetime',
        ];
    }

    public function sipCallerAccounts(): HasMany
    {
        return $this->hasMany(SipCallerAccount::class);
    }

    public function campaignDispatches(): HasMany
    {
        return $this->hasMany(CampaignDispatch::class);
    }

    public function webhookReceipts(): HasMany
    {
        return $this->hasMany(WebhookReceipt::class);
    }
}
