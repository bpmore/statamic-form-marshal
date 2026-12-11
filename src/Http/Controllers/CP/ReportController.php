<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Http\Controllers\CP;

use Bpmore\FormMarshal\Approvals\ApprovalPermissions;
use Bpmore\FormMarshal\Cleanup\CleanupAccess;
use Bpmore\FormMarshal\Cleanup\StoredSubmissions;
use Bpmore\FormMarshal\Detection\VerdictService;
use Bpmore\FormMarshal\Enforcement\Edition;
use Bpmore\FormMarshal\Enforcement\FormAccess;
use Bpmore\FormMarshal\Reports\FormReport;
use Bpmore\FormMarshal\Settings\AlertSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Statamic\Contracts\Forms\Form;
use Statamic\Facades\Site;

final class ReportController
{
    public function index(Request $request, FormReport $report, AlertSettings $alerts, ApprovalPermissions $approvals, StoredSubmissions $stored, Edition $edition, CleanupAccess $cleanup, FormAccess $access): Response
    {
        Gate::authorize('view form marshal report');
        $sites = Site::authorized();
        $filters = $request->validate([
            'site' => ['nullable', 'string', Rule::in($sites->keys()->all())],
            'severity' => ['nullable', 'string', Rule::in(VerdictService::LEVELS)],
        ]);
        $site = $filters['site'] ?? $sites->get(Site::selected()->handle())?->handle() ?? $sites->first()?->handle();
        abort_if($site === null, 403);

        $rows = [];
        foreach ($report->forms() as $form) {
            $row = $report->describe($form, $site);
            if (isset($filters['severity']) && $row['severity'] !== $filters['severity']) {
                continue;
            }
            $canViewSubmissions = Gate::allows('viewSubmissions', $form);
            $rows[] = [
                ...$row,
                'submissions' => $canViewSubmissions ? $report->submissionSummary($form, $site) : null,
                'valueHits' => $canViewSubmissions && $edition->canScanValues() ? $stored->valueSummary($form, $site) : null,
                'cleanupUrl' => $cleanup->allows($form, $site)
                    ? cp_route('form-marshal.cleanup', [$form->handle(), $site]) : null,
                'approvalUrl' => $approvals->url($form),
                'editUrl' => Gate::allows('editFields', $form) ? cp_route('forms.builder.edit', $form->handle()) : null,
            ];
        }

        $canManageSettings = Gate::allows('manage form marshal settings');

        return Inertia::render('form-marshal/Report', [
            'rows' => $rows,
            'showValueHits' => $edition->canScanValues(),
            'filters' => ['site' => $site, 'severity' => $filters['severity'] ?? ''],
            'sites' => $sites->map(fn ($item) => ['value' => $item->handle(), 'label' => $item->name()])->values(),
            'levels' => collect(VerdictService::LEVELS)->map(fn ($level) => [
                'value' => $level, 'label' => __("form-marshal::messages.levels.{$level}"),
            ]),
            'reportUrl' => cp_route('form-marshal.report'),
            'alert' => $alerts->text(),
            'alertUrl' => $canManageSettings ? cp_route('form-marshal.alert') : null,
            'messageWarnings' => $canManageSettings ? $access->messageWarnings() : [],
            'copy' => __('form-marshal::messages'),
        ]);
    }

    public function panel(string $handle, FormReport $report, ApprovalPermissions $approvals): array
    {
        $form = $report->forms($handle)->first();
        abort_unless($form instanceof Form, 404);
        Gate::authorize('view', $form);
        $site = Site::selected();
        Gate::authorize('view', $site);

        return [...$report->describe($form, $site->handle()), 'approvalUrl' => $approvals->url($form)];
    }

    public function updateAlert(Request $request, AlertSettings $alerts): RedirectResponse
    {
        Gate::authorize('manage form marshal settings');
        $input = $request->validate(['alert' => ['present', 'nullable', 'string', 'max:500']]);
        $alerts->save($input['alert']);

        return back();
    }
}
