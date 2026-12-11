<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Cleanup;

use Illuminate\Support\Facades\File;
use RuntimeException;
use Statamic\Contracts\Forms\Form;

final class MetadataExport
{
    public function __construct(private StoredSubmissions $submissions)
    {
    }

    public function write(Form $form, string $site, string $path, callable $progress): int
    {
        $rows = [];
        foreach ($this->submissions->review($form, $site)['reasons'] as $reason) {
            $cells = [$form->handle(), $site, $reason['field'] ?? '', $reason['severity'], $reason['rule'], 'form'];
            $key = serialize($cells);
            $rows[$key] = [...$cells, ($rows[$key][6] ?? 0) + 1];
        }
        $query = $this->submissions->query($form, $site);
        $progress(['total' => $query->count()]);
        $scanned = 0;
        foreach ($query->orderBy('id')->lazy(200) as $submission) {
            foreach ($this->submissions->hits($form, $submission) as $field => $detectors) {
                foreach ($detectors as $detector) {
                    $cells = [$form->handle(), $site, $field, 'pii-high', $detector, 'submission'];
                    $key = serialize($cells);
                    $rows[$key] = [...$cells, ($rows[$key][6] ?? 0) + 1];
                }
            }
            if (++$scanned % 50 === 0) {
                $progress(['processed' => $scanned]);
            }
        }
        $progress(['processed' => $scanned, 'total' => $scanned]);

        ksort($rows, SORT_STRING);
        File::ensureDirectoryExists(dirname($path), 0700);
        $temp = $path . '.tmp';
        $stream = fopen($temp, 'wb');
        if (!$stream) {
            throw new RuntimeException('Could not open the cleanup export.');
        }
        try {
            if (fputcsv($stream, ['form', 'site', 'field', 'severity', 'detector', 'source', 'count'], escape: '') === false) {
                throw new RuntimeException('Could not write the cleanup export.');
            }
            foreach ($rows as $row) {
                if (fputcsv($stream, array_map($this->safeCell(...), $row), escape: '') === false) {
                    throw new RuntimeException('Could not write the cleanup export.');
                }
            }
            if (!fflush($stream) || !rename($temp, $path)) {
                throw new RuntimeException('Could not publish the cleanup export.');
            }
        } finally {
            fclose($stream);
            File::delete($temp);
        }

        return count($rows);
    }

    private function safeCell(string|int $value): string|int
    {
        return is_string($value) && preg_match('/^[\s\p{Z}]*[=+@-]|^[\t\r\n]/u', $value) ? "'" . $value : $value;
    }
}
