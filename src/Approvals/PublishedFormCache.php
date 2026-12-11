<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Approvals;

use Statamic\Facades\StaticCache;

final class PublishedFormCache
{
    public function invalidate(string $form): void
    {
        $urls = config('form-marshal.static_urls', [])[$form] ?? [];
        if ($urls !== []) {
            StaticCache::invalidateUrls($urls);
        }
    }
}
