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

    /**
     * The series blue from light to dark, for parts that have an order.
     */
    public const array STEPS = ['#bcd8f9', '#a3c8f6', '#8ab9f2', '#71a9ed', '#5899e9', '#3c88e4', '#2478d8', '#2069c1', '#1c5bab', '#184d95', '#143f7f'];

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
     * As many steps as there are parts, spread evenly from light to dark.
     *
     * @return list<string>
     */
    public static function steps (int $count): array
    {
        $last = count (self::STEPS) - 1;

        return $count < 2
               ? [self::STEPS [intdiv ($last, 2)]]
               : array_map (static fn (int $index): string => self::STEPS [(int) round ($index * $last / ($count - 1))], range (0, $count - 1));
    }

    /**
     * The name a stylesheet knows the colour by, or null for a colour the caller chose.
     */
    public static function className (string $hex): ?string
    {
        $hex = strtolower ($hex);
        $names = [
            self::INK      => 'ink',
            self::MUTED    => 'muted',
            self::GRID     => 'grid',
            self::BASELINE => 'baseline',
            self::SURFACE  => 'surface',
            self::WARNING  => 'warning',
        ];
        if (isset ($names [$hex]))
        {
            return $names [$hex];
        }

        foreach (['series' => self::SERIES, 'band' => self::BANDS, 'step' => self::STEPS] as $name => $colours)
        {
            $index = array_search ($hex, $colours, true);
            if ($index !== false)
            {
                return $name . '-' . ($index + 1);
            }
        }

        $index = array_search ($hex, array_map (self::soft (...), self::SERIES), true);

        return $index === false
               ? null
               : 'series-' . ($index + 1) . '-soft';
    }

    /**
     * A quarter of the colour over the surface, for areas that lie behind other marks.
     */
    public static function soft (string $hex): string
    {
        return '#' . implode ('', array_map (static fn (int $part): string => sprintf ('%02x', (int) round (255 - (255 - $part) / 4)), self::parts ($hex)));
    }

    /**
     * The text colour that reads best on a fill.
     */
    public static function on (string $fill): string
    {
        [$red, $green, $blue] = self::parts ($fill);

        return 0.299 * $red + 0.587 * $green + 0.114 * $blue > 150
               ? self::INK
               : self::SURFACE;
    }

    /**
     * @return array{int, int, int} Red, green and blue, from 0 to 255.
     */
    public static function parts (string $hex): array
    {
        return [(int) hexdec (substr ($hex, 1, 2)), (int) hexdec (substr ($hex, 3, 2)), (int) hexdec (substr ($hex, 5, 2))];
    }
}
