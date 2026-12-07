<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Statamic\Entries\Entry;
use Statamic\Fields\Blueprint;
use UAMSWebAetherPosts\Services\Posts\NewsSpringboardService;
use UAMSWebAetherPosts\Services\Posts\NewsSyndicationQueryService;

covers(NewsSpringboardService::class);

/**
 * Behavioral coverage for {@see NewsSpringboardService}: what it asks the query service for, in which
 * order and with which exclusions and offsets, and what it hands back.
 *
 * The query service is replaced by {@see NewsSpringboardServiceTestQueries}, which records every call
 * and answers from canned results, so each case pins the exact arguments the springboard passes. The
 * query service's own behavior is covered by its own test file.
 *
 * Helpers are prefixed `nsb*` so they never collide with another file's helpers.
 *
 * @command  vendor/bin/pest tests/Integration/Services/Posts/NewsSpringboardServiceTest.php
 */

/**
 * A query service that records each call and answers from canned results.
 */
class NewsSpringboardServiceTestQueries extends NewsSyndicationQueryService
{
    /** @var array<int, array{0: string, 1: array<int, mixed>}> Each call, as the method name and its arguments. */
    public array $calls = [];

    /** @var array<int, Collection<int, Entry>> The results `query()` returns, in call order. */
    public array $queryResults = [];

    /** @var Collection<int, Entry> The result `queryLead()` returns. */
    public Collection $leadResult;

    /** @var array<string, Collection<int, Entry>> The result `queryTypeSection()` returns, by blueprint. */
    public array $typeResults = [];

    public function __construct()
    {
        $this->leadResult = new Collection;
    }

    public function resolveSiteHandles(array $sources, string $currentSiteHandle): array
    {
        $this->calls[] = ['resolveSiteHandles', [$sources, $currentSiteHandle]];

        return ['sites:'.implode(',', $sources).'@'.$currentSiteHandle];
    }

    public function query(
        array $siteHandles,
        array $categoryIds,
        int $limit,
        int $offset,
        bool $requireFeaturedImage = false,
        string $format = '',
        array $excludeIds = []
    ): Collection {
        $this->calls[] = ['query', [$siteHandles, $categoryIds, $limit, $offset, $requireFeaturedImage, $format, $excludeIds]];

        return array_shift($this->queryResults) ?? new Collection;
    }

    public function queryLead(array $siteHandles, array $categoryIds, int $limit, array $excludeIds = [], array $organizationIds = []): Collection
    {
        $this->calls[] = ['queryLead', [$siteHandles, $categoryIds, $limit, $excludeIds, $organizationIds]];

        return $this->leadResult;
    }

    public function queryTypeSection(array $siteHandles, array $organizationIds, string $blueprint, int $offset, int $limit): Collection
    {
        $this->calls[] = ['queryTypeSection', [$siteHandles, $organizationIds, $blueprint, $offset, $limit]];

        return $this->typeResults[$blueprint] ?? new Collection;
    }

    public function resolveCategoryLink(array $categoryIds): array
    {
        $this->calls[] = ['resolveCategoryLink', [$categoryIds]];

        return ['name' => 'name:'.implode(',', $categoryIds), 'url' => 'url:'.implode(',', $categoryIds)];
    }
}

/**
 * A post entry with a fixed id and blueprint, built without a collection or a Stache.
 */
class NewsSpringboardServiceTestPost extends Entry
{
    public function __construct(private readonly mixed $fixedId, private readonly ?Blueprint $fixedBlueprint = null)
    {
        parent::__construct();
    }

    public function id(mixed $id = null): mixed
    {
        return $this->fixedId;
    }

    public function blueprint(mixed $blueprint = null): mixed
    {
        return $this->fixedBlueprint;
    }
}

/** A post with the given id and, when given, a blueprint of that handle. */
function nsbPost(mixed $id, ?string $type = null): NewsSpringboardServiceTestPost
{
    $blueprint = null;
    if ($type !== null) {
        $blueprint = new Blueprint;
        $blueprint->setHandle($type);
    }

    return new NewsSpringboardServiceTestPost($id, $blueprint);
}

/**
 * A collection of the given posts.
 *
 * @return Collection<int, Entry>
 */
function nsbPosts(Entry ...$posts): Collection
{
    return new Collection(array_values($posts));
}

/** The springboard over a fresh recording query service. */
function nsbService(NewsSpringboardServiceTestQueries $queries): NewsSpringboardService
{
    return new NewsSpringboardService($queries);
}

/**
 * The arguments of each recorded call to one method, in order.
 *
 * @return array<int, array<int, mixed>>
 */
function nsbCalls(NewsSpringboardServiceTestQueries $queries, string $method): array
{
    $calls = [];
    foreach ($queries->calls as [$name, $arguments]) {
        if ($name === $method) {
            $calls[] = $arguments;
        }
    }

    return $calls;
}

// ---------------------------------------------------------------------------
// The defaults
// ---------------------------------------------------------------------------

