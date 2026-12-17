<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use IVR\MultiTenancyUtils\Constants\BrandDataSource;
use IVR\MultiTenancyUtils\Constants\Tenants;
use IVR\MultiTenancyUtils\Data\Brand\BrandData;
use IVR\MultiTenancyUtils\Data\ShopData;
use IVR\MultiTenancyUtils\Exceptions\CrmApiUnavailableException;
use IVR\MultiTenancyUtils\Services\IvrNetworksApiService;
use IVR\MultiTenancyUtils\Support\DataCacheKey;
use IVR\MultiTenancyUtils\Support\StaticTenantData;

const VELLETRI = 'www.velletrivainrete.it';

function velletri(): array
{
    return ['data' => json_decode(file_get_contents(__DIR__.'/../../src/StaticData/brand-velletri.json'), true)];
}

/**
 * crm-api answers with the current value of $answer: an array of Http::response() arguments or an exception.
 * Calls are counted here because Http::assertSentCount() ignores the ones that end in an exception.
 */
function crmApi(mixed &$answer): stdClass
{
    $calls = (object) ['count' => 0];
    Http::fake(function () use (&$answer, $calls) {
        $calls->count++;

        return $answer instanceof Throwable ? throw $answer : Http::response(...$answer);
    });

    return $calls;
}

function findVelletri(): ?BrandData
{
    return (new IvrNetworksApiService)->getTenantBrandByDomain(VELLETRI);
}

dataset('failures', [
    'timeout' => [fn () => new ConnectionException('cURL error 28: Operation timed out')],
    '500' => [fn () => [['message' => 'Server Error'], 500]],
    '503 maintenance' => [fn () => ['', 503]],
    '429' => [fn () => [['message' => 'Too Many Attempts.'], 429]],
    '404 from a proxy' => [fn () => ['<html>Not Found</html>', 404]],
    '200 without data' => [fn () => [['message' => 'ok'], 200]],
    '200 html' => [fn () => ['<html></html>', 200]],
    'malformed brand' => [fn () => [['data' => ['name' => 'x']], 200]],
]);

beforeEach(function () {
    Cache::flush();
    Exceptions::fake();
    config()->set('multitenancy-utils-laravel.force_static_tenant', false);
});

it('sets short timeouts on every call', function () {
    $options = [];
    Http::fake(function ($request, array $requestOptions) use (&$options) {
        $options[] = [$requestOptions['timeout'], $requestOptions['connect_timeout']];

        return Http::response([], 500);
    });

    $service = new IvrNetworksApiService;
    $service->getTenantBrandByDomain(VELLETRI);
    $service->getTenantBrandByKey('velletri');
    $this->app->instance('tenant', BrandData::from(StaticTenantData::getBrand()));
    $service->getTenantShops();

    expect($options)->toEqual([[3, 1], [3, 1], [3, 1]]);
});

it('keeps the defaults when the app published an older config', function () {
    config()->set('multitenancy-utils-laravel.crm-api', ['base_url' => 'https://crm.test']);
    config()->set('multitenancy-utils-laravel.cache', ['ttl' => 600]);
    $answer = new ConnectionException('timeout');
    $calls = crmApi($answer);

    findVelletri();
    findVelletri();

    expect($calls->count)->toBe(1);
});

it('remembers an unknown domain for a minute without reporting it', function (int $status) {
    $answer = [['message' => 'Network not found'], $status];
    $calls = crmApi($answer);

    expect(findVelletri())->toBeNull()->and(findVelletri())->toBeNull();
    expect($calls->count)->toBe(1);

    $this->travel(59)->seconds();
    findVelletri();
    expect($calls->count)->toBe(1);

    $answer = [velletri()];
    $this->travel(2)->seconds();
    expect(findVelletri()->name)->toBe('Velletri va In Rete');

    Exceptions::assertNothingReported();
})->with([404, 422]);

it('asks crm-api again a few seconds after a failure', function (mixed $failure) {
    $answer = $failure;
    $calls = crmApi($answer);

    expect(findVelletri())->toBeNull()->and(findVelletri())->toBeNull();
    expect($calls->count)->toBe(1);

    $answer = [velletri()];
    $this->travel(6)->seconds();
    expect(findVelletri()->name)->toBe('Velletri va In Rete');
})->with('failures');

it('serves the last good brand while crm-api fails', function (mixed $failure) {
    $answer = [velletri()];
    $calls = crmApi($answer);
    findVelletri();

    $this->travel(601)->seconds();
    $answer = $failure;

    expect(findVelletri()->name)->toBe('Velletri va In Rete')
        ->and(findVelletri()->source)->toBe(BrandDataSource::DOMAIN);
    expect($calls->count)->toBe(2);
})->with('failures');

