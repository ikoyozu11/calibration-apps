<?php

use App\CalibrationSessions\SaveCalibrationSessionChanges;

it('normalizes ordinary pending state without losing meaningful values', function () {
    expect(SaveCalibrationSessionChanges::normalizeState([
        'calibration_date' => '2026-11-26',
        'calibration_due' => '2027-11-26',
        'resume' => '',
        'environment' => [
            '2' => '63.0',
            '1' => '',
        ],
        'activities' => ['5', 2, 5],
        'standards' => ['9', 3, 9],
        'results' => [
            's1p2creading' => '',
            's1p1caverage' => '10.00',
        ],
    ]))->toBe([
        'calibration_date' => '2026-11-26',
        'calibration_due' => '2027-11-26',
        'resume' => null,
        'environment' => [
            '1' => null,
            '2' => '63.0',
        ],
        'activities' => [2, 5],
        'standards' => [9, 3, 9],
        'results' => [
            's1p1caverage' => '10.00',
            's1p2creading' => null,
        ],
    ]);
});

it('keeps distinct numeric precision in the normalized state', function () {
    expect(SaveCalibrationSessionChanges::normalizeState([
        'results' => ['s1p1creading' => '10.0'],
    ]))->not->toBe(SaveCalibrationSessionChanges::normalizeState([
        'results' => ['s1p1creading' => '10.00'],
    ]));
});

it('does not mark never-persisted empty result cells as dirty', function () {
    expect(SaveCalibrationSessionChanges::hasStateChanges([
        'results' => [
            's1p1creading' => '',
            's1p2creading' => null,
        ],
    ], [
        'results' => [],
    ]))->toBeFalse();
});

it('detects a meaningful edit and clears the dirty state when reverted', function () {
    $baseline = [
        'environment' => ['1' => '20.0'],
        'standards' => [3, 9],
    ];

    expect(SaveCalibrationSessionChanges::hasStateChanges([
        'environment' => ['1' => '20.5'],
        'standards' => [3, 9],
    ], $baseline))->toBeTrue()
        ->and(SaveCalibrationSessionChanges::hasStateChanges($baseline, $baseline))->toBeFalse();
});

it('treats preloaded persisted standards as clean when sequence is unchanged', function () {
    expect(SaveCalibrationSessionChanges::hasStateChanges([
        'standards' => ['3', '9'],
    ], [
        'standards' => [3, 9],
    ]))->toBeFalse();
});

it('treats a standards reorder as dirty and clears it when reverted', function () {
    $baseline = ['standards' => [3, 9]];

    expect(SaveCalibrationSessionChanges::hasStateChanges([
        'standards' => [9, 3],
    ], $baseline))->toBeTrue()
        ->and(SaveCalibrationSessionChanges::hasStateChanges($baseline, $baseline))->toBeFalse();
});

it('keeps an unchanged initial form clean across empty values and preloaded standards', function () {
    expect(SaveCalibrationSessionChanges::hasStateChanges([
        'environment' => ['1' => '', '2' => null],
        'standards' => ['5', '6'],
        'results' => [
            's1p1creading' => '',
        ],
        'resume' => '',
    ], [
        'environment' => ['1' => null, '2' => null],
        'standards' => [5, 6],
        'results' => [],
        'resume' => null,
    ]))->toBeFalse();
});

it('ignores empty environment inputs for parameters absent from the persisted snapshot', function () {
    expect(SaveCalibrationSessionChanges::hasStateChanges([
        'environment' => [
            '1' => '',
            '2' => '',
        ],
    ], [
        'environment' => [],
    ]))->toBeFalse();
});

it('keeps an explicit environment clear dirty when a persisted value exists', function () {
    expect(SaveCalibrationSessionChanges::hasStateChanges([
        'environment' => ['1' => null],
    ], [
        'environment' => ['1' => '20.0'],
    ]))->toBeTrue();
});

it('recognizes saved ordinary progress without treating initial standards as progress', function () {
    expect(SaveCalibrationSessionChanges::hasPersistedProgress([
        'standards' => [3, 9, 12],
    ]))->toBeFalse()
        ->and(SaveCalibrationSessionChanges::hasPersistedProgress([
            'standards' => [3, 9, 12],
            'activities' => [5],
            'environment' => ['1' => '24'],
            'results' => ['s1p1creading' => '99'],
        ]))->toBeTrue();
});
