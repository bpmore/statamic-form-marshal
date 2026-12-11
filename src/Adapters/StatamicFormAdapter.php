<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Adapters;

use Statamic\Contracts\Forms\Form;

final class StatamicFormAdapter
{
    /** Read the resolved blueprint so references and imports use their effective field configuration. */
    public function describe(Form $form): array
    {
        $fields = [];
        foreach ($form->formFields()->toBlueprint()->fields()->all()->sortKeys() as $handle => $field) {
            $config = $field->config();
            $type = $field->type();
            $fields[] = [
                'id' => count($fields) + 1,
                'handle' => (string) $handle,
                'label' => (string) $field->display(),
                'adminLabel' => str_replace(['_', '-'], ' ', (string) $handle),
                'description' => (string) ($config['instructions'] ?? ''),
                'placeholder' => (string) ($config['placeholder'] ?? ''),
                'type' => match ($type) {
                    'short_answer' => 'text',
                    'long_answer' => 'textarea',
                    'dropdown' => 'select',
                    'multiple_choice' => 'radio',
                    'checkboxes' => 'checkbox',
                    'files', 'assets', 'form_upload' => 'fileupload',
                    'html', 'section', 'heading' => 'html',
                    default => $type,
                },
                'inputType' => (string) ($config['input_type'] ?? ''),
                'choices' => $this->choices((array) ($config['options'] ?? [])),
            ];
        }

        return [
            'id' => 1,
            'title' => (string) $form->title(),
            'description' => (string) $form->get('description', ''),
            'fields' => $fields,
        ];
    }

    private function choices(array $options): array
    {
        $choices = [];
        $isList = array_is_list($options);
        foreach ($options as $key => $option) {
            $value = is_array($option) ? ($option['key'] ?? $option['value'] ?? '') : ($isList ? $option : $key);
            $label = is_array($option) ? ($option['value'] ?? $option['label'] ?? $option['text'] ?? $value) : $option;
            if (is_scalar($label) && is_scalar($value)) {
                $choices[] = ['text' => (string) $label, 'value' => (string) $value];
                if ((string) $value !== '' && (string) $label !== (string) $value && !is_numeric($value)) {
                    $choices[] = ['text' => (string) $value, 'value' => (string) $value];
                }
            }
        }

        return $choices;
    }
}
