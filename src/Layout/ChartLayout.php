<?php

declare(strict_types=1);

namespace Phinor\Chart\Layout;

use DateTimeInterface;
use Phinor\Chart\Axis\CategoryAxis;
use Phinor\Chart\Axis\DateAxis;
use Phinor\Chart\Axis\ValueAxis;
use Phinor\Chart\Chart;
use Phinor\Chart\Drawing\Anchor;
use Phinor\Chart\Drawing\Drawing;
use Phinor\Chart\Drawing\Line;
use Phinor\Chart\Drawing\PlotArea;
use Phinor\Chart\Drawing\Point;
use Phinor\Chart\Drawing\Shape;
use Phinor\Chart\Drawing\Stroke;
use Phinor\Chart\Drawing\Text;
use Phinor\Chart\Palette;
use Phinor\Chart\Series\BarSeries;
use Phinor\Chart\Series\BoxSeries;
use Phinor\Chart\Series\CategorySeries;
use Phinor\Chart\Series\ProportionSeries;
use Phinor\Chart\Series\ScatterSeries;
use Phinor\Chart\Series\Series;
use Phinor\Chart\Series\VariableBarSeries;
use Phinor\Chart\Size;
use Phinor\Chart\Tooltip;

/**
 * Decides where everything in a chart goes.
 *
 * @internal
 */
final class ChartLayout
{
    private const float TOP = 16;

    private const float TICK_SIZE = 11;

    private const float TITLE_ROOM = 18;

    /**
     * How far the first and last categories of a line stand in from the edges of the plot.
     */
    private const float INSET = 20;

    /**
     * The least room for the bars of one date, so that they can be seen when two dates are close on a long axis.
     */
    private const float LEAST_SLOT = 6;

    private const float COMPACT_KEY_LEFT = 8;

    /**
     * The least share of a compact picture's height the plot has. The picture grows to keep it.
     */
    private const float COMPACT_PLOT = 0.5;

    public static function draw (Chart $chart, Size $size, bool $compact = false): Drawing
    {
        return match (true)
        {
            array_any ($chart->series, static fn (Series $one): bool => $one instanceof ProportionSeries) => ProportionLayout::draw ($chart, self::categoryLabels ($chart), $size),
            array_any ($chart->series, static fn (Series $one): bool => $one instanceof BoxSeries) => BoxLayout::draw ($chart, self::categoryLabels ($chart), $size),
            $chart->horizontal => HorizontalLayout::draw ($chart, self::categoryLabels ($chart), $size, $compact),
            array_any ($chart->series, static fn (Series $one): bool => $one instanceof VariableBarSeries)                                  => self::drawVariableBars ($chart, $size, $compact),
            $chart->x instanceof ValueAxis || array_any ($chart->series, static fn (Series $one): bool => $one instanceof ScatterSeries) => self::drawScatter ($chart, $size, $compact),
            default                                                                                                                       => self::drawCategories ($chart->sorted (), $size, $compact),
        };
    }

