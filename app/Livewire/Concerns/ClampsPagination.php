<?php

namespace App\Livewire\Concerns;

use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

trait ClampsPagination
{
    /**
     * Resolve a requested paginator page before executing its offset query.
     *
     * The total and record queries are intentionally separate. The paginator
     * receives the known total so Laravel does not count the same filtered
     * query a second time.
     *
     * @param  Closure(int, int): LengthAwarePaginator  $paginate
     * @param  Closure(): int  $total
     */
    protected function paginateWithValidPage(
        Closure $paginate,
        Closure $total,
        int $perPage,
        string $pageName = 'page',
    ): LengthAwarePaginator {
        $perPage = max(1, $perPage);
        $totalRows = max(0, (int) $total());
        $lastPage = max((int) ceil($totalRows / $perPage), 1);
        $requestedPage = $this->normalizePaginationPage($this->getPage($pageName));
        $page = min($requestedPage, $lastPage);

        if ($this->normalizePaginationPage($this->getPage($pageName)) !== $page) {
            $this->setPage($page, $pageName);
        }

        $paginator = $paginate($page, $totalRows);

        if ($paginator->isEmpty() && $totalRows > 0) {
            $refreshedTotal = max(0, (int) $total());
            $refreshedLastPage = max((int) ceil($refreshedTotal / $perPage), 1);
            $refreshedPage = min($this->normalizePaginationPage($this->getPage($pageName)), $refreshedLastPage);

            if ($refreshedTotal !== $totalRows || $refreshedPage !== $page) {
                if ($this->normalizePaginationPage($this->getPage($pageName)) !== $refreshedPage) {
                    $this->setPage($refreshedPage, $pageName);
                }

                return $paginate($refreshedPage, $refreshedTotal);
            }
        }

        return $paginator;
    }

    private function normalizePaginationPage(mixed $page): int
    {
        if (is_int($page)) {
            return max(1, $page);
        }

        if (! is_string($page) || preg_match('/\A[0-9]+\z/D', $page) !== 1) {
            return 1;
        }

        $normalized = ltrim($page, '0');

        if ($normalized === '') {
            return 1;
        }

        $maximum = (string) PHP_INT_MAX;

        if (strlen($normalized) > strlen($maximum)
            || (strlen($normalized) === strlen($maximum) && strcmp($normalized, $maximum) > 0)) {
            return PHP_INT_MAX;
        }

        return max(1, (int) $normalized);
    }
}
