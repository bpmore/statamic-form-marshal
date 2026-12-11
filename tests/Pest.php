<?php

declare(strict_types=1);

pest()->extend(\Bpmore\FormMarshal\Tests\TestCase::class)->in('Feature');
pest()->extend(\Bpmore\FormMarshal\Tests\DatabaseTestCase::class)->in('Database');

function enableMarshalPro(): void
{
    config(['statamic.editions.addons.bpmore/statamic-form-marshal' => 'pro']);
    expect(app(\Bpmore\FormMarshal\Enforcement\Edition::class)->canScanValues())->toBeTrue();
}
