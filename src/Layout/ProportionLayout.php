<?php

declare(strict_types=1);

namespace Phinor\Chart\Layout;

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
use Phinor\Chart\Series\ProportionSeries;
use Phinor\Chart\SeriesLabels;
use Phinor\Chart\Size;
use Phinor\Chart\Tooltip;

/**
 * Full-width bars divided into shares, each under its label. The picture is as high as its rows need.
 *
 * @internal
 */
final class ProportionLayout
{
    private const float TOP = 8;

    private const float EDGE = 8;

    private const float BAR = 26;

    private const float GAP = 2;

    private const float RADIUS = 4;

    private const float ROW_GAP = 14;

    private const float LABEL_GAP = 4;

    private const float TEXT = 12;

    private const float KEY_ROW = 20;

    private const float KEY_TEXT = 16;

    private const float KEY_GAP = 18;

    /**
     * @param list<string> $labels
     */
    public static function draw (Chart $chart, array $labels, Size $size): Drawing
    {
        $series = array_find ($chart->series, static fn ($one): bool => $one instanceof ProportionSeries);
        $left   = self::EDGE;
        $right  = max ($left + 1, $size->width - self::EDGE);
        $shapes = [];
        $y      = self::TOP;
        if ($series instanceof ProportionSeries)
        {
            $colours = Palette::steps (count ($series->parts));
            if ($chart->labels !== SeriesLabels::None)
            {
                [$shapes, $y] = self::key ($series->parts, $colours, $left, $right, $y);
            }
            foreach ($labels as $index => $label)
            {
                $name = RowLabel::fit ($label, $right - $left);
                array_push ($shapes, ...$name->shapes ($left, $y));
                $y += $name->height + ($name->height > 0 ? self::LABEL_GAP : 0);
                array_push ($shapes, ...self::bar ($chart, $series, $colours, $index, $label, new PlotArea ($left, $y, $right, $y + self::BAR)));
                $y += self::BAR + self::ROW_GAP;
            }
            $y -= $labels === [] ? 0 : self::ROW_GAP;
        }

        return new Drawing (new Size ($size->width, $y + self::TOP), new PlotArea ($left, self::TOP, $right, $y), $shapes, $chart->title, $chart->tooltip);
    }

    /**
     * @param list<string> $parts
     * @param list<string> $colours
     *
     * @return array{list<Shape>, float} The key and where the first row starts.
     */
    private static function key (array $parts, array $colours, float $left, float $right, float $y): array
    {
        $out = [];
        $x   = $left;
        foreach ($parts as $index => $part)
        {
            $short = TextMeasure::fit ($part, self::TEXT, $right - $left - self::KEY_TEXT);
            $width = self::KEY_TEXT + TextMeasure::width ($short, self::TEXT);
            if ($x > $left && $x + $width > $right)
            {
                $x  = $left;
                $y += self::KEY_ROW;
            }
            $text = new Text (new Point ($x + self::KEY_TEXT, $y + 10), $short, self::TEXT, Palette::INK, class: 'key');
            array_push ($out, new Rect ($x, $y, 11, 11, $colours [$index], class: 'key-mark'), $text, ...FullText::area ($text, $part));
            $x += $width + self::KEY_GAP;
        }

        return [$out, $y + self::KEY_ROW + 6];
    }

    /**
     * @param list<string> $colours
     *
     * @return list<Shape>
     */
    private static function bar (Chart $chart, ProportionSeries $series, array $colours, int $index, string $label, PlotArea $place): array
    {
        $values = $series->values [$index];
        $total  = array_sum ($values);
        $middle = ($place->top + $place->bottom) / 2;
        if ($total <= 0)
        {
            return [new Rect ($place->left, $place->top, $place->width (), self::BAR, Palette::GRID, self::RADIUS, self::RADIUS, 'bar-empty', new Hover ($label, []))];
        }

        $whole = $chart->tooltip === Tooltip::WholeCategory;
        $shown = array_keys (array_filter ($values, static fn (float|int $value): bool => $value > 0));
        $rows  = [];
        $out   = [];
        $x     = $place->left;
        foreach ($values as $part => $value)
        {
            $width   = $value / $total * $place->width ();
            $percent = self::percent ($value / $total);
            $row     = new HoverRow ($series->parts [$part], "$percent (" . $chart->y->number ((float) $value) . ')', $colours [$part], new Point ($x + $width / 2, $middle));
            $rows [] = $row;
            if ($value <= 0)
            {
                continue;
            }

            // The surface shows between two parts.
            $gap    = $part === $shown [count ($shown) - 1] ? 0.0 : min (self::GAP, $width / 4);
            $radius = min (self::RADIUS, $width / 2);
            $out [] = new Rect (
                $x,
                $place->top,
                $width - $gap,
                self::BAR,
                $colours [$part],
                class: 'bar',
                hover: $whole ? null : new Hover ($label, [$row]),
                radiusLeft: $part === $shown [0] ? $radius : 0.0,
                radiusRight: $part === $shown [count ($shown) - 1] ? $radius : 0.0,
            );
            if (TextMeasure::width ($percent, self::TEXT, true) + 6 <= $width - $gap)
            {
                $out [] = new Text (new Point ($x + ($width - $gap) / 2, $middle + 4), $percent, self::TEXT, Palette::on ($colours [$part]), Anchor::Middle, true, class: 'step-value');
            }
            $x += $width;
        }
        if ($whole)
        {
            $out [] = new Rect ($place->left, $place->top, $place->width (), self::BAR, null, class: 'hit', hover: new Hover ($label, $rows));
        }

        return $out;
    }

    private static function percent (float $share): string
    {
        return match (true)
        {
            $share > 0 && $share < 0.005  => '<1%',
            $share < 1 && $share >= 0.995 => '>99%',
            default                       => round (100 * $share) . '%',
        };
    }
}
