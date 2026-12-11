<?php

declare(strict_types=1);

use Bpmore\FormMarshal\Enforcement\Edition;
use Bpmore\FormMarshal\Incidents\IncidentLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

it('rejects and redacts before storing database-backed submissions and audits only detector metadata', function (): void {
    config([
        'statamic.editions.addons.bpmore/statamic-form-marshal' => 'pro',
        'form-marshal.incidents.connection' => 'testing',
    ]);
    expect(app(Edition::class)->canScanValues())->toBeTrue();
    Mail::fake();

    $form = $this->form('contact', [['handle' => 'feedback', 'field' => ['type' => 'text', 'display' => 'Feedback']]]);
    $url = route('statamic.forms.submit', $form->handle());
    $this->postJson($url, ['feedback' => '123-45-6789'])->assertUnprocessable();
    expect($form->querySubmissions()->whereStatus('any')->count())->toBe(0);
    Mail::assertNothingOutgoing();

    config(['form-marshal.enforcement.value_scan' => 'redact']);
    $this->postJson($url, ['feedback' => '123-45-6789'])->assertOk()->assertDontSee('6789');
    expect($form->submissions()->sole()->get('feedback'))->toBe('[redacted]')
        ->and(DB::connection('testing')->table(IncidentLog::TABLE)->orderBy('id')->pluck('action')->all())
        ->toBe(['rejected', 'redacted'])
        ->and(DB::connection('testing')->table(IncidentLog::TABLE)->where('detector', 'ssn')->count())->toBe(2);
});
