<?php

declare(strict_types=1);

use Phinor\Chart\Axis\ValueAxis;
use Phinor\Chart\Chart;
use Phinor\Chart\Drawing\Anchor;
use Phinor\Chart\Drawing\Drawing;
use Phinor\Chart\Drawing\Rect;
use Phinor\Chart\Drawing\Text;
use Phinor\Chart\Layout\ChartLayout;
use Phinor\Chart\ReferenceLine;
use Phinor\Chart\Series\BarSeries;
use Phinor\Chart\Series\LineSeries;
use Phinor\Chart\Size;
use Phinor\Chart\Tooltip;

/** @param list<string> $names */
function horizontal (array $names, BarSeries ...$series): Chart
{
    return (new Chart ('Answers', new ValueAxis (whole: true)))->categories ($names)->add (...$series)->horizontal ();
}

function drawn (Chart $chart, int $width = 760, bool $compact = false): Drawing
{
    return ChartLayout::draw ($chart, new Size ($width, 340), $compact);
}

test ('bars start at one line and are as long as their values', function (): void
{
    [$first, $second] = shapesOf (drawn (horizontal (['Yes', 'No'], new BarSeries ('Responses', [10, 20]))), Rect::class, 'bar');

    expect ($second->x)->toBe ($first->x)
        ->and ($second->width)->toEqualWithDelta (2 * $first->width, 0.01)
        ->and ($second->y)->toBeGreaterThan ($first->y + $first->height)
        ->and ($first->radiusRight)->toBeGreaterThan (0.0)
        ->and ($first->radiusLeft)->toBe (0.0);
});

test ('the picture is as high as its rows need', function (): void
{
    $few  = drawn (horizontal (['a', 'b'], new BarSeries ('n', [1, 2])));
    $many = drawn (horizontal (range ('a', 't'), new BarSeries ('n', range (1, 20))));

    expect ($few->size->height)->toBeLessThan (150)->and ($many->size->height)->toBeGreaterThan (600);
});

test ('a long label goes over several lines, all inside the picture', function (int $width): void
{
    $label   = 'I struggled to find the time to do my homework because of sport and other activities';
    $drawing = drawn (horizontal ([$label, 'No'], new BarSeries ('n', [1234, 2])), $width, true);
    $lines   = array_map (static fn (Text $text): string => $text->text, shapesOf ($drawing, Text::class, 'row-name'));

    expect (count ($lines))->toBeGreaterThan (2)->and (implode (' ', $lines))->toBe ("$label No");
    expectTextInside ($drawing);
})->with ([400, 600]);

test ('a label that is still too long is cut and shows in full when pointed at', function (): void
{
    $label   = trim (str_repeat ('something quite long ', 30));
    $drawing = drawn (horizontal ([$label], new BarSeries ('n', [3])), 360, true);
    $lines   = shapesOf ($drawing, Text::class, 'row-name');

    expect ($lines)->toHaveCount (5)
        ->and ($lines [4]->text)->toEndWith ('…')
        ->and (shapesOf ($drawing, Rect::class, 'full-text') [0]->hover?->heading)->toBe ($label);
});

test ('a bar below 0 goes left, with its value beyond its end', function (): void
{
    $drawing = drawn (horizontal (['Up', 'Down'], new BarSeries ('n', [5, -5])));
    [$up, $down] = shapesOf ($drawing, Rect::class, 'bar');
    $value       = shapesOf ($drawing, Text::class, 'value') [1];

    expect ($down->x + $down->width)->toEqualWithDelta ($up->x, 0.01)
        ->and ($down->radiusLeft)->toBeGreaterThan (0.0)
        ->and ($down->radiusRight)->toBe (0.0)
        ->and ($value->anchor)->toBe (Anchor::End)
        ->and ($value->at->x)->toBeLessThan ($down->x);
    expectTextInside ($drawing);
});

test ('0 has a value and an area to point at but no bar, and null has nothing', function (): void
{
    $drawing = drawn (horizontal (['a', 'b', 'c'], new BarSeries ('n', [4, 0, null])));

    expect (shapesOf ($drawing, Rect::class, 'bar'))->toHaveCount (1)
        ->and (array_map (static fn (Text $text): string => $text->text, shapesOf ($drawing, Text::class, 'value')))->toBe (['4', '0'])
        ->and (shapesOf ($drawing, Rect::class, 'hit'))->toHaveCount (1);
});

test ('grouped bars lie under each other and have a key', function (): void
{
    $drawing = drawn (horizontal (['a'], new BarSeries ('June', [4]), new BarSeries ('November', [6])));
    [$june, $november] = shapesOf ($drawing, Rect::class, 'bar');

    expect ($november->y)->toBeGreaterThanOrEqual ($june->y + $june->height)
        ->and (shapesOf ($drawing, Text::class, 'value'))->toBe ([])
        ->and (array_map (static fn (Text $text): string => $text->text, shapesOf ($drawing, Text::class)))->toContain ('June', 'November');
});

test ('stacked bars lie end to end, and only the last is round', function (): void
{
    [$first, $second] = shapesOf (drawn (horizontal (['a'], new BarSeries ('n', [4], stacked: true), new BarSeries ('m', [6], stacked: true))), Rect::class, 'bar');

    expect ($second->y)->toBe ($first->y)
        ->and ($second->x)->toEqualWithDelta ($first->x + $first->width + 1, 0.01)
        ->and ($first->radiusRight)->toBe (0.0)
        ->and ($second->radiusRight)->toBeGreaterThan (0.0);
});

test ('the tooltip of a whole row lists the highest value first', function (): void
{
    $chart = horizontal (['a'], new BarSeries ('June', [4]), new BarSeries ('November', [6]))->tooltip (Tooltip::WholeCategory);
    $hover = shapesOf (drawn ($chart), Rect::class, 'hit') [0]->hover;

    expect ($hover?->heading)->toBe ('a')->and (array_column ($hover->rows ?? [], 'name'))->toBe (['November', 'June']);
});

test ('a chart without categories can be drawn', function (): void
{
    expect (shapesOf (drawn (horizontal ([], new BarSeries ('n', []))), Rect::class, 'bar'))->toBe ([]);
});

test ('only bars with categories can be horizontal', function (Closure $make, string $message): void
{
    expect ($make)->toThrow (InvalidArgumentException::class, $message);
})->with ([
    'a line'           => [static fn (): Chart => (new Chart ('n'))->categories (['a'])->add (new LineSeries ('n', [1]))->horizontal (), 'can have only bars'],
    'dates'            => [static fn (): Chart => (new Chart ('n'))->dates ([new DateTimeImmutable ('2026-01-01')])->add (new BarSeries ('n', [1]))->horizontal (), 'need categories'],
    'a reference line' => [static fn (): Chart => horizontal (['a'], new BarSeries ('n', [1]))->reference (new ReferenceLine (1, 'Pass')), 'reference lines'],
]);

test ('the sample of horizontal bars', function (): void
{
    $chart = horizontal (['I completed all of it', 'I struggled to find the time because of sport', 'No homework was set'], new BarSeries ('Responses', [12, 22, 0]));

    expectSample ('horizontal', $chart->toSvg (new Size (760, 340)));
});
