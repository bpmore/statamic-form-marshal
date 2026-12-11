<?php

declare(strict_types=1);

use Bpmore\FormMarshal\Approvals\ApprovalPermissions;
use Bpmore\FormMarshal\Approvals\ApprovalPolicy;
use Bpmore\FormMarshal\Approvals\ApprovalRepository;
use Bpmore\FormMarshal\Detection\VerdictService;
use Bpmore\FormMarshal\Notifications\ExceptionExpired;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Statamic\Contracts\Forms\Form;
use Statamic\Facades\Role;
use Statamic\Facades\StaticCache;
use Statamic\Facades\User;

function approvalFields(string $birth = 'Date of birth', string $email = 'Email'): array
{
    return [
        ['handle' => 'condition', 'field' => ['type' => 'text', 'display' => 'Diagnosis']],
        ['handle' => 'birth', 'field' => ['type' => 'text', 'display' => $birth]],
        ['handle' => 'email', 'field' => ['type' => 'text', 'display' => $email]],
    ];
}

function approvalVerdict(Form $form): array
{
    return app(VerdictService::class)->forForm($form, 'default');
}

function approvalInput(Form $form, array $overrides = []): array
{
    return [
        'blueprint_hash' => approvalVerdict($form)['reviewHash'],
        'scope' => 'all',
        'fields' => [],
        'reason' => 'Synthetic review note.',
        'expires_on' => now(config('app.timezone'))->addDay()->toDateString(),
        ...$overrides,
    ];
}

function approvalActor(string $name, array $permissions): \Statamic\Contracts\Auth\User
{
    $role = Role::make($name)->addPermission('access cp')->addPermission('access default site');
    foreach ($permissions as $permission) {
        $role->addPermission($permission);
    }
    $role->save();
    $actor = User::make()->id($name)->email("$name@example.test")->assignRole($role);
    $actor->save();

    return $actor;
}

it('opens an approved health form until local midnight, then blocks and sends one notice per recipient', function (): void {
    config([
        'app.timezone' => 'America/Chicago',
        'queue.default' => 'sync',
        'form-marshal.exceptions.notify' => ['AUDIT@example.test', 'approver@example.test', 'audit@example.test'],
    ]);
    $this->travelTo(Carbon::parse('2026-12-10 12:00:00', 'America/Chicago'));
    enableMarshalPro();
    Notification::fake();
    Mail::fake();
    $form = $this->form('intake', approvalFields());
    $this->actingAs(approvalActor('approver', [ApprovalPermissions::APPROVE]));
    config(['form-marshal.static_urls' => ['intake' => ['/intake']]]);
    StaticCache::partialMock()->shouldReceive('invalidateUrls')->twice()->with(['/intake']);
    $submit = route('statamic.forms.submit', $form->handle());
    $approve = cp_route('form-marshal.approve', $form->handle());
    $page = cp_route('form-marshal.approvals', $form->handle());

    $this->postJson($submit, ['condition' => 'Synthetic fixture'])->assertUnprocessable();
    expect(Artisan::call('form-marshal:scan', ['--json' => true]))->toBe(1);
    expect(json_decode(Artisan::output(), true)[0]['approvalStatus'])->toBe('required');
    $this->get($page)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('form-marshal/Approvals')
        ->where('approvalStatus', 'required')
        ->where('editorUrl', null)
        ->where('expiryMin', '2026-12-11')
        ->where('expiryMax', '2027-12-10')
        ->has('reviewFields', 2)
        ->etc()
    );
    $this->postJson($approve, approvalInput($form))->assertRedirect($page);
    $record = app(ApprovalRepository::class)->latest($form->handle(), 'exceptions');
    expect($record)->toMatchArray([
        'form' => 'intake',
        'approved_by' => 'approver',
        'expires_at' => '2026-12-11T06:00:00+00:00',
        'scope' => 'all',
        'reason' => 'Synthetic review note.',
    ]);
    $this->get($page)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('approvalStatus', 'approved')
        ->where('exceptions.0.reason', $record['reason'])
        ->etc()
    );
    expect(Artisan::call('form-marshal:scan', ['--json' => true]))->toBe(0);
    expect(json_decode(Artisan::output(), true)[0]['approvalStatus'])->toBe('approved');

    $this->travelTo(Carbon::parse('2026-12-11 05:59:59', 'UTC'));
    $this->postJson($submit, ['condition' => 'Synthetic fixture'])->assertOk();
    $this->artisan('form-marshal:expire')->expectsOutput('No expiry notices sent.')->assertSuccessful();
    Notification::assertNothingSent();

    $this->travelTo(Carbon::parse('2026-12-11 06:00:00', 'UTC'));
    $this->postJson($submit, ['condition' => 'Synthetic rejected value'])->assertUnprocessable();
    $this->postJson($submit, ['condition' => 'Synthetic rejected value'])->assertUnprocessable();
    $this->artisan('form-marshal:expire')->expectsOutput('No expiry notices sent.')->assertSuccessful();
    Notification::assertSentOnDemandTimes(ExceptionExpired::class, 2);
    foreach (['approver@example.test', 'audit@example.test'] as $email) {
        Notification::assertSentOnDemand(ExceptionExpired::class, fn ($notice, $channels, $recipient) => $recipient->routes['mail'] === $email);
    }
    expect(Artisan::call('form-marshal:scan', ['--json' => true]))->toBe(1);
    expect(json_decode(Artisan::output(), true)[0]['approvalStatus'])->toBe('expired');
    expect($form->querySubmissions()->whereStatus('any')->count())->toBe(1);
    Mail::assertNothingOutgoing();
});

