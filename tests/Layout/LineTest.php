<?php

declare(strict_types=1);

use Phinor\Chart\Axis\ValueAxis;
use Phinor\Chart\Chart;
use Phinor\Chart\Drawing\Circle;
use Phinor\Chart\Drawing\Hover;
use Phinor\Chart\Drawing\HoverRow;
use Phinor\Chart\Drawing\Polyline;
use Phinor\Chart\Drawing\Rect;
use Phinor\Chart\Drawing\Text;
use Phinor\Chart\Layout\ChartLayout;
use Phinor\Chart\Series\LineSeries;
use Phinor\Chart\Series\LineStyle;
use Phinor\Chart\SeriesLabels;
use Phinor\Chart\Size;

const TERMS = ['T1 2025', 'T2 2025', 'T3 2025', 'T4 2025', 'T1 2026', 'T2 2026', 'T3 2026', 'T4 2026'];

const SUBJECTS = [
    'English'           => [64, 66, 65, 69, 68, 70, 71, 73],
    'Afrikaans'         => [58, 55, 60, 61, 57, 59, 62, 63],
    'Mathematics'       => [71, 68, 63, 60, 62, 66, 70, 75],
    'Physical Sciences' => [null, null, 52, 55, 58, 54, 61, 64],
    'Life Sciences'     => [74, 77, 76, 80, 79, 82, 81, 84],
    'History'           => [69, 72, 70, 67, null, 74, 76, 78],
    'Life Orientation'  => [82, 80, 85, 83, 86, 88, 87, 90],
    'Information Tech.' => [49, 53, 51, 47, 50, 46, 52, 56],
];

function longitudinalChart (): Chart
{
    return new Chart ('Longitudinal progress', ValueAxis::percentage ())
        ->categories (TERMS)
        ->add (...array_map (static fn (string $name, array $values): LineSeries => new LineSeries ($name, $values), array_keys (SUBJECTS), SUBJECTS))
        ->labels (SeriesLabels::AtLineEnds);
}

/** @param list<float|int|null> ...$series */
function percentageLines (array ...$series): Chart
{
    $chart = new Chart ('T', ValueAxis::percentage ())->categories (array_map (strval (...), array_keys ($series [0])));
    foreach ($series as $index => $values)
    {
        $chart = $chart->add (new LineSeries ("Series $index", $values));
    }

    return $chart;
}

it ('breaks the line at a gap', function (): void
{
    $drawing = ChartLayout::draw (percentageLines ([70, null, 60, 65]), new Size (700, 350));

    expect (array_map (static fn (Polyline $line): int => count ($line->points), shapesOf ($drawing, Polyline::class, 'line')))->toBe ([2])
        ->and (shapesOf ($drawing, Circle::class, 'marker'))->toHaveCount (3);
});

it ('draws nothing outside the plot for 104%', function (): void
{
    $drawing = ChartLayout::draw (percentageLines ([104, 20]), new Size (700, 350));

    foreach (shapesOf ($drawing, Circle::class, 'marker') as $marker)
    {
        expect ($marker->centre->y)->toBeGreaterThanOrEqual ($drawing->plot->top)->toBeLessThanOrEqual ($drawing->plot->bottom);
    }
});

it ('tells series nine from series one', function (): void
{
    $drawing = ChartLayout::draw (percentageLines (...array_map (static fn (int $i): array => [$i * 5, $i * 5 + 2], range (1, 9))), new Size (700, 350));
    $lines   = shapesOf ($drawing, Polyline::class, 'line');

    expect ($lines [8]->stroke->colour)->toBe ($lines [0]->stroke->colour)
        ->and ($lines [0]->stroke->dash)->toBeNull ()
        ->and ($lines [8]->stroke->dash)->toBe ([6, 4])
        ->and (shapesOf ($drawing, Rect::class, 'marker'))->toHaveCount (2);
});

it ('draws dashed, hidden and heavy lines', function (): void
{
    $chart = new Chart ('T')->categories (['A', 'B'])->add (
        new LineSeries ('Median', [1, 2], style: LineStyle::Dashed, markers: false),
        new LineSeries ('Highest', [3, 4], style: LineStyle::Hidden),
        new LineSeries ('Pupil', [2, 3], emphasis: true),
    );
    $drawing = ChartLayout::draw ($chart, new Size (700, 350));
    $lines   = shapesOf ($drawing, Polyline::class, 'line');

    expect ($lines)->toHaveCount (2)
        ->and ($lines [0]->stroke->dash)->toBe ([5, 3])
        ->and ($lines [1]->stroke->width)->toBe (2.5)
        ->and (shapesOf ($drawing, Circle::class, 'marker'))->toHaveCount (2);
});

it ('separates names at the line ends', function (): void
{
    $chart   = percentageLines (...array_map (static fn (float $i): array => [50, 50 + $i / 2], range (1, 8)))->labels (SeriesLabels::AtLineEnds);
    $drawing = ChartLayout::draw ($chart, new Size (700, 350));
    $rows    = array_map (static fn (Text $text): float => $text->at->y, shapesOf ($drawing, Text::class, 'name'));
    sort ($rows);

    expectTextInside ($drawing);
    expect ($rows)->toHaveCount (8);
    for ($i = 1; $i < 8; $i++)
    {
        expect ($rows [$i] - $rows [$i - 1])->toBeGreaterThanOrEqual (16.999);
    }
});