it('drops the last good brand when the network no longer exists', function () {
    $answer = [velletri()];
    crmApi($answer);
    findVelletri();

    $this->travel(601)->seconds();
    $answer = [['message' => 'Network not found'], 404];
    expect(findVelletri())->toBeNull();

    $this->travel(61)->seconds();
    $answer = new ConnectionException('timeout');
    expect(findVelletri())->toBeNull();
});

it('does not serve the last good brand forever', function () {
    $answer = [velletri()];
    crmApi($answer);
    findVelletri();

    $this->travel(86401)->seconds();
    $answer = new ConnectionException('timeout');
    expect(findVelletri())->toBeNull();
});

it('reports the failure with its cause, once per minute', function () {
    $answer = new ConnectionException('cURL error 28');
    $calls = crmApi($answer);

    foreach (range(1, 5) as $ignored) {
        findVelletri();
        $this->travel(6)->seconds();
    }

    expect($calls->count)->toBe(5);
    Exceptions::assertReportedCount(1);
    Exceptions::assertReported(fn (CrmApiUnavailableException $e) => $e->getPrevious() instanceof ConnectionException
        && str_contains($e->getMessage(), 'cURL error 28')
        && str_contains($e->context()['cache_key'], VELLETRI));

    $this->travel(60)->seconds();
    findVelletri();
    Exceptions::assertReportedCount(2);
});

it('never waits while another process refreshes the brand', function (bool $warm) {
    $answer = [velletri()];
    $calls = crmApi($answer);
    if ($warm) {
        findVelletri();
        $this->travel(601)->seconds();
    }
    $sent = $calls->count;
    $key = DataCacheKey::for('brand', BrandData::class, VELLETRI);
    $lock = Cache::lock("$key:lock", 10);
    $lock->get();

    $start = microtime(true);
    $brand = findVelletri();

    expect(microtime(true) - $start)->toBeLessThan(0.5)
        ->and($brand?->name)->toBe($warm ? 'Velletri va In Rete' : null);
    expect($calls->count)->toBe($sent);

    // The fallback is not cached: the real brand shows up as soon as the refresh ends.
    $lock->release();
    expect(findVelletri()->name)->toBe('Velletri va In Rete');
})->with(['last good value' => true, 'cold cache' => false]);

it('makes one call for requests that arrive during the refresh', function () {
    $nested = 'not called';
    $calls = 0;
    Http::fake(function () use (&$nested, &$calls) {
        if (++$calls === 1) {
            $nested = findVelletri();
        }

        return Http::response(velletri());
    });

    expect(findVelletri()->name)->toBe('Velletri va In Rete')->and($nested)->toBeNull();
    expect($calls)->toBe(1);
});

it('releases the lock after a failure', function () {
    $answer = new ConnectionException('timeout');
    crmApi($answer);
    findVelletri();

    $key = DataCacheKey::for('brand', BrandData::class, VELLETRI);
    expect(Cache::lock("$key:lock", 10)->get())->toBeTrue();
});

it('does not cache the static brand of a failure for the whole ttl', function () {
    $answer = new ConnectionException('timeout');
    crmApi($answer);
    $service = new IvrNetworksApiService;

    expect($service->getTenantBrandByKey('velletri')->source)->toBe(BrandDataSource::DEFAULT);

    $answer = [velletri()];
    $this->travel(6)->seconds();
    expect($service->getTenantBrandByKey('velletri')->name)->toBe('Velletri va In Rete');
});

it('keeps the shops when crm-api fails and does not cache an empty list for the whole ttl', function () {
    $this->app->instance('tenant', BrandData::from(StaticTenantData::getBrand()));
    $service = new IvrNetworksApiService;
    $answer = ['', 500];
    crmApi($answer);

    expect($service->getTenantShops())->toBeEmpty();

    $answer = [['data' => StaticTenantData::getShops()]];
    $this->travel(6)->seconds();
    $count = $service->getTenantShops()->count();
    expect($count)->toBeGreaterThan(0);

    $this->travel(601)->seconds();
    $answer = new ConnectionException('timeout');
    expect($service->getTenantShops())->toHaveCount($count)
        ->and(Cache::has(DataCacheKey::for('shops', ShopData::class, Tenants::IVR_KEY)))->toBeFalse();
});

it('caches a network without shops', function () {
    $this->app->instance('tenant', BrandData::from(StaticTenantData::getBrand()));
    $answer = [['data' => []]];
    $calls = crmApi($answer);
    $service = new IvrNetworksApiService;

    expect($service->getTenantShops())->toBeEmpty()->and($service->getTenantShops())->toBeEmpty();
    expect($calls->count)->toBe(1);
    Exceptions::assertNothingReported();
});
