<?php

use IVR\MultiTenancyUtils\Support\ColorContrast;

it('computes WCAG contrast ratios', function () {
    expect(ColorContrast::contrast('#000000', '#ffffff'))->toEqualWithDelta(21.0, 0.01)
        ->and(ColorContrast::contrast('#dc651f', '#ffffff'))->toEqualWithDelta(3.54, 0.01)
        ->and(ColorContrast::contrast('#F9C117', '#fff'))->toEqualWithDelta(1.66, 0.01);
});

it('picks white text only while it reaches AA on the background', function (string $background, string $expected) {
    expect(ColorContrast::onColor($background))->toBe($expected);
})->with([
    'orange' => ['#dc651f', '#000000'],
    'yellow' => ['#f9c117', '#000000'],
    'salmon' => ['#f3714a', '#000000'],
    'magenta' => ['#bf1877', '#ffffff'],
    'near black' => ['#0d0d0d', '#ffffff'],
]);

it('tints near black colours towards white instead of a mid grey', function () {
    $surface = ColorContrast::lightSurface('#0d0d0d', 40);

    expect($surface)->toBe('#f0f0f0')
        ->and(ColorContrast::contrast('#374151', $surface))->toBeGreaterThanOrEqual(ColorContrast::AA);
});

it('keeps the HSL lighten for colours that already become light', function () {
    expect(ColorContrast::lightSurface('#f9c117', 40))->toBe('#fef6dc')
        ->and(ColorContrast::lightSurface('#f3714a', 40))->toBe('#ffffff');
});

it('darkens a colour until it reaches AA on every background', function () {
    $backgrounds = ['#ffffff', '#f0f0f0'];
    $text = ColorContrast::readableOn('#dc651f', $backgrounds);

    expect($text)->not->toBe('#dc651f');
    foreach ($backgrounds as $background) {
        expect(ColorContrast::contrast($text, $background))->toBeGreaterThanOrEqual(ColorContrast::AA);
    }
});

it('keeps colours that are already readable', function () {
    expect(ColorContrast::readableOn('#bf1877', ['#ffffff']))->toBe('#bf1877')
        ->and(ColorContrast::readableOn('#252B3C', ['#ffffff']))->toBe('#252b3c');
});

it('tints mid-dark colours whose HSL lighten is still too dark for gray-700 text', function (string $color) {
    $surface = ColorContrast::lightSurface($color, 40);

    expect(ColorContrast::contrast('#374151', $surface))->toBeGreaterThanOrEqual(ColorContrast::AA);
})->with(['#333333', '#1e3a8a', '#0d0d0d']);

it('keeps the HSL lighten of mid-tone brand colours that are already light enough', function () {
    expect(ColorContrast::lightSurface('#046CB5', 40))->toBe('#87ccfd');
});

it('normalizes short, uppercase and named colours', function () {
    expect(ColorContrast::luminance('#abc'))->toEqualWithDelta(ColorContrast::luminance('#aabbcc'), 0.0001)
        ->and(ColorContrast::luminance('DC651F'))->toEqualWithDelta(ColorContrast::luminance('#dc651f'), 0.0001)
        ->and(ColorContrast::luminance('red'))->toEqualWithDelta(0.2126, 0.0001);
});

it('rejects invalid colours', function () {
    ColorContrast::luminance('#ab');
})->throws(\OzdemirBurak\Iris\Exceptions\InvalidColorException::class);
