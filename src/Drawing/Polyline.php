<?php

declare(strict_types=1);

namespace Phinor\Chart\Drawing;

final readonly class Polyline extends Shape
{
    /**
     * @param list<Point> $points
     */
    public function __construct (public array $points, public Stroke $stroke, string $class = '', ?Hover $hover = null)
    {
        parent::__construct ($class, $hover);
    }
}
