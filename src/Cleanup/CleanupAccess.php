<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Cleanup;

use Bpmore\FormMarshal\Enforcement\Edition;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Statamic\Contracts\Forms\Form;
use Statamic\Facades\Site;

final class CleanupAccess
{
    public const PERMISSION = 'purge form submissions';

    public function __construct(private Edition $edition)
    {
    }

    public function allows(Form $form, string $site, ?Authenticatable $user = null): bool
    {
        $gate = $user ? Gate::forUser($user) : Gate::getFacadeRoot();
        $selected = Site::get($site);

        return $this->edition->canScanValues() && $selected && $gate->allows('view', $selected)
            && $gate->allows(self::PERMISSION) && $gate->allows('viewSubmissions', $form);
    }
}
