<?php

declare(strict_types=1);

namespace Phinor\Chart\Layout;

use Phinor\Chart\Chart;
use Phinor\Chart\Drawing\Hover;
use Phinor\Chart\Drawing\HoverRow;
use Phinor\Chart\Drawing\Point;
use Phinor\Chart\Drawing\Rect;
use Phinor\Chart\Series\NamedSeries;

/**
 * Invisible areas, one for each category, that carry the tooltips.
 *
 * @internal
 */
final class HoverAreas
{
    /**
     * @param list<string>  $labels
     * @param list<Plotted> $plotted
     *
     * @return list<Rect>
     */
    public static function shapes (Chart $chart, array $labels, array $plotted, Frame $frame): array
    {
        // Categories at one place, such as two readings on one day, share an area.
        $groups = [];
        foreach ($frame->x as $index => $x)
        {
            $groups [(string) round ($x, 3)] [] = $index;
        }
        $groups = array_values ($groups);
        $places = array_map (static fn (array $group): float => $frame->x [$group [0]], $groups);

        $out = [];
        foreach ($groups as $number => $group)
        {
            $rows = self::rows ($chart, $group, $plotted, $frame);
            if ($rows === [])
            {
                continue;
            }

            $x      = $places [$number];
            $from   = $number === 0 ? $frame->plot->left : ($places [$number - 1] + $x) / 2;
            $to     = isset ($places [$number + 1]) ? ($x + $places [$number + 1]) / 2 : $frame->plot->right;
            $out [] = new Rect ($from, $frame->plot->top, $to - $from, $frame->plot->height (), null, class: 'hit', hover: new Hover ($labels [$group [0]], $rows, $x));
        }

        return $out;
    }

    /**
     * Every series with a value here, the highest value first.
     *
     * @param list<int>     $group
     * @param list<Plotted> $plotted
     *
     * @return list<HoverRow>
     */
    private static function rows (Chart $chart, array $group, array $plotted, Frame $frame): array
    {
        $rows    = [];
        $columns = BarPlotter::columns ($plotted, $frame);
        foreach ($plotted as $key => $one)
        {
            $series = $one->series;
            if (!$series instanceof NamedSeries)
            {
                continue;
            }

            foreach ($group as $index)
            {
                $value = $series->values [$index];
                if ($value !== null)
                {
                    $at      = new Point (isset ($columns [$key]) ? BarPlotter::stand ($columns [$key], $frame, $index) [0] : $frame->x [$index], $frame->y ((float) $one->top [$index]));
                    $rows [] = [$value, new HoverRow ($series->name, $chart->y->format ((float) $value), BarPlotter::colour ($one, $index), $at)];
                }
            }
        }
        usort ($rows, static fn (array $a, array $b): int => $b [0] <=> $a [0]);

        return array_column ($rows, 1);
    }
}
