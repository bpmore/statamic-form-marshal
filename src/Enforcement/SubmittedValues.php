<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Enforcement;

use Bpmore\FormMarshal\Adapters\StatamicFormAdapter;
use Bpmore\FormMarshalCore\Detection\ValueScanner;
use Bpmore\FormMarshalCore\Rules\RulePack;
use Statamic\Contracts\Forms\Form;

final class SubmittedValues
{
    public const REDACTED = '[redacted]';

    private ValueScanner $scanner;

    public function __construct(private StatamicFormAdapter $adapter, RulePack $rules)
    {
        $this->scanner = $rules->valueScanner();
    }

    /**
     * Public requests use the current fields. Stored records can also have retired field handles.
     *
     * @return array{hits: array, fields: array, redacted: array}
     */
    public function review(Form $form, array $values, bool $includeRetired = false): array
    {
        $hits = $fields = $redacted = [];
        $definition = array_column($this->adapter->describe($form)['fields'], null, 'handle');
        if ($includeRetired) {
            foreach (array_keys(array_diff_key($values, $definition)) as $handle) {
                if (is_string($handle) && preg_match('/^[a-z0-9_][a-z0-9_-]*$/iD', $handle)) {
                    $label = str_replace(['_', '-'], ' ', $handle);
                    $definition[$handle] = ['label' => $label, 'adminLabel' => $handle, 'description' => ''];
                }
            }
        }
        foreach ($definition as $handle => $field) {
            if (!array_key_exists($handle, $values)) {
                continue;
            }

            $context = implode(' ', [$field['adminLabel'], $field['label'], $field['description']]);
            $detectors = [];
            $safe = $this->inspect($values[$handle], $context, $detectors);
            if ($detectors !== []) {
                $hits[$handle] = array_keys($detectors);
                $fields[$handle] = $field['label'];
                $redacted[$handle] = $safe;
            }
        }

        return compact('hits', 'fields', 'redacted');
    }

    /** Keep the shape of a grouped field and replace only flagged leaves. */
    private function inspect(mixed $value, string $context, array &$detectors): mixed
    {
        if (is_array($value)) {
            foreach ($value as $key => $child) {
                $value[$key] = $this->inspect($child, $context, $detectors);
            }

            return $value;
        }
        if (!is_scalar($value) || is_bool($value) || $value === '') {
            return $value;
        }

        $text = (string) $value;
        $matches = $this->scanner->count_hits([[1 => $text]], [1 => 'text'])[1] ?? [];
        $sensitive = array_intersect_key($matches, array_fill_keys(['ssn', 'card', 'mrn'], true));

        if (isset($matches['dob']) && preg_match('/\b(?:dob|date\s+of\s+birth|birth\s*date|birthday|born)\b/i', $context . ' ' . substr($text, 0, ValueScanner::MAX_VALUE_BYTES))) {
            $sensitive['dob'] = true;
        }
        if (isset($matches['health_terms']) && array_intersect_key($matches, array_fill_keys(['email', 'phone', 'ssn', 'mrn', 'npi', 'insurance_id'], true))) {
            $sensitive['health_terms'] = true;
        }

        foreach (array_keys($sensitive) as $detector) {
            $detectors[$detector] = true;
        }

        return $sensitive === [] ? $value : self::REDACTED;
    }
}
