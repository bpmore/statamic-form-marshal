<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Enforcement;

use Bpmore\FormMarshal\Approvals\ApprovalPolicy;
use Bpmore\FormMarshal\Detection\VerdictService;
use Bpmore\FormMarshalCore\Rules\RulePack;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Statamic\Contracts\Forms\Form;
use Statamic\Facades\Site;
use Throwable;

final class FormAccess
{
    public function siteFor(Request $request): string
    {
        $referer = $request->headers->get('referer');

        return (($referer ? Site::findByUrl($referer) : null) ?? Site::current())->handle();
    }

    /** The current decision is shared by the status tag and the two submit hooks. */
    public function status(?Form $form, string $site): array
    {
        try {
            $verdict = $form ? app(VerdictService::class)->forForm($form, $site) : null;
            $decision = $verdict ? app(ApprovalPolicy::class)->decision($form->handle(), $verdict) : null;
        } catch (Throwable) {
            $verdict = $decision = null;
        }

        $severity = $verdict['severity'] ?? 'unavailable';
        $blocked = $decision['blocked'] ?? true;
        return [
            'blocked' => $blocked,
            'verdict' => $severity,
            'approvalStatus' => $decision['status'] ?? 'unavailable',
            'notice' => $blocked ? $this->message('blocked_form') : '',
        ];
    }

    public function message(string $key): string
    {
        return $this->customMessage($key) ?? __("form-marshal::messages.{$key}");
    }

    public function messageWarnings(): array
    {
        $warnings = [];
        foreach (['blocked_form', 'value_rejected'] as $key) {
            $custom = $this->customMessage($key);
            if ($custom !== null && Str::length(trim($custom)) < 40) {
                $warnings[] = __("form-marshal::messages.short_message_warnings.{$key}");
            }
        }

        return $warnings;
    }

    private function customMessage(string $key): ?string
    {
        $custom = config("form-marshal.messages.{$key}");
        try {
            $custom ??= app(RulePack::class)->settings()['messages'][$key] ?? null;
        } catch (Throwable) {
            // A bad policy must not prevent a safe closure notice.
        }

        return is_string($custom) && trim($custom) !== '' ? $custom : null;
    }
}
