<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use PDO;

/**
 * Anti-Brute Force and Rate Limiter.
 */
class RateLimiter
{
    public static function check(string $keyPrefix, int $maxAttempts = 5, int $decaySeconds = 900): void
    {
        $ip = Request::getClientIp();
        $cacheFile = sys_get_temp_dir() . '/rate_limit_' . md5($keyPrefix . '_' . $ip);

        $now = time();
        $records = [];

        if (file_exists($cacheFile)) {
            $data = file_get_contents($cacheFile);
            $decoded = json_decode($data, true);
            if (is_array($decoded)) {
                // Filter out timestamps older than decaySeconds
                $records = array_filter($decoded, fn($ts) => ($now - $ts) < $decaySeconds);
            }
        }

        if (count($records) >= $maxAttempts) {
            Response::error('Too many requests. Please try again later.', 429, [
                'retry_after_seconds' => $decaySeconds - ($now - min($records)),
            ]);
        }

        $records[] = $now;
        @file_put_contents($cacheFile, json_encode($records), LOCK_EX);
    }

    public static function clear(string $keyPrefix): void
    {
        $ip = Request::getClientIp();
        $cacheFile = sys_get_temp_dir() . '/rate_limit_' . md5($keyPrefix . '_' . $ip);
        if (file_exists($cacheFile)) {
            @unlink($cacheFile);
        }
    }
}
