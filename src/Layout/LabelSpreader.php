<?php

declare(strict_types=1);

namespace Phinor\Chart\Layout;

/**
 * Moves labels apart along one direction.
 *
 * @internal
 */
final class LabelSpreader
{
    /**
     * Each label stays as near its own position as its neighbours allow. Too many labels share the space evenly.
     *
     * @template K of array-key
     *
     * @param array<K, float> $positions
     *
     * @return array<K, float>
     */
    public static function spread (array $positions, float $gap, float $min, float $max): array
    {
        $count = count ($positions);
        if ($count > 1)
        {
            $gap = min ($gap, ($max - $min) / ($count - 1));
        }

        $order = $positions;
        asort ($order);

        $least = $min;
        foreach ($order as $key => $position)
        {
            $positions [$key] = max ($position, $least);
            $least            = $positions [$key] + $gap;
        }

        $most = $max;
        foreach (array_reverse (array_keys ($order)) as $key)
        {
            $positions [$key] = min ($positions [$key], $most);
            $most             = $positions [$key] - $gap;
        }

        return $positions;
    }
}
