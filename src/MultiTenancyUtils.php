<?php

namespace IVR\MultiTenancyUtils;

use IVR\MultiTenancyUtils\Services\IvrNetworksApiService;
use IVR\MultiTenancyUtils\Support\CdnUtils;

class MultiTenancyUtils
{
    static function asset(string $fileName): string
    {
       return CdnUtils::asset($fileName);
    }

    static function productImage(string $fileName): string
    {
        return CdnUtils::product($fileName);
    }

    static function shopImage(string $fileName): string
    {
        return CdnUtils::shop($fileName);
    }

    /**
     * False when `app('tenant')` is the fallback network because crm-api did not answer in time:
     * do not write it anywhere (registrations, for example).
     */
    public static function tenantIsCertain(): bool
    {
        return app(Support\TenantResolution::class)->isCertain();
    }

    static function getBrandData(): ?Data\Brand\BrandData
    {
        $service = new IvrNetworksApiService;
        return $service->getTenantBrand();
    }
}
