<?php

declare(strict_types=1);

namespace Phinor\Chart\Layout;

use Phinor\Chart\Chart;
use Phinor\Chart\Drawing\Anchor;
use Phinor\Chart\Drawing\Hover;
use Phinor\Chart\Drawing\HoverRow;
use Phinor\Chart\Drawing\Point;
use Phinor\Chart\Drawing\Rect;
use Phinor\Chart\Drawing\Shape;
use Phinor\Chart\Drawing\Text;
use Phinor\Chart\Palette;
use Phinor\Chart\Series\BarSeries;

/**
 * @internal
 */
final class BarPlotter
{
    private const float GROUP_SHARE = 0.7;

    private const float MAX_WIDTH = 48;

    private const float GAP = 2;

    private const float RADIUS = 4;

    private const float VALUE_SIZE = 12;

    private const int MAX_VALUES = 12;

    /**
     * The height of the area that stands in for a bar too short to point at.
     */
    private const float LEAST_HIT = 8;

    /**
     * @param list<string>  $labels
     * @param list<Plotted> $plotted
     * @param bool          $hovers Whether each bar carries its own tooltip.
     *
     * @return list<Shape>
     */
    public static function shapes (Chart $chart, array $labels, array $plotted, Frame $frame, bool $hovers): array
    {
        $out     = [];
        $columns = self::columns ($plotted, $frame);
        foreach ($plotted as $key => $one)
        {
            $series = $one->series;
            if (!$series instanceof BarSeries)
            {
                continue;
            }

            ['offset' => $offset, 'width' => $width] = $columns [$key];
            foreach ($series->values as $index => $value)
            {
                if ($value === null)
                {
                    continue;
                }

                $top    = $frame->y ((float) $one->top [$index]);
                $base   = $one->base [$index] === 0.0 ? $frame->base () : $frame->y ((float) $one->base [$index]);
                $centre = $frame->x [$index] + $offset;
                $colour = self::colour ($one, $index);
                $hover  = $hovers
                          ? new Hover ($labels [$index], [new HoverRow ($series->name, $chart->y->format ((float) $value), $colour, new Point ($centre, $top))])
                          : null;

                // A sliver of the surface keeps stacked parts apart.
                $gap    = $series->stacked && $one->base [$index] !== 0.0 ? min (1.0, abs ($top - $base) / 2) : 0.0;
                $height = max (0.0, abs ($base - $top) - $gap);
                $end    = !$series->stacked || self::isOutermost ($plotted, $key, $index, $value < 0)
                          ? min (self::RADIUS, $height, $width / 2)
                          : 0.0;
                $out [] = new Rect (
                    $centre - $width / 2,
                    $value < 0 ? $base + $gap : $top,
                    $width,
                    $height,
                    $colour,
                    $value < 0 ? 0.0 : $end,
                    $value < 0 ? $end : 0.0,
                    'bar',
                    $hover,
                );
                if ($hover !== null && $height < self::LEAST_HIT)
                {
                    $out [] = new Rect ($centre - $width / 2, $base - ($value < 0 ? 0 : self::LEAST_HIT), $width, self::LEAST_HIT, null, class: 'hit', hover: $hover);
                }
            }
        }

        return $out;
    }

    /**
     * The value of each bar, for a chart that has only a few bars and nothing else.
     *
     * @param list<Plotted> $plotted
     *
     * @return list<Text>
     */
    public static function values (Chart $chart, array $plotted, Frame $frame): array
    {
        $series = $plotted [0]->series ?? null;
        if (count ($plotted) !== 1 || !$series instanceof BarSeries || $series->length () > self::MAX_VALUES)
        {
            return [];
        }

        $out = [];
        foreach ($series->values as $index => $value)
        {
            $text = $value === null ? '' : $chart->y->number ((float) $value);
            if ($value !== null && TextMeasure::width ($text, self::VALUE_SIZE, true) <= $frame->slot)
            {
                $out [] = self::value ($chart, $frame, $text, self::VALUE_SIZE, $frame->x [$index], $frame->y ((float) $value), self::colour ($plotted [0], $index), $value < 0);
            }
        }

        return $out;
    }

    /**
     * A bar's value beyond its end, or inside the bar when a reference line would cross it.
     */
    public static function value (Chart $chart, Frame $frame, string $text, float $size, float $x, float $end, string $colour, bool $down = false): Text
    {
        $crossed = array_any ($chart->references, static function ($line) use ($frame, $end, $size, $down): bool
        {
            $y = $frame->y ($line->value);

            return $down
                   ? $y > $end && $y < $end + $size + 8
                   : $y < $end && $y > $end - $size - 8;
        });
        if ($crossed && abs ($frame->base () - $end) > $size + 8)
        {
            return new Text (new Point ($x, $down ? $end - 7 : $end + $size + 5), $text, $size, Palette::on ($colour), Anchor::Middle, true, class: 'value-inside');
        }

        return new Text (new Point ($x, $down ? $end + $size + 3 : $end - 6), $text, $size, Palette::INK, Anchor::Middle, true, class: 'value');
    }

    /**
     * Where the bars of each series stand, measured from the middle of the category. Stacked series share a column.
     *
     * @param list<Plotted> $plotted
     *
     * @return array<int, array{offset: float, width: float}>
     */
    public static function columns (array $plotted, Frame $frame): array
    {
        $places = [];
        $stack  = null;
        $count  = 0;
        foreach ($plotted as $key => $one)
        {
            if ($one->series instanceof BarSeries)
            {
                $places [$key] = $one->series->stacked
                                 ? $stack ??= $count++
                                 : $count++;
            }
        }
        if ($count === 0)
        {
            return [];
        }

        $group = $frame->slot * self::GROUP_SHARE;
        $gap   = min (self::GAP, $group / $count / 4);
        $width = min (self::MAX_WIDTH, ($group - ($count - 1) * $gap) / $count);
        $whole = $count * $width + ($count - 1) * $gap;

        return array_map (static fn (int $place): array => ['offset' => $place * ($width + $gap) + ($width - $whole) / 2, 'width' => $width], $places);
    }

    public static function colour (Plotted $one, int $index): string
    {
        return $one->series instanceof BarSeries
               ? $one->series->colours [$index] ?? $one->colour
               : $one->colour;
    }

    /**
     * @param list<Plotted> $plotted
     */
    private static function isOutermost (array $plotted, int $key, int $index, bool $negative): bool
    {
        return !array_any (
            array_slice ($plotted, $key + 1),
            static fn (Plotted $later): bool => $later->series instanceof BarSeries
                && $later->series->stacked
                && ($later->series->values [$index] ?? 0) != 0
                && ($later->series->values [$index] < 0) === $negative,
        );
    }
}
