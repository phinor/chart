<?php

declare(strict_types=1);

namespace Phinor\Chart\Axis;

use Phinor\Chart\Check;

final readonly class CategoryAxis
{
    /**
     * @param list<string> $labels
     */
    public function __construct (public array $labels, public string $title = '')
    {
        Check::list ($labels);
    }
}
