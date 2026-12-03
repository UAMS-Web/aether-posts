<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use Statamic\Facades\Site;
use Statamic\Fields\LabeledValue;
use Statamic\Sites\Site as SiteObject;
use UAMSWebAetherPosts\Services\Posts\NewsSyndicationQueryService;
use UAMSWebAetherPosts\Tags\UamsNews;

uses(MockeryPHPUnitIntegration::class);

covers(UamsNews::class);

/**
 * Narrow mutate coverage for the parameter normalization in UAMSWebAetherPosts\Tags\UamsNews.
 *
 * @command  vendor/bin/pest tests/Integration/Tags/UamsNewsMutationTest.php
 */

/**
 * Run the tag's list path and return what the query service was handed.
 *
 * @param  array<string, mixed>  $params  The tag parameters.
 * @return array{sources: array<mixed>, current: string, offset: mixed}
 */
function uamsNewsMutationRun(array $params): array
{
    $seen = ['sources' => [], 'current' => 'unset', 'offset' => 'unset'];

    /** @var NewsSyndicationQueryService&MockInterface $service */
    $service = Mockery::mock(NewsSyndicationQueryService::class);
    $service->shouldReceive('resolveSiteHandles')->once()->andReturnUsing(
        function (array $sources, string $current) use (&$seen): array {
            $seen['sources'] = $sources;
            $seen['current'] = $current;

            return ['news'];
        }
    );
    $service->shouldReceive('resolveCategoryLink')->andReturn(['name' => null, 'url' => null]);
    $service->shouldReceive('query')->once()->andReturnUsing(
        function (array $sites, array $categories, int $count, mixed $offset) use (&$seen): Collection {
            $seen['offset'] = $offset;

            return collect([]);
        }
    );
    app()->instance(NewsSyndicationQueryService::class, $service);

    $tag = app(UamsNews::class);
    $tag->setContext([]);
    $tag->setParameters(array_merge(['format' => 'grid'], $params));
    $tag->index();

    return $seen;
}

it('reads each source_sites shape to the stored handles', function (mixed $value, array $expected): void {
    expect(uamsNewsMutationRun(['source_sites' => $value])['sources'])->toBe($expected);
})->with([
    'a collection' => [collect(['news', 'current']), ['news', 'current']],
    'one handle' => ['news', ['news']],
    'an empty string' => ['', []],
    'a number' => [5, []],
    'an array with blanks and nulls' => [['news', '', null, 'current'], ['news', 'current']],
    'a checkboxes row by value' => [[['key' => 'k', 'value' => 'v', 'label' => 'L']], ['v']],
    'a checkboxes row by key only' => [[['key' => 'k']], ['k']],
    'a checkboxes row with a number' => [[['value' => 7]], ['7']],
    'a checkboxes row with a list value' => [[['value' => ['x']]], []],
    'a labeled value' => [[new LabeledValue('lv', 'Label')], ['lv']],
    'a labeled value with a number' => [[new LabeledValue(9, 'Nine')], ['9']],
    'a labeled value with a list' => [[new LabeledValue(['x'], 'List')], []],
    'an object with no value method' => [[new stdClass], []],
    'a raw number' => [[7], ['7']],
]);

it('passes an empty current handle when the site handle is not a string', function (): void {
    $site = Mockery::mock(SiteObject::class);
    $site->shouldReceive('handle')->andReturn(123);
    Site::shouldReceive('current')->andReturn($site);

    expect(uamsNewsMutationRun(['source_sites' => ['current']])['current'])->toBe('');
});

it('passes the current site handle when it is a string', function (): void {
    $site = Mockery::mock(SiteObject::class);
    $site->shouldReceive('handle')->andReturn('news');
    Site::shouldReceive('current')->andReturn($site);

    expect(uamsNewsMutationRun(['source_sites' => ['current']])['current'])->toBe('news');
});

it('reads the offset as a non-negative integer', function (mixed $offset, int $expected): void {
    expect(uamsNewsMutationRun(['offset' => $offset])['offset'])->toBe($expected);
})->with([
    'a numeric string' => ['2', 2],
    'a float' => [3.9, 3],
    'a negative number' => [-5, 0],
    'zero' => [0, 0],
    'text' => ['abc', 0],
]);

it('trims the format and the alias and accepts them as numbers', function (): void {
    $service = Mockery::mock(NewsSyndicationQueryService::class);
    $service->shouldReceive('findArticle')->with(null)->once()->andReturn(null);
    app()->instance(NewsSyndicationQueryService::class, $service);

    $tag = app(UamsNews::class);
    $tag->setContext([]);
    $tag->setParameters(['format' => '  full ', 'as' => 123]);

    $result = $tag->index();

    // A trimmed `full` took the single-article branch, and the numeric alias keyed the items
    expect($result)->toHaveKey(123)
        ->and($result['no_results'])->toBeTrue();
});

it('falls back to the default alias when the alias is blank', function (): void {
    $service = Mockery::mock(NewsSyndicationQueryService::class);
    $service->shouldReceive('findArticle')->once()->andReturn(null);
    app()->instance(NewsSyndicationQueryService::class, $service);

    $tag = app(UamsNews::class);
    $tag->setContext([]);
    $tag->setParameters(['format' => 'full', 'as' => '   ']);

    expect($tag->index())->toHaveKey('news_item');
});
