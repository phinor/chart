<?php

declare(strict_types=1);

namespace Phinor\Chart\Series;

use InvalidArgumentException;

final readonly class VariableBarSeries implements Series
{
    /**
     * @param list<BarBracket> $brackets
     */
    public function __construct (public array $brackets)
    {
        if (array_sum (array_map (static fn (VariableBar $bar): float => $bar->share, $this->bars ())) > 1.001)
        {
            throw new InvalidArgumentException ('The shares of the bars add up to more than 1.');
        }
    }

    /**
     * @return list<VariableBar>
     */
    public function bars (): array
    {
        return array_merge (...array_map (static fn (BarBracket $bracket): array => $bracket->bars, $this->brackets));
    }

    public function isEmpty (): bool
    {
        return array_filter ($this->bars (), static fn (VariableBar $bar): bool => $bar->share > 0) === [];
    }
}
