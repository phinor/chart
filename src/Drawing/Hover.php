<?php

declare(strict_types=1);

namespace Phinor\Chart\Drawing;

final readonly class Hover
{
    /**
     * @param list<HoverRow> $rows
     * @param float|null     $guide Where the vertical guide line goes. Without it, the tooltip shows every row and marks none.
     */
    public function __construct (public string $heading, public array $rows, public ?float $guide = null) {}

    /**
     * The tooltip as plain text, for a browser that runs no script.
     */
    public function text (): string
    {
        return implode ("\n", array_filter (
            [$this->heading, ...array_map (static fn (HoverRow $row): string => $row->name === '' ? $row->value : "$row->name: $row->value", $this->rows)],
            static fn (string $line): bool => $line !== '',
        ));
    }
}
