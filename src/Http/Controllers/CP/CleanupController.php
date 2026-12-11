<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Http\Controllers\CP;

use Bpmore\FormMarshal\Cleanup\CleanupAccess;
use Bpmore\FormMarshal\Cleanup\CleanupStore;
use Bpmore\FormMarshal\Cleanup\CleanupWork;
use Bpmore\FormMarshal\Cleanup\SubmissionLock;
use Bpmore\FormMarshal\Enforcement\Edition;
use Bpmore\FormMarshal\Jobs\RunCleanup;
use Bpmore\FormMarshal\Settings\RetentionSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Statamic\Contracts\Forms\Form;
use Statamic\Facades\Form as Forms;
use Statamic\Facades\Site;
use Statamic\Facades\User;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

final class CleanupController
{
    public function __construct(
        private CleanupStore $store,
        private CleanupAccess $access,
        private Edition $edition,
        private RetentionSettings $retention,
    ) {
    }

    public function show(Request $request, string $handle, string $site): Response
    {
        $form = $this->form($handle, $site);
        $id = $request->query('run');
        abort_if($id !== null && !is_string($id), 404);
        $operation = $id === null
            ? $this->store->latestFor($handle, $site, (string) User::current()->id())
            : $this->run($handle, $site, $id);

        return Inertia::render('form-marshal/Cleanup', [
            'title' => $form->title(),
            'site' => Site::get($site)->name(),
            'run' => $operation ? $this->describe($operation) : null,
            'prepareUrl' => cp_route('form-marshal.cleanup.prepare', [$handle, $site]),
            'retentionUrl' => cp_route('form-marshal.cleanup.retention', [$handle, $site]),
            'retention' => $this->retention->read($form, $site),
            'reportUrl' => Gate::allows('view form marshal report') ? cp_route('form-marshal.report', ['site' => $site]) : null,
            'copy' => __('form-marshal::messages'),
        ]);
    }

    public function prepare(Request $request, string $handle, string $site): RedirectResponse
    {
        $this->form($handle, $site);
        $input = $request->validate([
            'action' => ['required', Rule::in(['redact', 'delete', 'export'])],
            'days' => ['exclude_unless:action,delete', 'required', 'integer', 'min:1', 'max:36500'],
        ]);
        $id = $this->store->create($handle, $site, (string) User::current()->id(), $input['action'], $input['days'] ?? null);
        $this->dispatch($id);

        return $this->redirect($handle, $site, $id);
    }

    public function confirm(Request $request, string $handle, string $site, string $id): RedirectResponse
    {
        $operation = $this->run($handle, $site, $id);
        $input = $request->validate(['confirmed_count' => ['required', 'integer', 'min:1']]);
        if ($this->expired($operation) || (int) $input['confirmed_count'] !== (int) $operation->total
            || !$this->store->transition($id, ['ready'], 'queued')) {
            throw ValidationException::withMessages(['confirmed_count' => __('form-marshal::messages.cleanup_recheck')]);
        }
        $this->dispatch($id);

        return $this->redirect($handle, $site, $id);
    }

    public function status(string $handle, string $site, string $id): JsonResponse
    {
        return response()->json($this->describe($this->run($handle, $site, $id)))->header('Cache-Control', 'no-store');
    }

    public function download(string $handle, string $site, string $id): BinaryFileResponse
    {
        $operation = $this->run($handle, $site, $id);
        $path = $this->store->csvPath($id);
        abort_unless($operation->action === 'export' && $operation->status === 'complete' && is_file($path), 404);

        return response()->download($path, 'form-marshal-metadata.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function retention(Request $request, string $handle, string $site, SubmissionLock $lock): RedirectResponse
    {
        $form = $this->form($handle, $site);
        $input = $request->validate([
            'mode' => ['required', Rule::in(['inherit', 'off', 'custom'])],
            'days' => ['exclude_unless:mode,custom', 'required', 'integer', 'min:1', 'max:36500'],
        ]);
        try {
            $lock->run($handle, $site, fn () => $this->retention->save($form, $site, $input['mode'], $input['days'] ?? null));
        } catch (Throwable) {
            throw ValidationException::withMessages(['mode' => __('form-marshal::messages.retention_save_failed')]);
        }

        return back();
    }

    private function form(string $handle, string $site): Form
    {
        abort_unless($this->edition->canScanValues(), 403);
        Gate::authorize(CleanupAccess::PERMISSION);
        $form = Forms::find($handle);
        abort_unless($form instanceof Form && Site::get($site), 404);
        abort_unless($this->access->allows($form, $site), 403);

        return $form;
    }

    private function run(string $handle, string $site, string $id): object
    {
        $this->form($handle, $site);
        abort_unless(Str::isUuid($id), 404);
        $operation = $this->store->find($id);
        abort_unless($operation && $operation->form === $handle && $operation->site === $site
            && (string) User::current()->id() === $operation->actor, 404);

        return $operation;
    }

    private function describe(object $operation): array
    {
        $params = [$operation->form, $operation->site, $operation->id];
        $status = $this->expired($operation) ? 'expired' : $operation->status;

        return [
            'id' => $operation->id,
            'action' => $operation->action,
            'status' => $status,
            'days' => $operation->days === null ? null : (int) $operation->days,
            'total' => (int) $operation->total,
            'checked' => (int) $operation->checked,
            'processed' => (int) $operation->processed,
            'changed' => (int) $operation->changed,
            'statusUrl' => cp_route('form-marshal.cleanup.status', $params),
            'confirmUrl' => $status === 'ready' ? cp_route('form-marshal.cleanup.confirm', $params) : null,
            'downloadUrl' => $status === 'complete' && $operation->action === 'export'
                ? cp_route('form-marshal.cleanup.download', $params) : null,
        ];
    }

    private function dispatch(string $id): void
    {
        try {
            RunCleanup::dispatch($id);
        } catch (Throwable) {
            app(CleanupWork::class)->fail($id);
        }
    }

    private function expired(object $operation): bool
    {
        return $operation->status === 'ready' && (int) $operation->updated_at <= now()->subMinutes(30)->getTimestamp();
    }

    private function redirect(string $handle, string $site, string $id): RedirectResponse
    {
        return redirect()->route('statamic.cp.form-marshal.cleanup', [$handle, $site, 'run' => $id]);
    }
}