    private static function drawCategories (Chart $chart, Size $size, bool $compact): Drawing
    {
        $labels  = self::categoryLabels ($chart);
        $plotted = Plotted::all ($chart);
        $names   = new SeriesNames ($chart, $plotted, $size, $compact);
        $ticks   = Ticks::for ($chart->y, ...Plotted::range ($chart, $plotted));
        $left    = self::leftMargin ($chart->y, $ticks);
        $right   = max ($left + 1, $size->width - $names->rightMargin ());
        $bars    = array_any ($chart->series, static fn (Series $series): bool => $series instanceof BarSeries);

        if ($chart->x instanceof DateAxis)
        {
            [$x, $slot] = self::datePositions ($chart->x->dates, $left, $right, $bars);
            $categories = CategoryLabels::thin ($labels, $x, $size->width);
        }
        else
        {
            [$x, $slot] = self::positions (count ($labels), $left, $right, $bars);
            $categories = CategoryLabels::place ($labels, $x, $slot, $size->width, $size->height / 3);
        }
        $top                   = max (self::TOP, BarPlotter::roomAbove ($plotted));
        $title                 = $chart->x === null ? '' : $chart->x->title;
        [$size, $bottom, $key] = self::rows ($size, $compact, $names, $top, $left, $categories->height + ($title === '' ? 0 : self::TITLE_ROOM) + 14);
        $frame                 = new Frame (new PlotArea ($left, $top, $right, $bottom), $ticks, $x, $slot);

        // A chart of bars alone puts the tooltips on the bars. Any other chart puts them on areas over each category.
        $areas  = $chart->tooltip === Tooltip::WholeCategory || !array_all ($plotted, static fn (Plotted $one): bool => $one->series instanceof BarSeries);
        $shapes = [
            ...AreaPlotter::shapes ($plotted, $frame),
            ...self::valueAxis ($chart->y, $frame),
            ...$categories->shapes ($bottom),
            ...self::acrossTitle ($title, $frame, $bottom + $categories->height + 17),
            ...BarPlotter::shapes ($chart, $labels, $plotted, $frame, !$areas),
            ...self::references ($chart, $frame),
            ...BarPlotter::values ($chart, $plotted, $frame),
            ...LinePlotter::shapes ($plotted, $frame),
            ...$names->besidePlot ($frame),
            ...$key,
        ];
        if ($areas)
        {
            array_push ($shapes, ...HoverAreas::shapes ($chart, $labels, $plotted, $frame));
        }

        return new Drawing ($size, $frame->plot, $shapes, $chart->title, $chart->tooltip);
    }

    private static function drawVariableBars (Chart $chart, Size $size, bool $compact): Drawing
    {
        $names  = new SeriesNames ($chart, [], $size, $compact);
        $ticks  = Ticks::for ($chart->y, ...Plotted::range ($chart, []));
        $left   = self::leftMargin ($chart->y, $ticks);
        $right  = max ($left + 1, $size->width - $names->rightMargin ());
        $bars   = VariableBarPlotter::place ($chart, $left, $right, $size->width);
        $top    = max (self::TOP, $bars->roomAbove ());
        $bottom = max ($top + 1, $size->height - $bars->height);
        $frame  = new Frame (new PlotArea ($left, $top, $right, $bottom), $ticks, [], $right - $left);

        return new Drawing ($size, $frame->plot, [
            ...self::valueAxis ($chart->y, $frame),
            ...$bars->shapes ($chart, $frame),
            ...self::references ($chart, $frame),
            ...$bars->values ($chart, $frame),
            ...$names->besidePlot ($frame),
        ], $chart->title, $chart->tooltip);
    }

    private static function drawScatter (Chart $chart, Size $size, bool $compact): Drawing
    {
        $across  = $chart->x instanceof ValueAxis ? $chart->x : new ValueAxis ();
        $plotted = Plotted::all ($chart);
        $names   = new SeriesNames ($chart, $plotted, $size, $compact);
        $ticks   = Ticks::for ($chart->y, ...Plotted::range ($chart, $plotted));
        $points  = array_merge (...array_map (static fn (Series $one): array => $one instanceof ScatterSeries ? array_column ($one->points, 'x') : [], $chart->series));
        $columns = Ticks::for ($across, ...($points === [] ? [] : [min ($points), max ($points)]));
        $left    = self::leftMargin ($chart->y, $ticks);
        $texts   = self::tickTexts ($across, $columns);
        $right   = max ($left + 1, $size->width - max ($names->rightMargin (), TextMeasure::width ($texts [count ($texts) - 1], self::TICK_SIZE) / 2 + Frame::EDGE));
        $scale   = new LinearScale ($columns [0], $columns [count ($columns) - 1], $left, $right);
        $x       = array_map ($scale->at (...), $columns);
        $labels  = CategoryLabels::thin ($texts, $x, $size->width);

        [$size, $bottom, $key] = self::rows ($size, $compact, $names, self::TOP, $left, $labels->height + ($across->title === '' ? 0 : self::TITLE_ROOM) + 14);
        $frame                 = new Frame (new PlotArea ($left, self::TOP, $right, $bottom), $ticks, $x, $right - $left);

        return new Drawing ($size, $frame->plot, [
            ...array_map (static fn (float $at, float $tick): Line => self::gridLine (new Point ($at, self::TOP), new Point ($at, $bottom), $tick), $x, $columns),
            ...self::valueAxis ($chart->y, $frame),
            ...$labels->shapes ($bottom),
            ...self::acrossTitle ($across->title, $frame, $bottom + $labels->height + 17),
            ...self::references ($chart, $frame),
            ...$names->besidePlot ($frame),
            ...$key,
            ...ScatterPlotter::shapes ($chart, $across, $plotted, $frame, $scale),
        ], $chart->title, $chart->tooltip);
    }

