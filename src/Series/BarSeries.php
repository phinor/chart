<?php

declare(strict_types=1);

namespace Phinor\Chart\Series;

use InvalidArgumentException;
use Phinor\Chart\Check;

final readonly class BarSeries implements NamedSeries
{
    use HasValues;

    /**
     * @param list<float|int|null> $values
     * @param list<string>         $colours One for each bar, in place of the series colour.
     */
    public function __construct (
        public string  $name,
        public array   $values,
        public ?string $colour = null,
        public bool    $stacked = false,
        public array   $colours = [],
    )
    {
        Check::list ($values);
        Check::list ($colours);
        Check::finite ($values);
        array_map (Check::colour (...), [$colour, ...$colours]);
        if ($colours !== [] && count ($colours) !== count ($values))
        {
            throw new InvalidArgumentException ('Bar colours need one colour for each bar.');
        }
    }

    public function reorder (array $order): static
    {
        return new self (
            $this->name,
            array_map (fn (int $from): float|int|null => $this->values [$from], $order),
            $this->colour,
            $this->stacked,
            $this->colours === [] ? [] : array_map (fn (int $from): string => $this->colours [$from], $order),
        );
    }
}
