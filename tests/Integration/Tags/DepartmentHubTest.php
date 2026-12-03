<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Statamic\Entries\Entry;
use Statamic\Entries\EntryCollection;
use Statamic\Facades\Site;
use Statamic\Fields\Value;
use Statamic\Sites\Site as SiteModel;
use UAMSWeb\Aether\Shared\Contracts\DepartmentHubOrganizationLookup;
use UAMSWeb\Aether\Shared\Contracts\DepartmentHubPeopleLookup;
use UAMSWebAetherPosts\Services\Posts\NewsSpringboardService;
use UAMSWebAetherPosts\Tags\DepartmentHub;

covers(DepartmentHub::class);

/**
 * Wiring coverage for the `department_hub` tag: how it reads the organization and the leadership
 * through the `aether-shared` contracts and hands the magazine its inputs.
 *
 * The magazine's own query behavior is `NewsSpringboardService`'s, covered with its service tests.
 * Here the contracts and the service are stubs that record what the tag asked of them, and the tag
 * is called directly because `Antlers::parse` renders nothing for any tag in this test environment.
 *
 * Helpers are prefixed `departmentHub*` so they never collide with another file's helpers.
 *
 * Mutation: 100% on UAMSWebAetherPosts\Tags\DepartmentHub.
 *
 * @command  vendor/bin/pest tests/Integration/Tags/DepartmentHubTest.php
 */

/** Make the current site resolve to a site with the given handle. */
function departmentHubSite(string|int $handle): void
{
    Site::shouldReceive('current')->andReturn(new SiteModel($handle, ['name' => 'Hub', 'url' => '/', 'locale' => 'en_US']));
}

/** An organization entry with the given id, or none. */
function departmentHubOrg(?string $id): Entry
{
    $entry = new Entry;
    if ($id !== null) {
        $entry->id($id);
    }

    return $entry;
}

/**
 * Build the given number of empty post entries.
 *
 * @return Collection<int, Entry>
 */
function departmentHubPosts(int $count): Collection
{
    return Collection::times($count, static fn (): Entry => new Entry);
}

/**
 * Bind an organization lookup that answers with the given entry and records the site it was asked
 * about.
 *
 * @param  ArrayObject<string, mixed>  $seen
 */
function departmentHubOrganizationLookup(?Entry $organization, ArrayObject $seen): void
{
    app()->instance(DepartmentHubOrganizationLookup::class, new readonly class($organization, $seen) implements DepartmentHubOrganizationLookup
    {
        /**
         * @param  ArrayObject<string, mixed>  $seen
         */
        public function __construct(private ?Entry $stubbed, private ArrayObject $seen) {}

        public function organization(string $siteHandle): ?Entry
        {
            $this->seen['site'] = $siteHandle;

            return $this->stubbed;
        }
    });
}

/**
 * Bind a people lookup whose leadership is the given number of copies of the organization, and which
 * records that the roster method was never the one asked.
 *
 * @param  ArrayObject<string, mixed>  $seen
 */
function departmentHubPeopleLookup(int $leaders, ArrayObject $seen): void
{
    app()->instance(DepartmentHubPeopleLookup::class, new readonly class($leaders, $seen) implements DepartmentHubPeopleLookup
    {
        /**
         * @param  ArrayObject<string, mixed>  $seen
         */
        public function __construct(private int $leaders, private ArrayObject $seen) {}

        public function resolvePeople(Entry $organization): EntryCollection
        {
            $this->seen['roster_asked'] = true;

            return new EntryCollection([$organization]);
        }

        public function resolveLeadership(Entry $organization): EntryCollection
        {
            $this->seen['leadership_for'] = $organization;

            return new EntryCollection(array_fill(0, $this->leaders, $organization));
        }
    });
}

/**
 * Bind the magazine service to a stub that records its arguments.
 *
 * @param  ArrayObject<string, mixed>  $seen
 * @param  Collection<int, Entry>|null  $lead
 * @param  array<int, array{type: string, heading: ?string, posts: Collection<int, Entry>}>  $sections
 */
