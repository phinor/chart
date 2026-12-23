<?php

declare(strict_types=1);

namespace Phinor\Chart\Layout;

use Phinor\Chart\Drawing\Point;
use Phinor\Chart\Drawing\Polygon;
use Phinor\Chart\Drawing\Polyline;
use Phinor\Chart\Drawing\Shape;
use Phinor\Chart\Drawing\Stroke;
use Phinor\Chart\Palette;
use Phinor\Chart\Series\AreaSeries;
use Phinor\Chart\Series\BandSeries;

/**
 * @internal
 */
final class AreaPlotter
{
    /**
     * The width of an area that has only one category to cover.
     */
    private const float ALONE = 40;

    /**
     * @param list<Plotted> $plotted
     *
     * @return list<Shape>
     */
    public static function shapes (array $plotted, Frame $frame): array
    {
        $out = [];
        foreach ($plotted as $one)
        {
            if (!$one->series instanceof AreaSeries && !$one->series instanceof BandSeries)
            {
                continue;
            }

            $plain = $one->series instanceof AreaSeries && !$one->series->stacked;
            foreach (self::runs ($one) as $run)
            {
                $upper  = self::edge ($run, $one->top, $frame);
                $lower  = array_reverse (self::edge ($run, $one->base, $frame));
                $fill   = $plain ? Palette::soft ($one->colour) : $one->colour;
                $out [] = new Polygon ([...$upper, ...$lower], $fill, $one->series instanceof BandSeries ? 'band' : 'area');
                if ($plain)
                {
                    $out [] = new Polyline ($upper, new Stroke ($one->colour, 2), 'line');
                }
            }
        }

        return $out;
    }

    /**
     * @param non-empty-list<int> $run
     * @param list<float|null>    $values
     *
     * @return list<Point>
     */
    private static function edge (array $run, array $values, Frame $frame): array
    {
        $points = array_map (static fn (int $index): Point => new Point ($frame->x [$index], $values [$index] === 0.0 ? $frame->base () : $frame->y ((float) $values [$index])), $run);
        if (count ($points) > 1)
        {
            return $points;
        }

        $half = min (self::ALONE, $frame->slot) / 2;

        return [new Point ($points [0]->x - $half, $points [0]->y), new Point ($points [0]->x + $half, $points [0]->y)];
    }

    /**
     * The categories between gaps.
     *
     * @return list<non-empty-list<int>>
     */
    private static function runs (Plotted $one): array
    {
        $runs = [];
        $run  = [];
        foreach ($one->top as $index => $top)
        {
            if ($top !== null && $one->base [$index] !== null)
            {
                $run [] = $index;
            }
            elseif ($run !== [])
            {
                $runs [] = $run;
                $run     = [];
            }
        }

        return $run === []
               ? $runs
               : [...$runs, $run];
    }
}
