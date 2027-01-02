<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Statamic\Entries\Collection;
use Statamic\Entries\Entry as EntryObject;
use Statamic\Entries\EntryCollection;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use UAMSWeb\Aether\Shared\Contracts\DepartmentHubOrganizationLookup;
use UAMSWeb\Aether\Shared\Contracts\DepartmentHubPeopleLookup;
use UAMSWebAetherPosts\Tags\DepartmentHub;
use UAMSWebAetherPosts\Tests\Support\TemporaryPaths;

covers(DepartmentHub::class);

/**
 * Hub-site coverage for the `department_hub` tag over a real hub: a multisite Stache holding
 * `organizations`, `people`, `pages` and `posts` entries, so the magazine's query, the lead offset
 * and the augmented `lead_count` read run for real rather than against a stubbed service.
 *
 * `DepartmentHubTest` pins the tag's wiring with stubs. These cases pin what only a built hub shows:
 * the org filter, the type sections offset past the lead, and the hub entry's own `lead_count`. The
 * tag is called directly because `Antlers::parse` renders nothing for any tag in this test
 * environment. The organization and people lookups are the host's to bind, so each is a stub that
 * answers with real entries from the Stache.
 *
 * Helpers are prefixed `hubSite*` so they never collide with another file's helpers.
 *
 * @command  vendor/bin/pest tests/Integration/Tags/DepartmentHubSiteTest.php
 */

/** Create an `organizations` entry with the given id. */
function hubSiteOrg(string $id): EntryObject
{
    /** @var EntryObject $entry */
    $entry = Entry::make();
    /** @var EntryObject $entry */
    $entry = $entry->collection('organizations');
    /** @var EntryObject $entry */
    $entry = $entry->id($id);
    /** @var EntryObject $entry */
    $entry = $entry->slug($id);
    /** @var EntryObject $entry */
    $entry = $entry->locale('default');
    /** @var EntryObject $entry */
    $entry = $entry->published(true);
    /** @var EntryObject $entry */
    $entry = $entry->data(['title' => 'Org '.$id]);
    $entry->saveQuietly();

    return $entry;
}

/**
 * Create a published news post associated with the given organizations.
 *
 * @param  array<int, string>  $orgs
 */
function hubSitePost(string $id, string $blueprint, string $date, array $orgs): void
{
    /** @var EntryObject $entry */
    $entry = Entry::make();
    /** @var EntryObject $entry */
    $entry = $entry->collection('posts');
    /** @var EntryObject $entry */
    $entry = $entry->id($id);
    /** @var EntryObject $entry */
    $entry = $entry->slug($id);
    /** @var EntryObject $entry */
    $entry = $entry->locale('news');
    /** @var EntryObject $entry */
    $entry = $entry->blueprint($blueprint);
    /** @var EntryObject $entry */
    $entry = $entry->published(true);
    /** @var EntryObject $entry */
    $entry = $entry->date(Carbon::parse($date));
    /** @var EntryObject $entry */
    $entry = $entry->data(['title' => 'Post '.$id, 'related_organizations' => $orgs]);
    $entry->saveQuietly();
}

/** Create a `people` entry with the given id. */
function hubSitePerson(string $id): EntryObject
{
    /** @var EntryObject $entry */
    $entry = Entry::make();
    /** @var EntryObject $entry */
    $entry = $entry->collection('people');
    /** @var EntryObject $entry */
    $entry = $entry->id($id);
    /** @var EntryObject $entry */
    $entry = $entry->slug($id);
    /** @var EntryObject $entry */
    $entry = $entry->locale('default');
    /** @var EntryObject $entry */
    $entry = $entry->published(true);
    /** @var EntryObject $entry */
    $entry = $entry->data(['title' => 'Person '.$id]);
    $entry->saveQuietly();

    return $entry;
}

/**
 * Bind the organization and people lookups the host would bind, answering with the given entries.
 *
 * @param  EntryObject|null  $organization  The organization the site is the hub for, or null for no hub.
 * @param  array<int, EntryObject>  $leaders  The leadership the people lookup returns.
 */
