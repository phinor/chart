<?php

declare(strict_types=1);

namespace Phinor\Chart\Drawing;

/**
 * A circle. Without a fill it cannot be seen, but it can still be pointed at.
 */
final readonly class Circle extends Shape
{
    public function __construct (
        public Point   $centre,
        public float   $radius,
        public ?string $fill,
        public ?Stroke $ring = null,
        string         $class = '',
        ?Hover         $hover = null,
    )
    {
        parent::__construct ($class, $hover);
    }
}
