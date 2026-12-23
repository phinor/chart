<?php

declare(strict_types=1);

namespace Phinor\Chart\Drawing;

/**
 * One line of a tooltip, and where its mark is, so that the nearest to the pointer can be found.
 */
final readonly class HoverRow
{
    public function __construct (public string $name, public string $value, public string $colour, public Point $at) {}
}
