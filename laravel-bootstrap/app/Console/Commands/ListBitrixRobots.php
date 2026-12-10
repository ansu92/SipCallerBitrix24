<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Portal;
use App\Services\Bitrix24\Bitrix24Client;
use Illuminate\Console\Command;

/**
 * Sustituye a scripts/diag-robot.php.
 */
class ListBitrixRobots extends Command
{
    protected $signature = 'bitrix24:robot:list {portal : id o dominio del portal}';

    protected $description = 'Muestra los robots que la app tiene registrados en un portal de Bitrix24';

    public function handle(Bitrix24Client $client): int
    {
        $target = (string) $this->argument('portal');
        $portal = Portal::query()
            ->where('portal_domain', $target)
            ->orWhere('id', ctype_digit($target) ? (int) $target : 0)
            ->first();

        if ($portal === null) {
            $this->error('Portal no encontrado.');

            return self::FAILURE;
        }

        $this->line(json_encode($client->call($portal, 'bizproc.robot.list')['result'] ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}
