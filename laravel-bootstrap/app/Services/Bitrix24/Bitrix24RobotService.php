<?php

declare(strict_types=1);

namespace App\Services\Bitrix24;

use App\Models\Portal;

class Bitrix24RobotService
{
    public function __construct(
        private readonly Bitrix24Client $bitrix24Client,
    ) {
    }

    public function registerRobot(Portal $portal): array
    {
        return $this->bitrix24Client->call($portal, 'bizproc.robot.add', $this->basePayload(
            code: (string) config('bitrix24.default_robot_code'),
            name: 'SipCaller Dispatch',
            description: 'Send CRM entities from Bitrix24 to SipCaller campaigns.',
            handler: route('bitrix24.robot.execute'),
        ));
    }

    public function registerActivity(Portal $portal): array
    {
        return $this->bitrix24Client->call($portal, 'bizproc.activity.add', $this->basePayload(
            code: (string) config('bitrix24.default_activity_code'),
            name: 'SipCaller Activity',
            description: 'Workflow activity for SipCaller campaign dispatching.',
            handler: route('bitrix24.robot.execute'),
        ));
    }

    private function basePayload(string $code, string $name, string $description, string $handler): array
    {
        return [
            'CODE' => $code,
            'HANDLER' => $handler,
            'AUTH_USER_ID' => config('bitrix24.default_auth_user_id'),
            'NAME' => $name,
            'DESCRIPTION' => $description,
            'USE_PLACEMENT' => 'Y',
            'PLACEMENT_HANDLER' => route('bitrix24.placement.robot'),
            'PROPERTIES' => [
                'campaign_id' => [
                    'Name' => 'SipCaller Campaign ID',
                    'Type' => 'string',
                    'Required' => 'Y',
                ],
                'phone_number' => [
                    'Name' => 'Phone number',
                    'Type' => 'string',
                    'Required' => 'Y',
                ],
                'contact_name' => [
                    'Name' => 'Contact name',
                    'Type' => 'string',
                ],
                'bitrix_entity_type_id' => [
                    'Name' => 'Bitrix entityTypeId',
                    'Type' => 'int',
                    'Required' => 'Y',
                ],
                'bitrix_entity_id' => [
                    'Name' => 'Bitrix entity id',
                    'Type' => 'int',
                    'Required' => 'Y',
                ],
                'result_field_code' => [
                    'Name' => 'Bitrix CRM field code for call result',
                    'Type' => 'string',
                ],
                'additional_variables_json' => [
                    'Name' => 'Additional variables as JSON object',
                    'Type' => 'string',
                ],
            ],
        ];
    }
}
