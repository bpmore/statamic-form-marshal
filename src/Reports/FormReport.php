<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Reports;

use Bpmore\FormMarshal\Approvals\ApprovalPolicy;
use Bpmore\FormMarshal\Detection\VerdictService;
use Illuminate\Support\Collection;
use Statamic\Contracts\Forms\Form;
use Statamic\Facades\Form as Forms;

final class FormReport
{
    public function __construct(private VerdictService $verdicts, private ApprovalPolicy $approvals)
    {
    }

    /** Native Statamic shares form definitions across sites. Counts use only the selected sites. */
    public function forms(?string $handle = null): Collection
    {
        return $handle === null ? Forms::all()->sortBy(fn (Form $form) => $form->title())->values() : collect([Forms::find($handle)])->filter();
    }

    public function describe(Form $form, string $site): array
    {
        $verdict = $this->verdicts->forForm($form, $site);
        unset($verdict['policyFingerprint']);
        $approval = $this->approvals->decision($form->handle(), $verdict);

        return [
            'form' => $form->handle(),
            'title' => $form->title(),
            'site' => $site,
            ...$verdict,
            'approvalStatus' => $approval['status'],
            'blocked' => $approval['blocked'],
            'expiresAt' => $approval['record']['expires_at'] ?? null,
        ];
    }

    public function submissionSummary(Form $form, string $site): array
    {
        $finalized = fn () => $form->querySubmissions()->where('site', $site)->whereStatus('finalized');
        $count = $finalized()->count();

        return [
            'count' => $count,
            'oldest' => $count ? $finalized()->orderBy('date', 'asc')->first()?->date()->toIso8601String() : null,
        ];
    }
}
