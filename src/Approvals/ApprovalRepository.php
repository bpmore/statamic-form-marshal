<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Approvals;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Statamic\Facades\YAML;

final class ApprovalRepository
{
    public function __construct(private Filesystem $files, private string $directory)
    {
    }

    public function latest(string $form, string $kind): ?array
    {
        $records = $this->history($form, $kind);

        return $records === [] ? null : $records[array_key_last($records)];
    }

    public function history(string $form, string $kind): array
    {
        $file = $this->path($form, $kind);
        if (!$this->files->isFile($file)) {
            return [];
        }

        $data = YAML::parse($this->files->get($file));
        $records = $data['records'] ?? null;
        if (!is_array($records) || !array_is_list($records)) {
            throw new RuntimeException('Invalid Form Marshal approval history.');
        }

        return $records;
    }

    public function append(string $form, string $kind, array $record, callable $checkCurrent): void
    {
        $this->update($form, $kind, function (array $records) use ($form, $record, $checkCurrent): array {
            $checkCurrent();
            $records[] = ['id' => (string) Str::uuid(), 'form' => $form, ...$record];

            return $records;
        });
    }

    public function invalidateChanged(string $form, string $kind, bool $applicable, string $hash): void
    {
        $this->update($form, $kind, function (array $records) use ($applicable, $hash): array {
            $index = array_key_last($records);
            $latest = $records[$index] ?? null;
            if ($latest && empty($latest['voided_at']) && (!$applicable || ($latest['blueprint_hash'] ?? null) !== $hash)) {
                $records[$index]['voided_at'] = now('UTC')->toIso8601String();
            }

            return $records;
        });
    }

    private function update(string $form, string $kind, callable $change): void
    {
        $path = $this->path($form, $kind);
        $lockDirectory = storage_path('form-marshal/approval-locks');
        $this->files->ensureDirectoryExists($lockDirectory);
        $lock = fopen($lockDirectory . '/' . hash('sha256', $path) . '.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('Could not lock Form Marshal approval history.');
        }

        try {
            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException('Could not lock Form Marshal approval history.');
            }
            $before = $this->history($form, $kind);
            $records = $change($before);
            if ($records !== $before) {
                $this->files->ensureDirectoryExists(dirname($path));
                $this->files->replace($path, YAML::dump(['records' => $records]));
            }

        } finally {
            fclose($lock);
        }
    }

    private function path(string $form, string $kind): string
    {
        if (!preg_match('/^[a-z0-9_-]+$/iD', $form) || !in_array($kind, ['exceptions', 'acknowledgements'], true)) {
            throw new InvalidArgumentException('Invalid Form Marshal approval handle.');
        }

        return "{$this->directory}/{$kind}/{$form}.yaml";
    }
}
