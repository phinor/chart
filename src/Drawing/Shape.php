<?php

declare(strict_types=1);

namespace Phinor\Chart\Drawing;

/**
 * One mark. Its class is the part of the CSS class name after "chart__".
 */
abstract readonly class Shape
{
    public function __construct (public string $class = '', public ?Hover $hover = null) {}
}
