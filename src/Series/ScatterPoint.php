<?php

declare(strict_types=1);

namespace Phinor\Chart\Series;

use Phinor\Chart\Check;

final readonly class ScatterPoint
{
    public function __construct (public float $x, public float $y, public string $label = '')
    {
        Check::finite ([$x, $y]);
    }
}
