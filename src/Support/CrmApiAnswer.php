<?php

namespace IVR\MultiTenancyUtils\Support;

/**
 * A value from the crm-api cache and whether crm-api stands behind it.
 *
 * Certain: a fresh answer, the last good one, or "the network does not exist".
 * Uncertain: the fallback served because crm-api failed or another process was still
 * asking it, with no earlier answer to fall back on.
 */
final class CrmApiAnswer
{
    public function __construct(
        public readonly mixed $value,
        public readonly bool $certain,
    ) {}
}
