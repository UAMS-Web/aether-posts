<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Statamic\Fields\Value;
use Statamic\Fields\Values;
use UAMSWebAetherPosts\Support\Statamic\NewsSectionGrid;

covers(NewsSectionGrid::class);

/**
 * Behavioral coverage for {@see NewsSectionGrid::normalize()}: each shape Antlers can hand the
 * `sections` grid in (a raw array, a `Value`, a `Collection`, rows as `Values` sets or plain
 * arrays, subfields wrapped in a `Value`), and the coercion of each row's heading, category and
 * count.
 *
 * @command  vendor/bin/pest tests/Unit/Support/Statamic/NewsSectionGridTest.php
 */
it('normalizes a plain array of plain rows to ordered section configs', function (): void {
    expect(NewsSectionGrid::normalize([
        ['section_heading' => 'Research', 'category' => ['cat-a', 'cat-b'], 'count' => 3],
        ['section_heading' => 'Education', 'category' => ['cat-c'], 'count' => 6],
    ]))->toBe([
        ['heading' => 'Research', 'category' => ['cat-a', 'cat-b'], 'count' => 3],
        ['heading' => 'Education', 'category' => ['cat-c'], 'count' => 6],
    ]);
});

it('unwraps a Value, then a Collection, to the row list', function (): void {
    $rows = [['section_heading' => 'Research', 'category' => ['cat-a'], 'count' => 2]];
    $expected = [['heading' => 'Research', 'category' => ['cat-a'], 'count' => 2]];

    expect(NewsSectionGrid::normalize(new Value($rows)))->toBe($expected)
        ->and(NewsSectionGrid::normalize(new Collection($rows)))->toBe($expected)
        ->and(NewsSectionGrid::normalize(new Value(new Collection($rows))))->toBe($expected);
});

it('returns no sections for a value that is not a row list', function (mixed $raw): void {
    expect(NewsSectionGrid::normalize($raw))->toBe([]);
})->with([
    'null' => [null],
    'a string' => ['sections'],
    'an empty Value' => [new Value(null)],
]);

it('returns no sections for an empty row list', function (): void {
    expect(NewsSectionGrid::normalize([]))->toBe([]);
});

it('reads a Values row through its array form, including Value-wrapped subfields', function (): void {
    $row = new Values([
        'section_heading' => new Value('Research'),
        'category' => ['cat-a'],
        'count' => new Value('5'),
    ]);

    expect(NewsSectionGrid::normalize([$row]))
        ->toBe([['heading' => 'Research', 'category' => ['cat-a'], 'count' => 5]]);
});

it('treats a field missing from a Values row, a plain row or a row of another type as absent', function (mixed $row): void {
    expect(NewsSectionGrid::normalize([$row]))
        ->toBe([['heading' => null, 'category' => [], 'count' => 4]]);
})->with([
    'a Values row' => [new Values([])],
    'a plain row' => [[]],
    'a string row' => ['row'],
]);

it('keeps a scalar heading as a string and drops an empty or non-scalar one', function (mixed $heading, ?string $expected): void {
    $sections = NewsSectionGrid::normalize([['section_heading' => $heading]]);

    expect($sections[0]['heading'])->toBe($expected);
})->with([
    'a string' => ['Research', 'Research'],
    'an integer zero' => [0, '0'],
    'a float' => [1.5, '1.5'],
    'true' => [true, '1'],
    'false' => [false, null],
    'an empty string' => ['', null],
    'an array' => [['Research'], null],
    'a Value-wrapped string' => [new Value('Research'), 'Research'],
]);

it('keeps a positive count and falls back to the default for anything else', function (mixed $count, int $expected): void {
    $sections = NewsSectionGrid::normalize([['count' => $count]]);

    expect($sections[0]['count'])->toBe($expected);
})->with([
    'a positive integer' => [3, 3],
    'a numeric string' => ['7', 7],
    'a fraction' => [3.7, 3],
    'one' => [1, 1],
    'zero' => [0, 4],
    'a zero string' => ['0', 4],
    'a negative integer' => [-2, 4],
    'minus one' => [-1, 4],
    'a non-numeric string' => ['many', 4],
    'a Value-wrapped integer' => [new Value(2), 2],
]);
