<?php

declare(strict_types=1);

use Bpmore\FormMarshal\Reports\FormReport;
use Statamic\Eloquent\Forms\SubmissionQueryBuilder;

it('filters database-backed submission counts and dates without reading metadata from other sites', function (): void {
    $form = $this->form('intake', []);
    expect($form->querySubmissions())->toBeInstanceOf(SubmissionQueryBuilder::class);

    $form->makeSubmission()->id('1700000001')->data(['condition' => 'Legacy default'])->save();
    $form->makeSubmission()->id('1700000002')->site('default')->data(['condition' => 'Main'])->save();
    $form->makeSubmission()->id('1700000003')->site('outreach')->data(['condition' => 'Outreach'])->save();
    $form->makeSubmission()->id('1700000004')->site('outreach')->asPartial()->data(['condition' => 'Draft'])->save();
    $form->makeSubmission()->id('1700000005')->site('outreach')->markAsSpam()->data(['condition' => 'Spam'])->save();

    $report = app(FormReport::class);
    expect($report->submissionSummary($form, 'outreach'))->toBe(['count' => 1, 'oldest' => '2023-11-14T22:13:23+00:00'])
        ->and($report->submissionSummary($form, 'default'))->toBe(['count' => 2, 'oldest' => '2023-11-14T22:13:21+00:00']);
});
