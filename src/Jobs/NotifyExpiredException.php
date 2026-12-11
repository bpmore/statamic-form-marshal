<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Jobs;

use Bpmore\FormMarshal\Approvals\ExpiryNotifications;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Statamic\Facades\Form;

final class NotifyExpiredException implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $uniqueFor = 300;

    public function __construct(private string $form)
    {
    }

    public function uniqueId(): string
    {
        return $this->form;
    }

    public function handle(ExpiryNotifications $notifications): void
    {
        if ($form = Form::find($this->form)) {
            $notifications->sendFor($form);
        }
    }
}
