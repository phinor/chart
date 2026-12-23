<?php

declare(strict_types=1);

namespace Phinor\Chart\Drawing;

use Phinor\Chart\Size;
use Phinor\Chart\Tooltip;

/**
 * A finished picture: shapes in the order they are painted.
 */
final readonly class Drawing
{
    /**
     * @param list<Shape> $shapes
     */
    public function __construct (public Size $size, public PlotArea $plot, public array $shapes, public string $title, public Tooltip $tooltip) {}
}
