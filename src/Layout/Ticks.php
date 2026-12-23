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
     * The most ticks a chart gets when a value lies beyond the ticks its axis was given.
     */
    private const int MOST = 12;

    /**
     * Ticks that cover the limits of the axis and all of the data.
     *
     * @param float|null $low  The lowest value, or null when there is no data.
     * @param float|null $high The highest value.
     *
     * @return non-empty-list<float>
     */
    public static function for (ValueAxis $axis, ?float $low = null, ?float $high = null): array
    {
        if ($axis->ticks !== null)
        {
            $from  = (float) $axis->ticks [0];
            $to    = (float) $axis->ticks [count ($axis->ticks) - 1];
            $step  = (float) $axis->ticks [1] - $from;
            $low   = min ($from, $low ?? $from);
            $high  = max ($to, $high ?? $to);
            if (($high - $low) / $step <= max (self::MOST, count ($axis->ticks)))
            {
                return self::between ($from, $to, $step, $low, $high);
            }

            $step = self::step ($high - $low, $axis->whole);
            $from = floor (round ($low / $step, 6)) * $step;

            return self::between ($from, $high, $step, $low, $high);
        }

        $low  = min ($axis->min ?? min (0.0, $axis->max ?? 0.0), $low ?? INF);
        $high = max ($axis->max ?? max (0.0, $low), $high ?? -INF);
        if ($low >= $high)
        {
            return [$low, $low + 1.0];
        }

        $step = self::step ($high - $low, $axis->whole);

        return self::between ($axis->min ?? floor (round ($low / $step, 6)) * $step, $high, $step, $low, $high);
    }

    /**
     * The decimals that tell neighbouring ticks apart.
     *
     * @param non-empty-list<float> $ticks
     */
    public static function decimals (array $ticks): int
    {
        return max (2, (int) ceil (round (-log10 (($ticks [1] ?? $ticks [0] + 1) - $ticks [0]), 6)));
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
