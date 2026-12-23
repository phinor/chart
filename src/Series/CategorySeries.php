<?php

declare(strict_types=1);

namespace Phinor\Chart\Series;

/**
 * A series with one value, or a gap, for each category.
 */
interface CategorySeries extends Series
{
    public function length (): int;
}
