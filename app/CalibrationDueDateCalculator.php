<?php

namespace App;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

final class CalibrationDueDateCalculator
{
    public const DEFAULT_INTERVAL_MONTHS = 12;

    public function calculate(string $calibrationDate, ?int $configuredIntervalMonths): string
    {
        $months = $this->intervalMonths($configuredIntervalMonths);

        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $calibrationDate)
                ->addMonthsNoOverflow($months)
                ->format('Y-m-d');
        } catch (\Throwable $exception) {
            throw new InvalidArgumentException('Calibration Date must be a valid date.', previous: $exception);
        }
    }

    public function intervalMonths(?int $configuredIntervalMonths): int
    {
        if ($configuredIntervalMonths === null) {
            return self::DEFAULT_INTERVAL_MONTHS;
        }

        if ($configuredIntervalMonths < 1) {
            throw new InvalidArgumentException('The configured calibration interval is invalid.');
        }

        return $configuredIntervalMonths;
    }
}
