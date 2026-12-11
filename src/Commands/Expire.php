<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Commands;

use Bpmore\FormMarshal\Approvals\ExpiryNotifications;
use Illuminate\Console\Command;
use Statamic\Facades\Form;

final class Expire extends Command
{
    protected $signature = 'form-marshal:expire';

    public function __construct()
    {
        parent::__construct();
        $this->setDescription(__('form-marshal::messages.expire_description'));
    }

    public function handle(ExpiryNotifications $notifications): int
    {
        $sent = 0;
        foreach (Form::all() as $form) {
            $sent += $notifications->sendFor($form);
        }
        $this->info(trans_choice('form-marshal::messages.expiry_count', $sent));

        return self::SUCCESS;
    }
}
