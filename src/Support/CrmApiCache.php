<?php

namespace IVR\MultiTenancyUtils\Support;

use Closure;
use Illuminate\Support\Facades\Cache;
use IVR\MultiTenancyUtils\Exceptions\CrmApiNotFoundException;
use IVR\MultiTenancyUtils\Exceptions\CrmApiUnavailableException;
use Throwable;

/**
 * Cache of the crm-api answers that keeps a slow or broken crm-api from filling the PHP pool.
 *
 * - One process per key refreshes an expired entry. The others never wait for it: they get
 *   the last good value or, if there is none, the fallback.
 * - "Not found" is an answer: remembered for `not_found_ttl`, and the last good value is dropped.
 * - A failure is remembered for `error_ttl` only (a few seconds); meanwhile the last good
 *   value is served, up to `stale_ttl` after it was fetched.
 */
class CrmApiCache
{
    private const NOT_FOUND = 'not_found';

    private const FAILED = 'failed';

    /** Longer than any request timeout, so it expires only if the process dies. */
    private const LOCK_MARGIN = 10;

    private const REPORT_EVERY = 60;

    /**
     * @template T
     *
     * @param  Closure(): T  $fetch  throws CrmApiNotFoundException when the network does not exist
     * @param  Closure(): T  $fallback  never cached
     * @return T
     */
    public static function remember(string $key, Closure $fetch, Closure $fallback): mixed
    {
        $answer = self::cached($key, $fallback);
        if ($answer !== null) {
            return $answer[0];
        }

        $lock = Cache::lock("$key:lock", (int) ceil(self::seconds('crm-api.timeout', 3)) + self::LOCK_MARGIN);

        if (! $lock->get()) {
            return self::lastGood($key, $fallback);
        }

        try {
            // Another process may have refreshed between the read above and the lock.
            $answer = self::cached($key, $fallback);

            return $answer !== null ? $answer[0] : self::refresh($key, $fetch, $fallback);
        } finally {
            $lock->release();
        }
    }

    private static function refresh(string $key, Closure $fetch, Closure $fallback): mixed
    {
        try {
            $value = $fetch();
        } catch (CrmApiNotFoundException) {
            Cache::put("$key:miss", self::NOT_FOUND, (int) self::seconds('cache.not_found_ttl', 60));
            Cache::forget("$key:stale");

            return $fallback();
        } catch (Throwable $exception) {
            Cache::put("$key:miss", self::FAILED, (int) self::seconds('cache.error_ttl', 5));

            // During an outage every retry fails: one report per minute and key is enough.
            if (Cache::add("$key:reported", true, self::REPORT_EVERY)) {
                report(new CrmApiUnavailableException($key, $exception));
            }

            return self::lastGood($key, $fallback);
        }

        Cache::put($key, $value, (int) self::seconds('cache.ttl', 600));
        Cache::put("$key:stale", $value, (int) self::seconds('cache.stale_ttl', 86400));

        return $value;
    }

    /**
     * The answer that needs no call, wrapped because it may be null; null when a call is needed.
     *
     * @return array{mixed}|null
     */
    private static function cached(string $key, Closure $fallback): ?array
    {
        $value = Cache::get($key);
        if ($value !== null) {
            return [$value];
        }

        return match (Cache::get("$key:miss")) {
            self::NOT_FOUND => [$fallback()],
            self::FAILED => [self::lastGood($key, $fallback)],
            default => null,
        };
    }

    private static function lastGood(string $key, Closure $fallback): mixed
    {
        return Cache::get("$key:stale") ?? $fallback();
    }

    /**
     * Defaults repeated here: a config file published by an app before these options existed
     * replaces the whole `cache` and `crm-api` arrays of the package.
     */
    private static function seconds(string $option, int $default): float
    {
        return (float) config("multitenancy-utils-laravel.$option", $default);
    }
}
