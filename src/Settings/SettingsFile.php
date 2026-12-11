<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Settings;

use Illuminate\Filesystem\Filesystem;
use RuntimeException;
use Statamic\Facades\YAML;

final class SettingsFile
{
    public function __construct(private Filesystem $files, private string $path)
    {
    }

    public function read(): array
    {
        if (!$this->files->isFile($this->path)) {
            return [];
        }
        $settings = YAML::parse($this->files->get($this->path)) ?? [];
        if (!is_array($settings)) {
            throw new RuntimeException('Invalid Form Marshal settings.');
        }

        return $settings;
    }

    public function update(callable $change): void
    {
        $directory = storage_path('form-marshal');
        $this->files->ensureDirectoryExists($directory, 0700);
        $lock = fopen($directory . '/settings.lock', 'c');
        if (!$lock) {
            throw new RuntimeException('Could not open the Form Marshal settings lock.');
        }
        try {
            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException('Could not lock the Form Marshal settings.');
            }
            $this->files->ensureDirectoryExists(dirname($this->path));
            $this->files->replace($this->path, YAML::dump($change($this->read())));
        } finally {
            fclose($lock);
        }
    }
}
