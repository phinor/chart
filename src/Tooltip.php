<?php

declare(strict_types=1);

namespace Phinor\Chart;

/**
 * What the tooltip shows: every series at the pointer's category, or only the mark nearest the pointer.
 */
enum Tooltip
{
    case WholeCategory;
    case Nearest;
}
