<?php

declare(strict_types=1);

namespace App\Services\Bitrix24;

use App\Models\Portal;
use App\Models\SipCallerAccount;
use App\Services\SipCaller\SipCallerClient;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Registro del robot / actividad de SipCaller en Bitrix24 y de los eventos de la app.
 */
class Bitrix24RobotService
{
    /** Idiomas en los que se envían nombres y descripciones (Bitrix24 usa "la" para español). */
    private const LANGUAGES = ['la' => 'es', 'es' => 'es', 'en' => 'en'];

    public function __construct(
        private readonly Bitrix24Client $bitrix24Client,
        private readonly SipCallerClient $sipCallerClient,
    ) {}

    /**
     * Borra el robot (y la actividad) y los vuelve a registrar con la lista actual de campañas.
     * Antes este bloque estaba copiado en la instalación y en "Refrescar robot" (auditoría D3).
     *
     * @return array{robot: array, activity?: array}
     */
    public function reRegister(Portal $portal): array
    {
        $this->deleteQuietly($portal, 'bizproc.robot.delete', (string) config('bitrix24.default_robot_code'));
        $this->deleteQuietly($portal, 'bizproc.activity.delete', (string) config('bitrix24.default_activity_code'));

        $campaigns = $this->campaignsFor($portal);
        $result = ['robot' => $this->registerRobot($portal, $campaigns)];

        if (config('bitrix24.auto_register_activity')) {
            $result['activity'] = $this->registerActivity($portal, $campaigns);
        }

        return $result;
    }

