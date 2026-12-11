<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Enforcement;

use Statamic\Facades\Addon;

final class Edition
{
    public function canScanValues(): bool
    {
        return Addon::get('bpmore/statamic-form-marshal')?->edition() === 'pro';
    }
}
