<?php

declare(strict_types=1);

namespace App\Services\Bitrix24;

use App\Models\Portal;
use App\Models\SipCallerAccount;
use App\Services\SipCaller\SipCallerClient;
use App\Services\SipCaller\SipCallerSettingsService;
use Illuminate\Support\Facades\Log;

class Bitrix24RobotService
{
    public function __construct(
        private readonly Bitrix24Client $bitrix24Client,
        private readonly SipCallerClient $sipCallerClient,
        private readonly SipCallerSettingsService $sipCallerSettingsService,
    ) {
    }

    public function registerRobot(Portal $portal): array
    {
        return $this->bitrix24Client->call($portal, 'bizproc.robot.add', $this->basePayload(
            portal: $portal,
            code: (string) config('bitrix24.default_robot_code'),
            name: 'SipCaller Dispatch',
            description: 'Send CRM entities from Bitrix24 to SipCaller campaigns.',
            handler: route('bitrix24.robot.execute'),
            authUserId: $portal->bitrix_user_id,
            usePlacement: false,
        ));
    }

    public function registerActivity(Portal $portal): array
    {
        return $this->bitrix24Client->call($portal, 'bizproc.activity.add', $this->basePayload(
            portal: $portal,
            code: (string) config('bitrix24.default_activity_code'),
            name: 'SipCaller Activity',
            description: 'Workflow activity for SipCaller campaign dispatching.',
            handler: route('bitrix24.robot.execute'),
            authUserId: $portal->bitrix_user_id,
            usePlacement: true,
        ));
    }

    /**
     * @return array<string, string>
     */
    private function loadCampaignOptionsForPortal(Portal $portal): array
    {
        $account = $portal->sipCallerAccounts()->where('is_active', true)->first();
        $options = [];

        if (($account instanceof SipCallerAccount) && $account->account_id !== '' && $account->api_key_token !== '') {
            try {
                $response = $this->sipCallerClient->listCampaigns($account);
                $items = $this->sipCallerSettingsService->extractCampaignOptions($response);

                foreach ($items as $item) {
                    $label = trim((string) ($item['name'] ?? $item['id']));
                    $id = (string) ($item['id'] ?? '');

                    if ($id === '') {
                        continue;
                    }

                    $varNames = $item['var_names'] ?? [];
                    if (is_array($varNames) && $varNames !== []) {
                        $label .= '  ['.implode(' | ', $varNames).']';
                    }

                    $options[$id] = $label;
                }
            } catch (\Throwable $e) {
                Log::warning('SipCallerRobotService: no se pudieron cargar las campañas dinámicamente al registrar el robot', [
                    'portal_id' => $portal->id,
                    'account_id' => $account->id ?? null,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if ($options === []) {
            $options[''] = '(configura tu cuenta SipCaller y reinstala el robot para ver campañas)';
        }

        return $options;
    }

    private function buildVarNamesHintPerCampaigns(Portal $portal): string
    {
        $account = $portal->sipCallerAccounts()->where('is_active', true)->first();
        if (! $account instanceof SipCallerAccount) {
            return 'Configura primero la conexión SipCaller y vuelve a instalar el robot para ver las variables esperadas por campaña.';
        }

        try {
            $response = $this->sipCallerClient->listCampaigns($account);
            $items = $this->sipCallerSettingsService->extractCampaignOptions($response);

            if ($items === []) {
                return 'No se encontraron campañas activas en SipCaller. Crea una campaña y reinstala el robot.';
            }

            $lines = [];
            foreach ($items as $item) {
                $name = (string) ($item['name'] ?? 'Campaña');
                $varNames = is_array($item['var_names'] ?? null) ? array_values(array_filter(array_map('strval', $item['var_names']))) : [];
                $formatted = $varNames !== [] ? implode(' → ', $varNames) : '(sin variables)';
                $lines[] = '• '.$name.':  ORDEN = '.$formatted;
            }

            return implode('  ·  ', $lines);
        } catch (\Throwable $e) {
            Log::warning('SipCallerRobotService: no se pudo construir el hint de varNames por campaña', [
                'portal_id' => $portal->id,
                'account_id' => $account->id ?? null,
                'error' => $e->getMessage(),
            ]);

            return 'No se pudieron consultar las variables de SipCaller en este momento. Revisa tu conexión y reinstala el robot.';
        }
    }

    private function basePayload(Portal $portal, string $code, string $name, string $description, string $handler, ?int $authUserId = null, bool $usePlacement = false): array
    {
        $campaignOptions = $this->loadCampaignOptionsForPortal($portal);
        $varNamesHint = $this->buildVarNamesHintPerCampaigns($portal);

        $campaignProperty = [
            'Name' => 'SipCaller Campaign',
            'Type' => 'select',
            'Required' => 'Y',
            'Options' => $campaignOptions,
            'Multiple' => 'N',
            'Description' => 'Lista de campañas activas. Cada opción muestra sus variables (orden SipCaller) dentro de corchetes. Ej: "TEST [Balance | Name]" significa: variable 1 = Balance · variable 2 = Name. MÁS ABAJO introduce los valores EN EL MISMO ORDEN separados por COMA.',
        ];

        $payload = [
            'CODE' => $code,
            'HANDLER' => $handler,
            'AUTH_USER_ID' => (int) ($authUserId ?? config('bitrix24.default_auth_user_id')),
            'NAME' => $name,
            'DESCRIPTION' => $description,
            'PROPERTIES' => [
                'campaign_id' => $campaignProperty,
                'phone_number' => [
                    'Name' => 'Phone number',
                    'Type' => 'string',
                    'Required' => 'Y',
                ],
                'campaign_var_values_ordered' => [
                    'Name' => 'Variables SipCaller (orden campaña, separadas por COMA)',
                    'Type' => 'string',
                    'Required' => 'Y',
                    'Description' => 'UN SOLO CAMPO: introduce valores SEPARADOS POR COMA (,) en el MISMO ORDEN que muestra la campaña arriba en [v1|v2|...]. El ID de entidad y el tipo (Lead/Deal/Contact/Company) se capturan AUTOMÁTICAMENTE desde Bitrix (no hace falta configurarlos). Resumen hoy: '.$varNamesHint.'   Ej [Balance|Name] → {=UF_CRM_SALDO:lead}, {=TITLE:lead}',
                ],
            ],
        ];

        if ($usePlacement) {
            $payload['USE_PLACEMENT'] = 'Y';
            $payload['PLACEMENT_HANDLER'] = route('bitrix24.placement.robot');
        } else {
            $payload['USE_PLACEMENT'] = 'N';
        }

        return $payload;
    }
}
