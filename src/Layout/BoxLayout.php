<?php

declare(strict_types=1);

namespace Phinor\Chart\Layout;

use Phinor\Chart\Axis\ValueAxis;
use Phinor\Chart\Chart;
use Phinor\Chart\Drawing\Anchor;
use Phinor\Chart\Drawing\Drawing;
use Phinor\Chart\Drawing\Hover;
use Phinor\Chart\Drawing\HoverRow;
use Phinor\Chart\Drawing\Line;
use Phinor\Chart\Drawing\PlotArea;
use Phinor\Chart\Drawing\Point;
use Phinor\Chart\Drawing\Rect;
use Phinor\Chart\Drawing\Shape;
use Phinor\Chart\Drawing\Stroke;
use Phinor\Chart\Drawing\Text;
use Phinor\Chart\Palette;
use Phinor\Chart\Series\Box;
use Phinor\Chart\Series\BoxSeries;
use Phinor\Chart\SeriesLabels;
use Phinor\Chart\Size;

/**
 * A row for each category, in the style of the horizontal bars. The bar runs from the lowest value to the highest, and its
 * colours are the quarters. The picture is as high as its rows need.
 *
 * @internal
 */
final class BoxLayout
{
    private const float TOP = 8;

    private const float EDGE = 8;

    /**
     * The most of the picture's width the labels may take.
     */
    private const float LABEL_SHARE = 0.4;

    private const float LABEL_GAP = 12;

    private const float BAR = 22;

    private const float ROW_GAP = 12;

    private const float RADIUS = 4;

    /**
     * Half the gap between two quarters.
     */
    private const float HALF_GAP = 1;

    /**
     * The width of a bar whose values are all the same.
     */
    private const float LEAST_BAR = 3;

    /**
     * How far the line of the mean stands out above and below the bar.
     */
    private const float MEAN_OUT = 3;

    private const float END_SIZE = 12;

    private const float END_GAP = 6;

    private const float INSIDE_SIZE = 11;

    /**
     * The distance between a number inside the bar and the place it belongs to.
     */
    private const float INSIDE_GAP = 4;

    /**
     * The least distance between a number inside the bar and anything else there.
     */
    private const float CLEAR = 3;

    private const float KEY_ROW = 20;

    private const float KEY_TEXT = 12;

