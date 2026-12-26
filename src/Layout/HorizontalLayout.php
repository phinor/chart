<?php

declare(strict_types=1);

namespace Phinor\Chart\Layout;

use Phinor\Chart\Axis\ValueAxis;
use Phinor\Chart\Chart;
use Phinor\Chart\Drawing\Anchor;
use Phinor\Chart\Drawing\Drawing;
use Phinor\Chart\Drawing\Hover;
use Phinor\Chart\Drawing\HoverRow;
use Phinor\Chart\Drawing\PlotArea;
use Phinor\Chart\Drawing\Point;
use Phinor\Chart\Drawing\Rect;
use Phinor\Chart\Drawing\Shape;
use Phinor\Chart\Drawing\Text;
use Phinor\Chart\Palette;
use Phinor\Chart\Series\BarSeries;
use Phinor\Chart\SeriesLabels;
use Phinor\Chart\Size;
use Phinor\Chart\Tooltip;

/**
 * Bars that lie on their side, a row for each category. A row is as high as its label needs, and the picture as its rows.
 *
 * @internal
 */
final class HorizontalLayout
{
    private const float TOP = 8;

    private const float EDGE = 8;

    /**
     * The most of the picture's width the labels may take.
     */
    private const float LABEL_SHARE = 0.4;

    private const float LABEL_GAP = 12;

    private const float ONE_BAR = 22;

    private const float GROUPED_BAR = 14;

    private const float BAR_GAP = 2;

    private const float ROW_GAP = 12;

    private const float RADIUS = 4;

    private const float VALUE_SIZE = 12;

    private const float VALUE_GAP = 6;

    private const float TICK_SIZE = 11;

    private const float TITLE_ROOM = 18;

    /**
     * The width of the area that stands in for a bar too short to point at.
     */
    private const float LEAST_HIT = 8;

    /**
     * @param list<string> $labels
     */
    public static function draw (Chart $chart, array $labels, Size $size, bool $compact): Drawing
    {
        // The end of a bar has no room for a name.
        $chart   = $chart->labels === SeriesLabels::AtLineEnds ? $chart->labels (SeriesLabels::Key) : $chart;
        $plotted = Plotted::all ($chart);
        $places  = self::places ($plotted);
        $bars    = $places === [] ? 1 : max ($places) + 1;
        $bar     = $bars === 1 ? self::ONE_BAR : self::GROUPED_BAR;
        $group   = $bars * $bar + ($bars - 1) * self::BAR_GAP;

        $ticks  = Ticks::for ($chart->y, ...Plotted::range ($chart, $plotted));
        $texts  = ChartLayout::tickTexts ($chart->y, $ticks);
        $values = self::valueTexts ($chart, $plotted);
        $room   = $values === [] ? 0 : max (array_map (static fn (string $text): float => TextMeasure::width ($text, self::VALUE_SIZE, true), $values)) + self::VALUE_GAP;

        $widest = max ([0, ...array_map (static fn (string $label): float => TextMeasure::width ($label, RowLabel::SIZE), $labels)]);
        $column = min ($widest, $size->width * self::LABEL_SHARE);
        $left   = max (self::EDGE + ($column > 0 ? $column + self::LABEL_GAP : 0) + ($ticks [0] < 0 ? $room : 0), TextMeasure::width ($texts [0], self::TICK_SIZE) / 2 + 2);
        $right  = max ($left + 1, $size->width - max (self::EDGE + $room, TextMeasure::width ($texts [count ($texts) - 1], self::TICK_SIZE) / 2 + 4));
        $scale  = new LinearScale ($ticks [0], $ticks [count ($ticks) - 1], $left, $right);
        $zero   = $scale->at (max ($ticks [0], min ($ticks [count ($ticks) - 1], 0.0)));

        $names = $marks = [];
        $y     = self::TOP;
        foreach ($labels as $index => $label)
        {
            $name   = RowLabel::fit ($label, $column + 0.01);
            $height = max ($name->height, $group) + self::ROW_GAP;
            array_push ($names, ...$name->shapes (self::EDGE, $y + ($height - $name->height) / 2));
            array_push ($marks, ...self::row ($chart, $plotted, $places, $index, $label, $scale, $zero, $y + ($height - $group) / 2, $bar, $values [$index] ?? ''));
            if ($chart->tooltip === Tooltip::WholeCategory)
            {
                array_push ($marks, ...self::wholeRow ($chart, $plotted, $index, $label, new PlotArea ($left, $y, $right, $y + $height)));
            }
            $y += $height;
        }

        $plot       = new PlotArea ($left, self::TOP, $right, $y);
        [$axis, $y] = self::axis ($chart->y, $ticks, $scale, $plot, $size->width);
        $key     = new SeriesNames ($chart, $plotted, $size, $compact);
        $keyLeft = self::EDGE;
        $height  = $y + 6 + $key->keyHeight ($keyLeft);

        return new Drawing (new Size ($size->width, $height), $plot, [
            ...$axis,
            ...$names,
            ...$marks,
            ...$key->key ($keyLeft, $y + 6),
        ], $chart->title, $chart->tooltip);
    }

