<?php

declare(strict_types=1);

namespace Phinor\Chart\Drawing;

/**
 * A rectangle. Without a fill it cannot be seen, but it can still be pointed at. The radius of a side rounds the two
 * corners at that side.
 */
final readonly class Rect extends Shape
{
    public function __construct (
        public float   $x,
        public float   $y,
        public float   $width,
        public float   $height,
        public ?string $fill,
        public float   $radiusTop = 0,
        public float   $radiusBottom = 0,
        string         $class = '',
        ?Hover         $hover = null,
        public float   $radiusLeft = 0,
        public float   $radiusRight = 0,
    )
    {
        parent::__construct ($class, $hover);
    }
}