    /**
     * @param list<string> $labels
     */
    public static function draw (Chart $chart, array $labels, Size $size): Drawing
    {
        $series = array_find ($chart->series, static fn ($one): bool => $one instanceof BoxSeries);
        $series = $series instanceof BoxSeries ? $series : new BoxSeries ([]);
        $boxes  = array_filter ($series->boxes, static fn (?Box $box): bool => $box !== null);
        $lows   = array_map (static fn (Box $box): float => $box->lowest, $boxes);
        $highs  = array_map (static fn (Box $box): float => $box->highest, $boxes);
        $all    = [...$lows, ...$highs];
        $ticks  = Ticks::for ($chart->y, ...($all === [] ? [] : [min ($all), max ($all)]));
        $texts  = ChartLayout::tickTexts ($chart->y, $ticks);
        $bold   = array_map (static fn (?Box $box): bool => $box !== null && $box->emphasis, $series->boxes);

        $widest = max ([0, ...array_map (static fn (string $label, bool $strong): float => TextMeasure::width ($label, RowLabel::SIZE, $strong), $labels, $bold)]);
        $column = min ($widest, $size->width * self::LABEL_SHARE);
        $left   = max (self::EDGE + ($column > 0 ? $column + self::LABEL_GAP : 0), TextMeasure::width ($texts [0], CategoryLabels::SIZE) / 2 + 2);
        $right  = max ($left + 1, $size->width - max (self::EDGE + self::endRoom ($chart->y, $highs), TextMeasure::width ($texts [count ($texts) - 1], CategoryLabels::SIZE) / 2 + 4));
        $scale  = new LinearScale ($ticks [0], $ticks [count ($ticks) - 1], $left, $right);

        // A bar that starts near the left edge of the plot needs room for its number between it and the label.
        if (array_any ($lows, static fn (float $low): bool => $scale->at ($low) - self::endRoom ($chart->y, [$low]) < $left))
        {
            $left  = min ($right - 1, $left + self::endRoom ($chart->y, $lows));
            $scale = new LinearScale ($ticks [0], $ticks [count ($ticks) - 1], $left, $right);
        }

        $rows = [];
        $y    = self::TOP;
        foreach ($labels as $index => $label)
        {
            $name   = RowLabel::fit ($label, $column + 0.01, $bold [$index]);
            $height = max ($name->height, self::BAR) + self::ROW_GAP;
            $box    = $series->boxes [$index];
            array_push ($rows, ...$name->shapes (self::EDGE, $y + ($height - $name->height) / 2));
            if ($box !== null)
            {
                array_push ($rows, ...self::bar ($chart->y, $box, $scale, $y + ($height - self::BAR) / 2));
                $rows [] = new Rect ($left, $y, $right - $left, $height, null, class: 'hit', hover: self::hover ($chart->y, $series, $box, $label, new Point ($scale->at ($box->median), $y + $height / 2)));
            }
            $y += $height;
        }

        $plot       = new PlotArea ($left, self::TOP, $right, $y);
        [$axis, $y] = HorizontalLayout::axis ($chart->y, $ticks, $scale, $plot, $size->width);
        $y         += 6;
        $key        = [];
        if ($series->hasMean () && $chart->labels !== SeriesLabels::None)
        {
            $short = TextMeasure::fit ($series->mean, self::END_SIZE, $size->width - 2 * self::EDGE - self::KEY_TEXT);
            $text  = new Text (new Point (self::EDGE + self::KEY_TEXT, $y + 12), $short, self::END_SIZE, Palette::INK, class: 'key');
            $key   = [self::meanLine (self::EDGE + 3, $y + 1, $y + 15, 'key-mark'), $text, ...FullText::area ($text, $series->mean)];
            $y    += self::KEY_ROW;
        }

        return new Drawing (new Size ($size->width, $y), $plot, [...$axis, ...$rows, ...$key], $chart->title, $chart->tooltip);
    }

    /**
     * The room for the widest of the numbers beside the ends of the bars.
     *
     * @param array<float> $values
     */
    private static function endRoom (ValueAxis $axis, array $values): float
    {
        return $values === []
               ? 0.0
               : max (array_map (static fn (float $value): float => TextMeasure::width ($axis->number ($value), self::END_SIZE, true), $values)) + self::END_GAP;
    }

    /**
     * @return list<Shape>
     */
    private static function bar (ValueAxis $axis, Box $box, LinearScale $scale, float $top): array
    {
        $x      = array_map ($scale->at (...), $box->values ());
        $middle = $top + self::BAR / 2;
        $out    = [];
        if ($x [4] - $x [0] < self::LEAST_BAR)
        {
            $out [] = new Rect (($x [0] + $x [4] - self::LEAST_BAR) / 2, $top, self::LEAST_BAR, self::BAR, Palette::MUTED, class: 'bar');
        }
        else
        {
            // Quarters without width are left out, so the round ends belong to the first and last that have some.
            $shown = array_values (array_filter ([0, 1, 2, 3], static fn (int $quarter): bool => $x [$quarter + 1] > $x [$quarter]));
            foreach ($shown as $place => $quarter)
            {
                $first  = $place === 0;
                $last   = $place === count ($shown) - 1;
                $width  = $x [$quarter + 1] - $x [$quarter];
                $gap    = min (self::HALF_GAP, $width / 4);
                $from   = $x [$quarter] + ($first ? 0 : $gap);
                $to     = $x [$quarter + 1] - ($last ? 0 : $gap);
                $radius = min (self::RADIUS, ($to - $from) / 2);
                $out [] = new Rect ($from, $top, $to - $from, self::BAR, Palette::BANDS [$quarter], class: 'bar', radiusLeft: $first ? $radius : 0.0, radiusRight: $last ? $radius : 0.0);
            }
        }
        if ($box->mean !== null)
        {
            $out [] = self::meanLine ($scale->at ($box->mean), $top - self::MEAN_OUT, $top + self::BAR + self::MEAN_OUT, 'mean');
        }

        return [
            ...$out,
            ...self::inside ($axis, $box, $scale, $middle),
            new Text (new Point ($x [0] - self::END_GAP, $middle + 4), $axis->number ($box->lowest), self::END_SIZE, Palette::INK, Anchor::End, true, class: 'value'),
            new Text (new Point ($x [4] + self::END_GAP, $middle + 4), $axis->number ($box->highest), self::END_SIZE, Palette::INK, bold: true, class: 'value'),
        ];
    }

