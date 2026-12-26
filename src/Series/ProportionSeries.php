<?php

declare(strict_types=1);

namespace Phinor\Chart\Series;

use InvalidArgumentException;
use Phinor\Chart\Check;
use Phinor\Chart\Palette;

/**
 * One full-width bar for each category, divided by the share of each part. The parts are in order, such as the points of
 * a scale, and their colours run from light to dark.
 */
final readonly class ProportionSeries implements CategorySeries
{
    /**
     * @param list<string>          $parts  The names of the parts, in order.
     * @param list<list<float|int>> $values For each category, the value of each part. They need not add up to 100.
     */
    public function __construct (public array $parts, public array $values)
    {
        Check::list ($parts);
        Check::list ($values);
        if ($parts === [] || count ($parts) > count (Palette::STEPS))
        {
            throw new InvalidArgumentException ('Proportion bars need between 1 and ' . count (Palette::STEPS) . ' parts.');
        }
        foreach ($values as $row)
        {
            Check::list ($row);
            Check::finite ($row);
            if (count ($row) !== count ($parts))
            {
                throw new InvalidArgumentException ('Proportion bars need one value for each part.');
            }
            if (min ($row) < 0)
            {
                throw new InvalidArgumentException ('A part cannot be below 0.');
            }
        }
    }

    public function length (): int
    {
        return count ($this->values);
    }

    public function isEmpty (): bool
    {
        return array_all ($this->values, static fn (array $row): bool => array_sum ($row) <= 0);
    }

    public function reorder (array $order): static
    {
        return new self ($this->parts, array_map (fn (int $from): array => $this->values [$from], $order));
    }
}
