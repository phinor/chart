<?php

declare(strict_types=1);

namespace Phinor\Chart\Series;

use InvalidArgumentException;
use Phinor\Chart\Check;

/**
 * The five numbers that sum up a set of values, and their mean if it should show. There is more than one way to work out quartiles, so the caller does it.
 */
final readonly class Box
{
    /**
     * @param float|null $mean     Null draws no mean.
     * @param bool       $emphasis Whether the label is bold, for a row such as the total.
     */
    public function __construct (
        public float  $lowest,
        public float  $lowerQuartile,
        public float  $median,
        public float  $upperQuartile,
        public float  $highest,
        public ?float $mean = null,
        public bool   $emphasis = false,
    )
    {
        $values = $this->values ();
        Check::finite ([...$values, $mean]);
        $sorted = $values;
        sort ($sorted);
        if ($sorted !== $values)
        {
            throw new InvalidArgumentException ('The five values of a box must run from the lowest to the highest.');
        }
        if ($mean !== null && ($mean < $lowest || $mean > $highest))
        {
            throw new InvalidArgumentException ('The mean of a box cannot lie outside its lowest and highest values.');
        }
    }

    /**
     * @return array{float, float, float, float, float} Lowest first.
     */
    public function values (): array
    {
        return [$this->lowest, $this->lowerQuartile, $this->median, $this->upperQuartile, $this->highest];
    }
}
