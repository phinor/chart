<?php

declare(strict_types=1);

namespace Phinor\Chart\Series;

use Phinor\Chart\Check;

final readonly class AreaSeries implements NamedSeries
{
    use HasValues;

    /**
     * @param list<float|int|null> $values
     */
    public function __construct (public string $name, public array $values, public ?string $colour = null, public bool $stacked = false)
    {
        Check::list ($values);
        Check::finite ($values);
        Check::colour ($colour);
    }

    public function reorder (array $order): static
    {
        return new self ($this->name, array_map (fn (int $from): float|int|null => $this->values [$from], $order), $this->colour, $this->stacked);
    }
}
