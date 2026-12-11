<?php

declare(strict_types=1);

use Bpmore\FormMarshal\Enforcement\Edition;
use Bpmore\FormMarshal\Enforcement\SubmittedValues;
use Bpmore\FormMarshal\Incidents\IncidentLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\StaticCache;
use Statamic\Facades\User;
use Statamic\Forms\Email;

const SYNTHETIC_IDENTIFIER = '123-45-6789';

function incidentRows(): \Illuminate\Support\Collection
{
    return DB::connection('form_marshal_local')->table(IncidentLog::TABLE)->get();
}

it('rejects a health form in Free before it can send email, even with storage off', function (): void {
    Mail::fake();
    $form = $this->form('intake', [['handle' => 'condition', 'field' => ['type' => 'text', 'display' => 'Diagnosis']]]);
    $form->store(false)->connections(['email' => [['to' => 'test@example.test']]])->save();
    $url = route('statamic.forms.submit', $form->handle());

    $this->postJson($url, ['condition' => 'Synthetic test'])
        ->assertUnprocessable()->assertJsonValidationErrors('*');
    expect($form->querySubmissions()->whereStatus('any')->count())->toBe(0);
    expect(File::exists(storage_path('form-marshal/incidents.sqlite')))->toBeFalse();
    Mail::assertNothingOutgoing();

    config(['form-marshal.enforcement.block_phi' => false]);
    $this->postJson($url, ['condition' => 'Synthetic test'])->assertOk()->assertJsonPath('success', true);
    expect($form->querySubmissions()->whereStatus('any')->count())->toBe(0);
    Mail::assertSent(Email::class, 1);
});

it('throws a Pro value error with the field label and keeps rejected input out of the HTML session', function (): void {
    enableMarshalPro();
    Mail::fake();
    config(['session.driver' => 'file', 'session.files' => storage_path('framework/sessions')]);
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
    app('redirect')->setSession(app('session.store'));
    $form = $this->form('contact', [['handle' => 'feedback', 'field' => ['type' => 'text', 'display' => 'Feedback']]]);
    $url = route('statamic.forms.submit', $form->handle());

    $this->from('/')->post($url . '?reference=private-query-marker', ['feedback' => SYNTHETIC_IDENTIFIER])
        ->assertRedirect('/')
        ->assertSessionHasErrors(['feedback' => 'Feedback. Remove sensitive information and try again.'], errorBag: 'form.contact')
        ->assertSessionMissing('_old_input.feedback')
        ->assertSessionMissing('_old_input.reference');
    $sessionFile = storage_path('framework/sessions/' . session()->getId());
    expect(File::get($sessionFile))->toContain('Remove sensitive information')
        ->not->toContain('6789', 'private-query-marker');
    $rows = incidentRows();
    expect($rows)->toHaveCount(1)
        ->and((array) $rows->sole())->toMatchArray([
            'form' => 'contact', 'site' => 'default', 'field' => 'feedback', 'detector' => 'ssn',
            'action' => 'rejected', 'severity' => 'high',
        ])
        ->and(json_encode($rows))->not->toContain('6789')
        ->and(json_encode(session()->all()))->not->toContain('6789')
        ->and($form->querySubmissions()->whereStatus('any')->count())->toBe(0);
    Mail::assertNothingOutgoing();

    $this->postJson($url, ['feedback' => '000-12-3456'])->assertOk();
    expect($form->submissions())->toHaveCount(1);
});

