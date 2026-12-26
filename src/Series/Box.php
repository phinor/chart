<?php

declare(strict_types=1);

namespace Phinor\Chart\Series;

use InvalidArgumentException;
use Phinor\Chart\Check;

/**
 * The five numbers that sum up a set of values. A mean and outliers may go with them. There is more than one way to work out
 * quartiles and outliers, so the caller does it.
 */
final readonly class Box
{
    /**
     * The values below the lowest, in order.
     *
     * @var list<float>
     */
    public array $below;

    /**
     * The values above the highest, in order.
     *
     * @var list<float>
     */
    public array $above;

    /**
     * @param float|null       $mean     Null draws no mean.
     * @param array<float|int> $outliers Those from the lowest value to the highest are ignored.
     * @param bool             $emphasis Whether the label is bold, for a row such as the total.
     */
    public function __construct (
        public float  $lowest,
        public float  $lowerQuartile,
        public float  $median,
        public float  $upperQuartile,
        public float  $highest,
        public ?float $mean = null,
        array         $outliers = [],
        public bool   $emphasis = false,
    )
    {
        $values = $this->values ();
        Check::finite ([...$values, $mean, ...array_values ($outliers)]);
        $sorted = $values;
        sort ($sorted);
        if ($sorted !== $values)
        {
            throw new InvalidArgumentException ('The five values of a box must run from the lowest to the highest.');
        }

        $outliers = array_map (floatval (...), array_values ($outliers));
        sort ($outliers);
        $this->below = array_values (array_filter ($outliers, static fn (float $value): bool => $value < $lowest));
        $this->above = array_values (array_filter ($outliers, static fn (float $value): bool => $value > $highest));

        [$least, $most] = $this->range ();
        if ($mean !== null && ($mean < $least || $mean > $most))
        {
            throw new InvalidArgumentException ('The mean of a box cannot lie outside its values and outliers.');
        }
    }

    /**
     * @return array{float, float, float, float, float} Lowest first.
     */
    public function values (): array
    {
        return [$this->lowest, $this->lowerQuartile, $this->median, $this->upperQuartile, $this->highest];
    }

    /**
     * @return array{float, float} The lowest and highest of the values and the outliers.
     */
    public function range (): array
    {
        return [min ([$this->lowest, ...$this->below]), max ([$this->highest, ...$this->above])];
    }
}
