<?php

declare(strict_types=1);

namespace Phinor\Chart\Layout;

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
use Phinor\Chart\Series\CategorySeries;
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

    private const float COMPACT_KEY_LEFT = 8;

    /**
     * The least share of a compact picture's height the plot has. The picture grows to keep it.
     */
    private const float COMPACT_PLOT = 0.5;

    public static function draw (Chart $chart, Size $size, bool $compact = false): Drawing
    {
        return self::drawCategories ($chart, $size, $compact);
    }

    private static function drawCategories (Chart $chart, Size $size, bool $compact): Drawing
    {
        $labels  = self::categoryLabels ($chart);
        $plotted = Plotted::all ($chart);
        $names   = new SeriesNames ($chart, $plotted, $size, $compact);
        $ticks   = Ticks::for ($chart->y, ...Plotted::range ($chart, $plotted));
        $left    = self::leftMargin ($chart->y, $ticks);
        $right   = max ($left + 1, $size->width - $names->rightMargin ());
        $bars    = array_any ($chart->series, static fn ($series): bool => $series instanceof BarSeries);

        [$x, $slot] = self::positions (count ($labels), $left, $right, $bars);
        $categories = CategoryLabels::place ($labels, $x, $slot, $size->width, $size->height / 3);
        $title      = $chart->x === null ? '' : $chart->x->title;
        $below      = $categories->height + ($title === '' ? 0 : self::TITLE_ROOM) + 14;
        $keyLeft    = $compact ? self::COMPACT_KEY_LEFT : $left;
        $below     += $names->keyHeight ($keyLeft);
        if ($compact)
        {
            $size = new Size ($size->width, max ($size->height, self::TOP + $size->height * self::COMPACT_PLOT + $below));
        }
        $bottom     = max (self::TOP + 1, $size->height - $below);
        $frame      = new Frame (new PlotArea ($left, self::TOP, $right, $bottom), $ticks, $x, $slot);


        // A chart of bars alone puts the tooltips on the bars. Any other chart puts them on areas over each category.
        $areas  = $chart->tooltip === Tooltip::WholeCategory || !array_all ($plotted, static fn (Plotted $one): bool => $one->series instanceof BarSeries);

        $shapes = [
            ...AreaPlotter::shapes ($plotted, $frame),
            ...self::valueAxis ($chart->y, $frame),
            ...$categories->shapes ($bottom),
            ...self::categoryTitle ($title, $frame, $bottom + $categories->height + 17),
            ...BarPlotter::shapes ($chart, $labels, $plotted, $frame, !$areas),
            ...self::references ($chart, $frame),
            ...BarPlotter::values ($chart, $plotted, $frame),
            ...LinePlotter::shapes ($plotted, $frame),
            ...$names->besidePlot ($frame),
            ...$names->key ($keyLeft, $size->height - $names->keyHeight ($keyLeft)),
        ];
        if ($areas)
        {
            array_push ($shapes, ...HoverAreas::shapes ($chart, $labels, $plotted, $frame));
        }

        return new Drawing ($size, $frame->plot, $shapes, $chart->title, $chart->tooltip);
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
        $count = max ([0, ...array_map (static fn ($series): int => $series instanceof CategorySeries ? $series->length () : 0, $chart->series)]);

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
     * @param non-empty-list<float> $ticks
     */
    private static function leftMargin (ValueAxis $axis, array $ticks): float
    {
        $widest = max (array_map (static fn (string $text): float => TextMeasure::width ($text, self::TICK_SIZE), self::tickTexts ($axis, $ticks)));

        return $widest + 16 + ($axis->title === '' ? 0 : self::TITLE_ROOM);
    }

    /**
     * The numbers beside the axis. Only the highest has the unit.
     *
     * @param non-empty-list<float> $ticks
     *
     * @return non-empty-list<string>
     */
    private static function tickTexts (ValueAxis $axis, array $ticks): array
    {
        $last = count ($ticks) - 1;

        return array_map (static fn (float $tick, int $index): string => $index === $last ? $axis->format ($tick) : $axis->number ($tick), $ticks, array_keys ($ticks));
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
            $base   = $frame->ticks [$index] === 0.0;
            $out [] = new Line (new Point ($plot->left, $y), new Point ($plot->right, $y), new Stroke ($base ? Palette::BASELINE : Palette::GRID), $base ? 'baseline' : 'grid');
            $out [] = new Text (new Point ($plot->left - 8, $y + 4), $text, self::TICK_SIZE, Palette::MUTED, Anchor::End, class: 'tick');
        }
        if ($axis->title !== '')
        {
            $title  = TextMeasure::fit ($axis->title, self::TICK_SIZE, $plot->height ());
            $out [] = new Text (new Point (14, ($plot->top + $plot->bottom) / 2), $title, self::TICK_SIZE, Palette::MUTED, Anchor::Middle, upright: true, class: 'axis-title');
        }

        return $out;
    }

    /**
     * @return list<Text>
     */
    private static function categoryTitle (string $title, Frame $frame, float $y): array
    {
        return $title === ''
               ? []
               : [new Text (new Point (($frame->plot->left + $frame->plot->right) / 2, $y), TextMeasure::fit ($title, self::TICK_SIZE, $frame->plot->width ()), self::TICK_SIZE, Palette::MUTED, Anchor::Middle, class: 'axis-title')];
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
