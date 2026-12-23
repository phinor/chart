<?php

declare(strict_types=1);

namespace Phinor\Chart\Series;

/**
 * A series the key and the tooltip can name.
 */
interface NamedSeries extends CategorySeries
{
    public string $name { get; }

    /**
     * @var list<float|int|null>
     */
    public array $values { get; }

    public ?string $colour { get; }
}
