<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
    }

    public function boot(): void
    {
        Model::shouldBeStrict($this->app->isLocal());

        if (! function_exists('bxRoute')) {
            function bxRoute(string $name, array $extra = [], array $base = []): string
            {
                return route($name, array_replace($base, $extra));
            }
        }

        view()->composer('*', static function (\Illuminate\View\View $view): void {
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
