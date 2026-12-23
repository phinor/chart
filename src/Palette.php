<?php

declare(strict_types=1);

namespace Phinor\Chart;

/**
 * The chart colours. The order of the series colours keeps neighbours apart for colour-blind readers.
 */
final class Palette
{
    public const array SERIES = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'];

    /**
     * Four soft bands from the lowest quarter to the highest.
     */
    public const array BANDS = ['#f4b6b1', '#fbd3a8', '#faedab', '#bfe2c1'];

    public const string INK = '#191919';

    public const string MUTED = '#5f6368';

    public const string GRID = '#e3e6ea';

    public const string BASELINE = '#9aa0a6';

    public const string SURFACE = '#ffffff';

    public const string WARNING = '#b45309';

    public static function series (int $index): string
    {
        return self::SERIES [$index % count (self::SERIES)];
    }

    /**
     * The name a stylesheet knows the colour by, or null for a colour the caller chose.
     */
    public static function className (string $hex): ?string
    {
        $hex = strtolower ($hex);
        if ($hex === self::INK)
        {
            return 'ink';
        }

        foreach (['series' => self::SERIES, 'band' => self::BANDS] as $name => $colours)
        {
            $index = array_search ($hex, $colours, true);
            if ($index !== false)
            {
                return $name . '-' . ($index + 1);
            }
        }

        return null;
    }
}
