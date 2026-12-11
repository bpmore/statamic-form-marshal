<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Approvals;

use Bpmore\FormMarshal\Detection\VerdictService;
use Bpmore\FormMarshal\Enforcement\Edition;
use Bpmore\FormMarshal\Notifications\ExceptionExpired;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Statamic\Contracts\Forms\Form;
use Statamic\Facades\Site;
use Statamic\Facades\User;
use Throwable;

final class ExpiryNotifications
{
    public function __construct(
        private ApprovalRepository $records,
        private ApprovalPolicy $policy,
        private VerdictService $verdicts,
        private Edition $edition,
        private PublishedFormCache $cache,
        private Filesystem $files,
    ) {
    }

    public function sendFor(Form $form): int
    {
        if (!$this->edition->canScanValues()) {
            return 0;
        }

        try {
            $record = $this->records->latest($form->handle(), 'exceptions');
            if (!$record || !empty($record['voided_at']) || !Str::isUuid($record['id'] ?? '') || !$this->policy->hasExpired($record)) {
                return 0;
            }

            return $this->deliver($form, $record);
        } catch (Throwable) {
            logger()->warning('Form Marshal could not process an expired exception.');

            return 0;
        }
    }

    private function deliver(Form $form, array $record): int
    {
        $directory = storage_path('form-marshal/expiry');
        $this->files->ensureDirectoryExists($directory, 0700);
        $path = $directory . '/' . $record['id'];
        $lock = fopen($path . '.lock', 'c');
        if ($lock === false) {
            return 0;
        }

        try {
            if (!flock($lock, LOCK_EX)) {
                return 0;
            }
            // An approval may have been replaced while this worker was waiting for the lock.
            $verdict = $this->verdicts->forForm($form, Site::default()->handle());
            $current = $this->policy->decision($form->handle(), $verdict);
            if ($current['status'] !== 'expired' || !$current['blocked'] || $current['record']['id'] !== $record['id']) {
                return 0;
            }
            $receipt = $this->files->isFile($path . '.json')
                ? json_decode($this->files->get($path . '.json'), true, flags: JSON_THROW_ON_ERROR)
                : ['invalidated' => false, 'sent' => []];

            if (!$receipt['invalidated']) {
                try {
                    $this->cache->invalidate($form->handle());
                    $receipt['invalidated'] = true;
                    $this->files->replace($path . '.json', json_encode($receipt, JSON_THROW_ON_ERROR));
                } catch (Throwable) {
                    logger()->warning('Form Marshal could not invalidate expired exception pages.');
                }
            }

            $sent = 0;
            foreach ($this->recipients($record) as $email) {
                $key = hash('sha256', $email);
                if (isset($receipt['sent'][$key])) {
                    continue;
                }
                try {
                    Notification::route('mail', $email)->notify(new ExceptionExpired((string) $form->title()));
                } catch (Throwable) {
                    logger()->warning('Form Marshal could not send an exception expiry notice.');
                    continue;
                }

                $receipt['sent'][$key] = true;
                $this->files->replace($path . '.json', json_encode($receipt, JSON_THROW_ON_ERROR));
                ++$sent;
            }

            return $sent;
        } finally {
            fclose($lock);
        }
    }

    private function recipients(array $record): array
    {
        $approver = isset($record['approved_by']) ? User::find($record['approved_by'])?->email() : null;
        $addresses = [$approver, ...(array) config('form-marshal.exceptions.notify', [])];
        $valid = array_filter($addresses, fn ($email) => is_string($email) && filter_var(trim($email), FILTER_VALIDATE_EMAIL));

        return array_unique(array_map(fn (string $email) => strtolower(trim($email)), $valid));
    }
}