function departmentHubMagazine(ArrayObject $seen, ?Collection $lead = null, array $sections = []): void
{
    app()->instance(NewsSpringboardService::class, new class($lead ?? new Collection, $sections, $seen) extends NewsSpringboardService
    {
        /**
         * @param  Collection<int, Entry>  $lead
         * @param  ArrayObject<string, mixed>  $seen
         * @param  array<int, array{type: string, heading: ?string, posts: Collection<int, Entry>}>  $sections
         */
        public function __construct(private readonly Collection $lead, private readonly array $sections, private readonly ArrayObject $seen) {}

        public function resolveDepartmentMagazine(array $config, array $organizationIds, string $currentSiteHandle): array
        {
            $this->seen['config'] = $config;
            $this->seen['ids'] = $organizationIds;
            $this->seen['magazine_site'] = $currentSiteHandle;

            return ['lead' => $this->lead, 'sections' => $this->sections];
        }
    });
}

/**
 * Stub the organization lookup, the people lookup and the magazine, returning the record of what each
 * was asked.
 *
 * @param  Collection<int, Entry>|null  $lead
 * @param  array<int, array{type: string, heading: ?string, posts: Collection<int, Entry>}>  $sections
 * @return ArrayObject<string, mixed>
 */
function departmentHubStubs(?Entry $organization, ?Collection $lead = null, array $sections = [], int $leaders = 0): ArrayObject
{
    $seen = new ArrayObject;
    departmentHubOrganizationLookup($organization, $seen);
    departmentHubPeopleLookup($leaders, $seen);
    departmentHubMagazine($seen, $lead, $sections);

    return $seen;
}

/**
 * Run the tag with the given parameters and context.
 *
 * @param  array<array-key, mixed>  $params
 * @param  array<array-key, mixed>  $context
 * @return array<string, mixed>
 */
function departmentHubRun(array $params = [], array $context = []): array
{
    $tag = new DepartmentHub;
    $tag->setContext($context);
    $tag->setParameters($params);

    return $tag->index();
}

it('degrades to the base rung, without a magazine, when the site is not a hub', function (): void {
    departmentHubSite('hub-site');
    $seen = departmentHubStubs(null);

    $result = departmentHubRun();

    expect($seen['site'])->toBe('hub-site')
        ->and($seen->offsetExists('config'))->toBeFalse()
        ->and($seen->offsetExists('leadership_for'))->toBeFalse()
        ->and($result['is_hub'])->toBeFalse()
        ->and($result['has_people'])->toBeFalse()
        ->and($result['no_results'])->toBeTrue()
        ->and($result['lead'])->toBeEmpty()
        ->and($result['sections'])->toBe([])
        ->and($result['leadership'])->toBeEmpty();
});

it('degrades to the base rung when the host binds no organization lookup', function (): void {
    departmentHubSite('hub-site');
    $seen = new ArrayObject;
    departmentHubPeopleLookup(2, $seen);
    departmentHubMagazine($seen);

    $result = departmentHubRun();

    expect($result['is_hub'])->toBeFalse()
        ->and($result['no_results'])->toBeTrue()
        ->and($seen->offsetExists('config'))->toBeFalse()
        ->and($seen->offsetExists('leadership_for'))->toBeFalse();
});

it('hands the magazine the organization id and the current site', function (): void {
    departmentHubSite('hub-site');
    $organization = departmentHubOrg('org-a');
    $seen = departmentHubStubs($organization);

    $result = departmentHubRun();

    expect($seen['site'])->toBe('hub-site')
        ->and($seen['ids'])->toBe(['org-a'])
        ->and($seen['magazine_site'])->toBe('hub-site')
        ->and($result['is_hub'])->toBeTrue()
        ->and($result['organization'])->toBe($organization);
});

