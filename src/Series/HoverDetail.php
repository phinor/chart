<?php

declare(strict_types=1);

namespace Phinor\Chart\Series;

/**
 * One line of a bar's tooltip.
 */
final readonly class HoverDetail
{
    public function __construct (public string $name, public string $value) {}
}
