<?php

declare(strict_types=1);

namespace Phinor\Chart\Drawing;

final readonly class Line extends Shape
{
    public function __construct (public Point $from, public Point $to, public Stroke $stroke, string $class = '', ?Hover $hover = null)
    {
        parent::__construct ($class, $hover);
    }
}
