<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Tags;

use Bpmore\FormMarshal\Enforcement\FormAccess;
use Statamic\Facades\Form;
use Statamic\Facades\Site;
use Statamic\Tags\Tags;

final class FormMarshal extends Tags
{
    protected static $handle = 'form_marshal';

    public function status()
    {
        $handle = $this->params->get('form');
        $form = is_string($handle) ? Form::find($handle) : null;
        $status = app(FormAccess::class)->status($form, Site::current()->handle());

        $public = array_intersect_key($status, array_flip(['blocked', 'verdict', 'notice']));

        return $this->isPair ? $this->parse($public) : $public;
    }
}
