<?php

declare(strict_types=1);

namespace Phinor\Chart\Drawing;

/**
 * The part of the picture the data is drawn in.
 */
final readonly class PlotArea
{
    public function __construct (public float $left, public float $top, public float $right, public float $bottom) {}

    public function width (): float
    {
        return $this->right - $this->left;
    }

    public function height (): float
    {
        return $this->bottom - $this->top;
    }
}