it('defaults a section to 4 posts and a lead to 5', function (): void {
    expect(NewsSpringboardService::DEFAULT_COUNT)->toBe(4)
        ->and(NewsSpringboardService::DEFAULT_LEAD_COUNT)->toBe(5);
});

// ---------------------------------------------------------------------------
// resolveSections()
// ---------------------------------------------------------------------------

it('returns no section for no section config', function (): void {
    $queries = new NewsSpringboardServiceTestQueries;

    expect(nsbService($queries)->resolveSections([], 'default'))->toBe([])
        ->and($queries->calls)->toBe([]);
});

it('queries each section with its own sources, categories and count, and nothing else set', function (): void {
    $queries = new NewsSpringboardServiceTestQueries;

    nsbService($queries)->resolveSections([
        ['heading' => 'One', 'category' => ['cat-a'], 'count' => 2, 'source_sites' => ['news', 'current']],
    ], 'dept');

    expect(nsbCalls($queries, 'resolveSiteHandles'))->toBe([[['news', 'current'], 'dept']])
        ->and(nsbCalls($queries, 'query'))->toBe([[['sites:news,current@dept'], ['cat-a'], 2, 0, false, '', []]])
        ->and(nsbCalls($queries, 'resolveCategoryLink'))->toBe([[['cat-a']]]);
});

it('fills in an omitted category, count, source and heading', function (): void {
    $queries = new NewsSpringboardServiceTestQueries;

    $sections = nsbService($queries)->resolveSections([[]], 'default');

    expect(nsbCalls($queries, 'resolveSiteHandles'))->toBe([[[], 'default']])
        ->and(nsbCalls($queries, 'query'))->toBe([[['sites:@default'], [], 4, 0, false, '', []]])
        ->and($sections[0]['heading'])->toBeNull();
});

it('returns each section with its heading, posts and category link, in order', function (): void {
    $queries = new NewsSpringboardServiceTestQueries;
    $first = nsbPosts(nsbPost('p1'));
    $second = nsbPosts(nsbPost('p2'));
    $queries->queryResults = [$first, $second];

    $sections = nsbService($queries)->resolveSections([
        ['heading' => 'First', 'category' => ['cat-a']],
        ['heading' => 'Second', 'category' => ['cat-b']],
    ], 'default');

    expect($sections)->toBe([
        ['heading' => 'First', 'posts' => $first, 'category_name' => 'name:cat-a', 'category_url' => 'url:cat-a'],
        ['heading' => 'Second', 'posts' => $second, 'category_name' => 'name:cat-b', 'category_url' => 'url:cat-b'],
    ]);
});

it("excludes the pre-surfaced ids and every earlier section's posts from each later section", function (): void {
    $queries = new NewsSpringboardServiceTestQueries;
    $queries->queryResults = [
        nsbPosts(nsbPost('p1'), nsbPost(''), nsbPost(7), nsbPost('p2')),
        nsbPosts(nsbPost('p3')),
        nsbPosts(),
    ];

    nsbService($queries)->resolveSections([[], [], []], 'default', ['lead-1', '', 'lead-2']);

    $excluded = array_map(fn (array $arguments): mixed => $arguments[6], nsbCalls($queries, 'query'));

    expect($excluded)->toBe([
        ['lead-1', 'lead-2'],
        ['lead-1', 'lead-2', 'p1', 'p2'],
        ['lead-1', 'lead-2', 'p1', 'p2', 'p3'],
    ]);
});

// ---------------------------------------------------------------------------
// resolveMagazine()
// ---------------------------------------------------------------------------

it('leads with a newsroom-wide lead and seeds the sections with its post ids', function (): void {
    $queries = new NewsSpringboardServiceTestQueries;
    $queries->leadResult = nsbPosts(nsbPost('lead-1'), nsbPost(''), nsbPost(9), nsbPost('lead-2'));

    $section = nsbPosts(nsbPost('p1'));
    $queries->queryResults = [$section];

    $magazine = nsbService($queries)->resolveMagazine([
        'lead_count' => 3,
        'lead_sources' => ['news'],
        'sections' => [['heading' => 'Research', 'category' => ['cat-r'], 'source_sites' => ['other']]],
    ], 'default');

    expect(nsbCalls($queries, 'queryLead'))->toBe([[['sites:news@default'], [], 3, [], []]])
        ->and(nsbCalls($queries, 'query')[0][6])->toBe(['lead-1', 'lead-2'])
        ->and($magazine)->toBe([
            'lead' => $queries->leadResult,
            'sections' => [
                ['heading' => 'Research', 'posts' => $section, 'category_name' => 'name:cat-r', 'category_url' => 'url:cat-r'],
            ],
        ]);
});

