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
 * - One process per key refreshes an expired entry. The others get the last good value
 *   without waiting. Only when there is none (cold cache) they may wait, up to `$wait`
 *   seconds, for the refresh to end; then they get the fallback.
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

    private const POLL_MICROSECONDS = 100_000;

    /**
     * @template T
     *
     * @param  Closure(): T  $fetch  throws CrmApiNotFoundException when the network does not exist
     * @param  Closure(): T  $fallback  never cached
     * @param  float  $wait  seconds to wait for another process's refresh when there is no last good value
     * @return T
     */
    public static function remember(string $key, Closure $fetch, Closure $fallback, float $wait = 0): mixed
    {
        return self::lookup($key, $fetch, $fallback, $wait)->value;
    }

    /**
     * As remember(), saying also whether the value is the fallback served for lack of an answer.
     *
     * @param  Closure(): mixed  $fetch
     * @param  Closure(): mixed  $fallback
     */
    public static function lookup(string $key, Closure $fetch, Closure $fallback, float $wait = 0): CrmApiAnswer
    {
        $answer = self::cached($key, $fallback);
        if ($answer !== null) {
            return $answer;
        }

        $lock = Cache::lock("$key:lock", (int) ceil(self::seconds('crm-api.timeout', 3)) + self::LOCK_MARGIN);
        $deadline = hrtime(true) + (int) ($wait * 1e9);

        while (! $lock->get()) {
            // Waiting makes sense only on a cold cache, where the fallback may be the wrong network.
            if (Cache::has("$key:stale") || hrtime(true) >= $deadline) {
                return self::lastGood($key, $fallback);
            }

            usleep(self::POLL_MICROSECONDS);

            $answer = self::cached($key, $fallback);
            if ($answer !== null) {
                return $answer;
            }
        }

        try {
            // Another process may have refreshed between the read above and the lock.
            return self::cached($key, $fallback) ?? self::refresh($key, $fetch, $fallback);
        } finally {
            $lock->release();
        }
    }

    private static function refresh(string $key, Closure $fetch, Closure $fallback): CrmApiAnswer
    {
        try {
            $value = $fetch();
        } catch (CrmApiNotFoundException) {
            Cache::put("$key:miss", self::NOT_FOUND, (int) self::seconds('cache.not_found_ttl', 60));
            Cache::forget("$key:stale");

            return new CrmApiAnswer($fallback(), true);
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

        return new CrmApiAnswer($value, true);
    }

    /**
     * The answer that needs no call; null when a call is needed.
     */
    private static function cached(string $key, Closure $fallback): ?CrmApiAnswer
    {
        $value = Cache::get($key);
        if ($value !== null) {
            return new CrmApiAnswer($value, true);
        }

        return match (Cache::get("$key:miss")) {
            self::NOT_FOUND => new CrmApiAnswer($fallback(), true),
            self::FAILED => self::lastGood($key, $fallback),
            default => null,
        };
    }

    private static function lastGood(string $key, Closure $fallback): CrmApiAnswer
    {
        $value = Cache::get("$key:stale");

        return $value !== null ? new CrmApiAnswer($value, true) : new CrmApiAnswer($fallback(), false);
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
