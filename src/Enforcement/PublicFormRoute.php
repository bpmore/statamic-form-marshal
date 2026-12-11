<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Enforcement;

use Illuminate\Routing\Route;
use Statamic\FormsPro\Http\Controllers\AutomagicFormController;
use Statamic\Http\Controllers\FormController;

final class PublicFormRoute
{
    public static function submits(mixed $route): bool
    {
        return $route instanceof Route && (
            ($route->named('statamic.forms.submit') && $route->getControllerClass() === FormController::class)
            || self::automagic($route)
        );
    }

    public static function automagic(Route $route): bool
    {
        return $route->named('statamic.forms-pro.form.*.store') && $route->getControllerClass() === AutomagicFormController::class;
    }
}
