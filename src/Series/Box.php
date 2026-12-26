<?php

declare(strict_types=1);

namespace Phinor\Chart\Series;

use InvalidArgumentException;
use Phinor\Chart\Check;

/**
 * The five numbers that sum up a set of values. There is more than one way to work out quartiles, so the caller does it.
 */
final readonly class Box
{
    /**
     * @param bool $emphasis Whether the label is bold, for a row such as the total.
     */
    public function __construct (
        public float $lowest,
        public float $lowerQuartile,
        public float $median,
        public float $upperQuartile,
        public float $highest,
        public bool  $emphasis = false,
    )
    {
        $values = $this->values ();
        Check::finite ($values);
        $sorted = $values;
        sort ($sorted);
        if ($sorted !== $values)
        {
            throw new InvalidArgumentException ('The five values of a box must run from the lowest to the highest.');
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
