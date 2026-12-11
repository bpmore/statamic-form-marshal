<?php

declare(strict_types=1);

use Bpmore\FormMarshal\Cleanup\StoredSubmissions;
use Bpmore\FormMarshal\Settings\RetentionSettings;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Statamic\Eloquent\Forms\SubmissionQueryBuilder;
use Statamic\Facades\User;

it('redacts and purges through the Eloquent driver while preserving dates, site and legacy metadata', function (): void {
    enableMarshalPro();
    $this->travelTo(Carbon::createFromTimestampUTC(1701000000));
    $form = $this->form('intake', [
        ['handle' => 'condition', 'field' => ['display' => 'Diagnosis', 'type' => 'text']],
        ['handle' => 'project', 'field' => ['display' => 'Project code', 'type' => 'text']],
    ]);
    $off = $this->form('off', []);
    expect($form->querySubmissions())->toBeInstanceOf(SubmissionQueryBuilder::class);
    $form->makeSubmission()->id('1700000001')->data(['condition' => 'Synthetic answer', 'project' => 'Keep'])->saveQuietly();
    $form->makeSubmission()->id('1700000002')->site('outreach')->data(['condition' => 'Outreach'])->saveQuietly();
    $form->makeSubmission()->id('1700827200')->site('default')->saveQuietly();
    $off->makeSubmission()->id('1700000004')->site('default')->saveQuietly();
    $store = app(StoredSubmissions::class);
    Schema::create('jobs', function (Blueprint $table): void {
        $table->id();
        $table->string('queue')->index();
        $table->longText('payload');
        $table->unsignedTinyInteger('attempts');
        $table->unsignedInteger('reserved_at')->nullable();
        $table->unsignedInteger('available_at');
        $table->unsignedInteger('created_at');
    });
    $editor = User::make()->id('operator')->email('operator@example.test')->makeSuper();
    $editor->save();
    $this->actingAs($editor);
    config(['queue.default' => 'database', 'queue.connections.database.connection' => 'testing']);
    $params = ['intake', 'default'];
    $response = $this->postJson(cp_route('form-marshal.cleanup.prepare', $params), ['action' => 'redact'])->assertRedirect();
    parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
    $run = [...$params, $query['run']];
    $status = cp_route('form-marshal.cleanup.status', $run);
    $this->getJson($status)->assertJsonPath('status', 'planning');
    expect(DB::table('jobs')->count())->toBe(1);
    $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--sleep' => 0])->assertSuccessful();
    $this->getJson($status)->assertJsonPath('status', 'ready')->assertJsonPath('total', 1);
    $this->postJson(cp_route('form-marshal.cleanup.confirm', $run), ['confirmed_count' => 1])->assertRedirect();
    $this->getJson($status)->assertJsonPath('status', 'queued');
    expect($store->onSite($form, 'default', '1700000001')->get('condition'))->toBe('Synthetic answer');
    $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--sleep' => 0])->assertSuccessful();
    $this->getJson($status)->assertJsonPath('status', 'complete')->assertJsonPath('changed', 1);
    $row = $store->onSite($form, 'default', '1700000001');
    expect($row->date()->getTimestamp())->toBe(1700000001)
        ->and($row->data()->all())->toBe(['condition' => '[redacted]', 'project' => 'Keep']);
    app(RetentionSettings::class)->save($form, 'default', 'custom', 2);
    expect(Artisan::call('form-marshal:purge', ['--dry-run' => true]))->toBe(0)
        ->and(Artisan::output())->toMatch('/\| intake\s+\| default\s+\| 2\s+\| 1\s+\| 0\s+\|/')
        ->and($store->onSite($form, 'default', '1700000001'))->not->toBeNull();
    expect(Artisan::call('form-marshal:purge'))->toBe(0)
        ->and(Artisan::output())->toMatch('/\| intake\s+\| default\s+\| 2\s+\| 1\s+\| 1\s+\|/')
        ->and($store->onSite($form, 'default', '1700000001'))->toBeNull()
        ->and($store->onSite($form, 'default', '1700827200'))->not->toBeNull()
        ->and($store->onSite($form, 'outreach', '1700000002'))->not->toBeNull()
        ->and($store->onSite($off, 'default', '1700000004'))->not->toBeNull();
});

it('walks every page of a retention inventory before deleting', function (): void {
    enableMarshalPro();
    $this->travelTo(Carbon::createFromTimestampUTC(1701000000));
    $form = $this->form('bulk', []);
    foreach (range(1700000001, 1700000205) as $id) {
        $form->makeSubmission()->id((string) $id)->saveQuietly();
    }
    $form->makeSubmission()->id('1701000000')->saveQuietly();
    app(RetentionSettings::class)->save($form, 'default', 'custom', 2);

    expect(Artisan::call('form-marshal:purge', ['--dry-run' => true]))->toBe(0)
        ->and(Artisan::output())->toMatch('/\| bulk\s+\| default\s+\| 2\s+\| 205\s+\| 0\s+\|/')
        ->and($form->querySubmissions()->whereStatus('any')->count())->toBe(206);
    expect(Artisan::call('form-marshal:purge'))->toBe(0)
        ->and(Artisan::output())->toMatch('/\| bulk\s+\| default\s+\| 2\s+\| 205\s+\| 205\s+\|/')
        ->and($form->querySubmissions()->whereStatus('any')->count())->toBe(1)
        ->and($form->submission('1701000000'))->not->toBeNull();
});
