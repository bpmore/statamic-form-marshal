<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Commands;

use Bpmore\FormMarshal\Reports\FormReport;
use Illuminate\Console\Command;
use Statamic\Facades\Site;

final class Scan extends Command
{
    protected $signature = 'form-marshal:scan {--form= : Form handle} {--site= : Site handle} {--json : Output JSON}';

    public function __construct()
    {
        parent::__construct();
        $this->setDescription(__('form-marshal::messages.scan_description'));
    }

    public function handle(FormReport $report): int
    {
        $handle = $this->option('form');
        $siteHandle = $this->option('site');
        $sites = $siteHandle === null ? Site::all() : collect([Site::get($siteHandle)])->filter();
        $forms = $report->forms($handle);
        if ($sites->isEmpty() || ($handle !== null && $forms->isEmpty())) {
            $error = __('form-marshal::messages.unknown_scope');
            if ($this->option('json')) {
                $this->line(json_encode(['error' => $error], JSON_THROW_ON_ERROR));
            } else {
                $this->error($error);
            }

            return self::INVALID;
        }

        $rows = [];
        $hasUnapprovedHealth = false;
        foreach ($sites as $site) {
            foreach ($forms as $form) {
                $row = $report->describe($form, $site->handle());
                $rows[] = $row;
                $hasUnapprovedHealth = $hasUnapprovedHealth || ($row['severity'] === 'phi' && $row['approvalStatus'] !== 'approved');
            }
        }
        if ($this->option('json')) {
            $this->line(json_encode($rows, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
        } else {
            $this->table(
                [
                    __('form-marshal::messages.form'),
                    __('form-marshal::messages.site'),
                    __('form-marshal::messages.severity'),
                    __('form-marshal::messages.approval'),
                ],
                array_map(fn (array $row) => [
                    $row['form'],
                    $row['site'],
                    __("form-marshal::messages.levels.{$row['severity']}"),
                    __("form-marshal::messages.approval_statuses.{$row['approvalStatus']}"),
                ], $rows),
            );
        }

        return $hasUnapprovedHealth ? self::FAILURE : self::SUCCESS;
    }
}
