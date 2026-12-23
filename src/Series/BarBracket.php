<?php

declare(strict_types=1);

namespace Phinor\Chart\Series;

/**
 * Bars that belong together, joined by a bracket under the plot. A bracket without a label is not drawn.
 */
final readonly class BarBracket
{
    /**
     * @param list<VariableBar> $bars
     */
    public function __construct (public string $label, public array $bars, public string $detail = '', public bool $warning = false) {}
}
