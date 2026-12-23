<?php

declare(strict_types=1);

namespace Phinor\Chart\Series;

use Phinor\Chart\Check;

final readonly class LineSeries implements NamedSeries
{
    use HasValues;

    /**
     * @param list<float|int|null> $values   A null is a gap in the line.
     * @param bool                 $emphasis Draws the line heavier and its name in bold.
     */
    public function __construct (
        public string    $name,
        public array     $values,
        public ?string   $colour = null,
        public LineStyle $style = LineStyle::Solid,
        public bool      $markers = true,
        public bool      $emphasis = false,
    )
    {
        Check::list ($values);
        Check::finite ($values);
        Check::colour ($colour);
    }

    public function reorder (array $order): static
    {
        return new self ($this->name, array_map (fn (int $from): float|int|null => $this->values [$from], $order), $this->colour, $this->style, $this->markers, $this->emphasis);
    }
}
