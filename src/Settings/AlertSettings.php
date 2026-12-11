<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Settings;

final class AlertSettings
{
    public function __construct(private SettingsFile $file)
    {
    }

    public function text(): ?string
    {
        $text = $this->file->read()['cp_alert'] ?? config('form-marshal.messages.cp_alert');

        return is_string($text) && trim($text) !== '' ? $text : null;
    }

    public function save(?string $text): void
    {
        $this->file->update(fn (array $data) => [...$data, 'cp_alert' => trim($text ?? '')]);
    }
}
