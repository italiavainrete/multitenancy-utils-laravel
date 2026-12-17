<?php

namespace IVR\MultiTenancyUtils\Exceptions;

use RuntimeException;
use Throwable;

/**
 * crm-api did not give a usable answer (timeout, connection, 5xx, malformed body).
 * Reported, never thrown to the caller: the cause is in getPrevious().
 */
class CrmApiUnavailableException extends RuntimeException
{
    public function __construct(private readonly string $cacheKey, Throwable $previous)
    {
        parent::__construct('CRM API unavailable: '.$previous->getMessage(), 0, $previous);
    }

    /**
     * @return array<string, string>
     */
    public function context(): array
    {
        return ['cache_key' => $this->cacheKey];
    }
}
