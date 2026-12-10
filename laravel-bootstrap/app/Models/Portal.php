<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $member_id
 * @property string $portal_domain
 * @property int|null $bitrix_user_id
 * @property string $language_code
 * @property string|null $access_token
 * @property string|null $refresh_token
 * @property string|null $client_endpoint
 * @property string|null $server_endpoint
 * @property string|null $application_token
 * @property Carbon|null $expires_at
 * @property Carbon|null $installed_at
 * @property Carbon|null $uninstalled_at
 * @property string $app_status
 * @property array<string, mixed>|null $installation_payload
 * @property-read SipCallerAccount|null $activeSipCallerAccount
 */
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

    /** @return HasMany<SipCallerAccount, $this> */
    public function sipCallerAccounts(): HasMany
    {
        return $this->hasMany(SipCallerAccount::class);
    }

    /**
     * La cuenta de SipCaller activa del portal (como mucho una, ver SipCallerSettingsService::upsert).
     *
     * @return HasOne<SipCallerAccount, $this>
     */
    public function activeSipCallerAccount(): HasOne
    {
        return $this->hasOne(SipCallerAccount::class)->where('is_active', true)->latestOfMany();
    }

    /** @return HasMany<CampaignDispatch, $this> */
    public function campaignDispatches(): HasMany
    {
        return $this->hasMany(CampaignDispatch::class);
    }

    /** @return HasMany<WebhookReceipt, $this> */
    public function webhookReceipts(): HasMany
    {
        return $this->hasMany(WebhookReceipt::class);
    }
}
