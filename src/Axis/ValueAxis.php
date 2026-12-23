<?php

declare(strict_types=1);

namespace Phinor\Chart\Axis;

use InvalidArgumentException;
use Phinor\Chart\Check;

/**
 * An axis of numbers. A missing limit is chosen from the data. A given limit is kept unless the data passes it.
 */
final readonly class ValueAxis
{
    /**
     * @param list<float|int>|null $ticks Evenly spaced, lowest first.
     * @param bool                 $whole Whether the values count things, so that ticks are whole numbers.
     */
    public function __construct (
        public ?float $min = null,
        public ?float $max = null,
        public string $title = '',
        public string $unit = '',
        public ?array $ticks = null,
        public bool   $whole = false,
    )
    {
        Check::finite ([$min, $max, ...($ticks ?? [])]);
        if ($min !== null && $max !== null && $min >= $max)
        {
            throw new InvalidArgumentException ('The lowest value of an axis must be below its highest.');
        }
        if ($ticks !== null)
        {
            $sorted = array_unique ($ticks);
            sort ($sorted);
            if (count ($ticks) < 2 || $sorted !== $ticks)
            {
                throw new InvalidArgumentException ('Ticks need at least two values, lowest first.');
            }
        }
    }

    public static function percentage (string $title = ''): self
    {
        return new self (0, 100, $title, '%', [0, 20, 40, 60, 80, 100]);
    }

    public function format (float $value): string
    {
        return $this->number ($value) . $this->unit;
    }

    /**
     * The value without its unit.
     */
    public function number (float $value): string
    {
        $text = rtrim (rtrim (number_format ($value, 2, '.', ''), '0'), '.');

        return $text === '-0'
               ? '0'
               : $text;
    }
}
