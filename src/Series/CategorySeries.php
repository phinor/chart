<?php

declare(strict_types=1);

namespace Phinor\Chart\Series;

/**
 * A series with one value, or a gap, for each category.
 */
interface CategorySeries extends Series
{
    public function length (): int;

    /**
     * The same series with its categories in another order.
     *
     * @param list<int> $order For each new place, the old place of its value.
     */
    public function reorder (array $order): static;
}
