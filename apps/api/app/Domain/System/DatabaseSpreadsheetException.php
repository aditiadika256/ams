<?php

namespace App\Domain\System;

use RuntimeException;

class DatabaseSpreadsheetException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $httpStatus = 422,
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }
}
