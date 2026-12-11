<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Http\Middleware;

use Bpmore\FormMarshal\Approvals\ApprovalPolicy;
use Bpmore\FormMarshal\Detection\VerdictService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Statamic\Contracts\Forms\Form;
use Statamic\Forms\Fields\FormFieldTransformer;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class BlueprintGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        $form = $request->route('form');
        if (
            !config('form-marshal.enforcement.block_phi', true)
            || !config('form-marshal.enforcement.block_on_blueprint_save', true)
            || !$form instanceof Form
            || !Gate::allows('editFields', $form)
        ) {
            return $next($request);
        }

        $definition = $this->proposedFields($request->input('pages'));
        if ($definition === null) {
            return $next($request);
        }

        try {
            $candidate = clone $form;
            $candidate->formFields($definition);
            $verdict = app(VerdictService::class)->preview($candidate);
        } catch (Throwable) {
            // Let the native editor validate unfamiliar payloads. Collection is still gated.
            return $next($request);
        }
        if ($verdict['severity'] === 'phi' && app(ApprovalPolicy::class)->decision($form->handle(), $verdict)['blocked']) {
            throw ValidationException::withMessages(['pages' => __('form-marshal::messages.blueprint_blocked')]);
        }

        return $next($request);
    }

    private function proposedFields(mixed $pages): ?array
    {
        if (!is_array($pages) || $pages === []) {
            return null;
        }

        $result = [];
        foreach ($pages as $page) {
            if (!is_array($page) || !is_string($page['_id'] ?? null) || !is_array($page['sections'] ?? null)) {
                return null;
            }
            $sections = [];
            foreach ($page['sections'] as $section) {
                if (!is_array($section) || !is_array($section['fields'] ?? null)) {
                    return null;
                }
                $fields = [];
                foreach ($section['fields'] as $field) {
                    $type = $field['type'] ?? null;
                    if ($type === 'link_fields') {
                        continue;
                    }
                    if (!in_array($type, ['inline', 'reference', 'import'], true)) {
                        return null;
                    }
                    try {
                        $fields[] = FormFieldTransformer::fromVue($field);
                    } catch (Throwable) {
                        return null;
                    }
                }
                $sections[] = ['fields' => $fields];
            }
            $result[] = ['id' => $page['_id'], 'sections' => $sections];
        }

        return ['pages' => $result];
    }
}
