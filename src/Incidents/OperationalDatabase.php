<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Incidents;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

final class OperationalDatabase
{
    private const CONNECTION = 'form_marshal_local';

    public function connection(): Connection
    {
        if ($name = config('form-marshal.incidents.connection')) {
            return DB::connection($name);
        }

        $path = $this->path();
        File::ensureDirectoryExists(dirname($path), 0700);
        if (!is_file($path) && ($file = @fopen($path, 'x'))) {
            chmod($path, 0600);
            fclose($file);
        }
        config(['database.connections.' . self::CONNECTION => [
            'driver' => 'sqlite',
            'database' => $path,
            'prefix' => '',
            'busy_timeout' => 5000,
        ]]);

        return DB::connection(self::CONNECTION);
    }

    public function path(): string
    {
        return storage_path('form-marshal/incidents.sqlite');
    }
}
