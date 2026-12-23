<?php

declare(strict_types=1);

namespace Phinor\Chart\Series;

enum LineStyle
{
    case Solid;
    case Dashed;

    /**
     * No line is drawn, but the series is named and is in the tooltip.
     */
    case Hidden;
}
