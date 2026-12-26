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
use Phinor\Chart\Drawing\Polygon;
use Phinor\Chart\Drawing\Polyline;
use Phinor\Chart\Drawing\Rect;
use Phinor\Chart\Drawing\Shape;
use Phinor\Chart\Drawing\Stroke;
use Phinor\Chart\Drawing\Text;
use Phinor\Chart\Palette;
use Phinor\Chart\Series\Box;
use Phinor\Chart\Series\BoxSeries;
use Phinor\Chart\Size;

/**
 * A row for each category: its label, and a bar with round ends that is as long as the axis. Lines on the bar mark the five
 * values of the box, and colours fill the quarters between them. The picture is as high as its rows need.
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

    /**
     * The room for the ends of the axis, above the first bar.
     */
    private const float AXIS_ROOM = 20;

    private const float AXIS_SIZE = 11;

    /**
     * The height of a bar. Long values make it higher.
     */
    private const float BAR = 26;

    /**
     * The ends are not quite half circles, so that a value at the very end of the axis stays clear of the curve.
     */
    private const float RADIUS = 10;

    private const float ROW_GAP = 14;

    private const float VALUE_SIZE = 11;

    /**
     * The least room a value needs before its line, so that it touches no other line.
     */
    private const float VALUE_ROOM = 13;

    /**
     * The points on each quarter of a round end.
     */
    private const int CORNER_STEPS = 10;

    /**
     * @param list<string> $labels
     */
    public static function draw (Chart $chart, array $labels, Size $size): Drawing
    {
        $series = array_find ($chart->series, static fn ($one): bool => $one instanceof BoxSeries);
        $boxes  = $series instanceof BoxSeries ? $series->boxes : [];
        $names  = $series instanceof BoxSeries ? $series->names : [];
        $bold   = array_map (static fn (?Box $box): bool => $box !== null && $box->emphasis, $boxes);
        $values = array_merge (...array_map (static fn (?Box $box): array => $box?->values () ?? [], $boxes));
        $ticks  = Ticks::for ($chart->y, ...($values === [] ? [] : [min ($values), max ($values)]));

        $widest = max ([0, ...array_map (static fn (string $label, bool $strong): float => TextMeasure::width ($label, RowLabel::SIZE, $strong), $labels, $bold)]);
        $column = min ($widest, $size->width * self::LABEL_SHARE);
        $left   = self::EDGE + ($column > 0 ? $column + self::LABEL_GAP : 0);
        $right  = max ($left + 1, $size->width - self::EDGE);
        $scale  = new LinearScale ($ticks [0], $ticks [count ($ticks) - 1], $left, $right);
        $bar    = max ([self::BAR, ...array_map (static fn (float $value): float => TextMeasure::width ($chart->y->number ($value), self::VALUE_SIZE) + 8, $values)]);

        $shapes = self::axis ($chart->y, $ticks, $left, $right);
        $y      = self::TOP + self::AXIS_ROOM;
        foreach ($labels as $index => $label)
        {
            $name   = RowLabel::fit ($label, $column + 0.01, $bold [$index]);
            $height = max ($name->height, $bar);
            $top    = $y + ($height - $bar) / 2;
            array_push ($shapes, ...$name->shapes (self::EDGE, $y + ($height - $name->height) / 2));
            array_push ($shapes, ...self::bar ($chart->y, $boxes [$index], $names, $label, $scale, new PlotArea ($left, $top, $right, $top + $bar)));
            $y += $height + self::ROW_GAP;
        }
        $y -= $labels === [] ? 0 : self::ROW_GAP;

        return new Drawing (new Size ($size->width, $y + self::TOP), new PlotArea ($left, self::TOP + self::AXIS_ROOM, $right, $y), $shapes, $chart->title, $chart->tooltip);
    }

    /**
     * The lowest and highest values of the axis, with its title between them.
     *
     * @param non-empty-list<float> $ticks
     *
     * @return list<Shape>
     */
    private static function axis (ValueAxis $axis, array $ticks, float $left, float $right): array
    {
        $decimals = Ticks::decimals ($ticks);
        $low      = $axis->format ($ticks [0], $decimals);
        $high     = $axis->format ($ticks [count ($ticks) - 1], $decimals);
        $baseline = self::TOP + self::AXIS_SIZE;
        $out      = [
            new Text (new Point ($left, $baseline), $low, self::AXIS_SIZE, Palette::MUTED, class: 'tick'),
            new Text (new Point ($right, $baseline), $high, self::AXIS_SIZE, Palette::MUTED, Anchor::End, class: 'tick'),
        ];
        if ($axis->title !== '')
        {
            // The title is in the middle, so the wider end decides its room.
            $ends  = max (TextMeasure::width ($low, self::AXIS_SIZE), TextMeasure::width ($high, self::AXIS_SIZE)) + self::LABEL_GAP;
            $short = TextMeasure::fit ($axis->title, self::AXIS_SIZE, $right - $left - 2 * $ends);
            $text  = new Text (new Point (($left + $right) / 2, $baseline), $short, self::AXIS_SIZE, Palette::MUTED, Anchor::Middle, class: 'axis-title');
            array_push ($out, $text, ...FullText::area ($text, $axis->title));
        }

        return $out;
    }

    /**
     * @param list<string> $names
     *
     * @return list<Shape>
     */
    private static function bar (ValueAxis $axis, ?Box $box, array $names, string $label, LinearScale $scale, PlotArea $place): array
    {
        $edge    = self::slice ($place, $place->left, $place->right);
        $outline = new Polyline ([...$edge, $edge [0]], new Stroke (Palette::SERIES [0]), 'box-outline');
        if ($box === null)
        {
            return [$outline];
        }

        $values = $box->values ();
        $x      = array_map ($scale->at (...), $values);
        $middle = ($place->top + $place->bottom) / 2;
        $quarters = $lines = $texts = $rows = [];
        foreach ($values as $index => $value)
        {
            $before = $index === 0 ? $place->left : $x [$index - 1];
            if ($index > 0 && $x [$index] > $before)
            {
                $quarters [] = new Polygon (self::slice ($place, $before, $x [$index]), Palette::BANDS [$index - 1], 'box-quarter');
            }

            // At the very end of the bar, the outline is the line.
            if ($x [$index] > $place->left && $x [$index] < $place->right)
            {
                $half     = self::halfHeight ($place, $x [$index]);
                $lines [] = new Line (new Point ($x [$index], $middle - $half), new Point ($x [$index], $middle + $half), new Stroke (Palette::SERIES [0], 2), 'box-line');
            }
            if ($x [$index] - $before >= self::VALUE_ROOM)
            {
                $texts [] = new Text (new Point ($x [$index] - 3, $middle), $axis->number ($value), self::VALUE_SIZE, Palette::INK, Anchor::Middle, upright: true, class: 'box-value');
            }
            array_unshift ($rows, new HoverRow ($names [$index], $axis->format ($value), '', new Point ($x [2], $middle)));
        }

        return [
            ...$quarters,
            ...$lines,
            $outline,
            ...$texts,
            new Rect ($place->left, $place->top, $place->width (), $place->height (), null, class: 'hit', hover: new Hover ($label, $rows)),
        ];
    }

    /**
     * The part of the bar between two places, clockwise from its top left. It follows the round ends.
     *
     * @return non-empty-list<Point>
     */
    private static function slice (PlotArea $place, float $from, float $to): array
    {
        $radius = self::radius ($place);
        $curve  = [];
        foreach (range (0, self::CORNER_STEPS) as $step)
        {
            $in = $radius * (1 - cos (M_PI_2 * $step / self::CORNER_STEPS));
            array_push ($curve, $place->left + $in, $place->right - $in);
        }
        $curve = array_values (array_filter ($curve, static fn (float $x): bool => $x > $from && $x < $to));
        sort ($curve);
        $across = [$from, ...$curve, $to];

        $middle = ($place->top + $place->bottom) / 2;

        return [
            ...array_map (static fn (float $x): Point => new Point ($x, $middle - self::halfHeight ($place, $x)), $across),
            ...array_map (static fn (float $x): Point => new Point ($x, $middle + self::halfHeight ($place, $x)), array_reverse ($across)),
        ];
    }

    /**
     * Half the height of the bar at a place, which is less inside a round end.
     */
    private static function halfHeight (PlotArea $place, float $x): float
    {
        $radius = self::radius ($place);
        $into   = max (0.0, $radius - min ($x - $place->left, $place->right - $x));

        return $place->height () / 2 - $radius + sqrt (max (0.0, $radius ** 2 - $into ** 2));
    }

    private static function radius (PlotArea $place): float
    {
        return min (self::RADIUS, $place->height () / 2, $place->width () / 2);
    }
}
