<?php

declare(strict_types=1);

namespace Phinor\Chart\Layout;

/**
 * Turns values into positions.
 *
 * @internal
 */
final readonly class LinearScale
{
    public function __construct (private float $domainMin, private float $domainMax, private float $rangeMin, private float $rangeMax) {}

    public function at (float $value): float
    {
        $domain = $this->domainMax - $this->domainMin;
        if ($domain === 0.0)
        {
            return ($this->rangeMin + $this->rangeMax) / 2;
        }

        return $this->rangeMin + ($value - $this->domainMin) / $domain * ($this->rangeMax - $this->rangeMin);
    }
}
