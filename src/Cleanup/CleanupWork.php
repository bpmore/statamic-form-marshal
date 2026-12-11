<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Cleanup;

use Carbon\CarbonImmutable;
use RuntimeException;
use Statamic\Contracts\Forms\Form;
use Statamic\Facades\Form as Forms;
use Statamic\Facades\User;
use Throwable;

final class CleanupWork
{
    public function __construct(
        private CleanupStore $store,
        private CleanupAccess $access,
        private StoredSubmissions $submissions,
        private SubmissionLock $lock,
        private MetadataExport $export,
    ) {
    }

    public function run(string $id): void
    {
        $operation = $this->store->find($id);
        if (!$operation || !in_array($operation->status, ['planning', 'queued'], true)) {
            return;
        }
        $preparing = $operation->status === 'planning';
        if (!$this->store->transition($id, [$operation->status], $preparing ? 'preparing' : 'running')) {
            return;
        }

        try {
            $form = Forms::find($operation->form);
            $actor = User::find($operation->actor);
            if (!$form || !$actor || !$this->access->allows($form, $operation->site, $actor)) {
                throw new RuntimeException('The cleanup scope is unavailable.');
            }
            if ($preparing) {
                $this->prepare($form, $operation);
                return;
            }
            if ($operation->action === 'export') {
                $count = $this->export->write(
                    $form,
                    $operation->site,
                    $this->store->csvPath($id),
                    fn (array $progress) => $this->store->progress($id, $progress),
                );
                $this->finish($operation, ['changed' => $count]);
                return;
            }

            $this->lock->run($operation->form, $operation->site, fn () => $this->apply($form, $operation));
        } catch (Throwable) {
            $this->fail($id);
        }
    }

    public function fail(string $id): void
    {
        if ($this->store->transition($id, ['planning', 'preparing', 'queued', 'running'], 'failed')) {
            $this->store->releaseTargets($id);
            $row = $this->store->find($id);
            logger()->warning('Form Marshal cleanup stopped.', [
                'action' => $row->action, 'form' => $row->form, 'site' => $row->site,
                'matched' => (int) $row->total, 'affected' => (int) $row->changed,
            ]);
        }
    }

    private function prepare(Form $form, object $operation): void
    {
        $redact = $operation->action === 'redact';
        $verdict = $redact ? $this->submissions->review($form, $operation->site) : null;
        $inventory = $redact
            ? $this->submissions->query($form, $operation->site)->orderBy('id')->lazy(200)
            : $this->submissions->olderThan($form, $operation->site, CarbonImmutable::createFromTimestampUTC($operation->cutoff));

        $checked = 0;
        $ids = [];
        foreach ($inventory as $submission) {
            if (!$redact || $this->submissions->redaction($form, $submission, $verdict['reviewFields']) !== []) {
                $ids[] = (string) $submission->id();
            }
            if (++$checked % 100 === 0) {
                $this->store->appendTargets($operation->id, $ids);
                $this->store->progress($operation->id, ['checked' => $checked]);
                $ids = [];
            }
        }
        $this->store->appendTargets($operation->id, $ids);
        $this->store->transition($operation->id, ['preparing'], 'ready', [
            'checked' => $checked,
            'total' => $this->store->targetCount($operation->id),
            'fingerprint' => $verdict['policyFingerprint'] ?? null,
        ]);
    }

    private function apply(Form $form, object $operation): void
    {
        $redact = $operation->action === 'redact';
        $reviewFields = [];
        if ($redact) {
            $verdict = $this->submissions->review($form, $operation->site);
            if ($verdict['policyFingerprint'] !== $operation->fingerprint) {
                throw new RuntimeException('The form or its detection policy changed after preview.');
            }
            $reviewFields = $verdict['reviewFields'];
        }
        $cutoff = $redact ? null : CarbonImmutable::createFromTimestampUTC($operation->cutoff);
        $processed = $changed = 0;
        try {
            foreach ($this->store->targetsFor($operation->id) as $id) {
                $submission = $this->submissions->onSite($form, $operation->site, $id, $redact ? 'finalized' : 'any');
                if ($submission && $redact) {
                    $patch = $this->submissions->redaction($form, $submission, $reviewFields);
                    if ($patch !== []) {
                        $this->submissions->applyRedaction($submission, $patch);
                        ++$changed;
                    }
                } elseif ($submission && $submission->date()->lessThan($cutoff) && $submission->delete()) {
                    ++$changed;
                }
                if (++$processed % 20 === 0) {
                    $this->store->progress($operation->id, compact('processed', 'changed'));
                }
            }
        } finally {
            $this->store->progress($operation->id, compact('processed', 'changed'));
        }
        $this->finish($operation, []);
    }

    private function finish(object $operation, array $counts): void
    {
        $this->store->transition($operation->id, ['running'], 'complete', $counts);
        $this->store->releaseTargets($operation->id);
        $row = $this->store->find($operation->id);
        logger()->info('Form Marshal cleanup finished.', [
            'action' => $row->action, 'form' => $row->form, 'site' => $row->site,
            'matched' => (int) $row->total, 'affected' => (int) $row->changed,
        ]);
    }
}
