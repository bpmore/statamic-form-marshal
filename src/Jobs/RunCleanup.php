<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Jobs;

use Bpmore\FormMarshal\Cleanup\CleanupWork;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class RunCleanup implements ShouldQueue
{
    use Queueable;

    // A failed batch keeps its completed changes and requires a fresh preview.
    public int $tries = 1;

    public function __construct(private string $operation)
    {
    }

    public function handle(CleanupWork $cleanup): void
    {
        $cleanup->run($this->operation);
    }

    public function failed(): void
    {
        app(CleanupWork::class)->fail($this->operation);
    }
}
