<?php

declare(strict_types=1);

use Bpmore\FormMarshal\Reports\FormReport;
use Bpmore\FormMarshal\Settings\AlertSettings;
use Inertia\Testing\AssertableInertia as Assert;
use Statamic\Facades\Role;
use Statamic\Facades\User;

it('reports metadata for the selected site with previews and values omitted', function (): void {
    $form = $this->form('intake', [['handle' => 'condition', 'field' => ['display' => 'Diagnosis', 'type' => 'text']]]);
    $this->form('feedback', [['handle' => 'topic', 'field' => ['display' => 'Feedback', 'type' => 'text']]]);
    $form->makeSubmission()->id('1700000001')->site('default')->data(['condition' => 'private-synthetic-main'])->save();
    $form->makeSubmission()->id('1700000002')->site('outreach')->data(['condition' => 'private-synthetic-other'])->save();
    $form->makeSubmission()->id('1700000003')->site('outreach')->asPartial()->data(['condition' => 'private-synthetic-partial'])->save();
    $editor = User::make()->id('admin')->email('admin@example.test')->makeSuper();
    $this->actingAs($editor);

    $response = $this->get(cp_route('form-marshal.report', ['site' => 'outreach', 'severity' => 'phi']));
    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('form-marshal/Report')
        ->where('filters.site', 'outreach')
        ->has('rows', 1)
        ->where('rows.0.form', 'intake')
        ->where('rows.0.submissions.count', 1)
        ->where('rows.0.submissions.oldest', '2023-11-14T22:13:22+00:00')
        ->etc()
    )->assertDontSee('private-synthetic-');

    expect(app(FormReport::class)->submissionSummary($form, 'default')['oldest'])
        ->toBe('2023-11-14T22:13:21+00:00');
});

it('restricts the report, settings and editor panel separately', function (): void {
    $form = $this->form('intake', [['handle' => 'condition', 'field' => ['display' => 'Diagnosis', 'type' => 'text']]]);
    $role = Role::make('limited')->addPermission('access cp')->addPermission('access default site');
    $role->save();
    $this->actingAs(User::make()->id('visitor')->email('visitor@example.test')->assignRole($role));
    $this->getJson(cp_route('form-marshal.report'))->assertForbidden();
    $this->getJson(cp_route('form-marshal.panel', $form->handle()))->assertForbidden();
    $this->patchJson(cp_route('form-marshal.alert'), ['alert' => 'New message'])->assertForbidden();

    $this->actingAs(User::make()->id('root')->email('root@example.test')->makeSuper());
    $this->getJson(cp_route('form-marshal.panel', $form->handle()))
        ->assertOk()->assertJsonPath('severity', 'phi');
    $this->getJson(cp_route('form-marshal.panel', 'missing'))->assertNotFound();
});

it('allows an administrator to set and clear the configured banner', function (): void {
    $this->actingAs(User::make()->id('root')->email('root@example.test')->makeSuper());
    $settings = app(AlertSettings::class);
    config(['form-marshal.messages.cp_alert' => 'Default notice']);
    expect($settings->text())->toBe('Default notice');

    $url = cp_route('form-marshal.alert');
    $this->patch($url, ['alert' => 'Please check your form fields.'])->assertRedirect();
    expect($settings->text())->toBe('Please check your form fields.');

    $this->patch($url, ['alert' => ''])->assertRedirect();
    expect($settings->text())->toBeNull();
});

it('lets a report reader see findings without granting other sites, submission counts or settings', function (): void {
    $form = $this->form('intake', [['handle' => 'condition', 'field' => ['display' => 'Diagnosis', 'type' => 'text']]]);
    $form->makeSubmission()->site('default')->data(['condition' => 'private-synthetic-marker'])->save();
    $role = Role::make('reader')->addPermission('access cp')->addPermission('access default site')
        ->addPermission('view form marshal report');
    $role->save();
    $reader = User::make()->id('reader')->email('reader@example.test')->assignRole($role);
    $this->actingAs($reader);

    $this->get(cp_route('form-marshal.report'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('sites', 1)
        ->where('sites.0.value', 'default')
        ->where('rows.0.severity', 'phi')
        ->where('rows.0.submissions', null)
        ->where('rows.0.editUrl', null)
        ->where('alertUrl', null)
        ->etc()
    )->assertDontSee('private-synthetic-marker');
    $this->getJson(cp_route('form-marshal.report', ['site' => 'outreach']))->assertUnprocessable();
});


it('warns settings managers about short visitor messages without showing the configured wording', function (): void {
    config([
        'form-marshal.messages.blocked_form' => 'Short fixture wording',
        'form-marshal.messages.value_rejected' => str_repeat('é', 40),
    ]);
    $this->actingAs(User::make()->id('admin')->email('admin@example.test')->makeSuper());
    $this->get(cp_route('form-marshal.report'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('messageWarnings', 1)
        ->where('messageWarnings.0', __('form-marshal::messages.short_message_warnings.blocked_form'))
        ->etc()
    )->assertDontSee('Short fixture wording');
});
