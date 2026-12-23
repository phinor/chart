<?php

declare(strict_types=1);

namespace Phinor\Chart;

/**
 * A dashed line across the plot at one value, with its label at the right.
 */
final readonly class ReferenceLine
{
    public function __construct (public float $value, public string $label)
    {
        Check::finite ([$value]);
    }
}
