<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Detection;

use Bpmore\FormMarshal\Adapters\StatamicFormAdapter;
use Bpmore\FormMarshalCore\Detection\Classifier;
use Bpmore\FormMarshalCore\Detection\Finding;
use Bpmore\FormMarshalCore\Detection\Signal;
use Bpmore\FormMarshalCore\Rules\RulePack;
use Illuminate\Filesystem\Filesystem;
use Statamic\Contracts\Forms\Form;

final class VerdictService
{
    public const LEVELS = ['none', 'pii-low', 'pii-high', 'phi'];

    // Change when the adapter, classification policy or cached payload shape changes.
    private const CACHE_VERSION = 4;

    public function __construct(
        private StatamicFormAdapter $adapter,
        private RulePack $rules,
        private Filesystem $files,
    ) {
    }

    public function forForm(Form $form, string $site): array
    {
        $definition = $this->adapter->describe($form);
        $fingerprint = hash('sha256', serialize([self::CACHE_VERSION, $definition, $this->rules->settings()]));
        $path = $this->path($site, $form->handle());
        $cached = $this->files->isFile($path) ? json_decode($this->files->get($path), true) : null;
        if (isset($cached['fingerprint'], $cached['verdict']) && $cached['fingerprint'] === $fingerprint) {
            return $cached['verdict'];
        }

        $verdict = [...$this->classify($definition), 'policyFingerprint' => $fingerprint];
        $this->files->ensureDirectoryExists(dirname($path));
        $this->files->replace($path, json_encode(compact('fingerprint', 'verdict'), JSON_THROW_ON_ERROR));

        return $verdict;
    }

    public function preview(Form $form): array
    {
        return $this->classify($this->adapter->describe($form));
    }

    private function path(string $site, string $form): string
    {
        $site = preg_match('/^[a-z0-9_-]+$/iD', $site) ? $site : hash('sha256', $site);
        $form = preg_match('/^[a-z0-9_-]+$/iD', $form) ? $form : hash('sha256', $form);

        return storage_path("form-marshal/verdicts/{$site}/{$form}.json");
    }

    private function classify(array $definition): array
    {
        $classifier = $this->rules->classifier();
        $finding = $classifier->classify($definition);
        $level = $this->level($finding);
        $fields = array_column($definition['fields'], null, 'id');
        $reasons = [];
        $fieldLevels = [];
        $review = [];
        $needsIdentifier = $finding->get_class() === Classifier::PHI
            && $finding->get_health_score() < $classifier->thresholds()['health_alone'];
        foreach ($finding->get_signals() as $signal) {
            if ($signal->confidence < 0.5 || !in_array($signal->kind, [Signal::KIND_HEALTH, Signal::KIND_IDENTIFIER, Signal::KIND_INSTRUMENT], true)) {
                continue;
            }
            $field = $fields[$signal->field_id] ?? null;
            $reason = [
                'field' => $field['handle'] ?? null,
                'label' => $field['label'] ?? null,
                'rule' => $signal->tag,
                'kind' => $signal->kind,
                'severity' => $field
                    ? ($fieldLevels[$field['id']] ??= $this->level($classifier->classify(['fields' => [$field]])))
                    : $level,
                'source' => $signal->evidence_type,
                'match' => $signal->evidence_ref,
            ];
            if ($field && $this->requiresReview($level, $reason, $needsIdentifier)) {
                $review[$field['handle']] = [
                    'field' => $field['handle'],
                    'label' => $field['label'],
                    'type' => trim($field['type'] . ' ' . $field['inputType']),
                ];
            }
            $reasons[serialize($reason)] = $reason;
        }

        ksort($review, SORT_STRING);

        return [
            'severity' => $level,
            'class' => $finding->get_class(),
            'risk' => $finding->get_severity(),
            'reasons' => array_values($reasons),
            'reviewFields' => array_values($review),
            'reviewHash' => hash('sha256', serialize(array_values($review))),
        ];
    }

    private function requiresReview(string $level, array $reason, bool $needsIdentifier): bool
    {
        return match ($level) {
            'pii-high' => $reason['severity'] === 'pii-high',
            'phi' => $reason['kind'] !== Signal::KIND_IDENTIFIER
                || $needsIdentifier
                || $reason['severity'] === 'pii-high'
                || $reason['rule'] === 'dates',
            default => false,
        };
    }

    private function level(Finding $finding): string
    {
        return match ($finding->get_class()) {
            Classifier::PHI, Classifier::PHI_INSTRUMENT => 'phi',
            Classifier::PII => in_array($finding->get_severity(), ['high', 'critical'], true) ? 'pii-high' : 'pii-low',
            default => 'none',
        };
    }
}
