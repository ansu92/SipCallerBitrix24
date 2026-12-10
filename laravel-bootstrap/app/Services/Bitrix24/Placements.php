<?php

declare(strict_types=1);

namespace App\Services\Bitrix24;

/**
 * Placements de Bitrix24 que abren la configuración del robot (antes la lista estaba
 * copiada en dos controladores, auditoría H4).
 */
final class Placements
{
    public const ROBOT = ['ROBOT_ACTIVITY', 'ROBOT', 'CRM_ROBOT_ACTIVITY', 'TASK_ROBOT_ACTIVITY', 'BIZPROC_ROBOT_ACTIVITY'];

    public static function isRobot(?string $placement): bool
    {
        return in_array(strtoupper(trim((string) $placement)), self::ROBOT, true);
    }
}
