<?php

namespace IVR\MultiTenancyUtils\Support;

use OzdemirBurak\Iris\Color\Hex;

/**
 * WCAG contrast helpers for brand colours coming from the CRM: picks readable
 * text on brand backgrounds and readable brand-coloured text on light surfaces.
 */
class ColorContrast
{
    public const AA = 4.5;

    /** A "-light" surface darker than this (relative luminance) is replaced by a tint towards white. */
    public const LIGHT_SURFACE_MIN_LUMINANCE = 0.3;

    public const LIGHT_SURFACE_TINT = 94;

    public static function luminance(string $hex): float
    {
        $channels = array_map(function (string $c): float {
            $c = hexdec($c) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, str_split(substr(ltrim(self::normalize($hex), '#'), 0, 6), 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    public static function contrast(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    /** White text while it reaches AA on the background, black otherwise. */
    public static function onColor(string $background): string
    {
        return self::contrast($background, '#ffffff') >= self::AA ? '#ffffff' : '#000000';
    }

    /**
     * Light variant used as a background. The HSL lighten keeps very dark colours
     * mid-grey (e.g. #0d0d0d -> #737373), where no text is readable: in that case
     * the colour is tinted towards white instead.
     */
    public static function lightSurface(string $color, float $lightenPercentage): string
    {
        $lightened = (string) (new Hex(self::normalize($color)))->lighten($lightenPercentage);

        if (self::luminance($lightened) >= self::LIGHT_SURFACE_MIN_LUMINANCE) {
            return $lightened;
        }

        return (string) (new Hex(self::normalize($color)))->tint(self::LIGHT_SURFACE_TINT);
    }

    /**
     * The colour darkened (HSL lightness) until it reaches AA on every given background.
     *
     * @param  string[]  $backgrounds
     */
    public static function readableOn(string $color, array $backgrounds): string
    {
        $color = self::normalize($color);

        for ($step = 0.0; $step <= 100; $step += 0.5) {
            $candidate = $step === 0.0 ? $color : (string) (new Hex($color))->darken($step);

            $contrasts = array_map(fn (string $bg): float => self::contrast($candidate, $bg), $backgrounds);
            if (min($contrasts) >= self::AA) {
                return $candidate;
            }
        }

        return '#000000';
    }

    private static function normalize(string $hex): string
    {
        $hex = '#'.ltrim(trim($hex), '#');

        if (strlen($hex) === 4) {
            $hex = '#'.$hex[1].$hex[1].$hex[2].$hex[2].$hex[3].$hex[3];
        }

        return strtolower($hex);
    }
}
