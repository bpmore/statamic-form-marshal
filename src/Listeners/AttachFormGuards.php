<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Listeners;

use Bpmore\FormMarshal\Enforcement\PublicFormRoute;
use Bpmore\FormMarshal\Http\Middleware\BlueprintGuard;
use Bpmore\FormMarshal\Http\Middleware\GuardFormRequest;
use Illuminate\Routing\Events\RouteMatched;
use Statamic\Http\Controllers\CP\Forms\FormBuilderController;

final class AttachFormGuards
{
    public function handle(RouteMatched $event): void
    {
        $route = $event->route;
        if (PublicFormRoute::submits($route) && !in_array(GuardFormRequest::class, $route->middleware(), true)) {
            $route->middleware(GuardFormRequest::class);
        }
        if (
            $route->named('statamic.cp.forms.builder.update')
            && $route->getControllerClass() === FormBuilderController::class
            && !in_array(BlueprintGuard::class, $route->middleware(), true)
        ) {
            $route->middleware(BlueprintGuard::class);
        }
    }
}
