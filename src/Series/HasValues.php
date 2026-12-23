<?php

declare(strict_types=1);

namespace Phinor\Chart\Series;

/**
 * @internal
 */
trait HasValues
{
    public function length (): int
    {
        return count ($this->values);
    }

    public function isEmpty (): bool
    {
        return array_filter ($this->values, static fn (float|int|null $value): bool => $value !== null) === [];
    }
}
