<?php

declare(strict_types=1);

namespace Phinor\Chart;

/**
 * Where the names of the series are written.
 */
enum SeriesLabels
{
    case AtLineEnds;
    case Key;
    case None;
}
