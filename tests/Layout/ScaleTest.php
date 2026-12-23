<?php

declare(strict_types=1);

use Phinor\Chart\Axis\ValueAxis;
use Phinor\Chart\Layout\LinearScale;
use Phinor\Chart\Layout\Ticks;

it ('chooses ticks', function (ValueAxis $axis, float $low, float $high, array $expected): void
{
    expect (Ticks::for ($axis, $low, $high))->toBe (array_map (floatval (...), $expected));
})->with ([
    'percentage'               => [ValueAxis::percentage (), 20, 90, [0, 20, 40, 60, 80, 100]],
    'percentage above 100'     => [ValueAxis::percentage (), 20, 104, [0, 20, 40, 60, 80, 100, 120]],
    'percentage below 0'       => [ValueAxis::percentage (), -5, 90, [-20, 0, 20, 40, 60, 80, 100]],
    'automatic'                => [new ValueAxis (), 0, 47, [0, 10, 20, 30, 40, 50]],
    'automatic from 0'         => [new ValueAxis (), 40, 47, [0, 10, 20, 30, 40, 50]],
    'automatic with negatives' => [new ValueAxis (), -12, 30, [-20, -10, 0, 10, 20, 30]],
    'whole numbers'            => [new ValueAxis (whole: true), 0, 2, [0, 1, 2]],
    'small fractions'          => [new ValueAxis (), 0, 0.3, [0, 0.1, 0.2, 0.3]],
    'all zero'                 => [new ValueAxis (), 0, 0, [0, 1]],
    'given limits'             => [new ValueAxis (min: 100, max: 200), 120, 180, [100, 120, 140, 160, 180, 200]],
    'given lowest only'        => [new ValueAxis (min: 100), 120, 180, [100, 120, 140, 160, 180]],
    'uneven limits'            => [new ValueAxis (min: 0, max: 7), 1, 6, [0, 2, 4, 6, 8]],
]);

it ('places values', function (): void
{
    expect (new LinearScale (0, 100, 300, 0)->at (25))->toBe (225.0)
        ->and (new LinearScale (5, 5, 0, 10)->at (5))->toBe (5.0);
});
