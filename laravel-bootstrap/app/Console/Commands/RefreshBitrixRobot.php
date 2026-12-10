<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Portal;
use App\Services\Bitrix24\Bitrix24RobotService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Sustituye a scripts/fix-and-register-robot.php y fix-reinstall-robot-and-clean-bitrix-ui.php.
 */
class RefreshBitrixRobot extends Command
{
    protected $signature = 'bitrix24:robot:refresh {portal? : id o dominio del portal; sin valor, todos los instalados}';

    protected $description = 'Vuelve a registrar el robot de SipCaller en Bitrix24 con las campañas actuales';

    public function handle(Bitrix24RobotService $robotService): int
    {
        $portals = $this->portals();

        if ($portals->isEmpty()) {
            $this->error('No se encontró ningún portal instalado.');

            return self::FAILURE;
        }

        $failed = 0;

        foreach ($portals as $portal) {
            try {
                $robotService->reRegister($portal);
                $this->info("#{$portal->id} {$portal->portal_domain}: robot actualizado.");
            } catch (Throwable $e) {
                $failed++;
                $this->error("#{$portal->id} {$portal->portal_domain}: {$e->getMessage()}");
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return Collection<int, Portal>
     */
    private function portals()
    {
        $target = (string) $this->argument('portal');
        $query = Portal::query()->whereNull('uninstalled_at');

        if ($target !== '') {
            $query->where(fn ($q) => $q->where('portal_domain', $target)->orWhere('id', ctype_digit($target) ? (int) $target : 0));
        }

        return $query->orderBy('id')->get();
    }
}
