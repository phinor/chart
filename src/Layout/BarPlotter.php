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
     * From the end of a bar up to its value.
     */
    private const float VALUE_GAP = 6;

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

            foreach ($series->values as $index => $value)
            {
                if ($value === null)
                {
                    continue;
                }

                $top    = $frame->y ((float) $one->top [$index]);
                $base   = $one->base [$index] === 0.0 ? $frame->base () : $frame->y ((float) $one->base [$index]);
                [$centre, $width] = self::stand ($columns [$key], $frame, $index);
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
        $series = self::seriesWithValues ($plotted);
        if ($series === null)
        {
            return [];
        }

        $out     = [];
        $columns = self::columns ($plotted, $frame);
        foreach ($series->values as $index => $value)
        {
            [$centre] = self::stand ($columns [0], $frame, $index);
            $text     = $value === null ? '' : $chart->y->number ((float) $value);
            if ($value !== null && TextMeasure::width ($text, self::VALUE_SIZE, true) <= $frame->slot / max (1, count (self::sharing ($frame, $index))))
            {
                $out [] = self::value ($chart, $frame, $text, self::VALUE_SIZE, $centre, $frame->y ((float) $value), self::colour ($plotted [0], $index), $value < 0);
            }
        }

        return $out;
    }

    /**
     * The space needed above the plot, so that the value of the highest bar clears the edge of the picture.
     *
     * @param list<Plotted> $plotted
     */
    public static function roomAbove (array $plotted): float
    {
        return self::seriesWithValues ($plotted) === null
               ? 0
               : self::roomForValue (self::VALUE_SIZE);
    }

    public static function roomForValue (float $size): float
    {
        return Frame::EDGE + $size + self::VALUE_GAP;
    }

    /**
     * The only series of a chart, when it is one of a few bars, which have their values printed.
     *
     * @param list<Plotted> $plotted
     */
    private static function seriesWithValues (array $plotted): ?BarSeries
    {
        $series = $plotted [0]->series ?? null;

        return count ($plotted) === 1 && $series instanceof BarSeries && $series->length () <= self::MAX_VALUES
               ? $series
               : null;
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
        // Below the lowest bars there is no room, because the category labels stand there.
        $low = $down && $end + $size + 3 > $frame->plot->bottom;
        if ($low && abs ($frame->base () - $end) <= $size + 8)
        {
            return new Text (new Point ($x, $frame->base () - self::VALUE_GAP), $text, $size, Palette::INK, Anchor::Middle, true, class: 'value');
        }
        if (($crossed || $low) && abs ($frame->base () - $end) > $size + 8)
        {
            return new Text (new Point ($x, $down ? $end - 7 : $end + $size + 5), $text, $size, Palette::on ($colour), Anchor::Middle, true, class: 'value-inside');
        }

        return new Text (new Point ($x, $down ? $end + $size + 3 : $end - self::VALUE_GAP), $text, $size, Palette::INK, Anchor::Middle, true, class: 'value');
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

    /**
     * Where one bar stands: its middle and its width. Bars of the same day share the width.
     *
     * @param array{offset: float, width: float} $column
     *
     * @return array{float, float}
     */
    public static function stand (array $column, Frame $frame, int $index): array
    {
        $sharing = self::sharing ($frame, $index);
        $count   = max (1, count ($sharing));
        $part    = $column ['width'] / $count;
        $place   = (int) array_search ($index, $sharing, true);

        return [
            $frame->x [$index] + $column ['offset'] + ($place - ($count - 1) / 2) * $part,
            $count === 1 ? $part : $part - min (self::GAP, $part / 4),
        ];
    }

    /**
     * The categories at the same place as this one, itself included.
     *
     * @return list<int>
     */
    private static function sharing (Frame $frame, int $index): array
    {
        return array_keys (array_filter ($frame->x, static fn (float $x): bool => abs ($x - $frame->x [$index]) < 0.001));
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
