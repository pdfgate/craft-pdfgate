<?php

declare(strict_types=1);

namespace PdfGate\Craft\helpers;

use yii\caching\CacheInterface;

/**
 * Counts requests per client in one minute windows.
 */
final class RateLimiter
{
    private function __construct()
    {
    }

    /**
     * Records a request and tells whether it is within the limit.
     *
     * @param int $limit Requests allowed per minute. 0 or less means no limit.
     * @param int|null $now Unix time, for tests.
     */
    public static function allow(CacheInterface $cache, string $client, int $limit, ?int $now = null): bool
    {
        if ($limit <= 0) {
            return true;
        }

        $window = intdiv($now ?? time(), 60);
        $key = 'pdfgate:throttle:' . sha1($client) . ':' . $window;
        $count = $cache->get($key);
        $count = is_int($count) ? $count : 0;

        if ($count >= $limit) {
            return false;
        }

        $cache->set($key, $count + 1, 120);

        return true;
    }
}