it('keeps the form closed for partial scope and refuses unknown fields, stale reviews and out of range expiry dates', function (): void {
    enableMarshalPro();
    Notification::fake();
    config(['form-marshal.exceptions.max_days' => 12]);
    $form = $this->form('intake', approvalFields());
    $this->actingAs(approvalActor('approver', [ApprovalPermissions::APPROVE]));
    $approve = cp_route('form-marshal.approve', $form->handle());
    $submit = route('statamic.forms.submit', $form->handle());

    $this->postJson($approve, approvalInput($form, ['scope' => 'named', 'fields' => ['email']]))
        ->assertUnprocessable()->assertJsonValidationErrors('fields.0');
    $this->postJson($approve, approvalInput($form, ['scope' => 'named', 'fields' => []]))
        ->assertUnprocessable()->assertJsonValidationErrors('fields');
    $this->postJson($approve, approvalInput($form, ['blueprint_hash' => 'previous']))
        ->assertUnprocessable()->assertJsonValidationErrors('blueprint_hash');
    foreach ([0, 13] as $days) {
        $this->postJson($approve, approvalInput($form, ['expires_on' => now()->addDays($days)->toDateString()]))
            ->assertUnprocessable()->assertJsonValidationErrors('expires_on');
    }
    $repo = app(ApprovalRepository::class);
    expect($repo->history('intake', 'exceptions'))->toBe([]);
    $this->postJson($approve, approvalInput($form, ['scope' => 'named', 'fields' => ['condition']]))->assertRedirect();
    expect(app(ApprovalPolicy::class)->decision('intake', approvalVerdict($form))['status'])->toBe('incomplete');
    $this->postJson($submit, ['condition' => 'Synthetic fixture'])->assertUnprocessable();
    $this->travel(2)->days();
    $this->artisan('form-marshal:expire')->expectsOutput('No expiry notices sent.')->assertSuccessful();
    Notification::assertNothingSent();

    $this->postJson($approve, approvalInput($form, ['scope' => 'named', 'fields' => ['condition', 'birth']]))->assertRedirect();
    $this->postJson($submit, ['condition' => 'Synthetic fixture'])->assertOk();
    expect($repo->history('intake', 'exceptions'))->toHaveCount(2)
        ->and($repo->latest('intake', 'exceptions')['scope'])->toBe(['condition', 'birth']);

    $this->travel(2)->days();
    $this->artisan('form-marshal:expire')->expectsOutput('One expiry notice sent.')->assertSuccessful();
    $this->postJson($submit, ['condition' => 'Synthetic fixture'])->assertUnprocessable();
    Notification::assertSentOnDemandOnce(ExceptionExpired::class);
});