function hubSiteBindLookups(?EntryObject $organization, array $leaders = []): void
{
    app()->instance(DepartmentHubOrganizationLookup::class, new readonly class($organization) implements DepartmentHubOrganizationLookup
    {
        public function __construct(private ?EntryObject $stubbed) {}

        public function organization(string $siteHandle): ?EntryObject
        {
            return $this->stubbed;
        }
    });

    app()->instance(DepartmentHubPeopleLookup::class, new readonly class($leaders) implements DepartmentHubPeopleLookup
    {
        /**
         * @param  array<int, EntryObject>  $leaders
         */
        public function __construct(private array $leaders) {}

        public function resolvePeople(EntryObject $organization): EntryCollection
        {
            return new EntryCollection($this->leaders);
        }

        public function resolveLeadership(EntryObject $organization): EntryCollection
        {
            return new EntryCollection($this->leaders);
        }
    });
}

/**
 * Run the tag with the given parameters and context.
 *
 * @param  array<array-key, mixed>  $params
 * @param  array<array-key, mixed>  $context
 * @return array<string, mixed>
 */
function hubSiteRun(array $params = [], array $context = []): array
{
    $tag = new DepartmentHub;
    $tag->setContext($context);
    $tag->setParameters($params);

    return $tag->index();
}

/**
 * The ids of the entries in a collection, in order. A value that is not a collection of entries with
 * string ids is a failure of the fixture or the tag, never an empty list.
 *
 * @param  mixed  $entries  A result key the tag returns as a collection of entries.
 * @return array<int, string>
 */
function hubSiteIds(mixed $entries): array
{
    if (! is_iterable($entries)) {
        throw new InvalidArgumentException('The tag result is not a collection of entries.');
    }

    $ids = [];
    foreach ($entries as $entry) {
        $id = $entry instanceof EntryObject ? $entry->id() : null;
        if (! is_string($id)) {
            throw new InvalidArgumentException('A tag result entry has no string id.');
        }

        $ids[] = $id;
    }

    return $ids;
}

/**
 * The ids of the posts in the section of the given type, or null when the result has no such section.
 *
 * @param  array<string, mixed>  $result
 * @return array<int, string>|null
 */
function hubSiteSectionIds(array $result, string $type): ?array
{
    /** @var array<int, array{type: string, posts: iterable<int, EntryObject>}> $sections */
    $sections = $result['sections'];
    foreach ($sections as $section) {
        if ($section['type'] === $type) {
            return hubSiteIds($section['posts']);
        }
    }

    return null;
}

beforeEach(function (): void {
    // The two sites a hub spans: the central news site and the hub's own site
    Site::setSites([
        'default' => ['name' => 'Default', 'url' => '/', 'locale' => 'en_US'],
        'news' => ['name' => 'News', 'url' => '/news', 'locale' => 'en_US'],
    ]);
    config(['statamic.system.multisite' => true]);

    foreach ([['organizations', ['default']], ['people', ['default']], ['pages', ['default', 'news']], ['posts', ['default', 'news']]] as [$handle, $sites]) {
        /** @var Collection $collection */
        $collection = CollectionFacade::make($handle);
        /** @var Collection $collection */
        $collection = $collection->title(ucfirst($handle));
        /** @var Collection $collection */
        $collection = $collection->sites($sites);

        if ($handle === 'posts') {
            /** @var Collection $collection */
            $collection = $collection->dated(true);
        }

        $collection->save();
    }

    // Blueprints served from directories of this test's own, in place of the add-on's, which import the host's fieldsets
    $postsDirectory = TemporaryPaths::make('aether-posts-hub-posts');
    mkdir($postsDirectory);
    foreach (['post', 'video'] as $handle) {
        file_put_contents("{$postsDirectory}/{$handle}.yaml", <<<'YAML'
title: Post
sections:
  main:
    display: Main
    fields:
      - { handle: title, field: { type: text } }
      - { handle: related_organizations, field: { type: entries, collections: [organizations] } }
      - { handle: sticky_query, field: { type: toggle } }
YAML);
    }
    Blueprint::addNamespace('collections.posts', $postsDirectory);

    // The hub page's own blueprint, so a real entry augments `lead_count` the way the shipped template sees it
    $pagesDirectory = TemporaryPaths::make('aether-posts-hub-pages');
    mkdir($pagesDirectory);
    file_put_contents("{$pagesDirectory}/department_hub.yaml", <<<'YAML'
title: Department hub
sections:
  main:
    display: Main
    fields:
      - { handle: title, field: { type: text } }
      - { handle: lead_count, field: { type: integer } }
YAML);
    Blueprint::addNamespace('collections.pages', $pagesDirectory);
});

