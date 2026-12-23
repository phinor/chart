<?php

declare(strict_types=1);

namespace Phinor\Chart\Layout;

use Phinor\Chart\Axis\ValueAxis;
use Phinor\Chart\Chart;
use Phinor\Chart\Drawing\Circle;
use Phinor\Chart\Drawing\Hover;
use Phinor\Chart\Drawing\HoverRow;
use Phinor\Chart\Drawing\Line;
use Phinor\Chart\Drawing\Point;
use Phinor\Chart\Drawing\Rect;
use Phinor\Chart\Drawing\Shape;
use Phinor\Chart\Drawing\Stroke;
use Phinor\Chart\Palette;
use Phinor\Chart\Series\ScatterPoint;
use Phinor\Chart\Series\ScatterSeries;

/**
 * @internal
 */
final class ScatterPlotter
{
    private const float RADIUS = 4;

    private const float HIT_RADIUS = 10;

    /**
     * The trend lines, then the points, then the areas that carry the tooltips.
     *
     * @param list<Plotted> $plotted
     *
     * @return list<Shape>
     */
    public static function shapes (Chart $chart, ValueAxis $across, array $plotted, Frame $frame, LinearScale $scale): array
    {
        $trends = $points = $hits = [];
        foreach ($plotted as $one)
        {
            $series = $one->series;
            if (!$series instanceof ScatterSeries)
            {
                continue;
            }

            $trend = $series->trendLine ? self::trendLine ($series->points, $frame, $scale) : null;
            if ($trend !== null)
            {
                $trends [] = $trend;
            }
            foreach ($series->points as $point)
            {
                $at        = new Point ($scale->at ($point->x), $frame->y ($point->y));
                $points [] = self::mark ($one, $at);
                $hits []   = new Circle ($at, self::HIT_RADIUS, null, class: 'hit', hover: new Hover (
                    $point->label === '' ? $series->name : $point->label,
                    [
                        new HoverRow ($across->title, $across->format ($point->x), $one->colour, $at),
                        new HoverRow ($chart->y->title, $chart->y->format ($point->y), '', $at),
                    ],
                ));
            }
        }

        return [...$trends, ...$points, ...$hits];
    }

    /**
     * The straight line with the least squared error.
     *
     * @param list<ScatterPoint> $points
     *
     * @return array{float, float}|null The slope and the value at 0, or null when the points do not decide a line.
     */
    public static function trend (array $points): ?array
    {
        $count = count ($points);
        if ($count < 2)
        {
            return null;
        }

        $meanX  = array_sum (array_column ($points, 'x')) / $count;
        $meanY  = array_sum (array_column ($points, 'y')) / $count;
        $spread = array_sum (array_map (static fn (ScatterPoint $point): float => ($point->x - $meanX) ** 2, $points));
        if ($spread <= 0.0)
        {
            return null;
        }

        $slope = array_sum (array_map (static fn (ScatterPoint $point): float => ($point->x - $meanX) * ($point->y - $meanY), $points)) / $spread;

        return [$slope, $meanY - $slope * $meanX];
    }

    /**
     * The trend from the first point to the last, cut where it leaves the plot.
     *
     * @param list<ScatterPoint> $points
     */
    private static function trendLine (array $points, Frame $frame, LinearScale $scale): ?Line
    {
        $trend = self::trend ($points);
        if ($trend === null || $points === [])
        {
            return null;
        }

        [$slope, $start] = $trend;
        $from            = min (array_column ($points, 'x'));
        $to              = max (array_column ($points, 'x'));
        if ($slope != 0)
        {
            $limits = [($frame->ticks [0] - $start) / $slope, ($frame->ticks [count ($frame->ticks) - 1] - $start) / $slope];
            $from   = max ($from, min ($limits));
            $to     = min ($to, max ($limits));
        }

        return $from < $to
               ? new Line (
                   new Point ($scale->at ($from), $frame->y ($slope * $from + $start)),
                   new Point ($scale->at ($to), $frame->y ($slope * $to + $start)),
                   new Stroke (Palette::MUTED, 1.5),
                   'trend',
               )
               : null;
    }

    /**
     * A round mark, or a square one when an earlier series has the same colour.
     */
    private static function mark (Plotted $one, Point $at): Shape
    {
        return $one->repeated
               ? new Rect ($at->x - self::RADIUS, $at->y - self::RADIUS, 2 * self::RADIUS, 2 * self::RADIUS, $one->colour, class: 'point')
               : new Circle ($at, self::RADIUS, $one->colour, new Stroke (Palette::SURFACE, 1.5), 'point');
    }
}
