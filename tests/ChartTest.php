<?php

declare(strict_types=1);

use Phinor\Chart\Axis\CategoryAxis;
use Phinor\Chart\Axis\ValueAxis;
use Phinor\Chart\Chart;
use Phinor\Chart\Palette;
use Phinor\Chart\Series\AreaSeries;
use Phinor\Chart\Series\BandSeries;
use Phinor\Chart\Series\BarBracket;
use Phinor\Chart\Series\BarSeries;
use Phinor\Chart\Series\LineSeries;
use Phinor\Chart\Series\ScatterPoint;
use Phinor\Chart\Series\ScatterSeries;
use Phinor\Chart\Series\VariableBar;
use Phinor\Chart\Series\VariableBarSeries;
use Phinor\Chart\SeriesLabels;
use Phinor\Chart\Size;
use Phinor\Chart\Tooltip;

it ('leaves the original chart unchanged', function (): void
{
    $a = new Chart ('T')->categories (['A', 'B']);
    $b = $a->add (new LineSeries ('x', [1, 2]));

    expect ($a->series)->toBe ([])
        ->and ($b->series)->toHaveCount (1)
        ->and ($b->x)->toBeInstanceOf (CategoryAxis::class);
});

it ('formats values', function (): void
{
    expect (ValueAxis::percentage ()->format (72.0))->toBe ('72%')
        ->and (new ValueAxis ()->format (3.456))->toBe ('3.46')
        ->and (new ValueAxis ()->format (0.5))->toBe ('0.5')
        ->and (new ValueAxis ()->format (100.0))->toBe ('100')
        ->and (new ValueAxis ()->format (-0.001))->toBe ('-0.001')
        ->and (new ValueAxis ()->format (-0.001, 2))->toBe ('0')
        ->and (new ValueAxis ()->format (-1e-17))->toBe ('0');
});

it ('knows an empty chart', function (): void
{
    $chart = new Chart ('T')->categories (['A']);

    expect ($chart->isEmpty ())->toBeTrue ()
        ->and ($chart->add (new LineSeries ('x', [null]))->isEmpty ())->toBeTrue ()
        ->and ($chart->add (new LineSeries ('x', [0.0]))->isEmpty ())->toBeFalse ()
        ->and (new Chart ('T')->add (new VariableBarSeries ([]))->isEmpty ())->toBeTrue ()
        ->and (new Chart ('T')->add (new ScatterSeries ('s', []))->isEmpty ())->toBeTrue ();
});

it ('chooses the tooltip from the series', function (): void
{
    $chart = new Chart ('T')->categories (['A']);

    expect ($chart->add (new BarSeries ('b', [1]))->tooltip)->toBe (Tooltip::Nearest)
        ->and ($chart->add (new BarSeries ('b', [1]), new LineSeries ('l', [1]))->tooltip)->toBe (Tooltip::WholeCategory)
        ->and ($chart->tooltip (Tooltip::Nearest)->add (new LineSeries ('l', [1]))->tooltip)->toBe (Tooltip::Nearest);
});

it ('chooses the key when there are several names', function (): void
{
    $chart = new Chart ('T')->categories (['A'])->add (new LineSeries ('a', [1]));

    expect ($chart->labels)->toBe (SeriesLabels::None)
        ->and ($chart->add (new LineSeries ('b', [1]))->labels)->toBe (SeriesLabels::Key)
        ->and ($chart->add (new BandSeries ([1], [2], '#bfe2c1'))->labels)->toBe (SeriesLabels::None)
        ->and ($chart->labels (SeriesLabels::AtLineEnds)->labels)->toBe (SeriesLabels::AtLineEnds);
});

it ('gives palette colours in order and names them', function (): void
{
    expect (Palette::series (0))->toBe ('#257de0')
        ->and (Palette::series (8))->toBe ('#257de0')
        ->and (Palette::className ('#F47230'))->toBe ('series-2')
        ->and (Palette::className ('#bfe2c1'))->toBe ('band-4')
        ->and (Palette::className ('#191919'))->toBe ('ink')
        ->and (Palette::className ('#123456'))->toBeNull ();
});

it ('refuses bad input', function (Closure $make): void
{
    expect ($make)->toThrow (InvalidArgumentException::class);
})->with ([
    'values and categories differ'      => [fn () => new Chart ('T')->categories (['A', 'B'])->add (new LineSeries ('x', [1]))],
    'categories given after the values' => [fn () => new Chart ('T')->add (new LineSeries ('x', [1]))->categories (['A', 'B'])],
    'dates and values differ'           => [fn () => new Chart ('T')->dates ([new DateTimeImmutable ('2026-01-01')])->add (new LineSeries ('x', [1, 2]))],
    'infinite value'                    => [fn () => new LineSeries ('x', [INF])],
    'not a number'                      => [fn () => new BarSeries ('x', [NAN])],
    'band limits differ in length'      => [fn () => new BandSeries ([1], [1, 2], '#bfe2c1')],
    'wrong number of bar colours'       => [fn () => new BarSeries ('x', [1, 2], colours: ['#257de0'])],
    'variable bars mixed'               => [fn () => new Chart ('T')->add (new VariableBarSeries ([]), new LineSeries ('x', []))],
    'scatter mixed'                     => [fn () => new Chart ('T')->add (new ScatterSeries ('s', []), new AreaSeries ('x', []))],
    'negative share'                    => [fn () => new VariableBar ('a', 1, -0.1, '1')],
    'shares above one'                  => [fn () => new VariableBarSeries ([new BarBracket ('b', [new VariableBar ('a', 1, 0.6, '1'), new VariableBar ('c', 1, 0.6, '1')])])],
    'infinite point'                    => [fn () => new ScatterPoint (1, INF)],
    'bad colour'                        => [fn () => new LineSeries ('x', [1], 'red')],
    'bad band colour'                   => [fn () => new BandSeries ([1], [2], '#fff')],
    'no width'                          => [fn () => new Size (0, 10)],
]);
