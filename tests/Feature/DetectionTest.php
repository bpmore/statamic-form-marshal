<?php

declare(strict_types=1);

use Bpmore\FormMarshal\Adapters\StatamicFormAdapter;
use Bpmore\FormMarshal\Detection\VerdictService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Statamic\Facades\Blink;

it('adapts native types and fields into core descriptions', function (): void {
    $form = $this->form('contact', [
        ['handle' => 'policy_number', 'field' => ['type' => 'text', 'display' => 'Membership number', 'instructions' => 'Check your card']],
        ['handle' => 'symptoms', 'field' => ['type' => 'select', 'display' => 'Preferred choice', 'options' => ['one' => 'A choice', 'two' => 'Another choice']]],
    ]);
    $fields = array_column(app(StatamicFormAdapter::class)->describe($form)['fields'], null, 'handle');

    expect($fields['policy_number'])->toMatchArray([
        'label' => 'Membership number', 'adminLabel' => 'policy number', 'description' => 'Check your card', 'type' => 'text',
    ])->and($fields['symptoms']['choices'])->toBe([
        ['text' => 'A choice', 'value' => 'one'], ['text' => 'one', 'value' => 'one'],
        ['text' => 'Another choice', 'value' => 'two'], ['text' => 'two', 'value' => 'two'],
    ]);
});

it('warms separate site caches on FormSaved and refreshes when the definition changes', function (): void {
    $form = $this->form('intake', [
        ['handle' => 'condition', 'field' => ['type' => 'text', 'display' => 'Diagnosis']],
    ]);
    $local = storage_path('form-marshal/verdicts/default/intake.json');
    $other = storage_path('form-marshal/verdicts/outreach/intake.json');
    expect(File::exists($local))->toBeTrue()->and(File::exists($other))->toBeTrue();
    $service = app(VerdictService::class);
    expect($service->forForm($form, 'default'))->toMatchArray(['severity' => 'phi', 'class' => 'phi']);
    $before = File::get($local);

    $form->formFields(['sections' => [['fields' => [
        ['handle' => 'topic', 'field' => ['type' => 'text', 'display' => 'Feedback']],
    ]]]])->save();
    expect(json_decode(File::get($local), true)['verdict']['severity'])->toBe('none');
    Blink::flush();
    expect($service->forForm($form, 'default')['severity'])->toBe('none')
        ->and($service->forForm($form, 'outreach')['severity'])->toBe('none')
        ->and(File::get($local))->not->toBe($before);
});

it('keeps WordPress default decisions for the disputed co-occurrence example', function (): void {
    $form = $this->form('visit', [
        ['handle' => 'reason', 'field' => ['type' => 'text', 'display' => 'Reason for visit']],
        ['handle' => 'dob', 'field' => ['type' => 'date', 'display' => 'Date of birth']],
    ]);
    expect(app(VerdictService::class)->forForm($form, 'default'))->toMatchArray(['class' => 'pii', 'severity' => 'pii-low']);
});

it('uses CI exit statuses and JSON without any submission data', function (): void {
    $risky = $this->form('intake', [['handle' => 'condition', 'field' => ['type' => 'text', 'display' => 'Diagnosis']]]);
    $this->form('feedback', [['handle' => 'topic', 'field' => ['type' => 'text', 'display' => 'Feedback']]]);
    $risky->makeSubmission()->data(['condition' => 'private-synthetic-marker'])->save();
    $status = Artisan::call('form-marshal:scan', ['--site' => 'outreach', '--json' => true]);
    $output = Artisan::output();
    $rows = collect(json_decode($output, true, flags: JSON_THROW_ON_ERROR))->keyBy('form');

    expect($status)->toBe(1)->and($rows->keys()->all())->toBe(['feedback', 'intake'])
        ->and($rows['intake'])->toMatchArray(['site' => 'outreach', 'severity' => 'phi'])
        ->and($output)->not->toContain('private-synthetic-marker');
    expect(Artisan::call('form-marshal:scan', ['--form' => 'feedback', '--json' => true]))->toBe(0)
        ->and(Artisan::call('form-marshal:scan', ['--form' => 'missing', '--json' => true]))->toBe(2);
});

it('invalidates the verdict when a configured policy changes the same definition', function (): void {
    $form = $this->form('intake', [
        ['handle' => 'topic', 'field' => ['type' => 'text', 'display' => 'Yellow canoe']],
    ]);
    $before = app(VerdictService::class)->forForm($form, 'default');
    $path = storage_path('custom.yaml');
    File::put($path, "version: 1\nlexicon:\n  health:\n    - term: yellow canoe\n      weight: 0.9\n");
    config(['form-marshal.rule_packs' => ['default', $path]]);
    app()->forgetScopedInstances();
    expect(app(VerdictService::class)->forForm($form, 'default')['severity'])->toBe($before['severity']);

    enableMarshalPro();
    app()->forgetScopedInstances();
    $after = app(VerdictService::class)->forForm($form, 'default');
    expect($before['severity'])->not->toBe('phi')
        ->and($after['severity'])->toBe('phi')
        ->and(collect($after['reasons'])->where('field', 'topic')->pluck('severity')->all())->toContain('phi');
});
