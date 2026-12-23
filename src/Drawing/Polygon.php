<?php

declare(strict_types=1);

namespace Phinor\Chart\Drawing;

final readonly class Polygon extends Shape
{
    /**
     * @param list<Point> $points
     */
    public function __construct (public array $points, public string $fill, string $class = '', ?Hover $hover = null)
    {
        parent::__construct ($class, $hover);
    }
}
