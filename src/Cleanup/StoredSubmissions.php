<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Cleanup;

use Bpmore\FormMarshal\Detection\VerdictService;
use Bpmore\FormMarshal\Enforcement\SubmittedValues;
use DateTimeInterface;
use Statamic\Contracts\Forms\Form;
use Statamic\Contracts\Forms\Submission;
use Statamic\Contracts\Forms\SubmissionQueryBuilder;
use Statamic\Facades\FormSubmission;

final class StoredSubmissions
{
    public function __construct(private VerdictService $verdicts, private SubmittedValues $values)
    {
    }

    public function query(Form $form, string $site, string $status = 'finalized'): SubmissionQueryBuilder
    {
        return $form->querySubmissions()->where('site', $site)->whereStatus($status);
    }

    public function onSite(Form $form, string $site, string $id, string $status = 'finalized'): ?Submission
    {
        return $this->query($form, $site, $status)->where('id', $id)->first();
    }

    public function olderThan(Form $form, string $site, DateTimeInterface $cutoff): iterable
    {
        foreach ($this->query($form, $site, 'any')->orderBy('id')->lazy(200) as $submission) {
            if ($submission->date()->lessThan($cutoff)) {
                yield $submission;
            }
        }
    }

    public function redaction(Form $form, Submission $submission, array $reviewFields): array
    {
        $data = $submission->data()->all();
        $redacted = $this->values->review($form, $data, includeRetired: true)['redacted'];
        foreach ($reviewFields as $field) {
            $handle = $field['field'];
            $value = $data[$handle] ?? null;
            if ($value !== null && $value !== '' && $value !== [] && $value !== SubmittedValues::REDACTED) {
                $redacted[$handle] = SubmittedValues::REDACTED;
            }
        }

        return $redacted;
    }

    public function applyRedaction(Submission $submission, array $changes): void
    {
        foreach ($changes as $handle => $value) {
            $submission->set($handle, $value);
        }
        // Persist an existing record through its driver without re-running public submission guards.
        FormSubmission::save($submission);
    }

    public function valueSummary(Form $form, string $site): array
    {
        $window = min(1000, max(1, (int) config('form-marshal.enforcement.value_scan_window', 200)));
        $submissions = $this->query($form, $site)->orderBy('date', 'desc')->orderBy('id', 'desc')->limit($window)->get();
        $matched = $submissions->filter(fn (Submission $submission) => $this->hits($form, $submission) !== [])->count();

        return ['matched' => $matched, 'scanned' => $submissions->count()];
    }

    public function hits(Form $form, Submission $submission): array
    {
        return $this->values->review($form, $submission->data()->all(), includeRetired: true)['hits'];
    }

    public function review(Form $form, string $site): array
    {
        return $this->verdicts->forForm($form, $site);
    }
}
