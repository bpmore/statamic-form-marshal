<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Listeners;

use Bpmore\FormMarshal\Approvals\ApprovalRepository;
use Bpmore\FormMarshal\Approvals\PublishedFormCache;
use Bpmore\FormMarshal\Detection\VerdictService;
use Statamic\Events\FormSaved;
use Statamic\Facades\Site;
use Throwable;

final class RefreshFormVerdicts
{
    public function handle(FormSaved $event): void
    {
        try {
            $verdicts = app(VerdictService::class);
            $latest = null;
            foreach (Site::all() as $site) {
                $latest = $verdicts->forForm($event->form, $site->handle());
            }
            $handle = $event->form->handle();
            if ($latest !== null) {
                $repository = app(ApprovalRepository::class);
                $repository->invalidateChanged($handle, 'exceptions', $latest['severity'] === 'phi', $latest['reviewHash']);
                $repository->invalidateChanged($handle, 'acknowledgements', $latest['severity'] === 'pii-high', $latest['reviewHash']);
            }
            app(PublishedFormCache::class)->invalidate($handle);
        } catch (Throwable) {
            // Statamic has already saved the form. The scanner will retry on demand.
            logger()->warning('Form Marshal could not refresh the verdict cache after a form save.');
        }
    }
}
