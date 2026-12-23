<?php

declare(strict_types=1);

namespace Phinor\Chart\Series;

use InvalidArgumentException;
use Phinor\Chart\Check;

/**
 * A filled band between two limits. It is background, so neither the key nor the tooltip names it.
 */
final readonly class BandSeries implements CategorySeries
{
    /**
     * @param list<float|int|null> $lower
     * @param list<float|int|null> $upper
     */
    public function __construct (public array $lower, public array $upper, public string $colour)
    {
        Check::list ($lower);
        Check::list ($upper);
        Check::finite ([...$lower, ...$upper]);
        Check::colour ($colour);
        if (count ($lower) !== count ($upper))
        {
            throw new InvalidArgumentException ('A band needs as many lower limits as upper limits.');
        }
    }

    public function length (): int
    {
        return count ($this->lower);
    }

    public function isEmpty (): bool
    {
        foreach ($this->lower as $index => $value)
        {
            if ($value !== null && $this->upper [$index] !== null)
            {
                return false;
            }
        }

        return true;
    }

    public function reorder (array $order): static
    {
        return new self (
            array_map (fn (int $from): float|int|null => $this->lower [$from], $order),
            array_map (fn (int $from): float|int|null => $this->upper [$from], $order),
            $this->colour,
        );
    }
}
