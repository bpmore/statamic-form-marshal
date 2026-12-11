<?php

declare(strict_types=1);

use Bpmore\FormMarshal\Settings\AlertSettings;
use Bpmore\FormMarshal\Settings\RetentionSettings;
use Bpmore\FormMarshal\Settings\SettingsFile;
use Carbon\Carbon;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Statamic\Facades\User;

it('keeps retention off by default and applies site and form settings after a dry run', function (): void {
    enableMarshalPro();
    Log::spy();
    $this->travelTo(Carbon::createFromTimestampUTC(1701000000));
    $form = $this->form('intake', []);
    $off = $this->form('off', []);
    $form->makeSubmission()->id('1700000001')->data(['note' => 'synthetic-purge-answer'])->saveQuietly();
    $form->makeSubmission()->id('1700000002')->site('default')->markAsSpam()->saveQuietly();
    $form->makeSubmission()->id('1700000003')->site('outreach')->asPartial()->saveQuietly();
    $form->makeSubmission()->id('1700827200')->site('default')->saveQuietly(); // Exactly two days old.
    $off->makeSubmission()->id('1700000004')->site('default')->saveQuietly();
    $this->artisan('form-marshal:purge')->expectsOutput('No retention schedules matched.')->assertSuccessful();
    expect($form->querySubmissions()->whereStatus('any')->count())->toBe(4);

    $editor = User::make()->id('admin')->email('admin@example.test')->makeSuper();
    $this->actingAs($editor);
    $settings = app(RetentionSettings::class);
    app(AlertSettings::class)->save('Keep this editor message.');
    $url = cp_route('form-marshal.cleanup.retention', [$form->handle(), 'default']);
    $this->patchJson($url, ['mode' => 'custom', 'days' => 0])->assertUnprocessable();
    $this->patchJson($url, ['mode' => 'custom', 'days' => 2])->assertRedirect();
    expect($settings->read($form, 'default')['effectiveDays'])->toBe(2)
        ->and($settings->read($form, 'outreach')['effectiveDays'])->toBeNull()
        ->and(app(AlertSettings::class)->text())->toBe('Keep this editor message.');

    expect(Artisan::call('form-marshal:purge', ['--dry-run' => true]))->toBe(0)
        ->and(Artisan::output())->toMatch('/\| intake\s+\| default\s+\| 2\s+\| 2\s+\| 0\s+\|/')
        ->and($form->querySubmissions()->whereStatus('any')->count())->toBe(4);
    Log::shouldNotHaveReceived('info', ['Form Marshal retention purge finished.', Mockery::any()]);

    expect(Artisan::call('form-marshal:purge'))->toBe(0)
        ->and(Artisan::output())->toMatch('/\| intake\s+\| default\s+\| 2\s+\| 2\s+\| 2\s+\|/')
        ->and($form->submission('1700000001'))->toBeNull()
        ->and($form->submission('1700000002'))->toBeNull()
        ->and($form->submission('1700000003'))->not->toBeNull()
        ->and($form->submission('1700827200'))->not->toBeNull()
        ->and($off->submission('1700000004'))->not->toBeNull();
    Log::shouldHaveReceived('info')->once()->with('Form Marshal retention purge finished.', [
        'form' => 'intake', 'site' => 'default', 'days' => 2, 'matched' => 2, 'deleted' => 2,
    ]);

    $this->patchJson($url, ['mode' => 'inherit'])->assertRedirect();
    expect($settings->read($form, 'default')['effectiveDays'])->toBeNull();
    config(['statamic.editions.addons.bpmore/statamic-form-marshal' => 'free']);
    $this->artisan('form-marshal:purge')->expectsOutput('Retention is available in Form Marshal Pro.')->assertSuccessful();
});

it('uses policy pack days only for flagged forms and allows explicit overrides', function (): void {
    enableMarshalPro();
    $path = storage_path('retention-policy.yaml');
    File::put($path, "version: 1\nretention:\n  enabled: true\n  default_days: 30\n");
    config(['form-marshal.rule_packs' => ['default', $path]]);
    app()->forgetScopedInstances();
    $flagged = $this->form('intake', [['handle' => 'condition', 'field' => ['display' => 'Diagnosis', 'type' => 'text']]]);
    $clear = $this->form('contact', []);
    $settings = app(RetentionSettings::class);
    expect($settings->read($flagged, 'default')['effectiveDays'])->toBe(30)
        ->and($settings->read($clear, 'default')['effectiveDays'])->toBeNull();
    $settings->save($flagged, 'default', 'off', null);
    $settings->save($clear, 'default', 'custom', 50);
    expect($settings->read($flagged, 'default')['effectiveDays'])->toBeNull()
        ->and($settings->read($flagged, 'outreach')['effectiveDays'])->toBe(30)
        ->and($settings->read($clear, 'default')['effectiveDays'])->toBe(50);
    config(['form-marshal.retention.enabled' => false]);
    expect($settings->read($flagged, 'outreach')['effectiveDays'])->toBeNull()
        ->and($settings->read($clear, 'default')['effectiveDays'])->toBe(50);
});

it('keeps records when a local override is malformed and the default would purge them', function (): void {
    enableMarshalPro();
    config(['form-marshal.retention.enabled' => true, 'form-marshal.retention.default_days' => 30]);
    $path = storage_path('damaged-settings.yaml');
    app()->instance(SettingsFile::class, new SettingsFile(app(Filesystem::class), $path));
    File::put($path, "retention:\n  default: corrupted-override\n");
    $form = $this->form('intake', [['handle' => 'condition', 'field' => ['display' => 'Diagnosis', 'type' => 'text']]]);
    $form->makeSubmission()->id('1700000001')->saveQuietly();

    $this->artisan('form-marshal:purge')
        ->expectsOutput('Could not finish the retention check for intake on default.')
        ->assertFailed();
    expect($form->submission('1700000001'))->not->toBeNull();
});