    /**
     * The grid lines, with the numbers and the title of the axis under them.
     *
     * @param non-empty-list<float> $ticks
     *
     * @return array{list<Shape>, float} The shapes and where they end.
     */
    public static function axis (ValueAxis $axis, array $ticks, LinearScale $scale, PlotArea $plot, float $pictureWidth): array
    {
        $across  = array_map ($scale->at (...), $ticks);
        $numbers = CategoryLabels::thin (ChartLayout::tickTexts ($axis, $ticks), $across, $pictureWidth);
        $y       = $plot->bottom + $numbers->height + 4;
        $out     = [
            ...array_map (static fn (float $x, float $tick): Shape => ChartLayout::gridLine (new Point ($x, $plot->top), new Point ($x, $plot->bottom), $tick), $across, $ticks),
            ...$numbers->shapes ($plot->bottom),
        ];
        if ($axis->title !== '')
        {
            $short = TextMeasure::fit ($axis->title, self::TICK_SIZE, $plot->width ());
            $text  = new Text (new Point (($plot->left + $plot->right) / 2, $y + 11), $short, self::TICK_SIZE, Palette::MUTED, Anchor::Middle, class: 'axis-title');
            array_push ($out, $text, ...FullText::area ($text, $axis->title));
            $y += self::TITLE_ROOM;
        }

        return [$out, $y];
    }

    /**
     * The place of each series among the bars of a category. Stacked series share one.
     *
     * @param list<Plotted> $plotted
     *
     * @return list<int>
     */
    private static function places (array $plotted): array
    {
        $places = [];
        $stack  = null;
        $count  = 0;
        foreach ($plotted as $one)
        {
            $places [] = $one->series instanceof BarSeries && $one->series->stacked
                         ? $stack ??= $count++
                         : $count++;
        }

        return $places;
    }

    /**
     * The value of each bar, for a chart with one series.
     *
     * @param list<Plotted> $plotted
     *
     * @return array<int, string>
     */
    private static function valueTexts (Chart $chart, array $plotted): array
    {
        $series = $plotted [0]->series ?? null;

        return count ($plotted) === 1 && $series instanceof BarSeries
               ? array_map (static fn (float|int|null $value): string => $value === null ? '' : $chart->y->number ((float) $value), $series->values)
               : [];
    }

    /**
     * @param list<Plotted> $plotted
     * @param list<int>     $places
     *
     * @return list<Shape>
     */
    private static function row (Chart $chart, array $plotted, array $places, int $index, string $label, LinearScale $scale, float $zero, float $top, float $thick, string $text): array
    {
        $out = [];
        foreach ($plotted as $key => $one)
        {
            $series = $one->series;
            $value  = $series instanceof BarSeries ? $series->values [$index] : null;
            if (!$series instanceof BarSeries || $value === null)
            {
                continue;
            }

            $y      = $top + $places [$key] * ($thick + self::BAR_GAP);
            $end    = $scale->at ((float) $one->top [$index]);
            $start  = $one->base [$index] === 0.0 ? $zero : $scale->at ((float) $one->base [$index]);
            $colour = BarPlotter::colour ($one, $index);
            $hover  = $chart->tooltip === Tooltip::Nearest
                      ? new Hover ($label, [new HoverRow ($series->name, $chart->y->format ((float) $value), $colour, new Point ($end, $y + $thick / 2))])
                      : null;

            // A sliver of the surface keeps stacked parts apart.
            $gap    = $series->stacked && $one->base [$index] !== 0.0 ? min (1.0, abs ($end - $start) / 2) : 0.0;
            $width  = max (0.0, abs ($end - $start) - $gap);
            $radius = !$series->stacked || BarPlotter::isOutermost ($plotted, $key, $index, $value < 0)
                      ? min (self::RADIUS, $width, $thick / 2)
                      : 0.0;
            if ($width > 0)
            {
                $out [] = new Rect (
                    $value < 0 ? $end : $start + $gap,
                    $y,
                    $width,
                    $thick,
                    $colour,
                    class: 'bar',
                    hover: $hover,
                    radiusLeft: $value < 0 ? $radius : 0.0,
                    radiusRight: $value < 0 ? 0.0 : $radius,
                );
            }
            if ($hover !== null && $width < self::LEAST_HIT)
            {
                $out [] = new Rect ($start - ($value < 0 ? self::LEAST_HIT : 0), $y, self::LEAST_HIT, $thick, null, class: 'hit', hover: $hover);
            }
            if ($text !== '')
            {
                $out [] = new Text (
                    new Point ($end + ($value < 0 ? -self::VALUE_GAP : self::VALUE_GAP), $y + $thick / 2 + 4),
                    $text,
                    self::VALUE_SIZE,
                    Palette::INK,
                    $value < 0 ? Anchor::End : Anchor::Start,
                    true,
                    class: 'value',
                );
            }
        }

        return $out;
    }

    /**
     * An invisible area over a row, whose tooltip lists every series there, the highest value first.
     *
     * @param list<Plotted> $plotted
     *
     * @return list<Rect>
     */
    private static function wholeRow (Chart $chart, array $plotted, int $index, string $label, PlotArea $row): array
    {
        $rows = [];
        $at   = new Point (($row->left + $row->right) / 2, ($row->top + $row->bottom) / 2);
        foreach ($plotted as $one)
        {
            $series = $one->series;
            $value  = $series instanceof BarSeries ? $series->values [$index] : null;
            if ($series instanceof BarSeries && $value !== null)
            {
                $rows [] = [$value, new HoverRow ($series->name, $chart->y->format ((float) $value), BarPlotter::colour ($one, $index), $at)];
            }
        }
        usort ($rows, static fn (array $a, array $b): int => $b [0] <=> $a [0]);

        return $rows === []
               ? []
               : [new Rect ($row->left, $row->top, $row->width (), $row->height (), null, class: 'hit', hover: new Hover ($label, array_column ($rows, 1)))];
    }
}
