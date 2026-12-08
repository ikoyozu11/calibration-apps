<?php

use App\Livewire\Concerns\ClampsPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class ClampsPaginationHarness
{
    use ClampsPagination;

    /** @var array<string, mixed> */
    public array $paginators = [];

    public function getPage(string $pageName = 'page'): mixed
    {
        return $this->paginators[$pageName] ?? 1;
    }

    public function setPage(mixed $page, string $pageName = 'page'): void
    {
        $this->paginators[$pageName] = $page;
    }

    /**
     * @param  Closure(int, int): LengthAwarePaginator  $paginate
     * @param  Closure(): int  $total
     */
    public function run(Closure $paginate, Closure $total, int $perPage, string $pageName = 'page'): LengthAwarePaginator
    {
        return $this->paginateWithValidPage($paginate, $total, $perPage, $pageName);
    }
}

beforeEach(function (): void {
    Schema::create('pagination_probe', function (Blueprint $table): void {
        $table->id();
        $table->string('bucket');
        $table->string('label');
    });

    foreach (range(1, 25) as $id) {
        DB::table('pagination_probe')->insert([
            'id' => $id,
            'bucket' => 'matching',
            'label' => 'needle-'.$id,
        ]);
    }

    foreach (range(26, 30) as $id) {
        DB::table('pagination_probe')->insert([
            'id' => $id,
            'bucket' => 'unrelated',
            'label' => 'other-'.$id,
        ]);
    }
});

afterEach(function (): void {
    Schema::dropIfExists('pagination_probe');
});

function paginationProbeQuery(): Builder
{
    return DB::table('pagination_probe')
        ->where('bucket', 'matching')
        ->where('label', 'like', 'needle-%')
        ->orderBy('id');
}

function runPaginationProbe(ClampsPaginationHarness $harness, string $pageName = 'page'): LengthAwarePaginator
{
    return $harness->run(
        fn (int $page, int $total): LengthAwarePaginator => paginationProbeQuery()->paginate(10, ['*'], $pageName, $page, $total),
        fn (): int => paginationProbeQuery()->getCountForPagination(),
        10,
        $pageName,
    );
}

it('clamps extreme pages before the record offset query and preserves filtered results', function (): void {
    $queries = [];

    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        $queries[] = [
            'sql' => strtolower($query->sql),
            'bindings' => $query->bindings,
        ];
    });

    $harness = new ClampsPaginationHarness;
    $harness->paginators['page'] = '1000000';
    $paginator = runPaginationProbe($harness);

    $countQueries = array_values(array_filter(
        $queries,
        static fn (array $query): bool => str_contains($query['sql'], 'count('),
    ));
    $recordQueries = array_values(array_filter(
        $queries,
        static fn (array $query): bool => str_contains($query['sql'], 'limit'),
    ));

    expect($paginator->currentPage())->toBe(3)
        ->and($paginator->lastPage())->toBe(3)
        ->and($paginator->total())->toBe(25)
        ->and($paginator->getCollection()->pluck('id')->all())->toBe([21, 22, 23, 24, 25])
        ->and($countQueries)->toHaveCount(1)
        ->and($recordQueries)->toHaveCount(1)
        ->and($recordQueries[0]['bindings'])->not->toContain(1000000)
        ->and($recordQueries[0]['sql'])->toMatch('/offset\s+20/');
});

it('normalizes invalid pages and keeps named paginators independent', function (): void {
    foreach ([0, -4, 'not-a-page'] as $invalidPage) {
        $harness = new ClampsPaginationHarness;
        $harness->paginators['page'] = $invalidPage;
        $paginator = runPaginationProbe($harness);

        expect($paginator->currentPage())->toBe(1);
    }

    $harness = new ClampsPaginationHarness;
    $harness->paginators = [
        'reportPage' => '999999999999999999999999',
        'historyPage' => 2,
    ];
    $paginator = runPaginationProbe($harness, 'reportPage');

    expect($paginator->currentPage())->toBe(3)
        ->and($harness->paginators['reportPage'])->toBe(3)
        ->and($harness->paginators['historyPage'])->toBe(2);
});

it('uses page one and the existing empty result for zero-result datasets', function (): void {
    $harness = new ClampsPaginationHarness;
    $harness->paginators['page'] = 1000000;

    $paginator = $harness->run(
        fn (int $page, int $total): LengthAwarePaginator => DB::table('pagination_probe')
            ->where('bucket', 'missing')
            ->paginate(10, ['*'], 'page', $page, $total),
        fn (): int => DB::table('pagination_probe')->where('bucket', 'missing')->getCountForPagination(),
        10,
    );

    expect($paginator->currentPage())->toBe(1)
        ->and($paginator->lastPage())->toBe(1)
        ->and($paginator->total())->toBe(0)
        ->and($paginator->getCollection())->toBeEmpty();
});

it('rechecks the total when records disappear between count and retrieval', function (): void {
    $countCalls = 0;

    $paginator = (new ClampsPaginationHarness)->run(
        function (int $page, int $total): LengthAwarePaginator {
            DB::table('pagination_probe')->where('bucket', 'matching')->delete();

            return paginationProbeQuery()->paginate(10, ['*'], 'page', $page, $total);
        },
        function () use (&$countCalls): int {
            $countCalls++;

            return paginationProbeQuery()->getCountForPagination();
        },
        10,
    );

    expect($countCalls)->toBe(2)
        ->and($paginator->currentPage())->toBe(1)
        ->and($paginator->total())->toBe(0)
        ->and($paginator->getCollection())->toBeEmpty();
});