    /**
     * Divides the height between the plot, what stands under it and the key.
     *
     * @return array{Size, float, list<Shape>} The size of the picture, the bottom of the plot and the key.
     */
    private static function rows (Size $size, bool $compact, SeriesNames $names, float $top, float $left, float $below): array
    {
        $keyLeft   = $compact ? self::COMPACT_KEY_LEFT : $left;
        $keyHeight = $names->keyHeight ($keyLeft);
        if ($compact)
        {
            $size = new Size ($size->width, max ($size->height, $top + $size->height * self::COMPACT_PLOT + $below + $keyHeight));
        }

        return [$size, max ($top + 1, $size->height - $below - $keyHeight), $names->key ($keyLeft, $size->height - $keyHeight)];
    }

    /**
     * @return list<string>
     */
    private static function categoryLabels (Chart $chart): array
    {
        if ($chart->x instanceof CategoryAxis)
        {
            return $chart->x->labels;
        }
        if ($chart->x instanceof DateAxis)
        {
            return array_map ($chart->x->label (...), $chart->x->dates);
        }

        // Without categories, the values are numbered.
        $count = max ([0, ...array_map (static fn (Series $series): int => $series instanceof CategorySeries ? $series->length () : 0, $chart->series)]);

        return $count === 0
               ? []
               : array_map (strval (...), range (1, $count));
    }

    /**
     * @return array{list<float>, float}
     */
    private static function positions (int $count, float $left, float $right, bool $bars): array
    {
        if ($count === 0)
        {
            return [[], $right - $left];
        }
        if ($bars || $count === 1)
        {
            $slot = ($right - $left) / $count;

            return [array_map (static fn (int $index): float => $left + ($index + 0.5) * $slot, range (0, $count - 1)), $slot];
        }

        $slot = ($right - $left - 2 * self::INSET) / ($count - 1);

        return [array_map (static fn (int $index): float => $left + self::INSET + $index * $slot, range (0, $count - 1)), $slot];
    }

    /**
     * Places dates, which are in order, by the time between them.
     *
     * @param list<DateTimeInterface> $dates
     *
     * @return array{list<float>, float}
     */
    private static function datePositions (array $dates, float $left, float $right, bool $bars): array
    {
        // Bars stand on days, because minutes between them would leave them no width.
        $times = array_map (static fn (DateTimeInterface $date): int => $bars ? (int) gmmktime (0, 0, 0, (int) $date->format ('n'), (int) $date->format ('j'), (int) $date->format ('Y')) : $date->getTimestamp (), $dates);
        $width = $right - $left;
        $whole = $times === [] ? 0 : $times [count ($times) - 1] - $times [0];
        if ($times === [] || $whole === 0)
        {
            return [array_fill (0, count ($times), ($left + $right) / 2), $width];
        }

        // The two closest dates decide how wide bars can be.
        $gaps  = array_filter (array_map (static fn (int $from, int $to): int => $to - $from, array_slice ($times, 0, -1), array_slice ($times, 1)));
        $share = min ([$whole, ...$gaps]) / $whole;
        $slot  = $bars
                 ? min ($width / 2, max (self::LEAST_SLOT, $share * $width / (1 + $share)))
                 : $share * ($width - 2 * self::INSET);
        $inset = $bars ? $slot / 2 : self::INSET;
        $scale = new LinearScale ($times [0], $times [count ($times) - 1], $left + $inset, $right - $inset);

        return [array_map (static fn (int $time): float => $scale->at ($time), $times), $slot];
    }

