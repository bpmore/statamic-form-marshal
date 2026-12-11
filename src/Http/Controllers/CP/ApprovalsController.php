<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Http\Controllers\CP;

use Bpmore\FormMarshal\Approvals\ApprovalPermissions;
use Bpmore\FormMarshal\Approvals\ApprovalPolicy;
use Bpmore\FormMarshal\Approvals\ApprovalRepository;
use Bpmore\FormMarshal\Approvals\PublishedFormCache;
use Bpmore\FormMarshal\Detection\VerdictService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Statamic\Contracts\Forms\Form;
use Statamic\Facades\Form as Forms;
use Statamic\Facades\Site;
use Statamic\Facades\User;
use Throwable;

final class ApprovalsController
{
    public function __construct(
        private ApprovalPermissions $permissions,
        private ApprovalRepository $records,
        private ApprovalPolicy $policy,
        private VerdictService $verdicts,
        private PublishedFormCache $cache,
    ) {
    }

    public function show(string $handle): Response
    {
        $form = $this->form($handle);
        $approve = $this->permissions->mayApprove();
        $acknowledge = $this->permissions->mayAcknowledge($form);
        abort_unless($approve || $acknowledge, 403);
        $verdict = $this->verdict($form);
        $decision = $this->policy->decision($handle, $verdict);
        [$minimum, $maximum] = $this->expiryRange();

        return Inertia::render('form-marshal/Approvals', [
            'title' => $form->title(),
            'severity' => $verdict['severity'],
            'reviewFields' => $verdict['reviewFields'],
            'reviewHash' => $verdict['reviewHash'],
            'approvalStatus' => $decision['status'],
            'blocked' => $decision['blocked'],
            'acknowledgeUrl' => $acknowledge && $verdict['severity'] === 'pii-high'
                ? cp_route('form-marshal.acknowledge', $handle) : null,
            'approveUrl' => $approve && $verdict['severity'] === 'phi'
                ? cp_route('form-marshal.approve', $handle) : null,
            'exceptions' => $approve ? $this->history($handle, 'exceptions') : [],
            'acknowledgements' => $acknowledge ? $this->history($handle, 'acknowledgements') : [],
            'expiryMin' => $minimum,
            'expiryMax' => $maximum,
            'timeZone' => config('app.timezone'),
            'reportUrl' => Gate::allows('view form marshal report') ? cp_route('form-marshal.report') : null,
            'editorUrl' => Gate::allows('editFields', $form) ? cp_route('forms.builder.edit', $handle) : null,
            'copy' => __('form-marshal::messages'),
        ]);
    }

    public function approve(Request $request, string $handle): RedirectResponse
    {
        abort_unless($this->permissions->mayApprove(), 403);
        $form = $this->form($handle);
        $verdict = $this->verdict($form);
        $this->requireCurrent($request, $verdict, 'phi');
        [$minimum, $maximum] = $this->expiryRange();
        $fields = array_column($verdict['reviewFields'], 'field');
        $input = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
            'scope' => ['required', Rule::in(['all', 'named'])],
            'fields' => ['exclude_unless:scope,named', 'required', 'array', 'min:1'],
            'fields.*' => ['required', 'string', 'distinct', Rule::in($fields)],
            'expires_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:' . $minimum, 'before_or_equal:' . $maximum],
        ]);
        $expiry = CarbonImmutable::createFromFormat('!Y-m-d', $input['expires_on'], config('app.timezone'));
        $scope = $input['scope'] === 'all' ? 'all' : array_values($input['fields']);
        $this->record($request, $handle, 'exceptions', 'phi', [
            'scope' => $scope,
            'reason' => trim($input['reason']),
            'approved_by' => (string) User::current()->id(),
            'approved_at' => now('UTC')->toIso8601String(),
            'expires_at' => $expiry->utc()->toIso8601String(),
            'blueprint_hash' => $verdict['reviewHash'],
        ]);

        return redirect()->route('statamic.cp.form-marshal.approvals', $handle);
    }

    public function acknowledge(Request $request, string $handle): RedirectResponse
    {
        $form = $this->form($handle);
        abort_unless($this->permissions->mayAcknowledge($form), 403);
        $verdict = $this->verdict($form);
        $this->requireCurrent($request, $verdict, 'pii-high');
        $request->validate(['confirmed' => ['accepted']]);
        $this->record($request, $handle, 'acknowledgements', 'pii-high', [
            'fields' => array_column($verdict['reviewFields'], 'field'),
            'acknowledged_by' => (string) User::current()->id(),
            'acknowledged_at' => now('UTC')->toIso8601String(),
            'blueprint_hash' => $verdict['reviewHash'],
        ]);

        return redirect()->route('statamic.cp.form-marshal.approvals', $handle);
    }

    private function form(string $handle): Form
    {
        Gate::authorize('view', Site::selected());
        $form = Forms::find($handle);
        abort_unless($form instanceof Form, 404);

        return $form;
    }

    private function verdict(Form $form): array
    {
        return $this->verdicts->forForm($form, Site::selected()->handle());
    }

    private function requireCurrent(Request $request, array $verdict, string $severity): void
    {
        if ($verdict['severity'] !== $severity || $request->input('blueprint_hash') !== $verdict['reviewHash']) {
            throw ValidationException::withMessages(['blueprint_hash' => __('form-marshal::messages.approval_fields_changed')]);
        }
    }

    private function history(string $handle, string $kind): array
    {
        try {
            return array_map(function (array $record): array {
                $id = $record['approved_by'] ?? $record['acknowledged_by'] ?? null;

                return [
                    'id' => $record['id'] ?? null,
                    'actor' => $id ? (User::find($id)?->name() ?: $id) : null,
                    'at' => $record['approved_at'] ?? $record['acknowledged_at'] ?? null,
                    'scope' => $record['scope'] ?? $record['fields'] ?? [],
                    'reason' => $record['reason'] ?? null,
                    'expiresAt' => $record['expires_at'] ?? null,
                    'voidedAt' => $record['voided_at'] ?? null,
                ];
            }, array_reverse($this->records->history($handle, $kind)));
        } catch (Throwable) {
            return [];
        }
    }

    private function expiryRange(): array
    {
        $today = CarbonImmutable::today(config('app.timezone'));
        $days = max(1, (int) config('form-marshal.exceptions.max_days', 365));

        return [$today->addDay()->toDateString(), $today->addDays($days)->toDateString()];
    }

    private function record(Request $request, string $handle, string $kind, string $severity, array $record): void
    {
        $this->records->append($handle, $kind, $record, function () use ($request, $handle, $severity): void {
            // Re-read the form while the history is locked against FormSaved voiding this record.
            $this->requireCurrent($request, $this->verdict($this->form($handle)), $severity);
        });
        try {
            $this->cache->invalidate($handle);
        } catch (Throwable) {
            logger()->warning('Form Marshal could not invalidate cached approval pages.');
        }
    }
}