it('hands the lookup and the magazine an empty handle when the site handle is not a string', function (): void {
    departmentHubSite(7);
    $seen = departmentHubStubs(departmentHubOrg('org-a'));

    departmentHubRun();

    expect($seen['site'])->toBe('')
        ->and($seen['magazine_site'])->toBe('');
});

it('hands the magazine no organization ids when the organization has no usable id', function (?string $id): void {
    $seen = departmentHubStubs(departmentHubOrg($id));

    departmentHubRun();

    expect($seen['ids'])->toBe([]);
})->with([
    'no id' => [null],
    'empty id' => [''],
]);

it('reads the lead count from the parameter, then the context, then the default', function (array $params, array $context, int $expected): void {
    $seen = departmentHubStubs(departmentHubOrg('org-a'));

    departmentHubRun($params, $context);

    expect($seen['config'])->toBe(['lead_count' => $expected]);
})->with([
    'parameter' => [['lead_count' => '2'], ['lead_count' => 4], 2],
    'context scalar' => [[], ['lead_count' => 3], 3],
    'context value wrapper' => [[], ['lead_count' => new Value(4)], 4],
    'numeric string truncated' => [['lead_count' => '3.7'], [], 3],
    'fraction below one' => [['lead_count' => '0.5'], [], NewsSpringboardService::DEFAULT_LEAD_COUNT],
    'one' => [['lead_count' => 1], [], 1],
    'zero' => [['lead_count' => 0], [], NewsSpringboardService::DEFAULT_LEAD_COUNT],
    'negative' => [['lead_count' => -2], [], NewsSpringboardService::DEFAULT_LEAD_COUNT],
    'non-numeric' => [['lead_count' => 'many'], [], NewsSpringboardService::DEFAULT_LEAD_COUNT],
    'absent' => [[], [], NewsSpringboardService::DEFAULT_LEAD_COUNT],
]);

it('reports people only when the leadership is not empty', function (int $leaders, bool $expected): void {
    departmentHubStubs(departmentHubOrg('org-a'), leaders: $leaders);

    $result = departmentHubRun();

    expect($result['has_people'])->toBe($expected)
        ->and($result['leadership'])->toHaveCount($leaders);
})->with([
    'no leaders' => [0, false],
    'one leader' => [1, true],
]);

it('reads the people zone from the leadership method, never the fuller roster', function (): void {
    $organization = departmentHubOrg('org-a');
    $seen = departmentHubStubs($organization, leaders: 2);

    departmentHubRun();

    expect($seen['leadership_for'])->toBe($organization)
        ->and($seen->offsetExists('roster_asked'))->toBeFalse();
});

it('renders a hub with no people zone when the host binds no people lookup', function (): void {
    $seen = new ArrayObject;
    departmentHubOrganizationLookup(departmentHubOrg('org-a'), $seen);
    departmentHubMagazine($seen, departmentHubPosts(1));

    $result = departmentHubRun();

    expect($result['is_hub'])->toBeTrue()
        ->and($result['has_people'])->toBeFalse()
        ->and($result['leadership'])->toBeEmpty()
        ->and($result['no_results'])->toBeFalse();
});

it('reports no results only when the lead and every section are empty', function (int $leadSize, int $firstSection, int $secondSection, bool $expected): void {
    $lead = departmentHubPosts($leadSize);
    $sections = [
        ['type' => 'news', 'heading' => null, 'posts' => departmentHubPosts($firstSection)],
        ['type' => 'feature', 'heading' => 'Features', 'posts' => departmentHubPosts($secondSection)],
    ];
    departmentHubStubs(departmentHubOrg('org-a'), $lead, $sections);

    $result = departmentHubRun();

    expect($result['no_results'])->toBe($expected)
        ->and($result['lead'])->toBe($lead)
        ->and($result['sections'])->toBe($sections);
})->with([
    'nothing' => [0, 0, 0, true],
    'a lead' => [1, 0, 0, false],
    'the first section has posts' => [0, 1, 0, false],
    'only a later section has posts' => [0, 0, 1, false],
    'a lead and sections with posts' => [2, 1, 1, false],
]);
