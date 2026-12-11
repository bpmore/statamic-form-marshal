<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Cleanup;

use Bpmore\FormMarshal\Incidents\OperationalDatabase;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

final class CleanupStore
{
    private const OPERATIONS = 'form_marshal_cleanup';
    private const TARGETS = 'form_marshal_cleanup_targets';

    public function __construct(private OperationalDatabase $database)
    {
    }

    public function create(string $form, string $site, string $actor, string $action, ?int $days): string
    {
        $id = (string) Str::uuid7();
        $this->operations()->insert([
            'id' => $id, 'form' => $form, 'site' => $site, 'actor' => $actor, 'action' => $action,
            'days' => $days, 'cutoff' => $days ? now('UTC')->subDays($days)->getTimestamp() : null,
            'status' => $action === 'export' ? 'queued' : 'planning',
            'created_at' => now()->getTimestamp(), 'updated_at' => now()->getTimestamp(),
        ]);

        return $id;
    }

    public function find(string $id): ?object
    {
        return $this->operations()->where('id', $id)->first();
    }

    public function latestFor(string $form, string $site, string $actor): ?object
    {
        return $this->operations()->where(compact('form', 'site', 'actor'))->orderByDesc('id')->first();
    }

    public function transition(string $id, array $from, string $status, array $updates = []): bool
    {
        return $this->operations()->where('id', $id)->whereIn('status', $from)->update([
            ...$updates, 'status' => $status, 'updated_at' => now()->getTimestamp(),
        ]) === 1;
    }

    public function progress(string $id, array $counts): void
    {
        $this->operations()->where('id', $id)->update([...$counts, 'updated_at' => now()->getTimestamp()]);
    }

    public function appendTargets(string $id, array $submissionIds): void
    {
        if ($submissionIds !== []) {
            $this->targets()->insertOrIgnore(array_map(fn (string $submission) => [
                'operation' => $id, 'submission' => $submission,
            ], $submissionIds));
        }
    }

    public function targetCount(string $id): int
    {
        return $this->targets()->where('operation', $id)->count();
    }

    public function targetsFor(string $id): iterable
    {
        return $this->targets()->where('operation', $id)->orderBy('submission')->lazy(200)->pluck('submission');
    }

    public function releaseTargets(string $id): void
    {
        $this->targets()->where('operation', $id)->delete();
    }

    public function prune(): void
    {
        if ((config('form-marshal.incidents.connection') === null && !File::exists($this->database->path()))
            || !$this->database->connection()->getSchemaBuilder()->hasTable(self::OPERATIONS)) {
            return;
        }
        $old = now()->subDays(7)->getTimestamp();
        $incomplete = now()->subDay()->getTimestamp();
        $stale = $this->operations()->where(function (Builder $query) use ($old, $incomplete): void {
            $query->where('updated_at', '<', $old)->orWhere(function (Builder $query) use ($incomplete): void {
                $query->whereIn('status', ['planning', 'preparing', 'ready', 'queued', 'running', 'pruning'])
                    ->where('updated_at', '<', $incomplete);
            });
        });
        foreach ($stale->orderBy('id')->limit(500)->get(['id', 'status', 'updated_at']) as $row) {
            $claimed = $this->operations()->where('id', $row->id)->where('status', $row->status)
                ->where('updated_at', $row->updated_at)->update(['status' => 'pruning']);
            if (!$claimed && $row->status !== 'pruning') {
                continue;
            }
            $this->releaseTargets($row->id);
            $csv = $this->csvPath($row->id);
            File::delete([$csv, $csv . '.tmp']);
            $this->operations()->where('id', $row->id)->delete();
        }
    }

    public function csvPath(string $id): string
    {
        abort_unless(Str::isUuid($id), 404);

        return storage_path("form-marshal/exports/{$id}.csv");
    }

    private function operations(): Builder
    {
        return $this->table(self::OPERATIONS, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('form', 191);
            $table->string('site', 191);
            $table->string('actor', 191);
            $table->string('action', 20);
            $table->unsignedInteger('days')->nullable();
            $table->unsignedBigInteger('cutoff')->nullable();
            $table->string('status', 20);
            $table->string('fingerprint', 64)->nullable();
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('checked')->default(0);
            $table->unsignedInteger('processed')->default(0);
            $table->unsignedInteger('changed')->default(0);
            $table->unsignedBigInteger('created_at');
            $table->unsignedBigInteger('updated_at')->index();
            $table->index(['form', 'site', 'actor']);
        });
    }

    private function targets(): Builder
    {
        return $this->table(self::TARGETS, function (Blueprint $table): void {
            $table->uuid('operation');
            $table->string('submission', 128);
            $table->primary(['operation', 'submission']);
        });
    }

    private function table(string $name, callable $definition): Builder
    {
        $connection = $this->database->connection();
        $schema = $connection->getSchemaBuilder();
        if (!$schema->hasTable($name)) {
            try {
                $schema->create($name, $definition);
            } catch (QueryException $failure) {
                if (!$schema->hasTable($name)) {
                    throw $failure;
                }
            }
        }

        return $connection->table($name);
    }
}