    /**
     * @param non-empty-list<float> $ticks
     */
    private static function leftMargin (ValueAxis $axis, array $ticks): float
    {
        $widest = max (array_map (static fn (string $text): float => TextMeasure::width ($text, self::TICK_SIZE), self::tickTexts ($axis, $ticks)));

        return $widest + 16 + ($axis->title === '' ? 0 : self::TITLE_ROOM);
    }

    /**
     * The numbers on the axis. Only the highest has the unit.
     *
     * @param non-empty-list<float> $ticks
     *
     * @return non-empty-list<string>
     */
    public static function tickTexts (ValueAxis $axis, array $ticks): array
    {
        $last     = count ($ticks) - 1;
        $decimals = Ticks::decimals ($ticks);

        return array_map (static fn (float $tick, int $index): string => $index === $last ? $axis->format ($tick, $decimals) : $axis->number ($tick, $decimals), $ticks, array_keys ($ticks));
    }

    /**
     * @return list<Shape>
     */
    private static function valueAxis (ValueAxis $axis, Frame $frame): array
    {
        $plot = $frame->plot;
        $out  = [];
        foreach (self::tickTexts ($axis, $frame->ticks) as $index => $text)
        {
            $y      = $frame->y ($frame->ticks [$index]);
            $out [] = self::gridLine (new Point ($plot->left, $y), new Point ($plot->right, $y), $frame->ticks [$index]);
            $out [] = new Text (new Point ($plot->left - 8, $y + 4), $text, self::TICK_SIZE, Palette::MUTED, Anchor::End, class: 'tick');
        }
        if ($axis->title !== '')
        {
            $title  = TextMeasure::fit ($axis->title, self::TICK_SIZE, $plot->height ());
            $text   = new Text (new Point (Frame::EDGE + 9, ($plot->top + $plot->bottom) / 2), $title, self::TICK_SIZE, Palette::MUTED, Anchor::Middle, upright: true, class: 'axis-title');
            array_push ($out, $text, ...FullText::area ($text, $axis->title));
        }

        return $out;
    }

    /**
     * The line at a tick, which is darker at 0.
     */
    public static function gridLine (Point $from, Point $to, float $tick): Line
    {
        return $tick == 0
               ? new Line ($from, $to, new Stroke (Palette::BASELINE), 'baseline')
               : new Line ($from, $to, new Stroke (Palette::GRID), 'grid');
    }

    /**
     * @return list<Shape>
     */
    private static function acrossTitle (string $title, Frame $frame, float $y): array
    {
        if ($title === '')
        {
            return [];
        }

        $short = TextMeasure::fit ($title, self::TICK_SIZE, $frame->plot->width ());
        $text  = new Text (new Point (($frame->plot->left + $frame->plot->right) / 2, $y), $short, self::TICK_SIZE, Palette::MUTED, Anchor::Middle, class: 'axis-title');

        return [$text, ...FullText::area ($text, $title)];
    }

    /**
     * @return list<Line>
     */
    private static function references (Chart $chart, Frame $frame): array
    {
        $out = [];
        foreach ($chart->references as $line)
        {
            $y      = $frame->y ($line->value);
            $out [] = new Line (new Point ($frame->plot->left, $y), new Point ($frame->plot->right, $y), new Stroke (Palette::INK, 1.5, [6, 4]), 'reference');
        }

        return $out;
    }
}
