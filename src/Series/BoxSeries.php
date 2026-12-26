<?php

declare(strict_types=1);

namespace Phinor\Chart\Series;

use InvalidArgumentException;
use Phinor\Chart\Check;

/**
 * A stylised box-and-whisker plot. Each category has a horizontal bar from its lowest value to its highest, in which four
 * colours mark the quarters of its values.
 */
final readonly class BoxSeries implements CategorySeries
{
    /**
     * @param list<Box|null> $boxes    Null is a gap.
     * @param list<string>   $names    What the tooltip calls the five values, lowest first.
     * @param string         $mean     What the key and the tooltip call the mean.
     * @param string         $outliers What the key and the tooltip call the outliers.
     */
    public function __construct (
        public array  $boxes,
        public array  $names = ['Lowest', 'Lower quartile', 'Median', 'Upper quartile', 'Highest'],
        public string $mean = 'Mean',
        public string $outliers = 'Outliers',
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
        return new self (array_map (fn (int $from): ?Box => $this->boxes [$from], $order), $this->names, $this->mean, $this->outliers);
    }

    public function hasMean (): bool
    {
        return array_any ($this->boxes, static fn (?Box $box): bool => $box?->mean !== null);
    }

    public function hasOutliersBelow (): bool
    {
        return array_any ($this->boxes, static fn (?Box $box): bool => $box !== null && $box->below !== []);
    }

    public function hasOutliersAbove (): bool
    {
        return array_any ($this->boxes, static fn (?Box $box): bool => $box !== null && $box->above !== []);
    }

    /**
     * Whether something in the chart needs a key.
     */
    public function hasKey (): bool
    {
        return $this->hasMean () || $this->hasOutliersBelow () || $this->hasOutliersAbove ();
    }
}
