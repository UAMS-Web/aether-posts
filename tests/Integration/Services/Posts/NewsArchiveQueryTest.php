<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Statamic\Entries\Collection;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use UAMSWeb\Aether\Shared\Contracts\DepartmentHubOrganizationLookup;
use UAMSWebAetherPosts\Services\Posts\NewsSyndicationQueryService;
use UAMSWebAetherPosts\Tags\NewsArchive;
use UAMSWebAetherPosts\Tests\Support\TemporaryPaths;

/**
 * Behavioral coverage for `NewsSyndicationQueryService::paginateArchive()` and the `news_archive` tag
 * over it: the org, type and source filterable, sticky-first, paginated news archive.
 *
 * Every case builds its own fixtures in the test's own Stache (real collections and entries), and
 * exercises the actual cross-site `whereIn('site')`, `whereIn('blueprint')`,
 * `whereJsonOverlaps('related_organizations')` and status filters, not a mock.
 *
 * Helpers are prefixed `newsArchive*` so they never collide with another file's helpers (a
 * duplicate top-level function would fatal the whole suite).
 *
 * @command  vendor/bin/pest tests/Integration/Services/Posts/NewsArchiveQueryTest.php
 */

/** Resolve the service under test. */
function newsArchiveSvc(): NewsSyndicationQueryService
{
    return app(NewsSyndicationQueryService::class);
}

/** Create an `organizations` entry (default site) with the given id/title. */
function newsArchiveOrg(string $id, string $title): void
{
    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->collection('organizations');
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->id($id);
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->slug($id);
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->locale('default');
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->published(true);
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->data(['title' => $title]);
    $entry->saveQuietly();
}

/**
 * Persist a fixture post carrying the five dimensions the archive filters/orders
 * on: site, date, org association, blueprint type, and the sticky flag.
 *
 * @param  array<int, string>  $orgs  `organizations` entry ids for `related_organizations`.
 */
function newsArchivePost(
    string $id,
    string $site,
    string $date,
    bool $published,
    array $orgs = [],
    string $blueprint = 'post',
    bool $sticky = false
): void {
    $data = ['title' => 'Post '.$id, 'sticky_query' => $sticky];
    if ($orgs !== []) {
        $data['related_organizations'] = $orgs;
    }

    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->collection('posts');
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->id($id);
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->slug($id);
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->locale($site);
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->blueprint($blueprint);
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->published($published);
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->date(Carbon::parse($date));
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->data($data);
    $entry->saveQuietly();
}

/**
 * Map a paginator's current page of items to entry ids for order-sensitive
 * assertions.
 *
 * @param  LengthAwarePaginator<int, Statamic\Entries\Entry>  $paginator
 * @return array<int, string>
 */
function newsArchiveIds(LengthAwarePaginator $paginator): array
{
    return collect($paginator->items())
        ->map(function (Statamic\Entries\Entry $entry): string {
            /** @var string $id */
            $id = $entry->id();

            return (string) $id;
        })
        ->values()
        ->all();
}

