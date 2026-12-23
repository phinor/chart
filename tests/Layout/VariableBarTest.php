<?php

declare(strict_types=1);

use Phinor\Chart\Axis\ValueAxis;
use Phinor\Chart\Chart;
use Phinor\Chart\Drawing\Drawing;
use Phinor\Chart\Drawing\Polyline;
use Phinor\Chart\Drawing\Rect;
use Phinor\Chart\Drawing\Text;
use Phinor\Chart\Layout\ChartLayout;
use Phinor\Chart\Palette;
use Phinor\Chart\ReferenceLine;
use Phinor\Chart\Series\BarBracket;
use Phinor\Chart\Series\HoverDetail;
use Phinor\Chart\Series\VariableBar;
use Phinor\Chart\Series\VariableBarSeries;
use Phinor\Chart\Size;

function drawVariable (BarBracket ...$brackets): Drawing
{
    return ChartLayout::draw (new Chart ('T', ValueAxis::percentage ())->add (new VariableBarSeries (array_values ($brackets))), new Size (700, 390));
}

function markBar (string $name, float $mark, float $percent): VariableBar
{
    return new VariableBar ($name, $mark, $percent / 100, (string) $mark, "$percent%", [new HoverDetail ('Mark', "$mark%"), new HoverDetail ('Share of the final mark', "$percent%")]);
}

function calculationChart (): Chart
{
    return new Chart ('How the mark was calculated', ValueAxis::percentage ())
        ->add (new VariableBarSeries ([
            new BarBracket ('Class work', [markBar ('Test 1', 58, 7.5), markBar ('Project', 81, 5), markBar ('Test 2', 64, 12.5)], '65.6 · 25%'),
            new BarBracket ('Examinations', [markBar ('June examination', 69, 25), markBar ('November examination', 76, 50)], '73.67 · 75%'),
        ]))
        ->reference (new ReferenceLine (71.7, 'Final 71.7'));
}

/** @return list<string> */
function textsOf (Drawing $drawing, string $class): array
{
    return array_map (static fn (Text $text): string => $text->text, shapesOf ($drawing, Text::class, $class));
}

it ('makes widths follow shares', function (): void
{
    $drawing = drawVariable (new BarBracket ('', [markBar ('a', 50, 25), markBar ('b', 50, 75)]));
    [$a, $b] = shapesOf ($drawing, Rect::class, 'bar');

    expect ($a->width)->toEqualWithDelta ($drawing->plot->width () * 0.25 - 2, 0.001)
        ->and ($b->width)->toEqualWithDelta ($drawing->plot->width () * 0.75 - 2, 0.001)
        ->and ($b->x)->toEqualWithDelta ($a->x + $a->width + 2, 0.001)
        ->and (shapesOf ($drawing, Polyline::class, 'bracket'))->toBe ([]);
});

it ('skips a bar with no share', function (): void
{
    expect (shapesOf (drawVariable (new BarBracket ('x', [markBar ('a', 50, 0), markBar ('b', 50, 40)])), Rect::class, 'bar'))->toHaveCount (1)
        ->and (shapesOf (drawVariable (new BarBracket ('x', [markBar ('a', 50, 0)])), Polyline::class, 'bracket'))->toBe ([]);
});

it ('leaves out a name that cannot fit, and keeps it in the tooltip', function (): void
{
    $drawing = drawVariable (new BarBracket ('', [markBar ('Practical assessment', 50, 1), markBar ('Examination', 60, 99)]));
    $hover   = shapesOf ($drawing, Rect::class, 'bar') [0]->hover;

    expectTextInside ($drawing);
    expect (textsOf ($drawing, 'bar-name'))->toBe (['Examination'])
        ->and (textsOf ($drawing, 'value'))->toBe (['60'])
        ->and ($hover?->heading)->toBe ('Practical assessment')
        ->and ($hover?->rows [1]->name)->toBe ('Share of the final mark')
        ->and ($hover?->guide)->toBeNull ();
});

it ('puts colliding bracket labels on two rows', function (): void
{
    $bracket = static fn (string $name): BarBracket => new BarBracket ($name, [markBar ('a', 50, 12)], '65.6 · 12%');
    $drawing = drawVariable ($bracket ('Classwork assessments'), $bracket ('Practical assessments'), $bracket ('Examination marks'));
    $texts   = shapesOf ($drawing, Text::class, 'bracket-name');

    expectTextInside ($drawing);
    expect (count (array_unique (array_map (static fn (Text $text): string => (string) $text->at->y, $texts))))->toBe (2)
        ->and (max (array_map (static fn (Text $text): float => $text->at->y, $texts)))->toBeLessThan (390.0)
        ->and (shapesOf ($drawing, Rect::class, 'hit') [2]->hover?->heading)->toBe ('Examination marks');
});

it ('tries a bracket name without its detail before leaving it out', function (): void
{
    $long    = str_repeat ('detail ', 30);
    $drawing = drawVariable (new BarBracket ('Short', [markBar ('a', 50, 50)], $long), new BarBracket (str_repeat ('long ', 60), [markBar ('b', 50, 50)]));

    expect (textsOf ($drawing, 'bracket-name'))->toBe (['Short']);
});

it ('marks warnings', function (): void
{
    $drawing = drawVariable (new BarBracket ('x', [new VariableBar ('a', 50, 0.5, '50', warning: true)], warning: true));

    expect (shapesOf ($drawing, Rect::class, 'bar-warning') [0]->fill)->toBe (Palette::WARNING)
        ->and (shapesOf ($drawing, Rect::class, 'bar-warning') [0]->hover?->rows [0]->value)->toBe ('50')
        ->and (shapesOf ($drawing, Polyline::class, 'bracket-warning') [0]->stroke->colour)->toBe (Palette::WARNING);
});

it ('keeps a value above 100 inside the plot', function (): void
{
    $drawing = drawVariable (new BarBracket ('x', [markBar ('a', 108, 50)]));

    expect (shapesOf ($drawing, Rect::class, 'bar') [0]->y)->toBeGreaterThan ($drawing->plot->top);
});

it ('can point at a bar of zero', function (): void
{
    expect (shapesOf (drawVariable (new BarBracket ('', [markBar ('a', 0, 50)])), Rect::class, 'hit') [0]->height)->toBe (8.0);
});

it ('draws variable bars with nothing in them', function (): void
{
    expect (shapesOf (drawVariable (), Text::class, 'tick'))->toHaveCount (6);
});

it ('matches the saved calculation picture', function (): void
{
    expectSample ('variable', calculationChart ()->toSvg (new Size (860, 390)));
});
