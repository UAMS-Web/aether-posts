<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Facades\Site;
use Statamic\Fields\Value;
use Statamic\Sites\Site as SiteObject;
use UAMSWebAetherPosts\Services\Posts\NewsSpringboardService;
use UAMSWebAetherPosts\Tags\NewsHome;

uses(MockeryPHPUnitIntegration::class);

covers(NewsHome::class);

/**
 * Behavioral coverage for `{{ news_home }}`: the configuration it hands
 * {@see NewsSpringboardService::resolveMagazine()} (the lead count and sections, read from a
 * parameter ahead of the home entry's own field), and the `no_results` flag it derives from the
 * result. The service is a mock, so each case asserts the exact call.
 *
 * @command  vendor/bin/pest tests/Integration/Tags/NewsHomeTest.php
 */
beforeEach(function (): void {
    $site = Mockery::mock(SiteObject::class);
    $site->shouldReceive('handle')->andReturn('news');
    Site::shouldReceive('current')->andReturn($site);
});

/**
 * Run the tag against a service that expects the given config and returns the given magazine.
 *
 * @param  array<string, mixed>  $params
 * @param  array<string, mixed>  $context
 * @param  array<string, mixed>  $expectedConfig
 * @param  array<string, mixed>  $magazine
 * @return array<string, mixed>
 */
function newsHomeRun(array $params, array $context, array $expectedConfig, array $magazine = []): array
{
    $service = Mockery::mock(NewsSpringboardService::class);
    $service->shouldReceive('resolveMagazine')
        ->once()
        ->with($expectedConfig, 'news')
        ->andReturn($magazine + ['lead' => collect(), 'sections' => []]);
    app()->instance(NewsSpringboardService::class, $service);

    $tag = new NewsHome;
    $tag->setContext($context);
    $tag->setParameters($params);

    return $tag->index();
}

/**
 * The config the tag hands the service for a lead count and a list of section configs.
 *
 * @param  array<int, array<string, mixed>>  $sections
 * @return array<string, mixed>
 */
function newsHomeConfig(int $leadCount, array $sections = []): array
{
    return ['lead_count' => $leadCount, 'lead_sources' => [], 'sections' => $sections];
}

it('hands the service a newsroom-wide lead and the normalized sections', function (): void {
    $grid = [['section_heading' => 'Research', 'category' => ['cat-a'], 'count' => 3]];

    newsHomeRun([], ['sections' => $grid, 'lead_count' => 2], newsHomeConfig(2, [
        ['heading' => 'Research', 'category' => ['cat-a'], 'count' => 3],
    ]));
});

it('reads the lead count and sections from a parameter ahead of the entry field', function (): void {
    newsHomeRun(
        ['lead_count' => 3, 'sections' => [['section_heading' => 'From param']]],
        ['lead_count' => 8, 'sections' => [['section_heading' => 'From context']]],
        newsHomeConfig(3, [['heading' => 'From param', 'category' => [], 'count' => 4]]),
    );
});

it('unwraps an augmented entry field before reading it', function (): void {
    newsHomeRun([], ['lead_count' => new Value('6')], newsHomeConfig(6));
});

it('keeps a positive lead count and falls back to the default for anything else', function (mixed $leadCount, int $expected): void {
    newsHomeRun(['lead_count' => $leadCount], [], newsHomeConfig($expected));
})->with([
    'one' => [1, 1],
    'a numeric string' => ['4', 4],
    'zero' => [0, 5],
    'minus one' => [-1, 5],
    'a non-numeric string' => ['many', 5],
    'absent' => [null, 5],
]);

it('returns the lead and sections, with no_results false when the lead has posts', function (): void {
    $lead = collect(['lead-post']);
    $sections = [['heading' => 'Research', 'posts' => collect(), 'category_name' => null, 'category_url' => null]];

    expect(newsHomeRun([], [], newsHomeConfig(5), ['lead' => $lead, 'sections' => $sections]))
        ->toBe(['lead' => $lead, 'sections' => $sections, 'no_results' => false]);
});

it('sets no_results only when neither the lead nor any section has posts', function (array $lead, array $sectionPosts, bool $expected): void {
    $sections = [];
    foreach ($sectionPosts as $posts) {
        /** @var list<string> $posts */
        $sections[] = ['heading' => null, 'posts' => collect($posts), 'category_name' => null, 'category_url' => null];
    }

    $result = newsHomeRun([], [], newsHomeConfig(5), ['lead' => new Collection($lead), 'sections' => $sections]);

    expect($result['no_results'])->toBe($expected);
})->with([
    'nothing anywhere' => [[], [[], []], true],
    'no sections' => [[], [], true],
    'a later section has posts' => [[], [[], ['post']], false],
    'only the lead has posts' => [['post'], [], false],
]);
