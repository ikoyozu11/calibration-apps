<?php

use App\CalibrationDueDateCalculator;

it('defaults a missing interval to twelve calendar months', function () {
    expect(app(CalibrationDueDateCalculator::class)->calculate('2026-12-02', null))
        ->toBe('2027-12-02');
});

it('uses a configured interval without replacing it with the default', function () {
    expect(app(CalibrationDueDateCalculator::class)->calculate('2026-12-02', 6))
        ->toBe('2027-06-02');
});

it('uses no-overflow calendar arithmetic for leap days and month ends', function () {
    $calculator = app(CalibrationDueDateCalculator::class);

    expect($calculator->calculate('2028-02-29', null))->toBe('2029-02-28')
        ->and($calculator->calculate('2026-01-31', 1))->toBe('2026-02-28');
});

it('rejects invalid configured intervals', function () {
    expect(fn (): string => app(CalibrationDueDateCalculator::class)->calculate('2026-12-02', 0))
        ->toThrow(InvalidArgumentException::class);
});
