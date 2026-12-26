<?php

declare(strict_types=1);

namespace Phinor\Chart\Layout;

use Phinor\Chart\Axis\ValueAxis;
use Phinor\Chart\Chart;
use Phinor\Chart\Drawing\Anchor;
use Phinor\Chart\Drawing\Circle;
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
 * colours are the quarters. Dots beyond its ends are outliers. The picture is as high as its rows need.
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

    private const float DOT = 4.5;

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

    /**
     * The distance between the mark of a key entry and its name.
     */
    private const float KEY_TEXT = 6;

    private const float KEY_GAP = 18;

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
        $all    = array_merge (...array_map (static fn (Box $box): array => $box->range (), array_values ($boxes)));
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
                array_push ($rows, ...self::bar ($chart->y, $box, $scale, $y + ($height - self::BAR) / 2, $left - self::LABEL_GAP + self::INSIDE_GAP, $size->width - self::EDGE));
                $rows [] = new Rect ($left, $y, $right - $left, $height, null, class: 'hit', hover: self::hover ($chart->y, $series, $box, $label, new Point ($scale->at ($box->median), $y + $height / 2)));
            }
            $y += $height;
        }

        $plot       = new PlotArea ($left, self::TOP, $right, $y);
        [$axis, $y] = HorizontalLayout::axis ($chart->y, $ticks, $scale, $plot, $size->width);
        $y         += 6;
        [$key, $y]  = $chart->labels === SeriesLabels::None ? [[], $y] : self::key ($series, $size->width, $y);

        return new Drawing (new Size ($size->width, $y), $plot, [...$axis, ...$rows, ...$key], $chart->title, $chart->tooltip);
    }

    /**
     * Names the line of the mean and the dots of the outliers, if there are any.
     *
     * @return array{list<Shape>, float} The key and where it ends.
     */
    private static function key (BoxSeries $series, float $pictureWidth, float $y): array
    {
        $dots  = [...($series->hasOutliersBelow () ? [self::below ()] : []), ...($series->hasOutliersAbove () ? [self::above ()] : [])];
        $items = [
            ...($series->hasMean () ? [[$series->mean, 6.0, static fn (float $x, float $middle): array => [self::meanLine ($x + 3, $middle - 7, $middle + 7, 'key-mark')]]] : []),
            ...($dots === [] ? [] : [[
                $series->outliers,
                count ($dots) * 10.0,
                static fn (float $x, float $middle): array => array_map (static fn (string $colour, int $index): Circle => self::dot ($x + 5 + 10 * $index, $middle, $colour, 'key-mark'), $dots, array_keys ($dots)),
            ]]),
        ];

        $out = [];
        $x   = self::EDGE;
        foreach ($items as [$name, $mark, $draw])
        {
            $short = TextMeasure::fit ($name, self::END_SIZE, $pictureWidth - 2 * self::EDGE - $mark - self::KEY_TEXT);
            $width = $mark + self::KEY_TEXT + TextMeasure::width ($short, self::END_SIZE);
            if ($x > self::EDGE && $x + $width > $pictureWidth - self::EDGE)
            {
                $x  = self::EDGE;
                $y += self::KEY_ROW;
            }
            $text = new Text (new Point ($x + $mark + self::KEY_TEXT, $y + 12), $short, self::END_SIZE, Palette::INK, class: 'key');
            $out = [...$out, ...$draw ($x, $y + 8), $text, ...FullText::area ($text, $name)];
            $x += $width + self::KEY_GAP;
        }

        return [$out, $items === [] ? $y : $y + self::KEY_ROW];
    }

    /**
     * The colour of an outlier below the bar, which is that of the lowest quarter.
     */
    private static function below (): string
    {
        return Palette::BANDS [0];
    }

    /**
     * The colour of an outlier above the bar, which is that of the highest quarter.
     */
    private static function above (): string
    {
        return Palette::BANDS [3];
    }

    private static function dot (float $x, float $y, string $colour, string $class): Circle
    {
        return new Circle (new Point ($x, $y), self::DOT, $colour, new Stroke (Palette::SURFACE, 1.5), $class);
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
     * @param float $least Where the texts of the row may start.
     * @param float $most  Where they must end.
     *
     * @return list<Shape>
     */
    private static function bar (ValueAxis $axis, Box $box, LinearScale $scale, float $top, float $least, float $most): array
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

        // The numbers of the ends stand beside the bar. Where an outlier is in the way, they go inside it, if they fit.
        $numbers = $within = [];
        foreach ([[$box->lowest, $box->below, -1], [$box->highest, $box->above, 1]] as [$value, $outliers, $side])
        {
            $dots   = array_map ($scale->at (...), $outliers);
            $colour = $side < 0 ? self::below () : self::above ();
            array_push ($out, ...array_map (static fn (float $at): Circle => self::dot ($at, $middle, $colour, 'outlier'), $dots));

            $text = $axis->number ($value);
            $near = $scale->at ($value) + $side * self::END_GAP;
            $far  = $near + $side * TextMeasure::width ($text, self::END_SIZE, true);
            $free = static fn (float $at, float $room): bool => $at <= min ($near, $far) - $room || $at >= max ($near, $far) + $room;
            if (array_all ($dots, static fn (float $at): bool => $free ($at, self::DOT + self::CLEAR)) && ($box->mean === null || $free ($scale->at ($box->mean), self::CLEAR)))
            {
                $numbers [] = new Text (new Point ($near, $middle + 4), $text, self::END_SIZE, Palette::INK, $side < 0 ? Anchor::End : Anchor::Start, true, class: 'value');
            }
            else
            {
                $within [] = $value;
            }
        }

        return [...$out, ...self::inside ($axis, $box, $within, $scale, $middle), ...$numbers, ...self::outlierLabels ($axis, $box, $numbers, $scale, $middle, $least, $most)];
    }

    /**
     * The value of each outlier in parentheses: beside its dot on the side away from the bar, or else on the other side,
     * under it, above it, or nowhere.
     *
     * @param list<Text> $numbers The numbers beside the ends of the bar.
     *
     * @return list<Text>
     */
    private static function outlierLabels (ValueAxis $axis, Box $box, array $numbers, LinearScale $scale, float $middle, float $least, float $most): array
    {
        // What each thing in the row covers: its left, top, right and bottom, with the top and bottom measured from the middle.
        $covered = [[$scale->at ($box->lowest), -self::BAR / 2, $scale->at ($box->highest), self::BAR / 2]];
        if ($box->mean !== null)
        {
            $covered [] = [$scale->at ($box->mean), -self::BAR / 2 - self::MEAN_OUT, $scale->at ($box->mean), self::BAR / 2 + self::MEAN_OUT];
        }
        foreach ([...$box->below, ...$box->above] as $value)
        {
            $covered [] = [$scale->at ($value) - self::DOT, -self::DOT, $scale->at ($value) + self::DOT, self::DOT];
        }
        foreach ($numbers as $number)
        {
            $width      = TextMeasure::width ($number->text, $number->size, $number->bold);
            $left       = $number->at->x - ($number->anchor === Anchor::End ? $width : 0);
            $covered [] = [$left, -5, $left + $width, 5];
        }

        $out = [];
        foreach ([[array_unique ($box->below), -1], [array_reverse (array_unique ($box->above)), 1]] as [$values, $side])
        {
            foreach ($values as $value)
            {
                $text   = '(' . $axis->number ($value) . ')';
                $width  = TextMeasure::width ($text, self::INSIDE_SIZE);
                $at     = $scale->at ($value);
                $beside = self::DOT + self::CLEAR + 0.01;
                $before = [$at - $beside, 4, Anchor::End];
                $after  = [$at + $beside, 4, Anchor::Start];
                foreach ([...($side < 0 ? [$before, $after] : [$after, $before]), [$at, 14.5, Anchor::Middle], [$at, -7.5, Anchor::Middle]] as [$x, $baseline, $anchor])
                {
                    $left  = $x - $width * match ($anchor) { Anchor::Start => 0, Anchor::Middle => 0.5, Anchor::End => 1 };
                    $place = [$left, $baseline - 8, $left + $width, $baseline + 2.5];
                    $clear = array_all ($covered, static fn (array $one): bool => $one [2] + self::CLEAR <= $place [0] || $one [0] - self::CLEAR >= $place [2] || $one [3] <= $place [1] || $one [1] >= $place [3]);
                    if ($clear && $left >= $least && $left + $width <= $most)
                    {
                        $out []     = new Text (new Point ($x, $middle + $baseline), $text, self::INSIDE_SIZE, Palette::MUTED, $anchor, class: 'outlier-value', italic: true);
                        $covered [] = $place;
                        break;
                    }
                }
            }
        }

        return $out;
    }

    private static function meanLine (float $x, float $top, float $bottom, string $class): Line
    {
        return new Line (new Point ($x, $top), new Point ($x, $bottom), new Stroke (Palette::INK, 2), $class);
    }

    /**
     * The numbers of the quartiles, the median and the mean. Each stands before its place, or after it if there is clearly
     * more room, or nowhere. The median goes first and the mean last.
     *
     * @param list<float> $ends The ends of the bar whose numbers have no room beside it. They go before all others.
     *
     * @return list<Text>
     */
    private static function inside (ValueAxis $axis, Box $box, array $ends, LinearScale $scale, float $middle): array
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

        $values = [...array_map (static fn (float $end): array => [$end, false], $ends), [$box->median, false], [$box->lowerQuartile, false], [$box->upperQuartile, false], ...($box->mean === null ? [] : [[$box->mean, true]])];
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

        $list = static fn (array $outliers): string => implode (', ', array_map ($axis->format (...), $outliers));

        return new Hover ($label, [
            ...($box->above === [] ? [] : [new HoverRow ($series->outliers, $list ($box->above), self::above (), $at)]),
            ...array_reverse ($rows),
            ...($box->below === [] ? [] : [new HoverRow ($series->outliers, $list ($box->below), self::below (), $at)]),
            ...($box->mean === null ? [] : [new HoverRow ($series->mean, $axis->format ($box->mean), Palette::INK, $at)]),
        ]);
    }
}
