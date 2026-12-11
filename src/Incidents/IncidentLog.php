<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Incidents;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;

final class IncidentLog
{
    public const TABLE = 'form_marshal_incidents';

    public function __construct(private OperationalDatabase $database)
    {
    }

    /** All fields come from the resolved form, site or detector. Submission values are never passed here. */
    public function record(string $form, string $site, array $hits, string $action): void
    {
        $at = now('UTC')->format('Y-m-d H:i:s');
        $records = [];
        foreach ($hits as $field => $detectors) {
            foreach ($detectors as $detector) {
                $records[] = [
                    'form' => $form,
                    'site' => $site,
                    'field' => $field ?: null,
                    'detector' => $detector,
                    'severity' => 'high',
                    'action' => $action,
                    'occurred_at' => $at,
                ];
            }
        }
        if ($records !== []) {
            $this->table()->insert($records);
        }
    }

    public function prune(): void
    {
        if (config('form-marshal.incidents.connection') === null && !File::exists($this->database->path())) {
            return;
        }

        $days = max(1, (int) config('form-marshal.incidents.keep_days', 365));
        $this->table()->where('occurred_at', '<', now('UTC')->subDays($days)->format('Y-m-d H:i:s'))->delete();
    }

    private function table(): Builder
    {
        $db = $this->database->connection();
        $schema = $db->getSchemaBuilder();
        if (!$schema->hasTable(self::TABLE)) {
            try {
                $schema->create(self::TABLE, function (Blueprint $table): void {
                    $table->id();
                    $table->string('form');
                    $table->string('site');
                    $table->string('field')->nullable();
                    $table->string('detector', 50);
                    $table->string('severity', 20);
                    $table->string('action', 20);
                    $table->timestamp('occurred_at')->index();
                    $table->index(['site', 'form']);
                });
            } catch (QueryException $error) {
                if (!$schema->hasTable(self::TABLE)) {
                    throw $error;
                }
            }
        }

        return $db->table(self::TABLE);
    }
}
