<?php

namespace IVR\MultiTenancyUtils\Support;

/**
 * Whether the tenant of this request came from crm-api or is a guess.
 *
 * With domain discovery, a cold cache and crm-api slow or down, `app('tenant')` is the
 * fallback network even on a domain that belongs to another one. Anything that writes
 * the tenant somewhere (a registration, for example) should refuse when it is uncertain.
 */
final class TenantResolution
{
    private bool $certain = true;

    public function markUncertain(): void
    {
        $this->certain = false;
    }

    public function isCertain(): bool
    {
        // The tenant is resolved lazily: resolve it before answering.
        app('tenant');

        return $this->certain;
    }
}
