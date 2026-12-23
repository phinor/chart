<?php

declare(strict_types=1);

namespace Phinor\Chart\Series;

use Phinor\Chart\Check;

final readonly class ScatterSeries implements Series
{
    /**
     * @param list<ScatterPoint> $points
     */
    public function __construct (public string $name, public array $points, public ?string $colour = null, public bool $trendLine = false)
    {
        Check::colour ($colour);
    }

    public function isEmpty (): bool
    {
        return $this->points === [];
    }
}
