<?php

declare(strict_types=1);

namespace Phinor\Chart\Layout;

use Phinor\Chart\Drawing\Anchor;
use Phinor\Chart\Drawing\Point;
use Phinor\Chart\Drawing\Text;
use Phinor\Chart\Palette;

/**
 * The labels under the plot. They stand on one line if they fit, else on two, else upright, else upright with some left out.
 *
 * @internal
 */
final readonly class CategoryLabels
{
    public const float SIZE = 11;

    private const float LINE = 14;

    /**
     * The least distance between upright labels.
     */
    private const float UPRIGHT_ROOM = 13;

    /**
     * The least distance between labels that are not evenly spaced.
     */
    private const float BETWEEN = 10;

    /**
     * @param array<int, list<string>> $lines The lines of each label, keyed by category.
     * @param list<float>              $x
     */
    private function __construct (private array $lines, private array $x, private bool $upright, public float $height) {}

    /**
     * @param list<string> $labels
     * @param list<float>  $x
     */
    public static function place (array $labels, array $x, float $slot, float $pictureWidth, float $maxHeight): self
    {
        $rooms = array_map (static fn (float $at): float => max (0.0, min ($slot - 6, 2 * min ($at, $pictureWidth - $at) - 2 * Frame::EDGE)), $x);
        foreach ([1, 2] as $count)
        {
            $lines = [];
            foreach ($labels as $index => $label)
            {
                $lines [$index] = TextMeasure::wrap ($label, self::SIZE, $rooms [$index], $count);
            }
            $fitting = array_filter ($lines, static fn (?array $one): bool => $one !== null);
            if (count ($fitting) === count ($labels))
            {
                return new self ($fitting, $x, false, 6 + self::LINE * max ([1, ...array_map (count (...), $fitting)]));
            }
        }

        // A single label has the whole width, so shortening it reads better than turning it.
        if (count ($labels) === 1)
        {
            return new self ([[TextMeasure::fit ($labels [0], self::SIZE, $rooms [0])]], $x, false, 6 + self::LINE);
        }

        $step  = max (1, (int) ceil (self::UPRIGHT_ROOM / $slot));
        $lines = [];
        $tall  = 0.0;
        foreach ($labels as $index => $label)
        {
            if ($index % $step === 0)
            {
                $text           = TextMeasure::fit ($label, self::SIZE, $maxHeight);
                $lines [$index] = [$text];
                $tall           = max ($tall, TextMeasure::width ($text, self::SIZE));
            }
        }

        return new self ($lines, $x, true, $tall + 8);
    }

    /**
     * Labels at uneven distances, on one line. A label that would touch the one before it is left out, but the last one stays.
     *
     * @param list<string> $labels
     * @param list<float>  $x
     */
    public static function thin (array $labels, array $x, float $pictureWidth): self
    {
        $lines = [];
        $kept  = [];
        foreach ($labels as $index => $label)
        {
            $text       = TextMeasure::fit ($label, self::SIZE, $pictureWidth / 2);
            $half       = TextMeasure::width ($text, self::SIZE) / 2;
            $x [$index] = max ($half + Frame::EDGE, min ($pictureWidth - $half - Frame::EDGE, $x [$index]));
            if ($index === count ($labels) - 1)
            {
                while ($kept !== [] && $x [$index] - $half < $kept [count ($kept) - 1] ['end'] + self::BETWEEN)
                {
                    unset ($lines [array_pop ($kept) ['index']]);
                }
            }
            if ($text !== '' && ($kept === [] || $x [$index] - $half >= $kept [count ($kept) - 1] ['end'] + self::BETWEEN))
            {
                $lines [$index] = [$text];
                $kept []        = ['index' => $index, 'end' => $x [$index] + $half];
            }
        }

        return new self ($lines, array_values ($x), false, 6 + self::LINE);
    }

    /**
     * @return list<Text>
     */
    public function shapes (float $plotBottom): array
    {
        $out = [];
        foreach ($this->lines as $index => $lines)
        {
            foreach ($lines as $row => $line)
            {
                $at = $this->upright
                      ? new Point ($this->x [$index] + self::SIZE / 3, $plotBottom + 8)
                      : new Point ($this->x [$index], $plotBottom + 20 + $row * self::LINE);
                $out [] = new Text ($at, $line, self::SIZE, Palette::MUTED, $this->upright ? Anchor::End : Anchor::Middle, upright: $this->upright, class: 'category');
            }
        }

        return $out;
    }
}
