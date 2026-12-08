<?php

it('uses the mounted Livewire paginator instead of browser navigation', function (): void {
    $template = file_get_contents(dirname(__DIR__, 2).'/resources/views/vendor/pagination/management-tailwind.blade.php');

    expect($template)->not->toBeFalse()
        ->toContain("wire:click.prevent=\"previousPage('{{ \$paginator->getPageName() }}')\"")
        ->toContain("wire:click.prevent=\"nextPage('{{ \$paginator->getPageName() }}')\"")
        ->not->toContain('href="{{ $paginator->previousPageUrl() }}" rel="prev"')
        ->not->toContain('href="{{ $paginator->nextPageUrl() }}" rel="next"');
});

it('passes the paginator name to the existing Livewire pagination actions', function (): void {
    $template = file_get_contents(dirname(__DIR__, 2).'/resources/views/vendor/pagination/management-tailwind.blade.php');
    $reports = file_get_contents(dirname(__DIR__, 2).'/resources/views/components/calibration-reports-table.blade.php');

    expect($template)->not->toBeFalse()
        ->and($reports)->not->toBeFalse()
        ->and($template)->toContain('$paginator->getPageName()')
        ->and($reports)->toContain("gotoPage({{ \$reportRows->currentPage() - 1 }}, 'reportPage')")
        ->and($reports)->toContain("gotoPage({{ \$reportRows->currentPage() + 1 }}, 'reportPage')");
});
