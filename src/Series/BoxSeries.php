<?php

declare(strict_types=1);

namespace Phinor\Chart\Series;

use InvalidArgumentException;
use Phinor\Chart\Check;

/**
 * A stylised box-and-whisker plot. Each category has a bar as long as the axis, on which four colours mark the quarters
 * of its values.
 */
final readonly class BoxSeries implements CategorySeries
{
    /**
     * @param list<Box|null> $boxes Null leaves the bar empty.
     * @param list<string>   $names What the tooltip calls the five values, lowest first.
     */
    public function __construct (
        public array $boxes,
        public array $names = ['Lowest', 'Lower quartile', 'Median', 'Upper quartile', 'Highest'],
    )
    {
        Check::list ($boxes);
        Check::list ($names);
        if (count ($names) !== 5)
        {
            throw new InvalidArgumentException ('A box needs five names, for the lowest value to the highest.');
        }
    }

    public function length (): int
    {
        return count ($this->boxes);
    }

    public function isEmpty (): bool
    {
        return array_all ($this->boxes, static fn (?Box $box): bool => $box === null);
    }

    public function reorder (array $order): static
    {
        return new self (array_map (fn (int $from): ?Box => $this->boxes [$from], $order), $this->names);
    }
}
