<?php

declare(strict_types=1);

namespace App\Services\Bitrix24;

use RuntimeException;

/**
 * Una instalación entrante choca con un portal ya guardado (mismo member_id con otro
 * dominio, o mismo dominio con otro member_id). Se rechaza en lugar de sobrescribir.
 */
class PortalInstallationConflict extends RuntimeException
{
}
