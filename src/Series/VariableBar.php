<?php

declare(strict_types=1);

namespace Phinor\Chart\Series;

use InvalidArgumentException;
use Phinor\Chart\Check;

/**
 * A bar whose width is a share of the plot, from 0 to 1.
 */
final readonly class VariableBar
{
    /**
     * @param list<HoverDetail> $details The tooltip's lines. Without any, the tooltip shows the value.
     */
    public function __construct (
        public string $label,
        public float  $value,
        public float  $share,
        public string $valueText,
        public string $shareText = '',
        public array  $details = [],
        public bool   $warning = false,
    )
    {
        Check::finite ([$value, $share]);
        if ($share < 0)
        {
            throw new InvalidArgumentException ('A share cannot be below 0.');
        }
    }
}
