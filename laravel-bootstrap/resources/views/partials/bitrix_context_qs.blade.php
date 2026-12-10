@php
    if (! isset($currentRouteName)) {
        $currentRouteName = request()->route()?->getName() ?: '';
    }
    if (! isset($domain)) {
        $domain = request()->input('DOMAIN')
            ?? request()->input('portal_domain')
            ?? request()->input('auth.domain')
            ?? ($context['portal_domain'] ?? ($bitrixContext['domain'] ?? null))
            ?? ($portal?->portal_domain ?? null);
    }
    if (! isset($memberId)) {
        $memberId = request()->input('MEMBER_ID')
            ?? request()->input('member_id')
            ?? request()->input('auth.member_id')
            ?? ($context['member_id'] ?? null)
            ?? ($portal?->member_id ?? null);
    }
    if (! isset($lang)) {
        $lang = request()->input('LANG')
            ?? request()->input('LANGUAGE_ID')
            ?? ($context['lang'] ?? null)
            ?? app()->getLocale();
    }
    if (! isset($placement)) {
        $placement = request()->input('PLACEMENT') ?? ($bitrixContext['placement'] ?? null);
    }
    if (! isset($baseParams)) {
        $baseParams = collect([
            'portal_domain' => is_string($domain) && $domain !== '' ? $domain : null,
            'member_id' => is_string($memberId) && $memberId !== '' ? $memberId : null,
            'LANG' => is_string($lang) && $lang !== '' ? $lang : null,
            'PLACEMENT' => is_string($placement) && $placement !== '' ? $placement : null,
            \App\Services\Portal\EmbeddedPortalContext::PARAM => request()->attributes->get(\App\Services\Portal\EmbeddedPortalContext::REQUEST_TOKEN),
        ])->filter()->all();
    }
@endphp
