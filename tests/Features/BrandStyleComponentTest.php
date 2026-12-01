<?php

use Illuminate\Support\Facades\Http;
use IVR\MultiTenancyUtils\Services\IvrNetworksApiService;
use IVR\MultiTenancyUtils\Support\StaticTenantData;
use IVR\MultiTenancyUtils\Views\Components\BrandStyle;
use function Pest\Laravel\get;
use function Pest\Laravel\assertViewIs;
use function Pest\Laravel\assertViewHas;

it('populates the branding view with the correct brand data', function () {
    // Fake response for the brand API
    Http::fake([
        '*/api/networks/*/brand' => Http::response([
            'data' => StaticTenantData::getBrand()
        ], 200)
    ]);

    $service = new IvrNetworksApiService();
    $brand = $service->getTenantBrand();

    // Define percentages for color variations
    $lightenPercentage = config('multitenancy-utils-laravel.colors.lighten_percentage');
    $darkenPercentage = config('multitenancy-utils-laravel.colors.darken_percentage');

    // Render the view with the brand data
    $view = (new BrandStyle)->render()->render();

    // Check that the CSS variables are present in the rendered view
    expect($view)->toContain("--color-primary: #000000;")
        ->and($view)->toContain("--color-primary-light: " . $brand->colors->primary()->lighten($lightenPercentage) . ";")
        ->and($view)->toContain("--color-primary-dark: " . $brand->colors->primary()->darken($darkenPercentage) . ";")
        ->and($view)->toContain("--color-secondary: #ff6b28;")
        ->and($view)->toContain("--color-secondary-light: " . $brand->colors->secondary()->lighten($lightenPercentage) . ";")
        ->and($view)->toContain("--color-secondary-dark: " . $brand->colors->secondary()->darken($darkenPercentage) . ";")
        ->and($view)->toContain("--color-success: #46a714;")
        ->and($view)->toContain("--color-success-light: " . $brand->colors->success()->lighten($lightenPercentage) . ";")
        ->and($view)->toContain("--color-success-dark: " . $brand->colors->success()->darken($darkenPercentage) . ";")
        ->and($view)->toContain("--color-info: #0ebeef;")
        ->and($view)->toContain("--color-info-light: " . $brand->colors->info()->lighten($lightenPercentage) . ";")
        ->and($view)->toContain("--color-info-dark: " . $brand->colors->info()->darken($darkenPercentage) . ";")
        ->and($view)->toContain("--color-warning: #ffe711;")
        ->and($view)->toContain("--color-warning-light: " . $brand->colors->warning()->lighten($lightenPercentage) . ";")
        ->and($view)->toContain("--color-warning-dark: " . $brand->colors->warning()->darken($darkenPercentage) . ";")
        ->and($view)->toContain("--color-danger: #ff7038;")
        ->and($view)->toContain("--color-danger-light: " . $brand->colors->danger()->lighten($lightenPercentage) . ";")
        ->and($view)->toContain("--color-danger-dark: " . $brand->colors->danger()->darken($darkenPercentage) . ";")
        ->and($view)->toContain('font-family: "Nunito", sans-serif !important;');
});

it('adds readable on-colours and text colours for the brand', function () {
    Http::fake([
        '*/api/networks/*/brand' => Http::response([
            'data' => array_replace_recursive(StaticTenantData::getBrand(), [
                'colors' => ['primary' => '#DC651F', 'secondary' => '#0D0D0D'],
            ]),
        ], 200)
    ]);

    $view = (new BrandStyle)->render()->render();

    expect($view)->toContain('--color-secondary-light: #f0f0f0;')
        ->and($view)->toContain('--color-on-primary: #000000;')
        ->and($view)->toContain('--color-on-secondary: #ffffff;')
        ->and($view)->toContain('--color-secondary-text: #0d0d0d;')
        ->and($view)->toContain('--color-success-text:')
        ->and($view)->toContain('.text-primary-text')
        ->and($view)->toContain('.text-on-secondary')
        ->and($view)->toContain('.bg-secondary.text-white:not(:disabled)')
        ->and($view)->toContain('.bg-danger.text-white:not(:disabled)');

    // The exact hex depends on the Iris rounding (it differs across 3.x): assert the contrast instead.
    preg_match('/--color-primary-text: (#[0-9a-f]{6});/', $view, $primaryText);
    expect($primaryText)->toHaveCount(2)
        ->and($primaryText[1])->not->toBe('#dc651f')
        ->and(\IVR\MultiTenancyUtils\Support\ColorContrast::contrast($primaryText[1], '#f0f0f0'))->toBeGreaterThanOrEqual(4.5);

    // The plain utility keeps the brand colour: on dark or coloured surfaces a darkened text would read worse.
    expect($view)->toMatch('/\.text-primary \{\s*color: var\(--color-primary\);/')
        ->and($view)->not->toMatch('/\.text-primary \{\s*color: var\(--color-primary-text\);/');
});
