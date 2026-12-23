<?php

declare(strict_types=1);

namespace Phinor\Chart\Layout;

use Phinor\Chart\Drawing\Circle;
use Phinor\Chart\Drawing\Point;
use Phinor\Chart\Drawing\Polyline;
use Phinor\Chart\Drawing\Rect;
use Phinor\Chart\Drawing\Shape;
use Phinor\Chart\Drawing\Stroke;
use Phinor\Chart\Palette;
use Phinor\Chart\Series\LineSeries;
use Phinor\Chart\Series\LineStyle;

/**
 * @internal
 */
final class LinePlotter
{
    private const float RADIUS = 4;

    /**
     * The lines, then the markers, so that no line crosses a marker.
     *
     * @param list<Plotted> $plotted
     *
     * @return list<Shape>
     */
    public static function shapes (array $plotted, Frame $frame): array
    {
        $lines = $markers = [];
        foreach ($plotted as $one)
        {
            $series = $one->series;
            if (!$series instanceof LineSeries || $series->style === LineStyle::Hidden)
            {
                continue;
            }

            foreach (self::runs ($one, $frame) as $points)
            {
                if (count ($points) > 1)
                {
                    $lines [] = new Polyline ($points, self::stroke ($one, $series), 'line');
                }
                if ($series->markers || count ($points) === 1)
                {
                    array_push ($markers, ...array_map (static fn (Point $point): Shape => self::marker ($one, $point), $points));
                }
            }
        }

        return [...$lines, ...$markers];
    }

    public static function stroke (Plotted $one, LineSeries $series): Stroke
    {
        return match (true)
        {
            $series->style === LineStyle::Dashed => new Stroke ($one->colour, 1.2, [5, 3]),
            $one->repeated                       => new Stroke ($one->colour, $series->emphasis ? 2.5 : 2, [6, 4]),
            default                              => new Stroke ($one->colour, $series->emphasis ? 2.5 : 2),
        };
    }

    /**
     * A round marker, or a square one when an earlier series has the same colour.
     */
    public static function marker (Plotted $one, Point $at): Shape
    {
        return $one->repeated
               ? new Rect ($at->x - self::RADIUS, $at->y - self::RADIUS, 2 * self::RADIUS, 2 * self::RADIUS, $one->colour, class: 'marker')
               : new Circle ($at, self::RADIUS, $one->colour, new Stroke (Palette::SURFACE, 1.5), 'marker');
    }

    /**
     * The points between gaps.
     *
     * @return list<non-empty-list<Point>>
     */
    private static function runs (Plotted $one, Frame $frame): array
    {
        $runs = [];
        $run  = [];
        foreach ($one->top as $index => $value)
        {
            if ($value !== null)
            {
                $run [] = new Point ($frame->x [$index], $frame->y ($value));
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
