<?php

declare(strict_types=1);

namespace Phinor\Chart;

use InvalidArgumentException;

/**
 * @internal
 */
final class Check
{
    /**
     * @param array<float|int|null> $values
     */
    public static function finite (array $values): void
    {
        foreach ($values as $value)
        {
            if ($value !== null && !is_finite ($value))
            {
                throw new InvalidArgumentException ('A chart value must be a finite number.');
            }
        }
    }

    /**
     * Values are matched with categories by their place, so a missing key would move or lose one.
     *
     * @param array<mixed> $values
     */
    public static function list (array $values): void
    {
        if (!array_is_list ($values))
        {
            throw new InvalidArgumentException ('Chart values and labels need the keys 0, 1, 2 and so on. Use array_values ().');
        }
    }

    public static function colour (?string $colour): void
    {
        if ($colour !== null && preg_match ('/^#[0-9a-f]{6}$/iD', $colour) !== 1)
        {
            throw new InvalidArgumentException ("\"$colour\" is not a colour in the form #rrggbb.");
        }
    }
}
