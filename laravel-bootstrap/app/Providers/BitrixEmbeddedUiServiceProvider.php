<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

if (! function_exists('bxRoute')) {
    function bxRoute(string $name, array $extra = [], array $base = []): string
    {
        return route($name, array_replace($base, $extra));
    }
}

class BitrixEmbeddedUiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
    }

    public function boot(): void
    {
        view()->composer('*', static function (\Illuminate\Contracts\View\View $view): void {
            $request = request();
            $context = array_merge(
                $view->offsetExists('context') && is_array($view->offsetGet('context')) ? $view->offsetGet('context') : [],
            );
            $bitrixContext = array_merge(
                $view->offsetExists('bitrixContext') && is_array($view->offsetGet('bitrixContext')) ? $view->offsetGet('bitrixContext') : [],
            );
            $portal = $view->offsetExists('portal') ? $view->offsetGet('portal') : null;

            $domain = $request->input('DOMAIN')
                ?? $request->input('portal_domain')
                ?? $request->input('auth.domain')
                ?? ($context['portal_domain'] ?? ($bitrixContext['domain'] ?? null))
                ?? (is_object($portal) && isset($portal->portal_domain) ? $portal->portal_domain : null);

            $memberId = $request->input('MEMBER_ID')
                ?? $request->input('member_id')
                ?? $request->input('auth.member_id')
                ?? ($context['member_id'] ?? null)
                ?? (is_object($portal) && isset($portal->member_id) ? $portal->member_id : null);

            $lang = $request->input('LANG')
                ?? $request->input('LANGUAGE_ID')
                ?? ($context['lang'] ?? null)
                ?? app()->getLocale();

            $placement = $request->input('PLACEMENT') ?? ($bitrixContext['placement'] ?? null);

            $baseParams = collect([
                'portal_domain' => is_string($domain) && $domain !== '' ? $domain : null,
                'member_id' => is_string($memberId) && $memberId !== '' ? $memberId : null,
                'LANG' => is_string($lang) && $lang !== '' ? $lang : null,
                'PLACEMENT' => is_string($placement) && $placement !== '' ? $placement : null,
            ])->filter()->all();

            $view->with('baseParams', $baseParams);
        });
    }
}
