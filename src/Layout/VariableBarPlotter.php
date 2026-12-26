<?php

declare(strict_types=1);

namespace Phinor\Chart\Layout;

use Phinor\Chart\Chart;
use Phinor\Chart\Drawing\Anchor;
use Phinor\Chart\Drawing\Hover;
use Phinor\Chart\Drawing\HoverRow;
use Phinor\Chart\Drawing\Point;
use Phinor\Chart\Drawing\Polyline;
use Phinor\Chart\Drawing\Rect;
use Phinor\Chart\Drawing\Shape;
use Phinor\Chart\Drawing\Stroke;
use Phinor\Chart\Drawing\Text;
use Phinor\Chart\Palette;
use Phinor\Chart\Series\BarBracket;
use Phinor\Chart\Series\HoverDetail;
use Phinor\Chart\Series\VariableBar;
use Phinor\Chart\Series\VariableBarSeries;

/**
 * Bars whose width is their share, with a bracket under the bars that belong together.
 *
 * @internal
 */
final readonly class VariableBarPlotter
{
    private const float GAP = 2;

    private const float RADIUS = 4;

    private const float NAME_SIZE = 11;

    private const float SHARE_SIZE = 10;

    private const float VALUE_SIZE = 13;

    private const float LABEL_SIZE = 12;

    /**
     * From the plot down to the brackets, with room for the name and the share.
     */
    private const float BRACKET_TOP = 40;

    private const float BRACKET_HEIGHT = 6;

    private const float LABEL_ROW = 16;

    private const float LABEL_GAP = 12;

    private const float LEAST_HIT = 8;

    /**
     * The space needed under the plot.
     */
    public float $height;

    /**
     * @param list<array{bar: VariableBar, x: float, width: float}>                                                   $bars
     * @param list<array{bracket: BarBracket, from: float, to: float, text: string, middle: float, row: int}> $brackets
     */
    private function __construct (private array $bars, private array $brackets)
    {
        $this->height = $brackets === []
                        ? self::BRACKET_TOP + 2
                        : self::BRACKET_TOP + 33 + self::LABEL_ROW * max (array_column ($brackets, 'row'));
    }

    public static function place (Chart $chart, float $left, float $right, float $pictureWidth): self
    {
        $bars = $brackets = [];
        $ends = [];
        $x    = $left;
        foreach ($chart->series as $series)
        {
            foreach ($series instanceof VariableBarSeries ? $series->brackets : [] as $bracket)
            {
                $from = $x;
                foreach ($bracket->bars as $bar)
                {
                    $width = $bar->share * ($right - $left);
                    if ($width > 0)
                    {
                        $gap     = min (self::GAP, $width / 4);
                        $bars [] = ['bar' => $bar, 'x' => $x + $gap / 2, 'width' => $width - $gap];
                        $x      += $width;
                    }
                }
                if ($bracket->label !== '' && $x > $from)
                {
                    [$text, $middle, $row] = self::placeLabel ($bracket, ($from + $x) / 2, $pictureWidth, $ends);
                    $brackets []           = ['bracket' => $bracket, 'from' => $from, 'to' => $x, 'text' => $text, 'middle' => $middle, 'row' => $row];
                }
            }
        }

        return new self ($bars, $brackets);
    }

    /**
     * @return list<Shape>
     */
    public function shapes (Chart $chart, Frame $frame): array
    {
        $out = [];
        foreach ($this->bars as ['bar' => $bar, 'x' => $x, 'width' => $width])
        {
            array_push ($out, ...self::bar ($chart, $frame, $bar, $x, $width));
        }
        foreach ($this->brackets as $place)
        {
            array_push ($out, ...$this->bracket ($place, $frame));
        }

        return $out;
    }

    /**
     * The space needed above the plot, so that the value of the highest bar clears the edge of the picture.
     */
    public function roomAbove (): float
    {
        return array_any ($this->bars, static fn (array $place): bool => $place ['bar']->valueText !== '')
               ? BarPlotter::roomForValue (self::VALUE_SIZE)
               : 0;
    }

    /**
     * The values of the bars, which go over the reference lines.
     *
     * @return list<Text>
     */
    public function values (Chart $chart, Frame $frame): array
    {
        $out = [];
        foreach ($this->bars as ['bar' => $bar, 'x' => $x, 'width' => $width])
        {
            if ($bar->valueText !== '' && TextMeasure::width ($bar->valueText, self::VALUE_SIZE, true) <= $width)
            {
                $out [] = BarPlotter::value ($chart, $frame, $bar->valueText, self::VALUE_SIZE, $x + $width / 2, $frame->y ($bar->value), self::colour ($bar), $bar->value < 0);
            }
        }

        return $out;
    }

    /**
     * @return list<Shape>
     */
    private static function bar (Chart $chart, Frame $frame, VariableBar $bar, float $x, float $width): array
    {
        $end    = $frame->y ($bar->value);
        $base   = $frame->base ();
        $height = abs ($base - $end);
        $middle = $x + $width / 2;
        $colour = self::colour ($bar);
        $at     = new Point ($middle, $end);
        $rows   = $bar->details === []
                  ? [new HoverRow ('', $bar->valueText !== '' ? $bar->valueText : $chart->y->format ($bar->value), $colour, $at)]
                  : array_map (static fn (HoverDetail $detail, int $index): HoverRow => new HoverRow ($detail->name, $detail->value, $index === 0 ? $colour : '', $at), $bar->details, array_keys ($bar->details));
        $hover  = new Hover ($bar->label, $rows);
        $radius = min (self::RADIUS, $height, $width / 2);

        $out = [new Rect ($x, min ($end, $base), $width, $height, $colour, $bar->value < 0 ? 0 : $radius, $bar->value < 0 ? $radius : 0, $bar->warning ? 'bar-warning' : 'bar', $hover)];
        if ($height < self::LEAST_HIT)
        {
            $out [] = new Rect ($x, $base - ($bar->value < 0 ? 0 : self::LEAST_HIT), $width, self::LEAST_HIT, null, class: 'hit', hover: $hover);
        }

        $name = TextMeasure::fit ($bar->label, self::NAME_SIZE, $width - 6);
        if ($name !== '')
        {
            $out [] = new Text (new Point ($middle, $frame->plot->bottom + 17), $name, self::NAME_SIZE, Palette::INK, Anchor::Middle, class: 'bar-name');
        }
        if ($bar->shareText !== '' && TextMeasure::width ($bar->shareText, self::SHARE_SIZE) <= $width)
        {
            $out [] = new Text (new Point ($middle, $frame->plot->bottom + 31), $bar->shareText, self::SHARE_SIZE, Palette::MUTED, Anchor::Middle, class: 'bar-share');
        }

        return $out;
    }

    /**
     * @param array{bracket: BarBracket, from: float, to: float, text: string, middle: float, row: int} $place
     *
     * @return list<Shape>
     */
    private function bracket (array $place, Frame $frame): array
    {
        $bracket = $place ['bracket'];
        $top     = $frame->plot->bottom + self::BRACKET_TOP;
        $bottom  = $top + self::BRACKET_HEIGHT;
        $inset   = min (3, ($place ['to'] - $place ['from']) / 4);
        $from    = $place ['from'] + $inset;
        $to      = $place ['to'] - $inset;

        $out = [new Polyline (
            [new Point ($from, $top), new Point ($from, $bottom), new Point ($to, $bottom), new Point ($to, $top)],
            new Stroke ($bracket->warning ? Palette::WARNING : Palette::BASELINE),
            $bracket->warning ? 'bracket-warning' : 'bracket',
        )];
        if ($place ['text'] !== '')
        {
            $out [] = new Text (new Point ($place ['middle'], $top + 22 + $place ['row'] * self::LABEL_ROW), $place ['text'], self::LABEL_SIZE, Palette::INK, Anchor::Middle, class: 'bracket-name');
        }

        $rows   = $bracket->detail === ''
                  ? []
                  : [new HoverRow ('', $bracket->detail, '', new Point (($from + $to) / 2, $bottom))];
        $out [] = new Rect ($place ['from'], $top - 2, $place ['to'] - $place ['from'], $this->height - self::BRACKET_TOP + 2, null, class: 'hit', hover: new Hover ($bracket->label, $rows));

        return $out;
    }

    /**
     * Finds a row where the label clears the labels before it. The label loses its detail before it is left out.
     *
     * @param array<int, float> $ends Where the last label of each row ends.
     *
     * @return array{string, float, int} The text, its middle and its row.
     */
    private static function placeLabel (BarBracket $bracket, float $middle, float $pictureWidth, array &$ends): array
    {
        $full = $bracket->detail === ''
                ? $bracket->label
                : "$bracket->label · $bracket->detail";
        foreach (array_unique ([$full, $bracket->label]) as $text)
        {
            $half = TextMeasure::width ($text, self::LABEL_SIZE) / 2;
            if (2 * ($half + Frame::EDGE) > $pictureWidth)
            {
                continue;
            }

            $at = max ($half + Frame::EDGE, min ($pictureWidth - $half - Frame::EDGE, $middle));
            foreach ([0, 1] as $row)
            {
                if ($at - $half >= ($ends [$row] ?? -INF) + self::LABEL_GAP)
                {
                    $ends [$row] = $at + $half;

                    return [$text, $at, $row];
                }
            }
        }

        return ['', $middle, 0];
    }

    private static function colour (VariableBar $bar): string
    {
        return $bar->warning
               ? Palette::WARNING
               : Palette::series (0);
    }
}
