<?php

declare(strict_types=1);

use Phinor\Chart\Axis\ValueAxis;
use Phinor\Chart\Chart;
use Phinor\Chart\Drawing\Circle;
use Phinor\Chart\Drawing\HoverRow;
use Phinor\Chart\Drawing\Rect;
use Phinor\Chart\Drawing\Shape;
use Phinor\Chart\Drawing\Text;
use Phinor\Chart\Layout\ChartLayout;
use Phinor\Chart\ReferenceLine;
use Phinor\Chart\Series\BarBracket;
use Phinor\Chart\Series\BarSeries;
use Phinor\Chart\Series\LineSeries;
use Phinor\Chart\Series\ScatterPoint;
use Phinor\Chart\Series\ScatterSeries;
use Phinor\Chart\Series\VariableBar;
use Phinor\Chart\Series\VariableBarSeries;
use Phinor\Chart\Size;

// Data that passes the limits of its axis

it ('keeps data inside the plot when it passes a limit', function (ValueAxis $axis, float $low, float $high): void
{
    $charts = [
        new Chart ('T', $axis)->categories (['A', 'B'])->add (new LineSeries ('x', [$low, $high])),
        new Chart ('T', $axis)->categories (['A', 'B'])->add (new BarSeries ('x', [$low, $high])),
        new Chart ('T', $axis)->add (new VariableBarSeries ([new BarBracket ('', [new VariableBar ('a', $low, .5, ''), new VariableBar ('b', $high, .5, '')])])),
        new Chart ('T', $axis, $axis)->add (new ScatterSeries ('x', [new ScatterPoint ($low, $high), new ScatterPoint ($high, $low)])),
        new Chart ('T', $axis)->categories (['A'])->reference (new ReferenceLine ($low, 'l'), new ReferenceLine ($high, 'h')),
    ];
    foreach ($charts as $chart)
    {
        $drawing = ChartLayout::draw ($chart, new Size (700, 350));
        $places  = array_merge (...array_map (static fn (Shape $shape): array => match (true)
        {
            $shape instanceof Circle && $shape->class !== 'hit'                        => [$shape->centre->y],
            $shape instanceof Rect && $shape->class === 'bar'                          => [$shape->y, $shape->y + $shape->height],
            $shape instanceof Phinor\Chart\Drawing\Line && $shape->class === 'reference' => [$shape->from->y],
            default                                                                    => [],
        }, $drawing->shapes));
        expect ($places)->not->toBeEmpty ()
            ->and (min ($places))->toBeGreaterThanOrEqual ($drawing->plot->top - 0.001)
            ->and (max ($places))->toBeLessThanOrEqual ($drawing->plot->bottom + 0.001);
    }
})->with ([
    'both limits'   => [new ValueAxis (min: 120, max: 180), 95, 185],
    'lowest only'   => [new ValueAxis (min: 120), 100, 110],
    'highest only'  => [new ValueAxis (max: 100), -10, 130],
    'far above'     => [new ValueAxis (min: 0, max: 100), 5, 9000],
]);

// Values that are very large or very small

it ('chooses wider ticks when a value is far beyond the given ones', function (float $value): void
{
    $texts = shapesOf (ChartLayout::draw (percentageLines ([50, $value]), new Size (700, 350)), Text::class, 'tick');

    expect (count ($texts))->toBeGreaterThan (3)->toBeLessThanOrEqual (13);
})->with ([5000, 1e8, -4000]);

it ('writes small ticks and values exactly enough', function (float $value, string $tooltip): void
{
    $drawing = ChartLayout::draw (new Chart ('T')->categories (['A'])->add (new BarSeries ('x', [$value])), new Size (700, 350));
    $texts   = array_map (static fn (Text $text): string => $text->text, shapesOf ($drawing, Text::class, 'tick'));

    expect (array_unique ($texts))->toBe ($texts)
        ->and (count ($texts))->toBeGreaterThan (2)
        ->and (shapesOf ($drawing, Rect::class, 'bar') [0]->hover?->rows [0]->value)->toBe ($tooltip);
})->with ([[0.02, '0.02'], [0.004, '0.004'], [0.0125, '0.013'], [72.456, '72.46']]);

// Negative bars

it ('keeps the value of a negative bar off the category labels', function (array $values, bool $variable): void
{
    $chart = $variable
             ? new Chart ('T')->add (new VariableBarSeries ([new BarBracket ('', array_map (static fn (int $value): VariableBar => new VariableBar ('Term', $value, 0.3, (string) $value), $values))]))
             : new Chart ('T')->categories (['Term 1', 'Term 2', 'Term 3'])->add (new BarSeries ('x', $values));
    $drawing = ChartLayout::draw ($chart, new Size (700, 350));
    $texts   = [...shapesOf ($drawing, Text::class, 'value'), ...shapesOf ($drawing, Text::class, 'value-inside')];

    expect ($texts)->toHaveCount (3);
    foreach ($texts as $text)
    {
        expect ($text->at->y)->toBeLessThanOrEqual ($drawing->plot->bottom);
    }
})->with ([
    'bars'          => [[-20, 10, -5], false],
    'short bars'    => [[-1, 100, -20], false],
    'variable bars' => [[-20, 10, -5], true],
]);

