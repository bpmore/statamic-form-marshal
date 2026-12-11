<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Commands;

use Bpmore\FormMarshal\Cleanup\StoredSubmissions;
use Bpmore\FormMarshal\Cleanup\SubmissionLock;
use Bpmore\FormMarshal\Enforcement\Edition;
use Bpmore\FormMarshal\Settings\RetentionSettings;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Statamic\Contracts\Forms\Form as FormContract;
use Statamic\Facades\Form;
use Statamic\Facades\Site;
use Throwable;

final class Purge extends Command
{
    protected $signature = 'form-marshal:purge {--dry-run : Show counts without deleting}';

    public function __construct()
    {
        parent::__construct();
        $this->setDescription(__('form-marshal::messages.purge_description'));
    }

    public function handle(Edition $edition, RetentionSettings $retention, StoredSubmissions $stored, SubmissionLock $lock): int
    {
        if (!$edition->canScanValues()) {
            $this->info(__('form-marshal::messages.purge_pro'));

            return self::SUCCESS;
        }
        $dry = (bool) $this->option('dry-run');
        $rows = [];
        $failed = false;
        $now = now('UTC')->toImmutable();

        foreach (Site::all() as $site) {
            foreach (Form::all() as $form) {
                $handle = $site->handle();
                try {
                    $days = $retention->read($form, $handle)['effectiveDays'];
                    if ($days === null) {
                        continue;
                    }
                    $run = function () use ($form, $handle, $now, $retention, $stored, $dry): ?array {
                        $days = $retention->read($form, $handle)['effectiveDays'];
                        if ($days === null) {
                            return null;
                        }

                        return $this->process($stored, $form, $handle, $days, $now, $dry);
                    };
                    $row = $dry ? $run() : $lock->run($form->handle(), $handle, $run);
                    if ($row !== null) {
                        $rows[] = $row;
                    }
                } catch (Throwable) {
                    $failed = true;
                    $this->error(__('form-marshal::messages.purge_failed', ['form' => $form->handle(), 'site' => $handle]));
                }
            }
        }

        if ($rows === []) {
            $this->info(__('form-marshal::messages.purge_no_rows'));
        } else {
            $this->table(array_map(fn (string $key) => __("form-marshal::messages.{$key}"),
                ['form', 'site', 'retention_days', 'cleanup_matched', 'cleanup_deleted']), $rows);
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function process(StoredSubmissions $stored, FormContract $form, string $site, int $days, CarbonImmutable $now, bool $dry): array
    {
        $cutoff = $now->subDays($days);
        $ids = [];
        $matched = $deleted = 0;
        foreach ($stored->olderThan($form, $site, $cutoff) as $submission) {
            ++$matched;
            if (!$dry) {
                $ids[] = (string) $submission->id();
            }
        }
        if (!$dry) {
            foreach ($ids as $id) {
                $record = $stored->onSite($form, $site, $id, 'any');
                if ($record && $record->date()->lessThan($cutoff) && $record->delete()) {
                    ++$deleted;
                }
            }
            logger()->info('Form Marshal retention purge finished.', [
                'form' => $form->handle(), 'site' => $site, 'days' => $days,
                'matched' => $matched, 'deleted' => $deleted,
            ]);
        }

        return [$form->handle(), $site, $days, $matched, $deleted];
    }
}
