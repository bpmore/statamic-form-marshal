<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Approvals;

use Bpmore\FormMarshal\Enforcement\Edition;
use Illuminate\Support\Facades\Gate;
use Statamic\Contracts\Forms\Form;

final class ApprovalPermissions
{
    public const ACKNOWLEDGE = 'acknowledge form marshal warnings';
    public const APPROVE = 'approve form marshal exceptions';

    public function __construct(private Edition $edition)
    {
    }

    public function mayAcknowledge(Form $form): bool
    {
        return $this->edition->canScanValues() && Gate::allows(self::ACKNOWLEDGE) && Gate::allows('editFields', $form);
    }

    public function mayApprove(): bool
    {
        return $this->edition->canScanValues() && Gate::allows(self::APPROVE);
    }

    public function url(Form $form): ?string
    {
        return $this->mayApprove() || $this->mayAcknowledge($form)
            ? cp_route('form-marshal.approvals', $form->handle())
            : null;
    }
}