// Shortened text

it ('keeps the whole of a shortened reference label and axis title', function (): void
{
    $label   = 'Pass mark for promotion to the next grade in the senior phase 50% of the total';
    $title   = str_repeat ('A very long title for the axis ', 6);
    $chart   = new Chart ('T', ValueAxis::percentage ($title))->categories (['A'], $title)->add (new BarSeries ('a', [60]))->reference (new ReferenceLine (50, $label));
    $areas   = shapesOf (ChartLayout::draw ($chart, new Size (500, 300)), Rect::class, 'full-text');

    expect (array_map (static fn (Rect $area): ?string => $area->hover?->heading, $areas))->toEqualCanonicalizing ([$title, $title, $label])
        ->and (shapesOf (ChartLayout::draw (groupedChart (), new Size (700, 390)), Rect::class, 'full-text'))->toBe ([]);
});

// Bars on dates

it ('puts the bars of one day side by side', function (array $dates): void
{
    [$first, $second] = shapesOf (drawDates ($dates, new BarSeries ('x', [7, 3, 5])), Rect::class, 'bar');

    expect ($second->x)->toBeGreaterThanOrEqual ($first->x + $first->width)
        ->and ($first->width)->toBeGreaterThan (2.0);
})->with ([
    'the same time'     => [['2026-01-01', '2026-01-01', '2026-07-01']],
    'minutes apart'     => [['2026-01-01 08:00', '2026-01-01 08:05', '2026-07-01']],
]);

it ('draws bars that can be seen when dates are close together on a long axis', function (): void
{
    expect (shapesOf (drawDates (['2020-01-01', '2020-01-02', '2026-01-01'], new BarSeries ('x', [1, 2, 3])), Rect::class, 'bar') [0]->width)->toBeGreaterThan (2.0);
});

it ('points at the right bar of one day', function (): void
{
    $drawing = drawDates (['2026-01-01', '2026-01-01', '2026-07-01'], new BarSeries ('x', [7, 3, 5]), new LineSeries ('l', [1, 1, 1]));
    $bars    = shapesOf ($drawing, Rect::class, 'bar');
    $rows    = array_values (array_filter (shapesOf ($drawing, Rect::class, 'hit') [0]->hover->rows ?? [], static fn (HoverRow $row): bool => $row->name === 'x'));

    expect ($rows [0]->at->x)->toEqualWithDelta ($bars [0]->x + $bars [0]->width / 2, 0.001)
        ->and ($rows [1]->at->x)->toEqualWithDelta ($bars [1]->x + $bars [1]->width / 2, 0.001);
});

// A long key

it ('shortens long names in the key rather than squeezing the plot', function (): void
{
    $lines   = array_map (static fn (int $i): LineSeries => new LineSeries ("$i " . str_repeat ('Subject ', 9), [$i, $i]), range (1, 16));
    $drawing = ChartLayout::draw (new Chart ('T')->categories (['A', 'B'])->add (...$lines), new Size (860, 350));

    expectTextInside ($drawing);
    expect ($drawing->plot->height ())->toBeGreaterThan (150.0)
        ->and (shapesOf ($drawing, Text::class, 'key'))->toHaveCount (16);
});

// Input that cannot be drawn

it ('refuses input that cannot be drawn', function (Closure $make): void
{
    expect ($make)->toThrow (InvalidArgumentException::class);
})->with ([
    'different lengths'     => [fn () => new Chart ('T')->add (new LineSeries ('a', [1, 2, 3]), new LineSeries ('b', [1, 2]))],
    'values with gaps'      => [fn () => new LineSeries ('a', array_filter ([1, null, 3]))],
    'bars with names'       => [fn () => new BarSeries ('a', ['x' => 1])],
    'band with gaps'        => [fn () => new Phinor\Chart\Series\BandSeries ([1 => 1], [1 => 2], '#ffffff')],
    'labels with gaps'      => [fn () => new Chart ('T')->categories ([1 => 'A'])],
    'dates with gaps'       => [fn () => new Chart ('T')->dates ([1 => new DateTimeImmutable ()])],
    'line on a value axis'  => [fn () => new Chart ('T', x: new ValueAxis ())->add (new LineSeries ('a', [1]))],
    'scatter on categories' => [fn () => new Chart ('T')->categories (['A'])->add (new ScatterSeries ('a', [new ScatterPoint (1, 1)]))],
    'widths on categories'  => [fn () => new Chart ('T')->categories (['A'])->add (new VariableBarSeries ([]))],
]);