it('fills in an omitted lead size, lead source and section list', function (): void {
    $queries = new NewsSpringboardServiceTestQueries;

    $magazine = nsbService($queries)->resolveMagazine([], 'default');

    expect(nsbCalls($queries, 'resolveSiteHandles'))->toBe([[[], 'default']])
        ->and(nsbCalls($queries, 'queryLead'))->toBe([[['sites:@default'], [], 5, [], []]])
        ->and(nsbCalls($queries, 'query'))->toBe([])
        ->and($magazine['sections'])->toBe([]);
});

// ---------------------------------------------------------------------------
// resolveDepartmentMagazine()
// ---------------------------------------------------------------------------

it("queries an org-filtered lead, then each type section past that type's lead posts", function (): void {
    $queries = new NewsSpringboardServiceTestQueries;
    $queries->leadResult = nsbPosts(
        nsbPost('l1', 'post'),
        nsbPost('l2', 'video'),
        nsbPost('l3', 'post'),
        nsbPost('l4'),
    );
    $posts = nsbPosts(nsbPost('s1', 'post'));
    $videos = nsbPosts(nsbPost('s2', 'video'));
    $audio = nsbPosts(nsbPost('s3', 'audio'));
    $queries->typeResults = ['post' => $posts, 'video' => $videos, 'audio' => $audio];

    $hub = nsbService($queries)->resolveDepartmentMagazine([
        'lead_count' => 6,
        'sources' => ['current'],
        'section_types' => [
            ['type' => 'post', 'heading' => 'News', 'count' => 2],
            ['type' => 'video', 'heading' => 'Video'],
            ['type' => 'audio'],
        ],
    ], ['org-a'], 'dept');

    expect(nsbCalls($queries, 'resolveSiteHandles'))->toBe([[['current'], 'dept']])
        ->and(nsbCalls($queries, 'queryLead'))->toBe([[['sites:current@dept'], [], 6, [], ['org-a']]])
        ->and(nsbCalls($queries, 'queryTypeSection'))->toBe([
            [['sites:current@dept'], ['org-a'], 'post', 2, 2],
            [['sites:current@dept'], ['org-a'], 'video', 1, 4],
            [['sites:current@dept'], ['org-a'], 'audio', 0, 4],
        ])
        ->and($hub)->toBe([
            'lead' => $queries->leadResult,
            'sections' => [
                ['type' => 'post', 'heading' => 'News', 'posts' => $posts],
                ['type' => 'video', 'heading' => 'Video', 'posts' => $videos],
                ['type' => 'audio', 'heading' => null, 'posts' => $audio],
            ],
        ]);
});

it('fills in the lead size, the news and current sources and the four post types', function (): void {
    $queries = new NewsSpringboardServiceTestQueries;

    nsbService($queries)->resolveDepartmentMagazine([], [], 'dept');

    expect(nsbCalls($queries, 'resolveSiteHandles'))->toBe([[['news', 'current'], 'dept']])
        ->and(nsbCalls($queries, 'queryLead'))->toBe([[['sites:news,current@dept'], [], 5, [], []]])
        ->and(nsbCalls($queries, 'queryTypeSection'))->toBe([
            [['sites:news,current@dept'], [], 'post', 0, 4],
            [['sites:news,current@dept'], [], 'video', 0, 4],
            [['sites:news,current@dept'], [], 'audio', 0, 4],
            [['sites:news,current@dept'], [], 'news_release', 0, 4],
        ]);
});

it('heads the four default sections News, Videos, Podcasts and News Releases', function (): void {
    $queries = new NewsSpringboardServiceTestQueries;
    foreach (['post', 'video', 'audio', 'news_release'] as $type) {
        $queries->typeResults[$type] = nsbPosts(nsbPost('x-'.$type, $type));
    }

    $hub = nsbService($queries)->resolveDepartmentMagazine([], [], 'dept');

    $headings = array_map(fn (array $section): array => [$section['type'], $section['heading']], $hub['sections']);

    expect($headings)->toBe([
        ['post', 'News'],
        ['video', 'Videos'],
        ['audio', 'Podcasts'],
        ['news_release', 'News Releases'],
    ]);
});

it('drops a type section with fewer posts than the threshold', function (?int $threshold, array $expected): void {
    $queries = new NewsSpringboardServiceTestQueries;
    $queries->typeResults = [
        'one' => nsbPosts(nsbPost('a')),
        'two' => nsbPosts(nsbPost('b'), nsbPost('c')),
    ];

    $types = [['type' => 'none'], ['type' => 'one'], ['type' => 'two']];
    $config = $threshold === null
        ? ['section_types' => $types]
        : ['section_types' => $types, 'section_threshold' => $threshold];
    $hub = nsbService($queries)->resolveDepartmentMagazine($config, [], 'dept');

    expect(array_map(fn (array $section): string => $section['type'], $hub['sections']))->toBe($expected);
})->with([
    'no threshold, so at least one post' => [null, ['one', 'two']],
    'a threshold of 0, read as 1' => [0, ['one', 'two']],
    'a threshold of 1' => [1, ['one', 'two']],
    'a threshold of 2' => [2, ['two']],
    'a threshold of 3' => [3, []],
]);