it('replaces sensitive values before they reach storage, success responses or email in Pro redact mode', function (): void {
    enableMarshalPro();
    config(['form-marshal.enforcement.value_scan' => 'redact']);
    Mail::fake();
    $form = $this->form('contact', [
        ['handle' => 'feedback', 'field' => ['type' => 'text', 'display' => 'Feedback']],
        ['handle' => 'topic', 'field' => ['type' => 'text', 'display' => 'Topic']],
    ]);
    $form->connections(['email' => [['to' => 'test@example.test']]])->save();
    $url = route('statamic.forms.submit', $form->handle());

    $this->postJson($url, ['feedback' => SYNTHETIC_IDENTIFIER, 'topic' => 'Office hours'])
        ->assertOk()
        ->assertJsonPath('submission.feedback', SubmittedValues::REDACTED)
        ->assertJsonPath('submission.topic', 'Office hours')
        ->assertDontSee('6789');
    $submission = $form->submissions()->sole();
    expect($submission->get('feedback'))->toBe(SubmittedValues::REDACTED)
        ->and($submission->get('topic'))->toBe('Office hours')
        ->and(incidentRows()->sole()->action)->toBe('redacted');
    Mail::assertSent(Email::class, fn (Email $mail) => $mail->getSubmission()->get('feedback') === SubmittedValues::REDACTED);
});

it('drops old input when native validation fails on a request carrying a value marked for redaction', function (): void {
    enableMarshalPro();
    config(['form-marshal.enforcement.value_scan' => 'redact']);
    $form = $this->form('contact', [
        ['handle' => 'feedback', 'field' => ['type' => 'text', 'display' => 'Feedback']],
        ['handle' => 'topic', 'field' => ['type' => 'text', 'display' => 'Topic', 'validate' => ['required']]],
    ]);

    $this->from('/')->post(route('statamic.forms.submit', $form->handle()), ['feedback' => SYNTHETIC_IDENTIFIER])
        ->assertRedirect('/')
        ->assertSessionHasErrors('topic', errorBag: 'form.contact')
        ->assertSessionMissing('_old_input.feedback');
    expect($form->submissions())->toBeEmpty();
});

it('recognizes submitted value context and does not run the Pro scanner in Free', function (): void {
    $form = $this->form('contact', [
        ['handle' => 'feedback', 'field' => ['type' => 'text', 'display' => 'Feedback']],
        ['handle' => 'born_on', 'field' => ['type' => 'text', 'display' => 'Birth date']],
        ['handle' => 'visit_date', 'field' => ['type' => 'text', 'display' => 'Preferred appointment date']],
    ]);
    $values = [
        'feedback' => ['ordinary' => 'Example', 'diagnosis with sample@example.test', '4111 1111 1111 1111'],
        'born_on' => '1982-03-02',
        'visit_date' => '1982-03-02',
    ];
    $review = app(SubmittedValues::class)->review($form, $values);
    expect($review['hits'])->toBe(['born_on' => ['dob'], 'feedback' => ['health_terms', 'card']])
        ->and($review['redacted']['feedback']['ordinary'])->toBe('Example');
    expect(app(Edition::class)->canScanValues())->toBeFalse();

    config(['form-marshal.enforcement.block_phi' => false]);
    $this->postJson(route('statamic.forms.submit', $form->handle()), ['feedback' => SYNTHETIC_IDENTIFIER])->assertOk();
    expect(File::exists(storage_path('form-marshal/incidents.sqlite')))->toBeFalse();
});

