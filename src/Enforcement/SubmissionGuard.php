<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Enforcement;

use Bpmore\FormMarshal\Incidents\IncidentLog;
use Bpmore\FormMarshal\Jobs\NotifyExpiredException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Statamic\Contracts\Forms\Form;
use Statamic\Contracts\Forms\Submission;
use Throwable;

final class SubmissionGuard
{
    public function __construct(
        private FormAccess $access,
        private Edition $edition,
        private IncidentLog $incidents,
    ) {
    }

    /** Close the public route early and detect raw text before Statamic handles uploads. */
    public function inspectRequest(Request $request, Form $form): bool
    {
        $site = $this->access->siteFor($request);
        $this->rejectClosedForm($form, $site);

        if (!$this->edition->canScanValues() || $request->isPrecognitive()) {
            return false;
        }

        $review = app(SubmittedValues::class)->review($form, $request->input());
        if ($review['hits'] === []) {
            return false;
        }
        if ($this->redacts()) {
            return true;
        }

        $this->record($form, $site, $review['hits'], 'rejected');
        $this->rejectValues($review['fields']);
    }

    public function inspectSubmission(Submission $submission): void
    {
        $form = $submission->form();
        $site = $submission->site()->handle();
        $this->rejectClosedForm($form, $site, (string) $submission->id());

        if (!$this->edition->canScanValues()) {
            return;
        }

        $review = app(SubmittedValues::class)->review($form, $submission->data()->all());
        if ($review['hits'] === []) {
            return;
        }

        $redact = $this->redacts();
        $recorded = $this->record($form, $site, $review['hits'], $redact ? 'redacted' : 'rejected');
        if (!$redact || !$recorded) {
            $this->rejectValues($review['fields']);
        }
        foreach ($review['redacted'] as $field => $value) {
            $submission->set($field, $value);
        }
        $this->discardRequestInput();
    }

    private function rejectClosedForm(Form $form, string $site, ?string $submissionId = null): void
    {
        $status = $this->access->status($form, $site);
        if (!$status['blocked']) {
            return;
        }

        $request = request();
        if ($request->hasSession()) {
            $key = 'form.' . $form->handle() . '.partial_submission';
            $id = $request->session()->get($key);
            if (is_string($id) && ($submissionId === null || $submissionId === $id)) {
                // The native form session identifies the draft. Check it still belongs to the same form.
                try {
                    $partial = $form->submission($id);
                    if ($partial?->isPartial() && $partial->form()->handle() === $form->handle()) {
                        $partial->delete();
                    }
                    $request->session()->forget($key);
                } catch (Throwable) {
                    logger()->warning('Form Marshal could not remove a partial submission.');
                }
            }
        }
        if ($status['approvalStatus'] === 'expired') {
            try {
                NotifyExpiredException::dispatch($form->handle());
            } catch (Throwable) {
                logger()->warning('Form Marshal could not queue an exception expiry notice.');
            }
        }
        if ($this->edition->canScanValues()) {
            $this->record($form, $site, ['' => ['form_policy']], 'rejected');
        }

        $this->reject(['*' => $status['notice']]);
    }

    private function redacts(): bool
    {
        return config('form-marshal.enforcement.value_scan', 'reject') === 'redact';
    }

    private function record(Form $form, string $site, array $hits, string $action): bool
    {
        try {
            $this->incidents->record($form->handle(), $site, $hits, $action);

            return true;
        } catch (Throwable) {
            logger()->warning('Form Marshal could not record a submission incident.');

            return false;
        }
    }

    private function rejectValues(array $fields): never
    {
        $errors = [];
        $message = $this->access->message('value_rejected');
        foreach ($fields as $field => $label) {
            $errors[$field] = __('form-marshal::messages.field_error', [
                'field' => strip_tags($label),
                'message' => $message,
            ]);
        }

        $this->reject($errors);
    }

    private function reject(array $errors): never
    {
        $this->discardRequestInput();

        throw ValidationException::withMessages($errors);
    }

    private function discardRequestInput(): void
    {
        $request = request();
        $request->replace([]);
        $request->query->replace([]);
        if ($request->hasSession()) {
            $request->session()->forget('_old_input');
        }
    }
}
