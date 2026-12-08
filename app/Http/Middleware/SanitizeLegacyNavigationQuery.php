<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SanitizeLegacyNavigationQuery
{
    private const MAX_PAGE = 1_000_000;

    /**
     * @var array<string, list<string>>
     */
    private const ROUTE_ALLOWLISTS = [
        'instruments.index' => ['nav_state'],
        'instruments.show' => ['nav_state', 'page'],
        'instruments.types.show' => ['nav_state', 'page'],
        'instruments.types.calibrations.start' => ['nav_state'],
        'calibrations.index' => ['tab', 'report_state', 'history_state', 'worklist_state'],
        'calibrations.report-detail' => ['nav_state', 'return_tab', 'tab'],
        'calibrations.show' => ['nav_state', 'return_tab', 'tab', 'completion_transition'],
    ];

    /**
     * Remove legacy raw navigation state before the Livewire page mounts.
     *
     * Only route-specific opaque state references and non-sensitive tab labels
     * are retained. Existing browser history and server access logs cannot be
     * retroactively sanitized by this redirect.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $routeName = $request->route()?->getName();

        if (! is_string($routeName) || ! array_key_exists($routeName, self::ROUTE_ALLOWLISTS)) {
            return $next($request);
        }

        $query = $request->query();
        $sanitized = $this->sanitize($routeName, $query);

        if ($query === $sanitized) {
            return $next($request);
        }

        $url = $request->url();
        $queryString = http_build_query($sanitized, '', '&', PHP_QUERY_RFC3986);

        if ($queryString !== '') {
            $url .= '?'.$queryString;
        }

        return redirect()->to($url);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, string>
     */
    private function sanitize(string $routeName, array $query): array
    {
        $sanitized = [];

        foreach (self::ROUTE_ALLOWLISTS[$routeName] as $key) {
            $value = $query[$key] ?? null;

            if (! is_string($value)) {
                continue;
            }

            if ($this->isNavigationToken($key)) {
                if (preg_match('/\A[a-f0-9]{64}\z/D', $value) === 1) {
                    $sanitized[$key] = $value;
                }

                continue;
            }

            if ($key === 'tab' && in_array($value, $this->allowedTabs($routeName), true)) {
                $sanitized[$key] = $value;

                continue;
            }

            if ($key === 'return_tab' && in_array($value, ['reports', 'history', 'start', 'calibrations'], true)) {
                $sanitized[$key] = $value;

                continue;
            }

            if ($key === 'completion_transition' && $value === '1') {
                $sanitized[$key] = $value;

                continue;
            }

            if ($key === 'page' && $this->isValidPage($value)) {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }

    private function isNavigationToken(string $key): bool
    {
        return in_array($key, ['nav_state', 'report_state', 'history_state', 'worklist_state'], true);
    }

    private function isValidPage(string $value): bool
    {
        if (preg_match('/\A[1-9][0-9]*\z/D', $value) !== 1) {
            return false;
        }

        $page = filter_var($value, FILTER_VALIDATE_INT);

        return $page !== false && $page <= self::MAX_PAGE;
    }

    /**
     * @return list<string>
     */
    private function allowedTabs(string $routeName): array
    {
        return $routeName === 'calibrations.index'
            ? ['reports', 'history', 'start']
            : ['detail', 'certificate', 'label'];
    }
}
