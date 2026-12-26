<?php

declare(strict_types=1);

namespace Phinor\Chart\Layout;

use Phinor\Chart\Chart;
use Phinor\Chart\Drawing\Circle;
use Phinor\Chart\Drawing\Line;
use Phinor\Chart\Drawing\Point;
use Phinor\Chart\Drawing\Polyline;
use Phinor\Chart\Drawing\Rect;
use Phinor\Chart\Drawing\Shape;
use Phinor\Chart\Drawing\Stroke;
use Phinor\Chart\Drawing\Text;
use Phinor\Chart\Palette;
use Phinor\Chart\Series\LineSeries;
use Phinor\Chart\Series\LineStyle;
use Phinor\Chart\Series\NamedSeries;
use Phinor\Chart\Series\ScatterSeries;
use Phinor\Chart\SeriesLabels;
use Phinor\Chart\Size;

/**
 * The names of the series, at the line ends or in a key, and the labels of the reference lines, which share the space
 * at the right.
 *
 * @internal
 */
final readonly class SeriesNames
{
    private const float SIZE = 12;

    /**
     * From the plot to a name, with room for the leader.
     */
    private const float NAME_LEFT = 15;

    private const float REFERENCE_LEFT = 9;

    private const float NAME_GAP = 17;

    /**
     * The most of the picture's width the names may take.
     */
    private const float MAX_SHARE = 0.4;

    private const float KEY_ROW = 20;

    private const float KEY_TEXT = 25;

    private const float KEY_GAP = 14;

    private bool $atEnds;

    private bool $inKey;

    /**
     * @param list<Plotted> $plotted
     */
    public function __construct (private Chart $chart, private array $plotted, private Size $size, private bool $compact)
    {
        $this->atEnds = $chart->labels === SeriesLabels::AtLineEnds && !$compact;
        $this->inKey  = $chart->labels === SeriesLabels::Key || ($chart->labels === SeriesLabels::AtLineEnds && $compact);
    }

    public function rightMargin (): float
    {
        $entries = $this->entries ();
        if ($entries === [])
        {
            return 20;
        }

        $widest = max (array_map (static fn (array $entry): float => TextMeasure::width ($entry ['name'] . $entry ['value'], self::SIZE, $entry ['bold']), $entries));

        return max (20, min ($this->textLeft () + $widest + Frame::EDGE + 1, $this->size->width * self::MAX_SHARE));
    }

    /**
     * The names at the right of the plot, each joined to its line by a leader.
     *
     * @return list<Shape>
     */
    public function besidePlot (Frame $frame): array
    {
        $entries = $this->entries ();
        $rows    = LabelSpreader::spread (
            array_map (static fn (array $entry): float => $frame->y ($entry ['at']), $entries),
            self::NAME_GAP,
            $frame->plot->top + 4,
            max ($frame->plot->top + 4, $frame->plot->bottom),
        );

        $left = $frame->plot->right + $this->textLeft ();
        $room = $this->size->width - $left - Frame::EDGE;
        $out  = [];
        foreach ($entries as $index => $entry)
        {
            $row  = $rows [$index];
            $from = $frame->y ($entry ['at']);
            if ($this->atEnds)
            {
                $start  = $entry ['category'] === null ? $frame->plot->right : $frame->x [$entry ['category']] + 7;
                $out [] = new Polyline (
                    [new Point ($start, $from), new Point (max ($start, $left - 28), $from), new Point ($left - 13, $row), new Point ($left - 5, $row)],
                    $entry ['leader'],
                    'leader',
                );
            }
            $name   = TextMeasure::fit ($entry ['name'], self::SIZE, $room - TextMeasure::width ($entry ['value'], self::SIZE, $entry ['bold']), $entry ['bold']);
            $text   = new Text (new Point ($left, $row + 4), $name . $entry ['value'], self::SIZE, $entry ['colour'], bold: $entry ['bold'], class: $entry ['class']);
            array_push ($out, $text, ...FullText::area ($text, $entry ['name'] . $entry ['value']));
        }

        return $out;
    }

    public function keyHeight (float $left): float
    {
        $items = $this->keyItems ();

        return $items === []
               ? 0
               : ceil (count ($items) / $this->keyColumns ($left)) * self::KEY_ROW + 5;
    }

    /**
     * @return list<Shape>
     */
    public function key (float $left, float $top): array
    {
        $items   = $this->keyItems ();
        $columns = $this->keyColumns ($left);
        $width   = ($this->size->width - $left - 8) / $columns;
        $out     = [];
        foreach ($items as $index => ['text' => $text, 'plotted' => $one])
        {
            $x = $left + ($index % $columns) * $width;
            $y = $top + 14 + intdiv ($index, $columns) * self::KEY_ROW;
            array_push ($out, ...self::keyMark ($one, $x, $y - 4));
            $shown = new Text (new Point ($x + self::KEY_TEXT, $y), TextMeasure::fit ($text, self::SIZE, $width - self::KEY_TEXT - 4), self::SIZE, Palette::INK, class: 'key');
            array_push ($out, $shown, ...FullText::area ($shown, $text));
        }

        return $out;
    }

    /**
     * @return list<Shape>
     */
    private static function keyMark (Plotted $one, float $x, float $y): array
    {
        if ($one->series instanceof ScatterSeries && !$one->repeated)
        {
            return [new Circle (new Point ($x + 9, $y), 4, $one->colour, class: 'key-mark')];
        }
        if (!$one->series instanceof LineSeries)
        {
            return [new Rect ($x + 4, $y - 5, 10, 10, $one->colour, class: 'key-mark')];
        }
        if ($one->series->style === LineStyle::Hidden)
        {
            return [];
        }

        $mark = [new Line (new Point ($x, $y), new Point ($x + 18, $y), LinePlotter::stroke ($one, $one->series), 'key-mark')];
        if ($one->series->markers)
        {
            $mark [] = $one->repeated
                       ? new Rect ($x + 5, $y - 4, 8, 8, $one->colour, class: 'key-mark')
                       : new Circle (new Point ($x + 9, $y), 4, $one->colour, class: 'key-mark');
        }

        return $mark;
    }

    /**
     * @return positive-int
     */
    private function keyColumns (float $left): int
    {
        $items  = $this->keyItems ();
        $widest = max ([1.0, ...array_map (static fn (array $item): float => TextMeasure::width ($item ['text'], self::SIZE), $items)]);

        // A narrow picture grows with its key. A wide one keeps its height, so long names are shortened to make columns.
        $least = $this->compact ? 1 : max (1, min (count ($items), $this->size->width >= 500 ? 3 : 2));

        return max ($least, (int) floor (($this->size->width - $left - 8) / ($widest + self::KEY_TEXT + self::KEY_GAP)));
    }

    /**
     * A hidden series is only a name and a value, so a key that stands in for names at the line ends gives the values too.
     *
     * @return list<array{text: string, plotted: Plotted}>
     */
    private function keyItems (): array
    {
        if (!$this->inKey)
        {
            return [];
        }

        $hidden = static fn (Plotted $one): bool => $one->series instanceof LineSeries && $one->series->style === LineStyle::Hidden;
        $values = $this->chart->labels === SeriesLabels::AtLineEnds && array_any ($this->plotted, $hidden);
        $items  = [];
        foreach ($this->plotted as $one)
        {
            if ($one->series instanceof ScatterSeries)
            {
                $items [] = ['text' => $one->series->name, 'plotted' => $one];
            }
            if (!$one->series instanceof NamedSeries || (!$values && $hidden ($one)))
            {
                continue;
            }

            $last     = self::last ($one->series);
            $items [] = [
                'text'    => $one->series->name . ($values && $last !== null ? ' ' . $this->chart->y->number ((float) $one->series->values [$last]) : ''),
                'plotted' => $one,
            ];
        }

        return $items;
    }

    private function textLeft (): float
    {
        return $this->atEnds
               ? self::NAME_LEFT
               : self::REFERENCE_LEFT;
    }

    /**
     * What stands at the right of the plot: names when they go at the line ends, and always the reference labels.
     *
     * @return list<array{name: string, value: string, at: float, category: int|null, leader: Stroke, colour: string, bold: bool, class: string}>
     */
    private function entries (): array
    {
        $entries = [];
        foreach ($this->atEnds ? $this->plotted : [] as $one)
        {
            $series = $one->series;
            $last   = $series instanceof NamedSeries ? self::last ($series) : null;
            if ($last === null)
            {
                continue;
            }

            $quiet      = $series instanceof LineSeries && $series->style !== LineStyle::Solid;
            $entries [] = [
                'name'     => $series->name,
                'value'    => ' ' . $this->chart->y->number ((float) $series->values [$last]),
                'at'       => (float) $one->top [$last],
                'category' => $last,
                'leader'   => $quiet ? new Stroke (Palette::BASELINE) : new Stroke ($one->colour, 1.2),
                'colour'   => $quiet ? Palette::MUTED : Palette::INK,
                'bold'     => $series instanceof LineSeries && $series->emphasis,
                'class'    => $quiet ? 'name-quiet' : 'name',
            ];
        }
        foreach ($this->chart->references as $line)
        {
            $entries [] = [
                'name'     => $line->label,
                'value'    => '',
                'at'       => $line->value,
                'category' => null,
                'leader'   => new Stroke (Palette::BASELINE),
                'colour'   => Palette::INK,
                'bold'     => true,
                'class'    => 'reference',
            ];
        }

        return $entries;
    }

    private static function last (NamedSeries $series): ?int
    {
        return array_find_key (array_reverse ($series->values, true), static fn (float|int|null $value): bool => $value !== null);
    }
}
