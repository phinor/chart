<?php

declare(strict_types=1);

/** @param list<string> $tags */
function nextVersion (array $tags, string $part): string
{
    $file = (string) tempnam (sys_get_temp_dir (), 'tags');
    file_put_contents ($file, implode ("\n", $tags) . "\n");
    exec ('bash ' . escapeshellarg (dirname (__DIR__) . '/tools/next-version.sh') . ' ' . escapeshellarg ($part) . ' < ' . escapeshellarg ($file) . ' 2>/dev/null', $lines, $status);
    unlink ($file);

    return $status === 0 ? implode ("\n", $lines) : 'failed';
}

it ('chooses the next version', function (array $tags, string $part, string $expected): void
{
    expect (nextVersion ($tags, $part))->toBe ($expected);
})->with ([
    'the first'                => [[], 'patch', 'v0.1.0'],
    'the first, as major'      => [[], 'major', 'v1.0.0'],
    'patch'                    => [['v0.1.0'], 'patch', 'v0.1.1'],
    'minor'                    => [['v0.1.7'], 'minor', 'v0.2.0'],
    'major'                    => [['v0.2.3'], 'major', 'v1.0.0'],
    'ten comes after nine'     => [['v0.1.10', 'v0.1.9', 'v0.1.2'], 'patch', 'v0.1.11'],
    'other tags do not count'  => [['v0.1.1', 'v9.0.0-beta', 'latest', 'v2'], 'patch', 'v0.1.2'],
    'an unknown part'          => [['v0.1.0'], 'huge', 'failed'],
]);