beforeEach(function (): void {
    // The two sites the archive spans, on a multisite install
    Site::setSites([
        'default' => ['name' => 'Default', 'url' => '/', 'locale' => 'en_US'],
        'news' => ['name' => 'News', 'url' => '/news', 'locale' => 'en_US'],
    ]);
    config(['statamic.system.multisite' => true]);

    // Organizations live only on the default site (no per-site localization).
    /** @var Collection $organizations */
    $organizations = CollectionFacade::make('organizations');
    /** @var Collection $organizations */
    $organizations = $organizations->title('Organizations');
    /** @var Collection $organizations */
    $organizations = $organizations->sites(['default']);
    $organizations->save();

    // Posts span the default + news sites, dated.
    /** @var Collection $posts */
    $posts = CollectionFacade::make('posts');
    /** @var Collection $posts */
    $posts = $posts->title('Posts');
    /** @var Collection $posts */
    $posts = $posts->sites(['default', 'news']);
    /** @var Collection $posts */
    $posts = $posts->dated(true);
    $posts->save();

    // Two blueprints on the collection so the `type` axis has something to
    // narrow by; both carry the association + behavior fields under test.
    // Served from a directory of this test's own, in place of the add-on's, which imports the host's fieldsets
    $directory = TemporaryPaths::make('aether-posts-archive');
    mkdir($directory);
    foreach (['post', 'video'] as $handle) {
        file_put_contents("{$directory}/{$handle}.yaml", <<<'YAML'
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
    Blueprint::addNamespace('collections.posts', $directory);

    newsArchiveOrg('org-anesthesiology', 'Department of Anesthesiology');
    newsArchiveOrg('org-cardio', 'Department of Cardiology');
});

it('filters to only the posts associated with the given organization', function (): void {
    newsArchivePost('p-anesthesiology', 'news', '2024-01-01', true, ['org-anesthesiology']);
    newsArchivePost('p-cardio', 'news', '2024-02-01', true, ['org-cardio']);
    newsArchivePost('p-both', 'news', '2024-03-01', true, ['org-anesthesiology', 'org-cardio']);
    newsArchivePost('p-none', 'news', '2024-04-01', true, []);

    $page = newsArchiveSvc()->paginateArchive(['news'], ['org-anesthesiology'], [], [], 10, 1);

    // Newest-first: p-both (Mar) then p-anesthesiology (Jan). p-cardio and p-none excluded.
    expect(newsArchiveIds($page))->toBe(['p-both', 'p-anesthesiology']);
});

it('applies no organization filter for an empty org list (news-only degrade)', function (): void {
    newsArchivePost('p-anesthesiology', 'news', '2024-01-01', true, ['org-anesthesiology']);
    newsArchivePost('p-none', 'news', '2024-02-01', true, []);

    $page = newsArchiveSvc()->paginateArchive(['news'], [], [], [], 10, 1);

    // With no org constraint every published news post surfaces, newest first.
    expect(newsArchiveIds($page))->toBe(['p-none', 'p-anesthesiology']);
});

it('filters by blueprint type', function (): void {
    newsArchivePost('a-post', 'news', '2024-01-01', true, ['org-anesthesiology'], 'post');
    newsArchivePost('a-video', 'news', '2024-02-01', true, ['org-anesthesiology'], 'video');

    $page = newsArchiveSvc()->paginateArchive(['news'], ['org-anesthesiology'], ['video'], [], 10, 1);

    expect(newsArchiveIds($page))->toBe(['a-video']);
});

it('includes several types when several are requested', function (): void {
    newsArchivePost('a-post', 'news', '2024-01-01', true, ['org-anesthesiology'], 'post');
    newsArchivePost('a-video', 'news', '2024-02-01', true, ['org-anesthesiology'], 'video');

    $page = newsArchiveSvc()->paginateArchive(['news'], ['org-anesthesiology'], ['post', 'video'], [], 10, 1);

    expect(newsArchiveIds($page))->toBe(['a-video', 'a-post']);
});

it('filters by source site', function (): void {
    newsArchivePost('news-post', 'news', '2024-01-01', true, ['org-anesthesiology']);
    newsArchivePost('local-post', 'default', '2024-02-01', true, ['org-anesthesiology']);

    // Newsroom only.
    $newsroom = newsArchiveSvc()->paginateArchive(['news'], ['org-anesthesiology'], [], [], 10, 1);
    expect(newsArchiveIds($newsroom))->toBe(['news-post']);

    // Local only.
    $local = newsArchiveSvc()->paginateArchive(['default'], ['org-anesthesiology'], [], [], 10, 1);
    expect(newsArchiveIds($local))->toBe(['local-post']);

    // Both, merged newest-first.
    $both = newsArchiveSvc()->paginateArchive(['news', 'default'], ['org-anesthesiology'], [], [], 10, 1);
    expect(newsArchiveIds($both))->toBe(['local-post', 'news-post']);
});

it('orders sticky posts first, then by date descending', function (): void {
    // An older sticky post must outrank a newer non-sticky one; within each group
    // date-desc holds.
    newsArchivePost('new-plain', 'news', '2024-05-01', true, ['org-anesthesiology'], 'post', sticky: false);
    newsArchivePost('old-sticky', 'news', '2024-01-01', true, ['org-anesthesiology'], 'post', sticky: true);
    newsArchivePost('mid-sticky', 'news', '2024-03-01', true, ['org-anesthesiology'], 'post', sticky: true);
    newsArchivePost('old-plain', 'news', '2024-02-01', true, ['org-anesthesiology'], 'post', sticky: false);

    $page = newsArchiveSvc()->paginateArchive(['news'], ['org-anesthesiology'], [], [], 10, 1);

    // Sticky (mid then old) first, then plain (new then old).
    expect(newsArchiveIds($page))->toBe(['mid-sticky', 'old-sticky', 'new-plain', 'old-plain']);
});

it('excludes drafts', function (): void {
    newsArchivePost('published', 'news', '2024-02-01', true, ['org-anesthesiology']);
    newsArchivePost('draft', 'news', '2024-03-01', false, ['org-anesthesiology']);

    $page = newsArchiveSvc()->paginateArchive(['news'], ['org-anesthesiology'], [], [], 10, 1);

    expect(newsArchiveIds($page))->toBe(['published']);
});

it('paginates: the page size, page slice, total and last-page are correct', function (): void {
    // Five matching posts, two per page → three pages.
    foreach (range(1, 5) as $n) {
        $day = str_pad((string) (10 - $n), 2, '0', STR_PAD_LEFT);
        newsArchivePost('p'.$n, 'news', '2024-01-'.$day, true, ['org-anesthesiology']);
    }

    $svc = newsArchiveSvc();

    $pageOne = $svc->paginateArchive(['news'], ['org-anesthesiology'], [], [], 2, 1);
    expect($pageOne->total())->toBe(5)
        ->and($pageOne->lastPage())->toBe(3)
        ->and($pageOne->currentPage())->toBe(1)
        ->and(newsArchiveIds($pageOne))->toBe(['p1', 'p2']);

    $pageThree = $svc->paginateArchive(['news'], ['org-anesthesiology'], [], [], 2, 3);
    expect(newsArchiveIds($pageThree))->toBe(['p5'])
        ->and($pageThree->currentPage())->toBe(3);
});

it('combines org, type and source filters', function (): void {
    // Only a video, on the news site, associated with org-anesthesiology should survive all three.
    newsArchivePost('match', 'news', '2024-04-01', true, ['org-anesthesiology'], 'video');
    newsArchivePost('wrong-type', 'news', '2024-03-01', true, ['org-anesthesiology'], 'post');
    newsArchivePost('wrong-org', 'news', '2024-02-01', true, ['org-cardio'], 'video');
    newsArchivePost('wrong-site', 'default', '2024-01-01', true, ['org-anesthesiology'], 'video');

    $page = newsArchiveSvc()->paginateArchive(['news'], ['org-anesthesiology'], ['video'], [], 10, 1);

    expect(newsArchiveIds($page))->toBe(['match']);
});

it('returns an empty page for an empty site list rather than an unscoped query', function (): void {
    newsArchivePost('p-anesthesiology', 'news', '2024-01-01', true, ['org-anesthesiology']);

    $page = newsArchiveSvc()->paginateArchive([], ['org-anesthesiology'], [], [], 10, 1);

    expect($page->total())->toBe(0)
        ->and(newsArchiveIds($page))->toBe([]);
});

// ---------------------------------------------------------------------------
// The `news_archive` tag: the delivery path
// ---------------------------------------------------------------------------

/**
 * Run the tag the way a template does, with the given parameters.
 *
 * @param  array<string, mixed>  $params  The tag parameters.
 * @return array<string, mixed> What the tag hands the template.
 */
function newsArchiveTag(array $params): array
{
    $tag = app(NewsArchive::class);
    $tag->setContext([]);
    $tag->setParameters($params);

    return $tag->index();
}

/**
 * The ids of the entries a tag result lists under its alias.
 *
 * @param  array<string, mixed>  $result  What the tag returned.
 * @return array<int, string>
 */
function newsArchiveTagIds(array $result, string $as = 'items'): array
{
    $items = $result[$as] ?? [];

    return collect(is_array($items) ? $items : [])
        ->map(fn (mixed $entry): string => mustBeString(mustBe(Statamic\Entries\Entry::class, $entry, 'a listed post')->id(), 'the post id'))
        ->values()
        ->all();
}

it('the tag filters by organization, source and type', function (): void {
    newsArchivePost('match', 'news', '2024-04-01', true, ['org-anesthesiology'], 'video');
    newsArchivePost('wrong-type', 'news', '2024-03-01', true, ['org-anesthesiology'], 'post');
    newsArchivePost('wrong-org', 'news', '2024-02-01', true, ['org-cardio'], 'video');

    $result = newsArchiveTag(['organization' => 'org-anesthesiology', 'source' => 'newsroom', 'type' => 'video', 'as' => 'items']);

    expect(newsArchiveTagIds($result))->toBe(['match'])
        ->and($result['no_results'])->toBeFalse();
});

it('the tag resolves the organization from the current site when no org param is given', function (): void {
    newsArchivePost('anesthesiology-post', 'news', '2024-02-01', true, ['org-anesthesiology']);
    newsArchivePost('cardio-post', 'news', '2024-01-01', true, ['org-cardio']);

    // Bind the site-to-organization lookup so the tag's site fallback resolves org-anesthesiology
    // for a hub site, and nothing for the empty handle
    app()->instance(DepartmentHubOrganizationLookup::class, new class implements DepartmentHubOrganizationLookup
    {
        public function organization(string $siteHandle): ?Statamic\Entries\Entry
        {
            $entry = $siteHandle === '' ? null : Entry::find('org-anesthesiology');

            return $entry instanceof Statamic\Entries\Entry ? $entry : null;
        }
    });

    $result = newsArchiveTag(['source' => 'newsroom', 'as' => 'items']);

    expect(newsArchiveTagIds($result))->toBe(['anesthesiology-post']);
});

it('the tag leaves the archive unscoped by organization when the host binds no lookup', function (): void {
    newsArchivePost('anesthesiology-post', 'news', '2024-02-01', true, ['org-anesthesiology']);
    newsArchivePost('cardio-post', 'news', '2024-01-01', true, ['org-cardio']);

    $result = newsArchiveTag(['source' => 'newsroom', 'as' => 'items']);

    expect(newsArchiveTagIds($result))->toBe(['anesthesiology-post', 'cardio-post']);
});

it('the tag leaves the archive unscoped for a site the lookup does not know as a hub', function (): void {
    newsArchivePost('anesthesiology-post', 'news', '2024-02-01', true, ['org-anesthesiology']);
    newsArchivePost('cardio-post', 'news', '2024-01-01', true, ['org-cardio']);

    app()->instance(DepartmentHubOrganizationLookup::class, new class implements DepartmentHubOrganizationLookup
    {
        public function organization(string $siteHandle): ?Statamic\Entries\Entry
        {
            return null;
        }
    });

    $result = newsArchiveTag(['source' => 'newsroom', 'as' => 'items']);

    expect(newsArchiveTagIds($result))->toBe(['anesthesiology-post', 'cardio-post']);
});

it('the tag reads the page number from the query string, preserving the filter across pages', function (): void {
    // Three org posts, two per page, so q3 is alone on page 2
    foreach (range(1, 3) as $n) {
        $day = str_pad((string) (10 - $n), 2, '0', STR_PAD_LEFT);
        newsArchivePost('q'.$n, 'news', '2024-01-'.$day, true, ['org-anesthesiology']);
    }

    app()->instance('request', Request::create('/news-archive?page=2'));

    $result = newsArchiveTag(['organization' => 'org-anesthesiology', 'source' => 'newsroom', 'per_page' => '2', 'as' => 'items']);

    expect(newsArchiveTagIds($result))->toBe(['q3'])
        ->and($result['paginate'])->toMatchArray(['current_page' => 2, 'total_pages' => 2]);
});

it('carries the active filter into the pagination URLs', function (): void {
    // Three videos, two per page, so a next-page link exists. The active ?type= filter must survive
    // into that URL, or paging silently drops the filter.
    foreach (range(1, 3) as $n) {
        $day = str_pad((string) (10 - $n), 2, '0', STR_PAD_LEFT);
        newsArchivePost('v'.$n, 'news', '2024-01-'.$day, true, ['org-anesthesiology'], 'video');
    }

    app()->instance('request', Request::create('/news-archive?type=video'));

    $result = newsArchiveTag(['organization' => 'org-anesthesiology', 'source' => 'newsroom', 'per_page' => '2']);

    expect(data_get($result, 'paginate.next_page'))->toContain('page=2')
        ->toContain('type=video');
});

it('the tag reports no_results when nothing matches', function (): void {
    newsArchivePost('anesthesiology', 'news', '2024-01-01', true, ['org-anesthesiology']);

    $result = newsArchiveTag(['organization' => 'org-cardio', 'source' => 'newsroom', 'as' => 'items']);

    expect($result['no_results'])->toBeTrue()
        ->and($result['total_results'])->toBe(0);
});

it('the tag exposes the active type and source for the filter notice', function (): void {
    newsArchivePost('anesthesiology', 'news', '2024-01-01', true, ['org-anesthesiology'], 'video');

    $result = newsArchiveTag(['organization' => 'org-anesthesiology', 'source' => 'newsroom', 'type' => 'video']);

    expect($result['active_type'])->toBe('video')
        ->and($result['active_source'])->toBe('newsroom');
});

it('does not leak an unknown or hostile type/source into the active-filter state', function (): void {
    newsArchivePost('anesthesiology', 'news', '2024-01-01', true, ['org-anesthesiology'], 'post');

    // `?type=` and `?source=` are attacker-controllable and the view renders the active state raw, so
    // an unrecognized type must not be exposed and an unknown source must fall back to the safe `both`
    $result = newsArchiveTag(['organization' => 'org-anesthesiology', 'type' => '<script>alert(1)</script>', 'source' => 'javascript:evil']);

    expect($result['active_type'])->toBeNull()
        ->and($result['active_source'])->toBe('both');
});

// ---------------------------------------------------------------------------
// The tag's parameter, query-string and pagination handling
// ---------------------------------------------------------------------------

it('the tag lists ten posts a page unless told otherwise', function (): void {
    foreach (range(1, 11) as $n) {
        newsArchivePost(sprintf('d%02d', $n), 'news', sprintf('2024-02-%02d', $n), true);
    }

    $result = newsArchiveTag(['source' => 'newsroom']);

    expect($result['posts'])->toHaveCount(10)
        ->and($result['paginate'])->toMatchArray(['current_page' => 1, 'total_pages' => 2]);
});

it('the tag falls back to the default page size for a per_page that is not positive', function (): void {
    foreach (range(1, 11) as $n) {
        newsArchivePost(sprintf('d%02d', $n), 'news', sprintf('2024-02-%02d', $n), true);
    }

    expect(newsArchiveTag(['source' => 'newsroom', 'per_page' => '0'])['posts'])->toHaveCount(10)
        ->and(newsArchiveTag(['source' => 'newsroom', 'per_page' => '-3'])['posts'])->toHaveCount(10)
        ->and(newsArchiveTag(['source' => 'newsroom', 'per_page' => 'many'])['posts'])->toHaveCount(10)
        ->and(newsArchiveTag(['source' => 'newsroom', 'per_page' => '3'])['posts'])->toHaveCount(3);
});

it('the tag lists only the current site for the local source, and both sites for both', function (): void {
    newsArchivePost('from-news', 'news', '2024-02-02', true);
    newsArchivePost('from-default', 'default', '2024-02-01', true);

    expect(newsArchiveTagIds(newsArchiveTag(['source' => 'local', 'as' => 'items'])))->toBe(['from-default'])
        ->and(newsArchiveTagIds(newsArchiveTag(['source' => 'newsroom', 'as' => 'items'])))->toBe(['from-news'])
        ->and(newsArchiveTagIds(newsArchiveTag(['source' => 'both', 'as' => 'items'])))->toBe(['from-news', 'from-default'])
        ->and(newsArchiveTagIds(newsArchiveTag(['as' => 'items'])))->toBe(['from-news', 'from-default']);
});

it('the tag reports the source it used, whatever case and spacing the parameter has', function (): void {
    newsArchivePost('from-news', 'news', '2024-02-02', true);

    expect(newsArchiveTag(['source' => ' Local '])['active_source'])->toBe('local')
        ->and(newsArchiveTag(['source' => 'NEWSROOM'])['active_source'])->toBe('newsroom')
        ->and(newsArchiveTag(['source' => 'both'])['active_source'])->toBe('both');
});

it('the tag reads each axis from the query string when its parameter is absent or blank', function (): void {
    newsArchivePost('video-news', 'news', '2024-02-02', true, [], 'video');
    newsArchivePost('post-news', 'news', '2024-02-01', true, [], 'post');
    newsArchivePost('video-default', 'default', '2024-01-01', true, [], 'video');

    app()->instance('request', Request::create('/news-archive?type=%20VIDEO%20&source=%20Newsroom%20'));

    $fromQuery = newsArchiveTag(['as' => 'items']);
    $blankParam = newsArchiveTag(['type' => '  ', 'source' => '', 'as' => 'items']);

    expect(newsArchiveTagIds($fromQuery))->toBe(['video-news'])
        ->and($fromQuery['active_type'])->toBe('video')
        ->and($fromQuery['active_source'])->toBe('newsroom')
        ->and(newsArchiveTagIds($blankParam))->toBe(['video-news']);
});

it('the tag ignores a blank query-string axis', function (): void {
    newsArchivePost('video-news', 'news', '2024-02-02', true, [], 'video');
    newsArchivePost('post-news', 'news', '2024-02-01', true, [], 'post');

    app()->instance('request', Request::create('/news-archive?type=%20&source='));

    $result = newsArchiveTag(['as' => 'items']);

    expect(newsArchiveTagIds($result))->toBe(['video-news', 'post-news'])
        ->and($result['active_type'])->toBeNull()
        ->and($result['active_source'])->toBe('both');
});

it('the tag lets a parameter win over the query string, and accepts a number as one', function (): void {
    newsArchivePost('video-news', 'news', '2024-02-02', true, [], 'video');
    newsArchivePost('post-news', 'news', '2024-02-01', true, [], 'post');

    app()->instance('request', Request::create('/news-archive?type=post'));

    $result = newsArchiveTag(['type' => ' Video', 'as' => 'items']);

    expect(newsArchiveTagIds($result))->toBe(['video-news'])
        ->and(newsArchiveTag(['type' => 5])['active_type'])->toBeNull();
});

/** Create a `post_categories` entry, under a parent when one is given. */
function newsArchiveCategory(string $id, ?string $parent): void
{
    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->collection('post_categories');
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->id($id);
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->slug($id);
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->locale('default');
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->published(true);
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->data(array_filter(['title' => $id, 'parent' => $parent]));
    $entry->saveQuietly();
}

it('the tag limits the archive to a category and its descendants', function (): void {
    /** @var Collection $categories */
    $categories = CollectionFacade::make('post_categories');
    /** @var Collection $categories */
    $categories = $categories->title('Categories');
    /** @var Collection $categories */
    $categories = $categories->sites(['default']);
    $categories->save();

    newsArchiveCategory('cat-parent', null);
    newsArchiveCategory('cat-child', 'cat-parent');
    newsArchiveCategory('cat-other', null);

    foreach (['in-parent' => 'cat-parent', 'in-child' => 'cat-child', 'in-other' => 'cat-other'] as $id => $category) {
        newsArchivePost($id, 'news', '2024-02-01', true);
        $post = mustBe(Statamic\Entries\Entry::class, Entry::find($id), 'the fixture post');
        $post->set('post_categories', [$category]);
        $post->saveQuietly();
    }

    $result = newsArchiveTag(['source' => 'newsroom', 'category' => 'cat-parent', 'as' => 'items']);

    expect(newsArchiveTagIds($result))->toEqualCanonicalizing(['in-parent', 'in-child']);
});

it('the tag takes the page from a parameter, then the query string, and never below one', function (): void {
    foreach (range(1, 3) as $n) {
        newsArchivePost('p'.$n, 'news', '2024-01-0'.$n, true);
    }

    app()->instance('request', Request::create('/news-archive?page=3'));

    $paramWins = newsArchiveTag(['source' => 'newsroom', 'per_page' => '1', 'page' => '2', 'as' => 'items']);
    $queryUsed = newsArchiveTag(['source' => 'newsroom', 'per_page' => '1', 'as' => 'items']);
    $zero = newsArchiveTag(['source' => 'newsroom', 'per_page' => '1', 'page' => '0', 'as' => 'items']);
    $negative = newsArchiveTag(['source' => 'newsroom', 'per_page' => '1', 'page' => '-4', 'as' => 'items']);

    app()->instance('request', Request::create('/news-archive?page=0'));
    $queryZero = newsArchiveTag(['source' => 'newsroom', 'per_page' => '1', 'as' => 'items']);

    app()->instance('request', Request::create('/news-archive?page=abc'));
    $queryText = newsArchiveTag(['source' => 'newsroom', 'per_page' => '1', 'as' => 'items']);

    expect(newsArchiveTagIds($paramWins))->toBe(['p2'])
        ->and(newsArchiveTagIds($queryUsed))->toBe(['p1'])
        ->and(newsArchiveTagIds($zero))->toBe(['p3'])
        ->and(newsArchiveTagIds($negative))->toBe(['p3'])
        ->and(newsArchiveTagIds($queryZero))->toBe(['p3'])
        ->and(newsArchiveTagIds($queryText))->toBe(['p3'])
        ->and($paramWins['paginate'])->toMatchArray(['current_page' => 2, 'total_pages' => 3]);
});

it('the tag links the previous and next pages', function (): void {
    foreach (range(1, 3) as $n) {
        newsArchivePost('p'.$n, 'news', '2024-01-0'.$n, true);
    }

    app()->instance('request', Request::create('/news-archive'));

    $middle = newsArchiveTag(['source' => 'newsroom', 'per_page' => '1', 'page' => '2']);
    $first = newsArchiveTag(['source' => 'newsroom', 'per_page' => '1', 'page' => '1']);

    expect(data_get($middle, 'paginate.prev_page'))->toContain('page=1')
        ->and(data_get($middle, 'paginate.next_page'))->toContain('page=3')
        ->and(data_get($first, 'paginate.prev_page'))->toBeNull();
});

it('the tag names its list posts unless an alias is given', function (): void {
    newsArchivePost('only', 'news', '2024-02-01', true);

    expect(array_keys(newsArchiveTag(['source' => 'newsroom'])))->toContain('posts')
        ->and(array_keys(newsArchiveTag(['source' => 'newsroom', 'as' => 'rows'])))->toContain('rows')
        ->not->toContain('posts');
});

it('the tag leaves the archive unscoped when the lookup returns an organization with no usable id', function (): void {
    newsArchivePost('anesthesiology-post', 'news', '2024-02-01', true, ['org-anesthesiology']);
    newsArchivePost('cardio-post', 'news', '2024-01-01', true, ['org-cardio']);

    foreach (['', 7, null] as $id) {
        $organization = Mockery::mock(Statamic\Entries\Entry::class);
        $organization->shouldReceive('id')->andReturn($id);

        app()->instance(DepartmentHubOrganizationLookup::class, new readonly class($organization) implements DepartmentHubOrganizationLookup
        {
            public function __construct(private Statamic\Entries\Entry $organization) {}

            public function organization(string $siteHandle): Statamic\Entries\Entry
            {
                return $this->organization;
            }
        });

        expect(newsArchiveTagIds(newsArchiveTag(['source' => 'newsroom', 'as' => 'items'])))
            ->toBe(['anesthesiology-post', 'cardio-post']);
    }
});

it('the tag takes a fractional per_page as its whole part, and falls back below one', function (): void {
    foreach (range(1, 12) as $n) {
        newsArchivePost(sprintf('d%02d', $n), 'news', sprintf('2024-02-%02d', $n), true);
    }

    expect(newsArchiveTag(['source' => 'newsroom', 'per_page' => '0.5'])['posts'])->toHaveCount(10)
        ->and(newsArchiveTag(['source' => 'newsroom', 'per_page' => '2.9'])['posts'])->toHaveCount(2);
});

it('the tag reports page one when the page is below one or not a number', function (): void {
    newsArchivePost('only', 'news', '2024-02-01', true);

    $fromParam = newsArchiveTag(['source' => 'newsroom', 'page' => '0']);

    app()->instance('request', Request::create('/news-archive?page=0'));
    $fromZeroQuery = newsArchiveTag(['source' => 'newsroom']);

    app()->instance('request', Request::create('/news-archive?page=abc'));
    $fromTextQuery = newsArchiveTag(['source' => 'newsroom']);

    expect(data_get($fromParam, 'paginate.current_page'))->toBe(1)
        ->and(data_get($fromZeroQuery, 'paginate.current_page'))->toBe(1)
        ->and(data_get($fromTextQuery, 'paginate.current_page'))->toBe(1);
});

it('the tag trims its alias, and accepts a number as one', function (): void {
    newsArchivePost('only', 'news', '2024-02-01', true);

    expect(array_keys(newsArchiveTag(['source' => 'newsroom', 'as' => '  rows  '])))->toContain('rows')
        ->and(array_keys(newsArchiveTag(['source' => 'newsroom', 'as' => 7])))->toContain(7);
});
