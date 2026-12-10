<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Portal\EmbeddedPortalContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Model::shouldBeStrict($this->app->isLocal());

        $this->configureRateLimits();

        // Parámetros que llevan todos los enlaces de la UI embebida (bxRoute() en app/helpers.php).
        // Antes este composer estaba duplicado en BitrixEmbeddedUiServiceProvider y corría dos veces.
        view()->composer('*', static function (View $view): void {
            $request = request();
            $context = $view->offsetExists('context') ? (array) $view->offsetGet('context') : [];
            $bitrixContext = $view->offsetExists('bitrixContext') ? (array) $view->offsetGet('bitrixContext') : [];
            $portal = $view->offsetExists('portal') ? $view->offsetGet('portal') : null;

            $domain = $request->input('DOMAIN')
                ?? $request->input('portal_domain')
                ?? $request->input('auth.domain')
                ?? ($context['portal_domain'] ?? ($bitrixContext['domain'] ?? null))
                ?? (is_object($portal) ? ($portal->portal_domain ?? null) : null);

            $memberId = $request->input('MEMBER_ID')
                ?? $request->input('member_id')
                ?? $request->input('auth.member_id')
                ?? ($context['member_id'] ?? null)
                ?? (is_object($portal) ? ($portal->member_id ?? null) : null);

            $lang = $request->input('LANG')
                ?? $request->input('LANGUAGE_ID')
                ?? ($context['lang'] ?? null)
                ?? app()->getLocale();

            $placement = $request->input('PLACEMENT') ?? ($bitrixContext['placement'] ?? null);
            $ctx = $request->attributes->get(EmbeddedPortalContext::REQUEST_TOKEN);

            $view->with('baseParams', collect([
                'portal_domain' => is_string($domain) && $domain !== '' ? $domain : null,
                'member_id' => is_string($memberId) && $memberId !== '' ? $memberId : null,
                'LANG' => is_string($lang) && $lang !== '' ? $lang : null,
                'PLACEMENT' => is_string($placement) && $placement !== '' ? $placement : null,
                EmbeddedPortalContext::PARAM => is_string($ctx) && $ctx !== '' ? $ctx : null,
            ])->filter()->all());
        });
    }

    /**
     * Límites por minuto (auditoría S12). El robot se limita por portal y no por IP: Bitrix24
     * envía las ejecuciones de muchos portales desde las mismas IPs, y un proceso de negocio
     * sobre cientos de leads lanza cientos de llamadas seguidas.
     */
    private function configureRateLimits(): void
    {
        $limits = (array) config('bitrix24.rate_limits', []);

        RateLimiter::for('bitrix-robot', static fn (Request $request) => Limit::perMinute((int) ($limits['robot'] ?? 600))
            ->by('robot:'.($request->input('auth.member_id') ?: $request->input('auth.domain') ?: $request->ip())));

        RateLimiter::for('bitrix-lifecycle', static fn (Request $request) => Limit::perMinute((int) ($limits['lifecycle'] ?? 60))
            ->by('lifecycle:'.$request->ip()));

        RateLimiter::for('sipcaller-webhook', static fn (Request $request) => Limit::perMinute((int) ($limits['webhook'] ?? 600))
            ->by('webhook:'.($request->input('accountId') ?: $request->ip())));
    }
}
