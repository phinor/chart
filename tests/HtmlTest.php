<?php

declare(strict_types=1);

use Phinor\Chart\Palette;

it ('writes a wide and a narrow drawing for a page', function (): void
{
    $html = longitudinalChart ()->toHtml ();
    [$wide, $narrow] = array_slice (explode ('<svg', $html), 1);

    expect ($html)->toStartWith ('<div class="chart-figure"><svg')
        ->toEndWith ('</svg></div>')
        ->and (substr_count ($html, '<svg'))->toBe (2)
        ->and ($wide)->toContain ('class="chart chart--wide"', 'width="860"', 'chart__name')
        ->and ($narrow)->toContain ('class="chart chart--narrow"', 'width="360"', 'chart__key')
        ->not->toContain ('chart__name')
        ->and ($html)->not->toMatch ('/\sid=|\sstyle=|<script/');
});

it ('has a rule in the dark stylesheet for every colour', function (): void
{
    $css = (string) file_get_contents (dirname (__DIR__) . '/assets/charts.css');
    expect ($css)->toContain ('.chart-dark .chart__surface ');
    foreach ([...Palette::SERIES, ...array_map (Palette::soft (...), Palette::SERIES), ...Palette::BANDS] as $colour)
    {
        expect ($css)->toContain ('.chart__fill--' . Palette::className ($colour) . ' ');
    }
    foreach ([...Palette::SERIES, Palette::INK, Palette::MUTED, Palette::GRID, Palette::BASELINE, Palette::SURFACE, Palette::WARNING] as $colour)
    {
        expect (Palette::className ($colour))->not->toBeNull ()
            ->and ($css)->toContain ('.chart__stroke--' . Palette::className ($colour) . ' ');
    }
});
