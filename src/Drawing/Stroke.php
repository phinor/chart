<?php

declare(strict_types=1);

namespace Phinor\Chart\Drawing;

final readonly class Stroke
{
    /**
     * @param array{float|int, float|int}|null $dash The lengths of the dash and of the gap after it.
     */
    public function __construct (public string $colour, public float $width = 1, public ?array $dash = null) {}
}