it ('shortens a very long subject name', function (): void
{
    $name    = 'Consumer Studies with a very long explanation of what the subject is about';
    $drawing = ChartLayout::draw (new Chart ('T')->categories (['A', 'B'])->add (new LineSeries ($name, [60, 65]))->labels (SeriesLabels::AtLineEnds), new Size (500, 300));

    expectTextInside ($drawing);
    expect (shapesOf ($drawing, Text::class, 'name') [0]->text)->toEndWith ('… 65')
        ->and (shapesOf ($drawing, Rect::class, 'hit') [0]->hover?->rows [0]->name)->toBe ($name)
        ->and ($drawing->plot->width ())->toBeGreaterThan (240.0);
});

it ('lists a whole category, highest first', function (): void
{
    $areas = shapesOf (ChartLayout::draw (longitudinalChart (), new Size (860, 350)), Rect::class, 'hit');
    $hover = $areas [7]->hover ?? new Hover ('', []);

    expect ($areas)->toHaveCount (8)
        ->and ($hover->heading)->toBe ('T4 2026')
        ->and (array_map (static fn (HoverRow $row): string => $row->value, array_slice ($hover->rows, 0, 4)))->toBe (['90%', '84%', '78%', '75%'])
        ->and ($hover->guide)->toBe ($hover->rows [0]->at->x)
        ->and ($areas [4]->hover?->rows)->toHaveCount (7);
});

it ('covers the plot with hit areas', function (): void
{
    $drawing = ChartLayout::draw (longitudinalChart (), new Size (860, 350));
    $at      = $drawing->plot->left;
    foreach (shapesOf ($drawing, Rect::class, 'hit') as $area)
    {
        expect ($area->x)->toEqualWithDelta ($at, 0.001);
        $at = $area->x + $area->width;
    }

    expect ($at)->toEqualWithDelta ($drawing->plot->right, 0.001);
});

it ('names a series that stopped early', function (): void
{
    $drawing = ChartLayout::draw (percentageLines ([70, 60, null], [50, 55, 58], [null, null, null])->labels (SeriesLabels::AtLineEnds), new Size (700, 350));

    expect (array_map (static fn (Text $text): string => $text->text, shapesOf ($drawing, Text::class, 'name')))->toBe (['Series 0 60', 'Series 1 58']);
});

it ('draws a key', function (): void
{
    $drawing = ChartLayout::draw (longitudinalChart ()->labels (SeriesLabels::Key), new Size (860, 350));

    expectTextInside ($drawing);
    expect (array_map (static fn (Text $text): string => $text->text, shapesOf ($drawing, Text::class, 'key')))->toBe (array_keys (SUBJECTS))
        ->and (shapesOf ($drawing, Text::class, 'name'))->toBe ([])
        ->and (max (array_map (static fn (Text $text): float => $text->at->y, shapesOf ($drawing, Text::class, 'key'))))->toBeLessThan (350.0);
});

it ('uses the key when compact', function (): void
{
    $drawing = ChartLayout::draw (longitudinalChart (), new Size (360, 320), true);

    expectTextInside ($drawing);
    expect (shapesOf ($drawing, Text::class, 'key'))->toHaveCount (8)
        ->and (shapesOf ($drawing, Text::class, 'name'))->toBe ([])
        ->and ($drawing->plot->height ())->toBeGreaterThan (120.0);
});

it ('keeps the values of hidden series when compact', function (): void
{
    $chart = new Chart ('T')->categories (['A', 'B'])->labels (SeriesLabels::AtLineEnds)->add (
        new LineSeries ('Highest', [90, 97], style: LineStyle::Hidden),
        new LineSeries ('Pupil', [70, 75]),
    );

    expect (array_map (static fn (Text $text): string => $text->text, shapesOf (ChartLayout::draw ($chart, new Size (360, 320), true), Text::class, 'key')))->toBe (['Highest 97', 'Pupil 75'])
        ->and (array_map (static fn (Text $text): string => $text->text, shapesOf (ChartLayout::draw ($chart->labels (SeriesLabels::Key), new Size (700, 320)), Text::class, 'key')))->toBe (['Pupil']);
});

it ('matches the saved longitudinal picture', function (): void
{
    expectSample ('longitudinal', longitudinalChart ()->toSvg (new Size (860, 350)));
});

it ('grows a compact picture rather than squeezing its plot', function (): void
{
    $lines   = array_map (static fn (int $i): LineSeries => new LineSeries ("Subject number $i", [$i, $i]), range (1, 14));
    $chart   = new Chart ('T')->categories (['A', 'B'])->add (...$lines);
    $drawing = ChartLayout::draw ($chart, new Size (360, 320), true);

    expectTextInside ($drawing);
    expect ($drawing->plot->height ())->toBeGreaterThanOrEqual (160.0)
        ->and ($drawing->size->height)->toBeGreaterThan (320.0)
        ->and (ChartLayout::draw ($chart, new Size (860, 320))->size->height)->toBe (320.0);
});
