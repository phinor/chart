<?php

declare(strict_types=1);

namespace Phinor\Chart\Layout;

use Phinor\Chart\Axis\ValueAxis;

/**
 * Round values for an axis. The first and last tick are the ends of the scale.
 *
 * @internal
 */
final class Ticks
{
    private const int INTERVALS = 5;

    /**
     * @return non-empty-list<float>
     */
    public static function for (ValueAxis $axis, float $low, float $high): array
    {
        if ($axis->ticks !== null)
        {
            $from = (float) $axis->ticks [0];
            $step = (float) $axis->ticks [1] - $from;
            $to   = (float) $axis->ticks [count ($axis->ticks) - 1];
        }
        else
        {
            $low  = $axis->min ?? min (0.0, $low);
            $high = max ($axis->max ?? max (0.0, $high), $low);
            if ($low === $high)
            {
                return [$low, $low + 1.0];
            }

            $step = self::step ($high - $low, $axis->whole);
            $from = $axis->min ?? floor (round ($low / $step, 6)) * $step;
            $to   = $high;
        }

        return self::between ($from, $to, $step, $low, $high);
    }

    /**
     * @return non-empty-list<float>
     */
    private static function between (float $from, float $to, float $step, float $low, float $high): array
    {
        $first = min (0, (int) floor (round (($low - $from) / $step, 6)));
        $last  = max (1, (int) ceil (round ((max ($to, $high) - $from) / $step, 6)));

        return array_map (static fn (int $index): float => round ($from + $index * $step, 10) + 0.0, range ($first, $last));
    }

    private static function step (float $range, bool $whole): float
    {
        $rough = $range / self::INTERVALS;
        $power = 10 ** floor (log10 ($rough));
        $step  = 10 * $power;
        foreach ([1, 2, 5] as $factor)
        {
            if ($factor * $power >= $rough * 0.999999)
            {
                $step = $factor * $power;
                break;
            }
        }

        return $whole
               ? max (1.0, $step)
               : (float) $step;
    }
}
