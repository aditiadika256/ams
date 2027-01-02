<?php

namespace App\Domain\System;

use RuntimeException;
use Symfony\Component\Process\Process;

class DatabaseBackupProcessRunner
{
    public function run(array $command, array $environment = [], ?int $timeoutSeconds = null): void
    {
        $process = new Process($command, env: $environment);
        $process->setTimeout($timeoutSeconds);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException('Database backup command failed.');
        }
    }
}
