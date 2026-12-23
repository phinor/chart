<?php

declare(strict_types=1);

namespace Phinor\Chart\Axis;

use Closure;
use DateTimeInterface;

/**
 * Categories placed by real time.
 */
final readonly class DateAxis
{
    /**
     * @param list<DateTimeInterface>                    $dates In any order; the chart sorts them.
     * @param (Closure (DateTimeInterface): string)|null $label Writes a date for the reader. The default is 2026-12-23.
     */
    public function __construct (public array $dates, public ?Closure $label = null, public string $title = '') {}

    public function label (DateTimeInterface $date): string
    {
        return $this->label === null
               ? $date->format ('Y-m-d')
               : ($this->label) ($date);
    }
}
