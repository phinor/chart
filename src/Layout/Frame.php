<?php

declare(strict_types=1);

namespace Phinor\Chart\Layout;

use Phinor\Chart\Drawing\PlotArea;

/**
 * Where things go: the plot, the vertical scale and the middle of each category.
 *
 * @internal
 */
final readonly class Frame
{
    /**
     * The least distance between any label and the edge of the picture.
     */
    public const float EDGE = 8;

    /**
     * @param non-empty-list<float> $ticks
     * @param list<float>           $x    The middle of each category.
     * @param float                 $slot The width each category has.
     */
    public function __construct (public PlotArea $plot, public array $ticks, public array $x, public float $slot) {}

    public function y (float $value): float
    {
        return new LinearScale ($this->ticks [0], $this->ticks [count ($this->ticks) - 1], $this->plot->bottom, $this->plot->top)->at ($value);
    }

    /**
     * Where bars and areas stand: at 0, or at the edge of the plot nearest to 0.
     */
    public function base (): float
    {
        return $this->y (max ($this->ticks [0], min ($this->ticks [count ($this->ticks) - 1], 0.0)));
    }
}
