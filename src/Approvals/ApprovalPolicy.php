<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Approvals;

use Bpmore\FormMarshal\Enforcement\Edition;
use Carbon\CarbonImmutable;
use Throwable;

final class ApprovalPolicy
{
    public function __construct(private ApprovalRepository $records, private Edition $edition)
    {
    }

    public function decision(string $form, array $verdict): array
    {
        $state = match ($verdict['severity']) {
            'phi' => $this->exception($form, $verdict),
            'pii-high' => $this->acknowledgement($form, $verdict),
            default => ['status' => 'not_required', 'record' => null],
        };
        $state['blocked'] = match ($verdict['severity']) {
            'phi' => config('form-marshal.enforcement.block_phi', true) && $state['status'] !== 'approved',
            'pii-high' => $this->edition->canScanValues() && config('form-marshal.enforcement.require_ack_pii_high', true)
                && $state['status'] !== 'acknowledged',
            default => false,
        };

        return $state;
    }

    /** An expiry is live at its exact boundary, independent of the scheduler. */
    public function hasExpired(array $record): bool
    {
        $expires = $record['expires_at'] ?? null;
        if (!is_string($expires) || $expires === '') {
            throw new \InvalidArgumentException('Invalid Form Marshal exception expiry.');
        }

        $format = strlen($expires) === 10 ? 'Y-m-d' : DATE_ATOM;
        $date = CarbonImmutable::createFromFormat('!' . $format, $expires, config('app.timezone'));
        if (!$date || $date->format($format) !== $expires) {
            throw new \InvalidArgumentException('Invalid Form Marshal exception expiry.');
        }

        return $date->lessThanOrEqualTo(now());
    }

    private function exception(string $form, array $verdict): array
    {
        if (!$this->edition->canScanValues()) {
            return ['status' => 'required', 'record' => null];
        }

        try {
            $record = $this->records->latest($form, 'exceptions');
            if (!$record) {
                return ['status' => 'required', 'record' => null];
            }
            if (!empty($record['voided_at']) || ($record['blueprint_hash'] ?? null) !== $verdict['reviewHash']) {
                return ['status' => 'changed', 'record' => $record];
            }
            $scope = $record['scope'] ?? null;
            $fields = array_column($verdict['reviewFields'], 'field');
            $covered = $scope === 'all' || (is_array($scope) && array_is_list($scope)
                && $fields !== [] && !array_diff($fields, array_filter($scope, 'is_string')));
            if (!$covered) {
                return ['status' => 'incomplete', 'record' => $record];
            }

            return ['status' => $this->hasExpired($record) ? 'expired' : 'approved', 'record' => $record];
        } catch (Throwable) {
            return ['status' => 'unavailable', 'record' => null];
        }
    }

    private function acknowledgement(string $form, array $verdict): array
    {
        if (!$this->edition->canScanValues()) {
            return ['status' => 'not_required', 'record' => null];
        }

        try {
            $record = $this->records->latest($form, 'acknowledgements');
            if (!$record) {
                return ['status' => 'acknowledgement_required', 'record' => null];
            }
            $valid = empty($record['voided_at']) && ($record['blueprint_hash'] ?? null) === $verdict['reviewHash'];

            return ['status' => $valid ? 'acknowledged' : 'changed', 'record' => $record];
        } catch (Throwable) {
            return ['status' => 'unavailable', 'record' => null];
        }
    }
}
