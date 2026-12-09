<?php

namespace App\CalibrationSessions;

use Illuminate\Contracts\Debug\ShouldntReport;
use RuntimeException;

class SaveCalibrationSessionChangesException extends RuntimeException implements ShouldntReport
{
    public function __construct(string $message, public readonly ?string $resultKey = null)
    {
        parent::__construct($message);
    }

    public static function invalidResultMutation(string $resultKey, string $message): self
    {
        return new self($message, $resultKey);
    }

    public static function staleBaseline(): self
    {
        return new self('This calibration session has changed elsewhere. Your pending changes were not saved.');
    }

    public static function invalidBaseline(): self
    {
        return new self('The calibration save could not verify the current session state.');
    }

    public static function invalidSession(): self
    {
        return new self('Only an in-progress internal calibration session can save these changes.');
    }
}
