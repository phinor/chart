<?php

declare(strict_types=1);

namespace Phinor\Chart\Layout;

use Phinor\Chart\Drawing\Anchor;
use Phinor\Chart\Drawing\Hover;
use Phinor\Chart\Drawing\Rect;
use Phinor\Chart\Drawing\Text;

/**
 * An invisible area over a shortened text that gives the whole text as a tooltip. The text itself carries no tooltip,
 * because a program that turns SVG into something else may take a title inside a text for a part of it.
 *
 * @internal
 */
final class FullText
{
    /**
     * @return list<Rect> Nothing when the text was not shortened.
     */
    public static function area (Text $text, string $full): array
    {
        if ($text->text === mb_scrub ($full, 'UTF-8'))
        {
            return [];
        }

        $long   = max (8, TextMeasure::width ($text->text, $text->size, $text->bold));
        $tall   = $text->size + 4;
        $before = $long * match ($text->anchor)
        {
            Anchor::Start  => 0,
            Anchor::Middle => 0.5,
            Anchor::End    => 1,
        };
        $hover = new Hover ($full, []);

        return [$text->upright
            ? new Rect ($text->at->x - $text->size, $text->at->y + $before - $long, $tall, $long, null, class: 'full-text', hover: $hover)
            : new Rect ($text->at->x - $before, $text->at->y - $text->size, $long, $tall, null, class: 'full-text', hover: $hover)];
    }
}
