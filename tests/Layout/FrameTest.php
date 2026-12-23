<?php

declare(strict_types=1);

use Phinor\Chart\Axis\ValueAxis;
use Phinor\Chart\Chart;
use Phinor\Chart\Drawing\Circle;
use Phinor\Chart\Drawing\Line;
use Phinor\Chart\Drawing\Text;
use Phinor\Chart\Layout\ChartLayout;
use Phinor\Chart\Layout\TextMeasure;
use Phinor\Chart\ReferenceLine;
use Phinor\Chart\Series\BarSeries;
use Phinor\Chart\Series\LineSeries;
use Phinor\Chart\Size;

it ('draws axes when there is no data', function (Chart $chart): void
{
    $drawing = ChartLayout::draw ($chart, new Size (700, 350));

    expect (shapesOf ($drawing, Line::class))->toHaveCount (6)
        ->and (array_map (static fn (Text $text): string => $text->text, shapesOf ($drawing, Text::class, 'tick')))->toBe (['0', '20', '40', '60', '80', '100%']);
})->with ([
    'no series'     => [fn () => new Chart ('T', ValueAxis::percentage ())],
    'no categories' => [fn () => new Chart ('T', ValueAxis::percentage ())->categories ([])->add (new LineSeries ('x', []))],
    'only gaps'     => [fn () => new Chart ('T', ValueAxis::percentage ())->categories (['A', 'B'])->add (new LineSeries ('x', [null, null]))],
]);

/** @return list<float> */
function categoryPositions (Phinor\Chart\Drawing\Drawing $drawing): array
{
    return array_map (static fn (Text $text): float => round ($text->at->x, 6), shapesOf ($drawing, Text::class, 'category'));
}

it ('centres one category', function (): void
{
    $drawing = ChartLayout::draw (new Chart ('T')->categories (['A'])->add (new LineSeries ('x', [5])), new Size (700, 350));

    expect (categoryPositions ($drawing))->toBe ([round (($drawing->plot->left + $drawing->plot->right) / 2, 6)]);
});

it ('sets lines in from the edges', function (): void
{
    $drawing   = ChartLayout::draw (new Chart ('T')->categories (['A', 'B', 'C'])->add (new LineSeries ('x', [1, 2, 3])), new Size (700, 350));
    $positions = categoryPositions ($drawing);

    expect ($positions [0])->toBe (round ($drawing->plot->left + 20, 6))
        ->and ($positions [2])->toBe (round ($drawing->plot->right - 20, 6));
});

it ('centres categories in their slots with bars', function (): void
{
    $drawing = ChartLayout::draw (new Chart ('T')->categories (['A', 'B'])->add (new BarSeries ('x', [1, 2])), new Size (700, 350));

    expect (categoryPositions ($drawing) [0])->toBe (round ($drawing->plot->left + $drawing->plot->width () / 4, 6));
});

it ('never overlaps category labels', function (int $count, string $label, float $width): void
{
    $drawing = ChartLayout::draw (new Chart ('T')->categories (array_fill (0, $count, $label))->add (new LineSeries ('x', range (1, $count))), new Size ($width, 350));
    $texts   = shapesOf ($drawing, Text::class, 'category');
    expect ($texts)->not->toBeEmpty ();
    expectTextInside ($drawing);

    $rows = [];
    foreach ($texts as $text)
    {
        $rows [(string) $text->at->y] [] = $text;
    }
    foreach ($rows as $row)
    {
        for ($i = 1; $i < count ($row); $i++)
        {
            $needed = $row [$i]->upright ? 11 : (TextMeasure::width ($row [$i]->text, 11) + TextMeasure::width ($row [$i - 1]->text, 11)) / 2;
            expect ($row [$i]->at->x - $row [$i - 1]->at->x)->toBeGreaterThanOrEqual ($needed);
        }
    }
    expect ($drawing->plot->height ())->toBeGreaterThan (150.0);
})->with ([
    [8, 'T1 2026', 700.0],
    [40, 'T1 2026', 700.0],
    [90, 'T1 2026', 700.0],
    [12, 'Information Technology and Computing', 700.0],
    [3, 'A very long single category name that goes on and on and on', 360.0],
    [1, 'A very long single category name that goes on and on and on and on and on and on', 360.0],
]);

it ('shows the reference label inside the picture', function (): void
{
    $chart   = new Chart ('T', ValueAxis::percentage ())->categories (['A'])->add (new BarSeries ('x', [60]))->reference (new ReferenceLine (71.7, 'Final mark for the year 71.7'));
    $drawing = ChartLayout::draw ($chart, new Size (700, 350));
    $line    = shapesOf ($drawing, Line::class, 'reference') [0];

    expectTextInside ($drawing);
    expect (shapesOf ($drawing, Text::class, 'reference') [0]->text)->toBe ('Final mark for the year 71.7')
        ->and ($line->stroke->dash)->toBe ([6, 4])
        ->and ($line->from->x)->toBe ($drawing->plot->left)
        ->and ($line->from->y)->toEqualWithDelta ($drawing->plot->bottom - 0.717 * $drawing->plot->height (), 0.001);
});

it ('keeps room for axis titles', function (): void
{
    $drawing = ChartLayout::draw (new Chart ('T', ValueAxis::percentage ('Percentage'))->categories (['A'], 'Term')->add (new LineSeries ('x', [60])), new Size (700, 350));
    $titles  = shapesOf ($drawing, Text::class, 'axis-title');

    expectTextInside ($drawing);
    expect (array_map (static fn (Text $text): string => $text->text, $titles))->toBe (['Percentage', 'Term'])
        ->and ($titles [0]->upright)->toBeTrue ()
        ->and ($titles [1]->at->y)->toBeLessThan (350.0);
});

it ('writes a chart as SVG', function (): void
{
    expect (new Chart ('T')->categories (['A'])->add (new LineSeries ('x', [5]))->toSvg (new Size (700, 350)))
        ->toStartWith ('<svg xmlns="http://www.w3.org/2000/svg" class="chart" width="700" height="350"')
        ->toContain ('font-family="Arial"');
});
