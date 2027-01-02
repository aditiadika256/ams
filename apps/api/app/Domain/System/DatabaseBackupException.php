<?php

namespace App\Domain\System;

use RuntimeException;
use Throwable;

class DatabaseBackupException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $httpStatus = 500,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, previous: $previous);
    }
}