    /**
     * Pide a Bitrix24 que avise a la app al desinstalarla (ONAPPUNINSTALL). Sin esto la ruta
     * /api/bitrix24/uninstall nunca se llamaba (auditoría U5).
     */
    public function bindUninstallEvent(Portal $portal): void
    {
        $this->deleteQuietly($portal, 'event.unbind', null, [
            'event' => 'ONAPPUNINSTALL',
            'handler' => route('bitrix24.uninstall'),
        ]);

        $this->bitrix24Client->call($portal, 'event.bind', [
            'event' => 'ONAPPUNINSTALL',
            'handler' => route('bitrix24.uninstall'),
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $campaigns
     */
    public function registerRobot(Portal $portal, ?array $campaigns = null): array
    {
        return $this->bitrix24Client->call($portal, 'bizproc.robot.add', $this->basePayload(
            portal: $portal,
            campaigns: $campaigns ?? $this->campaignsFor($portal),
            code: (string) config('bitrix24.default_robot_code'),
            nameKey: 'app.robot_name',
            descriptionKey: 'app.robot_description',
            usePlacement: false,
        ));
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $campaigns
     */
    public function registerActivity(Portal $portal, ?array $campaigns = null): array
    {
        return $this->bitrix24Client->call($portal, 'bizproc.activity.add', $this->basePayload(
            portal: $portal,
            campaigns: $campaigns ?? $this->campaignsFor($portal),
            code: (string) config('bitrix24.default_activity_code'),
            nameKey: 'app.activity_name',
            descriptionKey: 'app.activity_description',
            usePlacement: true,
        ));
    }

    /**
     * Campañas de la cuenta activa, o null si no hay cuenta o SipCaller no responde.
     * Una sola petición por registro (antes eran dos, auditoría D6).
     *
     * @return array<int, array<string, mixed>>|null
     */
    private function campaignsFor(Portal $portal): ?array
    {
        $account = $portal->activeSipCallerAccount;

        if (! $account instanceof SipCallerAccount || $account->account_id === '' || (string) $account->api_key_token === '') {
            return null;
        }

        try {
            return $this->sipCallerClient->campaignOptions($account, fresh: true);
        } catch (Throwable $e) {
            Log::warning('Bitrix24RobotService: no se pudieron cargar las campañas de SipCaller', [
                'portal_id' => $portal->id,
                'account_id' => $account->id,
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $campaigns  null = sin cuenta configurada, [] = error o sin campañas
     */
    private function basePayload(Portal $portal, ?array $campaigns, string $code, string $nameKey, string $descriptionKey, bool $usePlacement): array
    {
        $payload = [
            'CODE' => $code,
            'HANDLER' => route('bitrix24.robot.execute'),
            'AUTH_USER_ID' => (int) ($portal->bitrix_user_id ?? config('bitrix24.default_auth_user_id')),
            'NAME' => $this->localized($nameKey),
            'DESCRIPTION' => $this->localized($descriptionKey),
            'PROPERTIES' => [
                'campaign_id' => [
                    'Name' => $this->localized('app.robot_prop_campaign'),
                    'Description' => $this->localized('app.robot_prop_campaign_desc'),
                    'Type' => 'select',
                    'Required' => 'Y',
                    'Multiple' => 'N',
                    'Options' => $this->campaignSelectOptions($campaigns),
                ],
                'phone_number' => [
                    'Name' => $this->localized('app.robot_prop_phone'),
                    'Type' => 'string',
                    'Required' => 'Y',
                ],
                'campaign_var_values_ordered' => [
                    'Name' => $this->localized('app.robot_prop_vars'),
                    'Description' => $this->localizedWith(
                        'app.robot_prop_vars_desc',
                        fn (string $locale): array => ['summary' => $this->varNamesSummary($campaigns, $locale)],
                    ),
                    'Type' => 'string',
                    'Required' => 'Y',
                ],
            ],
            'USE_PLACEMENT' => $usePlacement ? 'Y' : 'N',
        ];

        if ($usePlacement) {
            $payload['PLACEMENT_HANDLER'] = route('bitrix24.placement.robot');
        }

        return $payload;
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $campaigns
     * @return array<string, string>
     */
    private function campaignSelectOptions(?array $campaigns): array
    {
        $options = [];

        foreach ($campaigns ?? [] as $campaign) {
            $id = (string) ($campaign['id'] ?? '');
            if ($id === '') {
                continue;
            }

            $label = trim((string) ($campaign['name'] ?? $id));
            $varNames = (array) ($campaign['var_names'] ?? []);
            if ($varNames !== []) {
                $label .= '  ['.implode(' | ', $varNames).']';
            }

            $options[$id] = $label;
        }

        return $options !== [] ? $options : ['' => __('app.robot_no_campaigns_option')];
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $campaigns
     */
    private function varNamesSummary(?array $campaigns, string $locale): string
    {
        if ($campaigns === null) {
            return __('app.robot_hint_no_account', [], $locale);
        }

        if ($campaigns === []) {
            return __('app.robot_hint_no_campaigns', [], $locale);
        }

        return implode('  ·  ', array_map(static function (array $campaign) use ($locale): string {
            $varNames = array_values(array_filter(array_map('strval', (array) ($campaign['var_names'] ?? []))));

            return __('app.robot_hint_campaign_line', [
                'name' => (string) ($campaign['name'] ?? $campaign['id'] ?? ''),
                'vars' => $varNames !== [] ? implode(' → ', $varNames) : __('app.robot_hint_no_vars', [], $locale),
            ], $locale);
        }, $campaigns));
    }

    /**
     * @return array<string, string>
     */
    private function localized(string $key): array
    {
        return $this->localizedWith($key, static fn (): array => []);
    }

    /**
     * @param  callable(string): array<string, string>  $replace
     * @return array<string, string>
     */
    private function localizedWith(string $key, callable $replace): array
    {
        $texts = [];

        foreach (self::LANGUAGES as $bitrixLang => $locale) {
            $texts[$bitrixLang] = __($key, $replace($locale), $locale);
        }

        return $texts;
    }

    private function deleteQuietly(Portal $portal, string $method, ?string $code, array $params = []): void
    {
        if ($code !== null) {
            if ($code === '') {
                return;
            }
            $params['CODE'] = $code;
        }

        try {
            $this->bitrix24Client->call($portal, $method, $params);
        } catch (Throwable) {
            // No existía: no es un error.
        }
    }
}
