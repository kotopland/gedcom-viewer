<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class HandleLocale
{
    /**
     * Supported application locales.
     *
     * @var array<int, string>
     */
    public const SUPPORTED_LOCALES = ['en', 'nb'];

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $this->resolveLocale($request);
        app()->setLocale($locale);

        return $next($request);
    }

    private function resolveLocale(Request $request): string
    {
        $queryLocale = $request->query('lang');
        if (is_string($queryLocale)) {
            $normalized = $this->normalizeLocale($queryLocale);
            if ($normalized !== null) {
                return $normalized;
            }
        }

        $cookieLocale = $request->cookie('locale');
        if (is_string($cookieLocale)) {
            $normalized = $this->normalizeLocale($cookieLocale);
            if ($normalized !== null) {
                return $normalized;
            }
        }

        $acceptLanguage = $request->getPreferredLanguage(['nb', 'no', 'nn', 'en']);
        if (is_string($acceptLanguage)) {
            $normalized = $this->normalizeLocale($acceptLanguage);
            if ($normalized !== null) {
                return $normalized;
            }
        }

        return config('app.locale', 'en') === 'nb' ? 'nb' : 'en';
    }

    private function normalizeLocale(string $locale): ?string
    {
        $clean = strtolower(trim(explode('_', explode('-', $locale)[0])[0]));

        if (in_array($clean, ['nb', 'no', 'nn'], true)) {
            return 'nb';
        }

        if ($clean === 'en') {
            return 'en';
        }

        return null;
    }
}
