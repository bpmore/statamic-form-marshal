<?php

declare(strict_types=1);

use Bpmore\FormMarshal\Cleanup\CleanupAccess;
use Bpmore\FormMarshal\Cleanup\CleanupWork;
use Bpmore\FormMarshal\Enforcement\SubmittedValues;
use Bpmore\FormMarshal\Jobs\RunCleanup;
use Carbon\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Statamic\Contracts\Auth\User as UserContract;
use Statamic\Facades\Role;
use Statamic\Facades\User;

function cleanupOperator(string $id, array $permissions = []): UserContract
{
    $role = Role::make($id)->addPermission('access cp')->addPermission('access default site');
    foreach ($permissions as $permission) {
        $role->addPermission($permission);
    }
    $role->save();
    $user = User::make()->id($id)->email("$id@example.test")->assignRole($role);
    $user->save();

    return $user;
}

function cleanupRunId(string $redirect): string
{
    parse_str(parse_url($redirect, PHP_URL_QUERY), $query);

    return $query['run'];
}

it('previews and redacts only confirmed stored answers and retains record dates and unrelated fields', function (): void {
    enableMarshalPro();
    config(['queue.default' => 'sync']);
    Mail::fake();
    $form = $this->form('intake', [
        ['handle' => 'condition', 'field' => ['display' => 'Diagnosis', 'type' => 'text']],
        ['handle' => 'other', 'field' => ['display' => 'Project code', 'type' => 'text']],
    ]);
    $form->connections(['email' => [['to' => 'test@example.test']]])->save();
    $form->makeSubmission()->id('1700000001')->site('default')->data([
        'condition' => 'schema-flagged-fixture', 'other' => 'Safe project update', 'retired_notes' => '123-45-6789',
    ])->saveQuietly();
    $form->makeSubmission()->id('1700000002')->site('outreach')->data(['condition' => 'other-site-fixture'])->saveQuietly();
    $form->makeSubmission()->id('1700000003')->site('default')->asPartial()->data(['condition' => 'draft-fixture'])->saveQuietly();
    $form->makeSubmission()->id('1700000004')->site('default')->data(['other' => 'Clean submission'])->saveQuietly();

    $editor = cleanupOperator('operator', [CleanupAccess::PERMISSION, 'view intake form submissions', 'view form marshal report']);
    $this->actingAs($editor);
    $params = ['intake', 'default'];
    $this->get(cp_route('form-marshal.report'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('rows.0.valueHits', ['matched' => 1, 'scanned' => 2])
        ->where('rows.0.cleanupUrl', cp_route('form-marshal.cleanup', $params))
        ->etc()
    )->assertDontSee('schema-flagged-fixture')->assertDontSee('123-45-6789');

    $preview = $this->postJson(cp_route('form-marshal.cleanup.prepare', $params), ['action' => 'redact'])->assertRedirect();
    $id = cleanupRunId($preview->headers->get('Location'));
    $run = [...$params, $id];
    $status = cp_route('form-marshal.cleanup.status', $run);
    $confirm = cp_route('form-marshal.cleanup.confirm', $run);
    $pageUrl = $preview->headers->get('Location');
    $this->get($pageUrl)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('form-marshal/Cleanup')->where('run.total', 1)->where('run.status', 'ready')->etc()
    );
    $this->getJson($status)->assertOk()->assertJsonPath('total', 1)->assertJsonPath('status', 'ready');
    expect($form->submission('1700000001')->get('condition'))->toBe('schema-flagged-fixture');

    $this->postJson($confirm, ['confirmed_count' => 2])->assertUnprocessable();
    $form->makeSubmission()->id('1700000005')->site('default')->data(['condition' => 'later-fixture'])->saveQuietly();
    $this->postJson($confirm, ['confirmed_count' => 1])->assertRedirect($pageUrl);
    $this->getJson($status)->assertOk()->assertJsonPath('processed', 1)->assertJsonPath('changed', 1);
    $this->postJson($confirm, ['confirmed_count' => 1])->assertUnprocessable();

    $saved = $form->submission('1700000001');
    expect($saved->date()->getTimestamp())->toBe(1700000001)
        ->and($saved->site()->handle())->toBe('default')
        ->and($saved->data()->all())->toBe([
            'condition' => SubmittedValues::REDACTED,
            'other' => 'Safe project update',
            'retired_notes' => SubmittedValues::REDACTED,
        ])
        ->and($form->submission('1700000002')->get('condition'))->toBe('other-site-fixture')
        ->and($form->submission('1700000003')->get('condition'))->toBe('draft-fixture')
        ->and($form->submission('1700000004')->get('other'))->toBe('Clean submission')
        ->and($form->submission('1700000005')->get('condition'))->toBe('later-fixture');
    $this->get(cp_route('form-marshal.report'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('rows.0.valueHits', ['matched' => 0, 'scanned' => 3])->etc()
    );
    Mail::assertNothingOutgoing();
});

it('queues an exact deletion list and skips records that move after preview', function (): void {
    enableMarshalPro();
    Bus::fake([RunCleanup::class]);
    $this->travelTo(Carbon::createFromTimestampUTC(1701000000));
    $form = $this->form('feedback', []);
    $seed = fn (string $id, string $site = 'default') => $form->makeSubmission()->id($id)->site($site)->data(['note' => 'Synthetic']);
    $seed('1700000001')->saveQuietly();
    $seed('1700000002')->asPartial()->saveQuietly();
    $seed('1700000003', 'outreach')->saveQuietly();
    $seed('1700913600')->saveQuietly(); // Exactly one day before the preview.
    $this->actingAs(cleanupOperator('operator', [CleanupAccess::PERMISSION, 'view feedback form submissions']));
    $params = ['feedback', 'default'];
    $preview = $this->postJson(cp_route('form-marshal.cleanup.prepare', $params), ['action' => 'delete', 'days' => 1])->assertRedirect();
    $id = cleanupRunId($preview->headers->get('Location'));
    $status = cp_route('form-marshal.cleanup.status', [...$params, $id]);
    $confirm = cp_route('form-marshal.cleanup.confirm', [...$params, $id]);
    Bus::assertDispatchedTimes(RunCleanup::class, 1);
    $this->getJson($status)->assertJsonPath('status', 'planning');
    $this->postJson($confirm, ['confirmed_count' => 2])->assertUnprocessable();
    app(CleanupWork::class)->run($id);
    $this->getJson($status)->assertJsonPath('status', 'ready')->assertJsonPath('total', 2);
    $seed('1700000004')->saveQuietly();
    $form->submission('1700000001')->site('outreach')->saveQuietly();
    $this->postJson($confirm, ['confirmed_count' => 2])->assertRedirect();
    Bus::assertDispatchedTimes(RunCleanup::class, 2);
    $this->getJson($status)->assertJsonPath('status', 'queued');
    expect($form->submission('1700000002'))->not->toBeNull();

    app(CleanupWork::class)->run($id);
    app(CleanupWork::class)->run($id);
    $this->getJson($status)->assertOk()->assertJsonPath('status', 'complete')
        ->assertJsonPath('processed', 2)->assertJsonPath('changed', 1);
    expect($form->submission('1700000001')->site()->handle())->toBe('outreach')
        ->and($form->submission('1700000002'))->toBeNull()
        ->and($form->submission('1700000003'))->not->toBeNull()
        ->and($form->submission('1700000004'))->not->toBeNull()
        ->and($form->submission('1700913600'))->not->toBeNull();
});

it('exports detection counts without answers or submission identifiers and enforces ownership and edition', function (): void {
    enableMarshalPro();
    config(['queue.default' => 'sync']);
    $form = $this->form('intake', [
        ['handle' => 'diagnosis', 'field' => ['display' => 'Diagnosis', 'type' => 'text']],
        ['handle' => 'feedback', 'field' => ['display' => 'Feedback', 'type' => 'text']],
    ]);
    foreach (['1700000021' => 'default', '1700000022' => 'default', '1700000023' => 'outreach'] as $id => $site) {
        $form->makeSubmission()->id((string) $id)->site($site)->data([
            'diagnosis' => 'never-written-fixture', 'feedback' => '123-45-6789',
        ])->saveQuietly();
    }
    $editor = cleanupOperator('operator', [CleanupAccess::PERMISSION, 'view intake form submissions']);
    $this->actingAs($editor);
    $params = ['intake', 'default'];
    $preview = $this->postJson(cp_route('form-marshal.cleanup.prepare', $params), ['action' => 'export'])->assertRedirect();
    $id = cleanupRunId($preview->headers->get('Location'));
    $status = cp_route('form-marshal.cleanup.status', [...$params, $id]);
    $download = cp_route('form-marshal.cleanup.download', [...$params, $id]);
    $this->getJson($status)->assertOk()->assertJsonPath('status', 'complete')->assertJsonPath('processed', 2);
    $response = $this->get($download)->assertOk()->assertDownload('form-marshal-metadata.csv');
    $csv = File::get($response->baseResponse->getFile()->getPathname());
    expect($csv)->toContain('form,site,field,severity,detector,source,count',
        'intake,default,feedback,pii-high,ssn,submission,2')
        ->not->toContain('123-45-6789', 'never-written-fixture', '170000002', 'outreach');

    $this->actingAs(cleanupOperator('other', [CleanupAccess::PERMISSION, 'view intake form submissions']));
    $this->getJson($status)->assertNotFound();
    $this->get($download)->assertNotFound();
    $this->getJson(cp_route('form-marshal.cleanup', ['intake', 'outreach']))->assertForbidden();
    $this->actingAs(cleanupOperator('purge_only', [CleanupAccess::PERMISSION]));
    $this->getJson(cp_route('form-marshal.cleanup', $params))->assertForbidden();
    $this->actingAs($editor);
    config(['statamic.editions.addons.bpmore/statamic-form-marshal' => 'free']);
    $this->getJson($status)->assertForbidden();
    $this->postJson(cp_route('form-marshal.cleanup.prepare', $params), ['action' => 'export'])->assertForbidden();
    $this->patchJson(cp_route('form-marshal.cleanup.retention', $params), ['mode' => 'off'])->assertForbidden();
});

it('stops a queued redaction when form fields changed and expires unused previews', function (): void {
    enableMarshalPro();
    config(['queue.default' => 'sync']);
    $fields = [['handle' => 'note', 'field' => ['display' => 'Diagnosis', 'type' => 'text']]];
    $form = $this->form('intake', $fields);
    $form->makeSubmission()->id('1700000001')->data(['note' => 'schema-flagged-fixture'])->saveQuietly();
    $this->actingAs(cleanupOperator('operator', [CleanupAccess::PERMISSION, 'view intake form submissions']));
    $params = ['intake', 'default'];
    $prepare = cp_route('form-marshal.cleanup.prepare', $params);
    $preview = $this->postJson($prepare, ['action' => 'redact'])->assertRedirect();
    $id = cleanupRunId($preview->headers->get('Location'));
    $fields[0]['field']['display'] = 'Medications';
    $form->formFields(['sections' => [['fields' => $fields]]])->save();
    $this->postJson(cp_route('form-marshal.cleanup.confirm', [...$params, $id]), ['confirmed_count' => 1])->assertRedirect();
    $this->getJson(cp_route('form-marshal.cleanup.status', [...$params, $id]))
        ->assertJsonPath('status', 'failed')->assertJsonPath('changed', 0);
    expect($form->submission('1700000001')->get('note'))->toBe('schema-flagged-fixture');

    $preview = $this->postJson($prepare, ['action' => 'redact'])->assertRedirect();
    $id = cleanupRunId($preview->headers->get('Location'));
    $this->travel(31)->minutes();
    $this->getJson(cp_route('form-marshal.cleanup.status', [...$params, $id]))->assertJsonPath('status', 'expired');
    $this->postJson(cp_route('form-marshal.cleanup.confirm', [...$params, $id]), ['confirmed_count' => 1])->assertUnprocessable();
});