    private static function meanLine (float $x, float $top, float $bottom, string $class): Line
    {
        return new Line (new Point ($x, $top), new Point ($x, $bottom), new Stroke (Palette::INK, 2), $class);
    }

    /**
     * The numbers of the quartiles, the median and the mean. Each stands before its place, or after it if there is clearly
     * more room, or nowhere. The median goes first and the mean last.
     *
     * @return list<Text>
     */
    private static function inside (ValueAxis $axis, Box $box, LinearScale $scale, float $middle): array
    {
        $marks = array_map ($scale->at (...), $box->values ());
        if ($box->mean !== null)
        {
            $marks [] = $scale->at ($box->mean);
        }

        $out   = [];
        $taken = [];
        $free  = static function (float $from, float $to, float $own) use ($marks, &$taken): bool
        {
            return $from >= $marks [0] + self::CLEAR && $to <= $marks [4] - self::CLEAR
                && array_all ($marks, static fn (float $mark): bool => $mark === $own || $mark <= $from - self::CLEAR || $mark >= $to + self::CLEAR)
                && array_all ($taken, static fn (array $one): bool => $one [1] + self::CLEAR <= $from || $one [0] >= $to + self::CLEAR);
        };

        $values = [[$box->median, false], [$box->lowerQuartile, false], [$box->upperQuartile, false], ...($box->mean === null ? [] : [[$box->mean, true]])];
        foreach ($values as [$value, $bold])
        {
            $text  = $axis->number ($value);
            $width = TextMeasure::width ($text, self::INSIDE_SIZE, $bold);
            $own   = $scale->at ($value);

            // After its place, a number needs more room, so that it does not seem to belong to the next one.
            $before = $own - self::INSIDE_GAP - $width;
            $after  = $own + self::INSIDE_GAP;
            $from   = match (true)
            {
                $free ($before, $before + $width, $own)                       => $before,
                $free ($after, $after + $width + 2 * self::INSIDE_GAP, $own) => $after,
                default                                                      => null,
            };
            if ($from !== null)
            {
                $anchor   = $from === $before ? Anchor::End : Anchor::Start;
                $out []   = new Text (new Point ($anchor === Anchor::End ? $before + $width : $after, $middle + 4), $text, self::INSIDE_SIZE, Palette::INK, $anchor, $bold, class: $bold ? 'mean-value' : 'box-value');
                $taken [] = [$from, $from + $width];
            }
        }

        return $out;
    }

    private static function hover (ValueAxis $axis, BoxSeries $series, Box $box, string $label, Point $at): Hover
    {
        $rows = array_map (static fn (float $value, string $name): HoverRow => new HoverRow ($name, $axis->format ($value), '', $at), $box->values (), $series->names);

        return new Hover ($label, [
            ...array_reverse ($rows),
            ...($box->mean === null ? [] : [new HoverRow ($series->mean, $axis->format ($box->mean), Palette::INK, $at)]),
        ]);
    }
}