it('returns the org-filtered magazine and leadership for a hub site', function (): void {
    hubSiteBindLookups(hubSiteOrg('org-anesthesiology'), [hubSitePerson('chair')]);

    hubSitePost('mine', 'post', '2024-05-01', ['org-anesthesiology']);
    hubSitePost('theirs', 'post', '2024-06-01', ['org-cardio']);

    $result = hubSiteRun(['lead_count' => '1']);

    expect($result['is_hub'])->toBeTrue()
        ->and(hubSiteIds($result['lead']))->toBe(['mine'])
        ->and(hubSiteIds($result['leadership']))->toBe(['chair'])
        ->and($result['has_people'])->toBeTrue()
        ->and($result['no_results'])->toBeFalse()
        ->and(hubSiteSectionIds($result, 'post'))->toBeNull();
});

it('offsets a type section past the lead for a hub site', function (): void {
    hubSiteBindLookups(hubSiteOrg('org-anesthesiology'));

    hubSitePost('p1', 'post', '2024-05-01', ['org-anesthesiology']);
    hubSitePost('p2', 'post', '2024-04-01', ['org-anesthesiology']);
    hubSitePost('p3', 'post', '2024-03-01', ['org-anesthesiology']);

    // A lead of 1 takes p1, so the post section starts past it at p2 and p3
    $result = hubSiteRun(['lead_count' => '1']);

    expect(hubSiteIds($result['lead']))->toBe(['p1'])
        ->and(hubSiteSectionIds($result, 'post'))->toBe(['p2', 'p3']);
});

it('honors the lead_count field from a real augmented hub entry', function (): void {
    hubSiteBindLookups(hubSiteOrg('org-anesthesiology'));

    hubSitePost('p1', 'post', '2024-05-01', ['org-anesthesiology']);
    hubSitePost('p2', 'post', '2024-04-01', ['org-anesthesiology']);
    hubSitePost('p3', 'post', '2024-03-01', ['org-anesthesiology']);

    // The shipped template renders the tag with no `lead_count` parameter, so production always reads the
    // context, where an entry field arrives augmented as a Value and not a scalar. Rendering against a real
    // entry fails if the Value unwrap is dropped and the default of 5 takes over.
    /** @var EntryObject $hub */
    $hub = Entry::make();
    /** @var EntryObject $hub */
    $hub = $hub->collection('pages');
    /** @var EntryObject $hub */
    $hub = $hub->id('hub-page');
    /** @var EntryObject $hub */
    $hub = $hub->slug('news');
    /** @var EntryObject $hub */
    $hub = $hub->locale('default');
    /** @var EntryObject $hub */
    $hub = $hub->published(true);
    /** @var EntryObject $hub */
    $hub = $hub->blueprint('department_hub');
    /** @var EntryObject $hub */
    $hub = $hub->data(['title' => 'Department News', 'lead_count' => 1]);
    $hub->saveQuietly();

    /** @var array<string, mixed> $context */
    $context = $hub->toAugmentedArray();

    $result = hubSiteRun([], $context);

    // The entry's lead_count of 1 must win: the default would pull all three posts into the lead
    expect(hubSiteIds($result['lead']))->toBe(['p1'])
        ->and(hubSiteSectionIds($result, 'post'))->toBe(['p2', 'p3']);
});

it('degrades to the base rung when the site is not a hub', function (): void {
    hubSiteBindLookups(null, [hubSitePerson('chair')]);

    hubSitePost('any', 'post', '2024-05-01', ['org-anesthesiology']);

    $result = hubSiteRun();

    expect($result['is_hub'])->toBeFalse()
        ->and($result['no_results'])->toBeTrue()
        ->and($result['has_people'])->toBeFalse()
        ->and(hubSiteIds($result['lead']))->toBe([])
        ->and($result['sections'])->toBe([]);
});
