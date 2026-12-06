<?php

namespace App\CalibrationSessions;

use Illuminate\Contracts\Debug\ShouldntReport;
use RuntimeException;

final class SaveExternalCalibrationSessionChangesException extends RuntimeException implements ShouldntReport
{
    public static function missingCalibration(): self
    {
        return new self('The calibration does not exist.');
    }

    public static function invalidMethod(): self
    {
        return new self('Only an external calibration session can save these changes.');
    }

    public static function invalidSessionStatus(): self
    {
        return new self('Only an in-progress external calibration session can be saved.');
    }

    public static function invalidDates(): self
    {
        return new self('Calibration Date and Calibration Due must both be empty or valid dates.');
    }

    public static function dueBeforeDate(): self
    {
        return new self('Calibration Due cannot be earlier than Calibration Date.');
    }

    public static function vendorTooLong(): self
    {
        return new self('The vendor name may not be longer than 255 characters.');
    }

    public static function resumeTooLong(): self
    {
        return new self('Resume must be 5000 characters or fewer.');
    }
}
