<?php

declare(strict_types=1);

namespace Phinor\Chart;

use InvalidArgumentException;

final readonly class Size
{
    public function __construct (public float $width, public float $height)
    {
        if (!is_finite ($width) || !is_finite ($height) || $width <= 0 || $height <= 0)
        {
            throw new InvalidArgumentException ('A size needs a width and a height above 0.');
        }
    }
}
