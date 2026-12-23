<?php

declare(strict_types=1);

namespace Phinor\Chart\Layout;

use Phinor\Chart\Chart;
use Phinor\Chart\Palette;
use Phinor\Chart\Series\AreaSeries;
use Phinor\Chart\Series\BandSeries;
use Phinor\Chart\Series\BarSeries;
use Phinor\Chart\Series\CategorySeries;
use Phinor\Chart\Series\NamedSeries;
use Phinor\Chart\Series\ScatterSeries;
use Phinor\Chart\Series\VariableBar;
use Phinor\Chart\Series\VariableBarSeries;

/**
 * A series with its colour settled and its stacking worked out.
 *
 * @internal
 */
final readonly class Plotted
{
    /**
     * @param bool              $repeated Whether its colour was already used by an earlier series.
     * @param list<float|null> $base     Where the mark starts in each category.
     * @param list<float|null> $top      Where the mark ends, which is the value itself unless the series is stacked.
     */
    private function __construct (public CategorySeries|ScatterSeries $series, public string $colour, public bool $repeated, public array $base, public array $top) {}

    /**
     * @return list<self>
     */
    public static function all (Chart $chart): array
    {
        $out    = [];
        $named  = 0;
        $totals = [];
        foreach ($chart->series as $series)
        {
            if ($series instanceof BandSeries)
            {
                $out [] = new self ($series, $series->colour, false, self::floats ($series->lower), self::floats ($series->upper));
            }
            elseif ($series instanceof ScatterSeries)
            {
                $out [] = new self ($series, $series->colour ?? Palette::series ($named), $series->colour === null && $named >= count (Palette::SERIES), [], []);
                $named++;
            }
            elseif ($series instanceof NamedSeries)
            {
                $stacked        = ($series instanceof BarSeries || $series instanceof AreaSeries) && $series->stacked;
                [$base, $top]   = $stacked
                                  ? self::stack ($series, $totals)
                                  : [array_fill (0, $series->length (), 0.0), self::floats ($series->values)];
                $out []         = new self (
                    $series,
                    $series->colour ?? Palette::series ($named),
                    $series->colour === null && $named >= count (Palette::SERIES),
                    $base,
                    $top,
                );
                $named++;
            }
        }

        return $out;
    }

    /**
     * The lowest and highest values that must be in the picture.
     *
     * @param list<self> $plotted
     *
     * @return array{}|array{float, float} Nothing when there is no data.
     */
    public static function range (Chart $chart, array $plotted): array
    {
        $values = array_map (static fn ($line): float => $line->value, $chart->references);
        foreach ($chart->series as $series)
        {
            array_push ($values, ...match (true)
            {
                $series instanceof VariableBarSeries => array_map (static fn (VariableBar $bar): float => $bar->value, $series->bars ()),
                $series instanceof ScatterSeries     => array_column ($series->points, 'y'),
                default                              => [],
            });
        }
        foreach ($plotted as $one)
        {
            foreach ($one->top as $index => $top)
            {
                if ($top !== null && $one->base [$index] !== null)
                {
                    $values [] = $top;
                    if ($one->series instanceof BandSeries)
                    {
                        $values [] = $one->base [$index];
                    }
                }
            }
        }

        return $values === []
               ? []
               : [min ($values), max ($values)];
    }

    /**
     * Adds a series to the running totals. Values below 0 stack downwards.
     *
     * @param array<string, array<int, float>> $totals
     *
     * @return array{list<float|null>, list<float|null>}
     */
    private static function stack (NamedSeries $series, array &$totals): array
    {
        $base = $top = [];
        foreach ($series->values as $index => $value)
        {
            if ($value === null)
            {
                $base [] = $top [] = null;
                continue;
            }

            $pile                    = $series::class . ($value < 0 ? '-' : '+');
            $from                    = $totals [$pile] [$index] ?? 0.0;
            $totals [$pile] [$index] = $from + $value;
            $base []                 = $from;
            $top []                  = $from + $value;
        }

        return [$base, $top];
    }

    /**
     * @param array<float|int|null> $values
     *
     * @return list<float|null>
     */
    private static function floats (array $values): array
    {
        return array_values (array_map (static fn (float|int|null $value): ?float => $value === null ? null : (float) $value, $values));
    }
}