it('keeps the public action closed when a configured policy cannot load', function (): void {
    $form = $this->form('contact', [['handle' => 'feedback', 'field' => ['type' => 'text', 'display' => 'Feedback']]]);
    enableMarshalPro();
    config(['form-marshal.rule_packs' => [storage_path('missing-private-policy.yaml')]]);
    app()->forgetScopedInstances();

    $this->postJson(route('statamic.forms.submit', $form->handle()), ['feedback' => 'Synthetic test'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('*')
        ->assertDontSee('missing-private-policy');
    expect($form->submissions())->toBeEmpty();
});

it('blocks a health edit on the native builder and the status tag renders the saved decision', function (): void {
    $form = $this->form('contact', [['handle' => 'feedback', 'field' => ['type' => 'text', 'display' => 'Feedback']]]);
    $this->actingAs(User::make()->id('owner')->email('owner@example.test')->makeSuper());
    $before = File::get($form->path());
    $payload = ['pages' => [[
        '_id' => 'main',
        'sections' => [[
            'fields' => [[
                '_id' => 'field-one', 'handle' => 'feedback', 'type' => 'inline', 'fieldtype' => 'text',
                'config' => ['type' => 'text', 'display' => 'Diagnosis'],
            ]],
        ]],
    ]]];
    $url = cp_route('forms.builder.update', $form->handle());
    $this->patchJson($url, $payload)->assertUnprocessable()->assertJsonValidationErrors('pages');
    expect(File::get($form->path()))->toBe($before);

    config(['form-marshal.enforcement.block_on_blueprint_save' => false]);
    $this->patchJson($url, $payload)->assertSuccessful();
    expect(File::get($form->path()))->not->toBe($before);
    $this->postJson(route('statamic.forms.submit', $form->handle()), ['feedback' => 'Synthetic test'])->assertUnprocessable();

    $collection = Collection::make('marshal_test')->routes('/{slug}');
    $collection->save();
    $page = Entry::make()->collection($collection)->slug('marshal-status')->data([
        'title' => 'Test', 'template' => 'marshal-status', 'layout' => 'marshal-layout',
    ]);
    $page->save();
    $template = resource_path('views/marshal-status.antlers.html');
    $layout = resource_path('views/marshal-layout.antlers.html');
    try {
        File::ensureDirectoryExists(dirname($template));
        File::put($template, '{{ form_marshal:status form="contact" }}{{ if blocked }}{{ notice | sanitize }}{{ else }}Open{{ /if }}{{ /form_marshal:status }}');
        File::put($layout, '{{ template_content }}');
        $this->get('/marshal-status')->assertOk()->assertSeeText('This form is closed.');
        config(['form-marshal.enforcement.block_phi' => false]);
        $this->get('/marshal-status')->assertOk()->assertSeeText('Open');
    } finally {
        $page->delete();
        $collection->delete();
        File::delete([$template, $layout]);
    }
});

it('invalidates mapped static pages on FormSaved', function (): void {
    config(['form-marshal.static_urls' => ['contact' => ['/intake', 'https://other.example.test/intake']]]);
    StaticCache::partialMock()->shouldReceive('invalidateUrls')->once()->with(['/intake', 'https://other.example.test/intake']);
    $this->form('contact', [['handle' => 'condition', 'field' => ['type' => 'text', 'display' => 'Diagnosis']]]);
});

it('protects email-only Pro forms and prunes expired incident metadata', function (): void {
    enableMarshalPro();
    Mail::fake();
    $form = $this->form('contact', [['handle' => 'feedback', 'field' => ['type' => 'text', 'display' => 'Feedback']]]);
    $form->store(false)->connections(['email' => [['to' => 'test@example.test']]])->save();
    $url = route('statamic.forms.submit', $form->handle());

    $this->postJson($url, ['feedback' => SYNTHETIC_IDENTIFIER])->assertUnprocessable();
    Mail::assertNothingOutgoing();
    $this->postJson($url, ['feedback' => 'Thank you'])->assertOk();
    expect($form->querySubmissions()->whereStatus('any')->count())->toBe(0);
    Mail::assertSent(Email::class, 1);

    config(['form-marshal.incidents.keep_days' => 30]);
    DB::connection('form_marshal_local')->table(IncidentLog::TABLE)
        ->update(['occurred_at' => now('UTC')->subDays(31)->format('Y-m-d H:i:s')]);
    app(IncidentLog::class)->record('contact', 'default', ['feedback' => ['ssn']], 'rejected');
    app(IncidentLog::class)->prune();
    expect(incidentRows())->toHaveCount(1)
        ->and(incidentRows()->sole()->occurred_at)->toBeGreaterThan(now('UTC')->subDay()->format('Y-m-d H:i:s'));
});