it('preserves an exception for an unflagged edit and voids it after flagged edits even if reverted', function (): void {
    enableMarshalPro();
    $form = $this->form('intake', approvalFields());
    $this->actingAs(approvalActor('approver', [ApprovalPermissions::APPROVE]));
    $approve = cp_route('form-marshal.approve', $form->handle());
    $submit = route('statamic.forms.submit', $form->handle());
    $repo = app(ApprovalRepository::class);
    $this->postJson($approve, approvalInput($form))->assertRedirect();

    $this->actingAs(User::make()->id('owner')->email('owner@example.test')->makeSuper());
    $builder = cp_route('forms.builder.update', $form->handle());
    $payload = function (array $fields): array {
        return ['pages' => [[
            '_id' => 'main',
            'sections' => [['fields' => array_map(fn (array $field) => [
                '_id' => $field['handle'],
                'handle' => $field['handle'],
                'type' => 'inline',
                'fieldtype' => 'text',
                'config' => $field['field'],
            ], $fields)]],
        ]]];
    };
    $this->patchJson($builder, $payload(approvalFields(email: 'Work email')))->assertSuccessful();
    $this->postJson($submit, ['condition' => 'Synthetic fixture'])->assertOk();
    expect($repo->latest('intake', 'exceptions'))->not->toHaveKey('voided_at');

    $this->patchJson($builder, $payload(approvalFields('Birth date')))
        ->assertUnprocessable()->assertJsonValidationErrors('pages');
    expect($repo->latest('intake', 'exceptions'))->not->toHaveKey('voided_at');
    config(['form-marshal.enforcement.block_on_blueprint_save' => false]);
    $this->patchJson($builder, $payload(approvalFields('Birth date')))->assertSuccessful();
    $this->postJson($submit, ['condition' => 'Synthetic fixture'])->assertUnprocessable();
    expect($repo->latest('intake', 'exceptions'))->toHaveKey('voided_at');
    $form->formFields(['sections' => [['fields' => approvalFields()]]])->save();
    $this->postJson($submit, ['condition' => 'Synthetic fixture'])->assertUnprocessable();

    $this->postJson($approve, approvalInput($form))->assertRedirect();
    $fields = [...approvalFields(), ['handle' => 'medication', 'field' => ['type' => 'text', 'display' => 'Medications']]];
    $form->formFields(['sections' => [['fields' => $fields]]])->save();
    $this->postJson($submit, ['condition' => 'Synthetic fixture'])->assertUnprocessable();
    expect($repo->history('intake', 'exceptions'))->toHaveCount(2)
        ->and($repo->latest('intake', 'exceptions'))->toHaveKey('voided_at');
});

it('requires an editor acknowledgement for high risk personal fields in Pro and restricts both approval actions', function (): void {
    enableMarshalPro();
    $private = [['handle' => 'taxid', 'field' => ['type' => 'text', 'display' => 'Social Security number']]];
    $form = $this->form('tax', $private);
    $health = $this->form('intake', approvalFields());
    $ack = cp_route('form-marshal.acknowledge', $form->handle());
    $approve = cp_route('form-marshal.approve', $health->handle());
    $submit = route('statamic.forms.submit', $form->handle());
    $page = cp_route('form-marshal.approvals', $form->handle());
    $input = ['confirmed' => true, 'blueprint_hash' => approvalVerdict($form)['reviewHash']];
    $this->postJson($submit, ['taxid' => 'Synthetic fixture'])->assertUnprocessable();

    $this->actingAs(approvalActor('reader', ['view form marshal report']));
    $this->get($page)->assertForbidden();
    $this->postJson($ack, $input)->assertForbidden();
    $this->postJson($approve, approvalInput($health))->assertForbidden();

    $this->actingAs(approvalActor('ack-only', [ApprovalPermissions::ACKNOWLEDGE]));
    $this->postJson($ack, $input)->assertForbidden();
    $this->actingAs(approvalActor('editor', [ApprovalPermissions::ACKNOWLEDGE, 'edit tax form']));
    $this->postJson($approve, approvalInput($health))->assertForbidden();
    $this->postJson($ack, [...$input, 'confirmed' => false])
        ->assertUnprocessable()->assertJsonValidationErrors('confirmed');
    $this->postJson($ack, $input)->assertRedirect($page);
    $this->get($page)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('approvalStatus', 'acknowledged')
        ->where('acknowledgements.0.scope', ['taxid'])
        ->where('approveUrl', null)
        ->has('exceptions', 0)
        ->etc()
    );
    $this->postJson($submit, ['taxid' => 'Synthetic fixture'])->assertOk();
    $private[0]['field']['display'] = 'Social Security number for verification';
    $form->formFields(['sections' => [['fields' => $private]]])->save();
    $this->postJson($submit, ['taxid' => 'Synthetic fixture'])->assertUnprocessable();

    $this->actingAs(approvalActor('approver', [ApprovalPermissions::APPROVE]));
    $this->postJson($ack, $input)->assertForbidden();
    $this->postJson($approve, approvalInput($health))->assertRedirect();
    config(['statamic.editions.addons.bpmore/statamic-form-marshal' => 'free']);
    $this->get(cp_route('form-marshal.approvals', $health->handle()))->assertForbidden();
    $this->postJson($approve, approvalInput($health))->assertForbidden();
    $this->postJson(route('statamic.forms.submit', $health->handle()), ['condition' => 'Synthetic fixture'])
        ->assertUnprocessable();
    $this->postJson($submit, ['taxid' => 'Synthetic fixture'])->assertOk();
});
