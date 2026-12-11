<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Settings;

use Bpmore\FormMarshal\Detection\VerdictService;
use Bpmore\FormMarshalCore\Rules\RulePack;
use RuntimeException;
use Statamic\Contracts\Forms\Form;

final class RetentionSettings
{
    public function __construct(private SettingsFile $file, private RulePack $rules, private VerdictService $verdicts)
    {
    }

    public function read(Form $form, string $site): array
    {
        $overrides = $this->file->read()['retention'] ?? [];
        $siteOverrides = is_array($overrides) ? ($overrides[$site] ?? []) : null;
        if (!is_array($siteOverrides)) {
            throw new RuntimeException('Invalid Form Marshal retention overrides.');
        }
        $value = $siteOverrides[$form->handle()] ?? null;
        $pack = $this->rules->settings()['retention'] ?? [];
        $days = config('form-marshal.retention.default_days') ?? $pack['default_days'] ?? null;
        if ($days !== null && (!is_int($days) || $days < 1 || $days > 36500)) {
            throw new RuntimeException('Invalid Form Marshal retention days.');
        }
        $enabled = config('form-marshal.retention.enabled') ?? $pack['enabled'] ?? false;
        if (!is_bool($enabled)) {
            throw new RuntimeException('Invalid Form Marshal retention setting.');
        }
        $default = $enabled && $days !== null && $this->verdicts->forForm($form, $site)['severity'] !== 'none' ? $days : null;

        $effective = match (true) {
            $value === null => $default,
            $value === 'off' => null,
            is_int($value) && $value >= 1 && $value <= 36500 => $value,
            default => throw new RuntimeException('Invalid Form Marshal retention override.'),
        };

        return [
            'mode' => $value === null ? 'inherit' : ($value === 'off' ? 'off' : 'custom'),
            'days' => is_int($value) ? $value : $days,
            'effectiveDays' => $effective,
            'defaultDays' => $default,
        ];
    }

    public function save(Form $form, string $site, string $mode, ?int $days): void
    {
        $handle = $form->handle();
        $this->file->update(function (array $settings) use ($site, $handle, $mode, $days): array {
            if ($mode === 'inherit') {
                unset($settings['retention'][$site][$handle]);
                if (empty($settings['retention'][$site])) {
                    unset($settings['retention'][$site]);
                }
                if (empty($settings['retention'])) {
                    unset($settings['retention']);
                }
            } else {
                $settings['retention'][$site][$handle] = $mode === 'off' ? 'off' : $days;
            }

            return $settings;
        });
    }
}
