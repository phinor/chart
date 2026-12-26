<?php

declare(strict_types=1);

const OPEN_SANS      = __DIR__ . '/fixtures/opensans.ttf';
const OPEN_SANS_BOLD = __DIR__ . '/fixtures/opensansb.ttf';

/**
 * The shapes of a type, and of a CSS class when one is given.
 *
 * @template T of Phinor\Chart\Drawing\Shape
 *
 * @param class-string<T> $type
 *
 * @return list<T>
 */
function shapesOf (Phinor\Chart\Drawing\Drawing $drawing, string $type, ?string $class = null): array
{
    return array_values (array_filter ($drawing->shapes, static fn (object $shape): bool => $shape instanceof $type && ($class === null || $shape->class === $class)));
}

/** @return list<string> */
function textsOf (Phinor\Chart\Drawing\Drawing $drawing, string $class): array
{
    return array_map (static fn (Phinor\Chart\Drawing\Text $text): string => $text->text, shapesOf ($drawing, Phinor\Chart\Drawing\Text::class, $class));
}

/**
 * Compares with a saved picture. UPDATE_SAMPLES=1 saves the new one; look at it before you commit it.
 */
function expectSample (string $name, string $svg): void
{
    $file = __DIR__ . "/samples/$name.svg";
    if (getenv ('UPDATE_SAMPLES') === '1')
    {
        file_put_contents ($file, $svg . "\n");
    }

    expect ($svg . "\n" === (string) @file_get_contents ($file))->toBeTrue ("The picture differs from tests/samples/$name.svg");
}

/** Every text lies inside the picture. */
function expectTextInside (Phinor\Chart\Drawing\Drawing $drawing): void
{
    foreach (shapesOf ($drawing, Phinor\Chart\Drawing\Text::class) as $text)
    {
        $width = Phinor\Chart\Layout\TextMeasure::width ($text->text, $text->size, $text->bold);
        [$before, $after] = match ($text->anchor)
        {
            Phinor\Chart\Drawing\Anchor::Start  => [0, $width],
            Phinor\Chart\Drawing\Anchor::Middle => [$width / 2, $width / 2],
            Phinor\Chart\Drawing\Anchor::End    => [$width, 0],
        };
        [$low, $high, $limit] = $text->upright
                                ? [$text->at->y - $after, $text->at->y + $before, $drawing->size->height]
                                : [$text->at->x - $before, $text->at->x + $after, $drawing->size->width];
        expect ($low)->toBeGreaterThanOrEqual (-0.01, $text->text)->and ($high)->toBeLessThanOrEqual ($limit + 0.01, $text->text);
    }
}
