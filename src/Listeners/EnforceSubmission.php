<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Listeners;

use Bpmore\FormMarshal\Enforcement\PublicFormRoute;
use Bpmore\FormMarshal\Enforcement\SubmissionGuard;
use Statamic\Events\FormSubmitted;
use Statamic\Events\SubmissionSaving;

final class EnforceSubmission
{
    public function __construct(private SubmissionGuard $guard)
    {
    }

    public function handle(FormSubmitted|SubmissionSaving $event): void
    {
        // SubmissionSaving also runs for direct imports and finalized model writes.
        if (!PublicFormRoute::submits(request()->route())) {
            return;
        }
        if ($event instanceof SubmissionSaving && !$event->submission->isPartial()) {
            return;
        }

        $this->guard->inspectSubmission($event->submission);
    }
}
