<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Http\Middleware;

use Bpmore\FormMarshal\Enforcement\PublicFormRoute;
use Bpmore\FormMarshal\Enforcement\SubmissionGuard;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Statamic\Contracts\Forms\Form;
use Statamic\Facades\Form as Forms;
use Statamic\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

final class GuardFormRequest
{
    public function __construct(private SubmissionGuard $guard)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $form = $request->route('form');
        $automagic = PublicFormRoute::automagic($request->route());
        if ($automagic && is_string($form)) {
            $form = Forms::find($form);
            if (!$form?->get('automagic_form') || !$form->formFields()->pages()->contains('id', $request->route('page'))) {
                return $next($request);
            }
        }
        if (!$form instanceof Form) {
            return $next($request);
        }

        $redirect = $request->input('_error_redirect');
        try {
            $sensitive = $this->guard->inspectRequest($request, $form);
        } catch (ValidationException $exception) {
            if ($request->ajax() && !$automagic) {
                $errors = $exception->errors();

                return response()->json([
                    'errors' => array_merge(...array_values($errors)),
                    'error' => array_map(fn (array $messages) => $messages[0], $errors),
                ], 400);
            }

            $previous = is_string($redirect) && !URL::isExternalToApplication($redirect) ? $redirect : url()->previous();
            throw $exception->errorBag('form.' . $form->handle())
                ->redirectTo(URL::isExternalToApplication($previous) ? url('/') : $previous);
        }

        $response = $next($request);
        if ($sensitive) {
            // A native validation error may otherwise keep the unredacted request as old input.
            $request->replace([]);
            $request->query->replace([]);
            if ($request->hasSession()) {
                $request->session()->forget('_old_input');
            }
        }

        return $response;
    }
}
