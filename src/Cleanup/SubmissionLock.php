<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Cleanup;

use Illuminate\Support\Facades\File;
use RuntimeException;

final class SubmissionLock
{
    public function run(string $form, string $site, callable $work): mixed
    {
        $directory = storage_path('form-marshal/cleanup-locks');
        File::ensureDirectoryExists($directory, 0700);
        $file = fopen($directory . '/' . hash('sha256', serialize([$form, $site])) . '.lock', 'c');
        if (!$file) {
            throw new RuntimeException('Could not open the submission cleanup lock.');
        }
        try {
            if (!flock($file, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Another cleanup is running for this form and site.');
            }

            return $work();
        } finally {
            fclose($file);
        }
    }
}
