<?php

namespace IVR\MultiTenancyUtils\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use IVR\MultiTenancyUtils\Constants\BrandDataSource;
use IVR\MultiTenancyUtils\Contracts\RetrievesShopsListContract;
use IVR\MultiTenancyUtils\Contracts\RetrievesTenantBrandContract;
use IVR\MultiTenancyUtils\Data\Brand\BrandData;
use IVR\MultiTenancyUtils\Data\ShopData;
use IVR\MultiTenancyUtils\Exceptions\CrmApiNotFoundException;
use IVR\MultiTenancyUtils\Support\CrmApiAnswer;
use IVR\MultiTenancyUtils\Support\CrmApiCache;
use IVR\MultiTenancyUtils\Support\DataCacheKey;
use IVR\MultiTenancyUtils\Support\StaticTenantData;
use IVR\MultiTenancyUtils\Support\TenantResolution;
use Throwable;
use UnexpectedValueException;

class IvrNetworksApiService implements RetrievesShopsListContract, RetrievesTenantBrandContract
{

    protected string $apiUrl;

    public function __construct()
    {
        $this->apiUrl =  config('multitenancy-utils-laravel.crm-api.base_url');
    }


    public function getTenantShops(): Collection
    {
        $tenantKey = app('tenant')->key;

        return CrmApiCache::remember(
            DataCacheKey::for('shops', ShopData::class, $tenantKey),
            fn () => collect($this->fetch("/api/networks/$tenantKey/shops"))->map(function ($item) {
                $item->category_key = Str::slug($item->category);
                $item->shop_slug = Str::slug($item->name);

                return ShopData::from($item);
            })->sortBy('shop_slug'),
            fn () => collect(),
        );
    }

    public function getTenantBrand(bool $forceDomainDiscovery = false): BrandData
    {
        if (config('multitenancy-utils-laravel.force_static_tenant'))
            return BrandData::from(StaticTenantData::getBrand());

        $discoveryByDomain = (
            config('multitenancy-utils-laravel.domain_discovery.enable')
                && !app()->runningInConsole()
            ) || $forceDomainDiscovery;

        if ($discoveryByDomain)
        {
            $answer = $this->findBrandByDomain(request()->host());
            if (! $answer->certain) {
                app(TenantResolution::class)->markUncertain();
            }
            $tenant_data = $answer->value ?? $this->getTenantBrandByKey(config('multitenancy-utils-laravel.domain_discovery.fallback_tenant'));
        } else {
            $tenant_data = $this->getTenantBrandByKey(config('multitenancy-utils-laravel.tenant_key'));
        }


        if (config('multitenancy-utils-laravel.dev_mode.force_localhost_links')) {
            $tenant_data->links->main = config('multitenancy-utils-laravel.dev_mode.links.main');
            $tenant_data->links->account = config('multitenancy-utils-laravel.dev_mode.links.account');
            $tenant_data->links->marketplace = config('multitenancy-utils-laravel.dev_mode.links.marketplace');
        }
        return  $tenant_data;
    }

    public function getTenantBrandByKey(string $tenantKey): BrandData
    {
        return CrmApiCache::remember(
            DataCacheKey::for('brand', BrandData::class, $tenantKey),
            fn () => $this->brandFrom($this->fetch("/api/networks/$tenantKey/brand"), BrandDataSource::SYSTEM),
            fn () => BrandData::from(StaticTenantData::getBrand()),
        );
    }

    /**
     * Null when no network has this domain, or when crm-api is down and the domain was never resolved.
     */
    public function getTenantBrandByDomain(string $domain): ?BrandData
    {
        return $this->findBrandByDomain($domain)->value;
    }

    /**
     * The domain decides the network: on a cold cache, wait a little for a refresh already
     * running rather than answer with the fallback network at once.
     */
    private function findBrandByDomain(string $domain): CrmApiAnswer
    {
        return CrmApiCache::lookup(
            DataCacheKey::for('brand', BrandData::class, $domain),
            fn () => $this->brandFrom($this->fetch('/api/networks/brands/find', ['domain' => $domain]), BrandDataSource::DOMAIN),
            fn () => null,
            (float) config('multitenancy-utils-laravel.crm-api.timeout', 3)
                + (float) config('multitenancy-utils-laravel.crm-api.connect_timeout', 1),
        );
    }

    private function brandFrom(mixed $data, BrandDataSource $source): BrandData
    {
        $data->source = $source;

        return BrandData::from($data);
    }

    /**
     * The `data` of a crm-api answer.
     *
     * @param  array<string, string>  $query
     *
     * @throws CrmApiNotFoundException when crm-api says the network does not exist
     * @throws Throwable on any other answer, or none
     */
    private function fetch(string $path, array $query = []): mixed
    {
        // Without acceptJson a validation error is a redirect to an HTML page instead of a 422.
        $response = Http::acceptJson()
            ->connectTimeout((float) config('multitenancy-utils-laravel.crm-api.connect_timeout', 1))
            ->timeout((float) config('multitenancy-utils-laravel.crm-api.timeout', 3))
            ->get($this->apiUrl.$path, $query);

        // A 404 that is not JSON comes from a proxy or a broken deploy, not from the application.
        if (in_array($response->status(), [404, 422], true) && is_array($response->json())) {
            throw new CrmApiNotFoundException("CRM API: {$response->status()} on $path");
        }

        $data = $response->throw()->object()?->data ?? null;

        return $data ?? throw new UnexpectedValueException("CRM API: no data in the {$response->status()} answer of $path");
    }
}
