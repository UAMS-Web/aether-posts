<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Statamic\Entries\Collection as EntriesCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Site;
use Statamic\Structures\CollectionStructure;
use Statamic\Structures\CollectionTree;
use UAMSWebAetherPosts\Services\Posts\NewsSyndicationQueryService;
use UAMSWebAetherPosts\Tests\Support\TemporaryPaths;

covers(NewsSyndicationQueryService::class);

/**
 * Behavioral coverage for every public method of {@see NewsSyndicationQueryService}, against real
 * `posts`, `pages` and `post_categories` entries in the test's own Stache.
 *
 * The service's callers (the `uams_news`, `news_archive`, `news_springboard` and `department_hub`
 * tags) declare their own `covers()`, so their tests do not count toward this class's mutation
 * coverage; this file is the class's own. Each case names the behavior it pins.
 *
 * Helpers are prefixed `nsq*` so they never collide with another file's helpers.
 *
 * @command  vendor/bin/pest tests/Integration/Services/Posts/NewsSyndicationQueryServiceTest.php
 */

/** Resolve the service under test. */
function nsqService(): NewsSyndicationQueryService
{
    return app(NewsSyndicationQueryService::class);
}

/**
 * Save an entry in the given collection.
 *
 * @param  array<string, mixed>  $data
 */
function nsqEntry(string $collection, string $id, string $site, array $data = [], bool $published = true, ?string $date = null, ?string $blueprint = null): Entry
{
    /** @var Entry $entry */
    $entry = EntryFacade::make();
    $entry->collection($collection);
    $entry->id($id);
    $entry->slug($data['slug'] ?? $id);
    $entry->locale($site);
    $entry->published($published);
    if ($date !== null) {
        $entry->date(Carbon::parse($date));
    }

    if ($blueprint !== null) {
        $entry->blueprint($blueprint);
    }

    unset($data['slug']);
    $entry->data($data);
    $entry->saveQuietly();

    return $entry;
}

/**
 * Save a post on the given site and date.
 *
 * @param  array<string, mixed>  $data
 */
function nsqPost(string $id, string $date, array $data = [], string $site = 'news', bool $published = true, string $blueprint = 'post'): Entry
{
    return nsqEntry('posts', $id, $site, ['title' => 'Post '.$id] + $data, $published, $date, $blueprint);
}

/** Save a `post_categories` entry, with an optional stored parent. */
function nsqCategory(string $id, mixed $parent = null, ?string $title = null, string $site = 'default'): Entry
{
    $data = ['slug' => 'slug-'.$id];
    if ($title !== null) {
        $data['title'] = $title;
    }

    if ($parent !== null) {
        $data['parent'] = $parent;
    }

    return nsqEntry('post_categories', $id, $site, $data);
}

/**
 * The ids of a list of entries, in order.
 *
 * @param  iterable<int, Entry>  $entries
 * @return array<int, string>
 */
function nsqIds(iterable $entries): array
{
    $ids = [];
    foreach ($entries as $entry) {
        $id = $entry->id();
        if (! is_string($id)) {
            throw new InvalidArgumentException('A listed entry has no string id.');
        }

        $ids[] = $id;
    }

    return $ids;
}

/**
 * The ids `query()` returns for the given arguments, on the `news` site.
 *
 * @param  array<int, string>  $categoryIds
 * @param  array<int, string>  $excludeIds
 * @return array<int, string>
 */
function nsqQueryIds(array $categoryIds = [], int $limit = 0, int $offset = 0, bool $requireImage = false, string $format = '', array $excludeIds = []): array
{
    return nsqIds(nsqService()->query(['news'], $categoryIds, $limit, $offset, $requireImage, $format, $excludeIds));
}

beforeEach(function (): void {
    Site::setSites([
        'default' => ['name' => 'Default', 'url' => '/', 'locale' => 'en_US'],
        'news' => ['name' => 'News', 'url' => '/news', 'locale' => 'en_US'],
        'other' => ['name' => 'Other', 'url' => '/other', 'locale' => 'en_US'],
    ]);
    config(['statamic.system.multisite' => true]);

    /** @var EntriesCollection $posts */
    $posts = CollectionFacade::make('posts');
    $posts->title('Posts');
    $posts->sites(['default', 'news', 'other']);
    $posts->dated(true);
    $posts->save();

    /** @var EntriesCollection $pages */
    $pages = CollectionFacade::make('pages');
    $pages->title('Pages');
    $pages->sites(['default', 'news']);
    $pages->dated(true);
    $pages->save();

    // A category has an archive URL on the default site only, so a category on `news` has none
    /** @var EntriesCollection $categories */
    $categories = CollectionFacade::make('post_categories');
    $categories->title('Categories');
    $categories->sites(['default', 'news']);
    $categories->routes(['default' => '/category/{slug}']);
    $categories->save();

    // Post blueprints served from a directory of this test's own, in place of the add-on's, which import the host's fieldsets
    $directory = TemporaryPaths::make('aether-posts-nsq');
    mkdir($directory);
    foreach (['post', 'video'] as $handle) {
        file_put_contents("{$directory}/{$handle}.yaml", <<<'YAML'
title: Post
sections:
  main:
    display: Main
    fields:
      - { handle: title, field: { type: text } }
YAML);
    }
    Blueprint::addNamespace('collections.posts', $directory);
});

// ---------------------------------------------------------------------------
// The post types and the source sites
// ---------------------------------------------------------------------------

it('lists the four post blueprints the archive type axis accepts', function (): void {
    expect(NewsSyndicationQueryService::POST_BLUEPRINTS)->toBe(['post', 'audio', 'video', 'news_release']);
});

it('reads an empty source selection as the news site', function (): void {
    expect(nsqService()->resolveSiteHandles([], 'default'))->toBe(['news']);
});

it('maps the current token to the current site, drops unknown handles and de-duplicates', function (): void {
    expect(nsqService()->resolveSiteHandles(['current', 'news', 'gone', 'news', 'default'], 'default'))
        ->toBe(['default', 'news']);
});

it('matches a source to a site handle exactly, never as an equal number', function (): void {
    // `1e1` and `10` are equal as numbers, so only a strict comparison keeps them apart
    Site::setSites([
        'default' => ['name' => 'Default', 'url' => '/', 'locale' => 'en_US'],
        '1e1' => ['name' => 'Ten', 'url' => '/ten', 'locale' => 'en_US'],
    ]);

    expect(nsqService()->resolveSiteHandles(['10'], 'default'))->toBe([])
        ->and(nsqService()->resolveSiteHandles(['1e1'], 'default'))->toBe(['1e1']);
});

// ---------------------------------------------------------------------------
// query()
// ---------------------------------------------------------------------------

it('runs no query at all for an empty site list, in every list method', function (): void {
    EntryFacade::shouldReceive('query')->never();

    $service = nsqService();

    expect($service->query([], [], 0, 0)->all())->toBe([])
        ->and($service->queryLead([], [], 0)->all())->toBe([])
        ->and($service->queryTypeSection([], [], 'post', 0, 0)->all())->toBe([])
        ->and($service->paginateArchive([], [], [], [], 10, 1)->total())->toBe(0);
});

it('returns the published posts of the given sites, newest first', function (): void {
    // Ids sort alphabetically oldest first, so only the date order puts them newest first
    nsqPost('a-old', '2024-01-01');
    nsqPost('b-mid', '2024-02-01');
    nsqPost('c-new', '2024-03-01');
    nsqPost('d-draft', '2024-04-01', published: false);
    nsqPost('e-elsewhere', '2024-05-01', site: 'other');
    nsqEntry('pages', 'f-page', 'news', ['title' => 'A page'], date: '2024-06-01');

    expect(nsqQueryIds())->toBe(['c-new', 'b-mid', 'a-old']);
});

it('returns posts without a featured image when no image is required', function (): void {
    nsqPost('plain', '2024-01-01');

    expect(nsqIds(nsqService()->query(['news'], [], 0, 0)))->toBe(['plain']);
});

it('skips the offset and caps at the limit, and treats a limit of 0 as no cap', function (int $limit, int $offset, array $expected): void {
    nsqPost('p1', '2024-04-01');
    nsqPost('p2', '2024-03-01');
    nsqPost('p3', '2024-02-01');
    nsqPost('p4', '2024-01-01');

    expect(nsqQueryIds(limit: $limit, offset: $offset))->toBe($expected);
})->with([
    'no limit, no offset' => [0, 0, ['p1', 'p2', 'p3', 'p4']],
    'a limit of 1' => [1, 0, ['p1']],
    'a limit of 2' => [2, 0, ['p1', 'p2']],
    'an offset of 1' => [0, 1, ['p2', 'p3', 'p4']],
    'an offset of 2 and a limit of 1' => [1, 2, ['p3']],
    'a negative offset and limit' => [-1, -1, ['p1', 'p2', 'p3', 'p4']],
]);

it('leaves out the excluded posts', function (): void {
    nsqPost('keep', '2024-02-01');
    nsqPost('drop', '2024-01-01');

    expect(nsqQueryIds(excludeIds: ['drop']))->toBe(['keep']);
});

it('keeps only the posts that would render a cover image, before paging', function (string $format, array $expected): void {
    nsqPost('wide', '2024-06-01', ['cover_image_query' => true, 'featured_image_16_9' => 'wide.jpg']);
    nsqPost('square', '2024-05-01', ['cover_image_query' => true, 'featured_image_4_3' => 'square.jpg']);
    nsqPost('both', '2024-04-01', ['cover_image_query' => true, 'featured_image_16_9' => 'w.jpg', 'featured_image_4_3' => 's.jpg']);
    nsqPost('no-image', '2024-03-01', ['cover_image_query' => true]);
    nsqPost('not-opted-in', '2024-02-01', ['cover_image_query' => false, 'featured_image_16_9' => 'wide.jpg']);
    nsqPost('flag-as-text', '2024-01-01', ['cover_image_query' => '1', 'featured_image_16_9' => 'wide.jpg']);

    expect(nsqQueryIds(requireImage: true, format: $format))->toBe($expected);
})->with([
    'a 16:9 layout' => ['grid', ['wide', 'both']],
    'the default layout' => ['', ['wide', 'both']],
    'the side layout, which also takes a 4:3 image' => ['side', ['wide', 'square', 'both']],
]);

it('applies the offset and limit after the image filter', function (int $limit, int $offset, array $expected): void {
    nsqPost('i1', '2024-06-01', ['cover_image_query' => true, 'featured_image_16_9' => 'a.jpg']);
    nsqPost('bare1', '2024-05-01');
    nsqPost('i2', '2024-04-01', ['cover_image_query' => true, 'featured_image_16_9' => 'b.jpg']);
    nsqPost('bare2', '2024-03-01');
    nsqPost('i3', '2024-02-01', ['cover_image_query' => true, 'featured_image_16_9' => 'c.jpg']);

    expect(nsqQueryIds(limit: $limit, offset: $offset, requireImage: true, format: 'grid'))->toBe($expected);
})->with([
    'no limit, no offset' => [0, 0, ['i1', 'i2', 'i3']],
    'a limit of 1' => [1, 0, ['i1']],
    'a limit of 2' => [2, 0, ['i1', 'i2']],
    'an offset of 1' => [0, 1, ['i2', 'i3']],
    'an offset of 1 and a limit of 1' => [1, 1, ['i2']],
]);

// ---------------------------------------------------------------------------
// Categories and their descendants
// ---------------------------------------------------------------------------

it('filters by a category and every category below it', function (): void {
    nsqCategory('cat-root');
    nsqCategory('cat-child', 'cat-root');
    nsqCategory('cat-grand', 'cat-child');
    nsqCategory('cat-other');

    nsqPost('p-root', '2024-03-01', ['post_categories' => ['cat-root']]);
    nsqPost('p-grand', '2024-02-01', ['post_categories' => ['cat-grand']]);
    nsqPost('p-other', '2024-01-01', ['post_categories' => ['cat-other']]);

    expect(nsqQueryIds(['cat-root']))->toBe(['p-root', 'p-grand'])
        ->and(nsqQueryIds(['cat-child']))->toBe(['p-grand']);
});

/**
 * Arrange the saved `post_categories` entries in the collection's own tree, as the Control
 * Panel does: the collection becomes structured and no entry stores a `parent`.
 *
 * @param  array<int, array<string, mixed>>  $nodes  Tree nodes, each an `entry` id with optional `children`
 */
function nsqArrangeCategoryTree(array $nodes, string $site = 'default'): void
{
    /** @var EntriesCollection $categories */
    $categories = CollectionFacade::findByHandle('post_categories');
    $categories->structureContents(['root' => false]);
    $categories->save();

    $structure = mustBe(CollectionStructure::class, $categories->structure(), 'the categories structure');
    $tree = mustBe(CollectionTree::class, $structure->in($site), 'the categories tree');
    $tree->tree($nodes);
    $tree->save();
}

it('lists the posts of a sub-category arranged in the collection tree, with no stored parent', function (): void {
    nsqCategory('cat-root');
    nsqCategory('cat-child');
    nsqCategory('cat-other');
    nsqArrangeCategoryTree([
        ['entry' => 'cat-root', 'children' => [['entry' => 'cat-child']]],
        ['entry' => 'cat-other'],
    ]);

    nsqPost('p-root', '2024-03-01', ['post_categories' => ['cat-root']]);
    nsqPost('p-child', '2024-02-01', ['post_categories' => ['cat-child']]);
    nsqPost('p-other', '2024-01-01', ['post_categories' => ['cat-other']]);

    expect(nsqQueryIds(['cat-root']))->toBe(['p-root', 'p-child'])
        ->and(nsqQueryIds(['cat-child']))->toBe(['p-child']);
});

it('lists the posts of a sub-category two levels down in the collection tree', function (): void {
    nsqCategory('cat-root');
    nsqCategory('cat-child');
    nsqCategory('cat-grand');
    nsqArrangeCategoryTree([
        ['entry' => 'cat-root', 'children' => [['entry' => 'cat-child', 'children' => [['entry' => 'cat-grand']]]]],
    ]);

    nsqPost('p-grand', '2024-02-01', ['post_categories' => ['cat-grand']]);

    expect(nsqQueryIds(['cat-root']))->toBe(['p-grand'])
        ->and(nsqQueryIds(['cat-child']))->toBe(['p-grand']);
});

it('still reads a stored parent next to the collection tree', function (): void {
    nsqCategory('cat-root');
    nsqCategory('cat-imported', 'cat-root');
    nsqCategory('cat-child');
    nsqArrangeCategoryTree([
        ['entry' => 'cat-root', 'children' => [['entry' => 'cat-child']]],
        ['entry' => 'cat-imported'],
    ]);

    nsqPost('p-imported', '2024-02-01', ['post_categories' => ['cat-imported']]);
    nsqPost('p-child', '2024-01-01', ['post_categories' => ['cat-child']]);

    expect(nsqQueryIds(['cat-root']))->toBe(['p-imported', 'p-child']);
});

it('reads a parent only from post categories, never from another collection', function (): void {
    nsqCategory('cat-root');
    // A page that names the category as its parent is not a subcategory
    nsqEntry('pages', 'page-x', 'news', ['title' => 'Page', 'parent' => 'cat-root'], date: '2024-01-01');

    nsqPost('p-root', '2024-02-01', ['post_categories' => ['cat-root']]);
    nsqPost('p-page', '2024-01-01', ['post_categories' => ['page-x']]);

    expect(nsqQueryIds(['cat-root']))->toBe(['p-root']);
});

it('ignores a stored parent that is not a single id', function (): void {
    nsqCategory('cat-root');
    nsqCategory('cat-listed', ['cat-root']);

    nsqPost('p-root', '2024-02-01', ['post_categories' => ['cat-root']]);
    nsqPost('p-listed', '2024-01-01', ['post_categories' => ['cat-listed']]);

    expect(nsqQueryIds(['cat-root']))->toBe(['p-root']);
});

it('collects a descendant whose id equals a selected id only as a number', function (): void {
    // `1e1` and `10.0` are equal as numbers, so only a strict comparison sees the child as new
    nsqCategory('1e1');
    nsqCategory('10.0', '1e1');

    nsqPost('p-parent', '2024-02-01', ['post_categories' => ['1e1']]);
    nsqPost('p-child', '2024-01-01', ['post_categories' => ['10.0']]);

    expect(nsqQueryIds(['1e1']))->toBe(['p-parent', 'p-child']);
});

it('applies no category filter for a blank category id', function (string $categoryId): void {
    nsqPost('p-filed', '2024-02-01', ['post_categories' => ['cat-a']]);
    nsqPost('p-without', '2024-01-01');

    expect(nsqQueryIds([$categoryId]))->toBe(['p-filed', 'p-without']);
})->with([
    'an empty id' => [''],
    'a whitespace id' => ['  '],
]);

// ---------------------------------------------------------------------------
// paginateArchive()
// ---------------------------------------------------------------------------

it('reads a page size below 1 as 1', function (): void {
    nsqPost('p1', '2024-02-01');
    nsqPost('p2', '2024-01-01');

    $page = nsqService()->paginateArchive(['news'], [], [], [], 0, 1);

    expect($page->perPage())->toBe(1)
        ->and(nsqIds($page->items()))->toBe(['p1'])
        ->and($page->total())->toBe(2);
});

it('filters the archive by category', function (): void {
    nsqCategory('cat-a');
    nsqPost('p-a', '2024-02-01', ['post_categories' => ['cat-a']]);
    nsqPost('p-none', '2024-01-01');

    expect(nsqIds(nsqService()->paginateArchive(['news'], [], [], ['cat-a'], 10, 1)->items()))->toBe(['p-a']);
});

// ---------------------------------------------------------------------------
// queryLead()
// ---------------------------------------------------------------------------

it('leads with the published posts of the given sites, sticky first, then newest', function (): void {
    nsqPost('a-old-sticky', '2024-01-01', ['sticky_query' => true]);
    nsqPost('b-new', '2024-03-01');
    nsqPost('c-mid', '2024-02-01');
    nsqPost('d-text-flag', '2024-04-01', ['sticky_query' => '1']);
    nsqPost('e-draft', '2024-05-01', published: false);
    nsqPost('f-elsewhere', '2024-06-01', site: 'other');
    nsqEntry('pages', 'g-page', 'news', ['title' => 'A page'], date: '2024-07-01');

    expect(nsqIds(nsqService()->queryLead(['news'], [], 0)))->toBe(['a-old-sticky', 'd-text-flag', 'b-new', 'c-mid']);
});

it('caps the lead at the limit, and returns every post for a limit of 0', function (int $limit, array $expected): void {
    nsqPost('p1', '2024-03-01');
    nsqPost('p2', '2024-02-01');
    nsqPost('p3', '2024-01-01');

    expect(nsqIds(nsqService()->queryLead(['news'], [], $limit)))->toBe($expected);
})->with([
    'no limit' => [0, ['p1', 'p2', 'p3']],
    'a limit of 1' => [1, ['p1']],
    'a limit of 2' => [2, ['p1', 'p2']],
]);

it('filters the lead by category, organization and exclusions', function (): void {
    nsqCategory('cat-a');
    nsqPost('match', '2024-04-01', ['post_categories' => ['cat-a'], 'related_organizations' => ['org-a']]);
    nsqPost('other-category', '2024-03-01', ['post_categories' => ['cat-b'], 'related_organizations' => ['org-a']]);
    nsqPost('other-org', '2024-02-01', ['post_categories' => ['cat-a'], 'related_organizations' => ['org-b']]);
    nsqPost('excluded', '2024-01-01', ['post_categories' => ['cat-a'], 'related_organizations' => ['org-a']]);

    $lead = nsqService()->queryLead(['news'], ['cat-a'], 0, ['excluded'], ['org-a']);

    expect(nsqIds($lead))->toBe(['match']);
});

// ---------------------------------------------------------------------------
// queryTypeSection()
// ---------------------------------------------------------------------------

it('builds a type section of one blueprint, filtered by organization, sticky first, then newest', function (): void {
    nsqPost('a-old-sticky', '2024-01-01', ['sticky_query' => true, 'related_organizations' => ['org-a']]);
    nsqPost('b-new', '2024-03-01', ['related_organizations' => ['org-a']]);
    nsqPost('c-mid', '2024-02-01', ['related_organizations' => ['org-a']]);
    nsqPost('d-video', '2024-04-01', ['related_organizations' => ['org-a']], blueprint: 'video');
    nsqPost('e-other-org', '2024-05-01', ['related_organizations' => ['org-b']]);
    nsqPost('f-draft', '2024-06-01', ['related_organizations' => ['org-a']], published: false);
    nsqPost('g-elsewhere', '2024-07-01', ['related_organizations' => ['org-a']], site: 'other');

    // A page on a blueprint of the same handle, so only the collection keeps it out
    $directory = TemporaryPaths::make('aether-posts-nsq-pages');
    mkdir($directory);
    file_put_contents("{$directory}/post.yaml", "title: Post\nsections:\n  main:\n    display: Main\n    fields:\n      - { handle: title, field: { type: text } }\n");
    Blueprint::addNamespace('collections.pages', $directory);
    nsqEntry('pages', 'h-page', 'news', ['title' => 'A page', 'related_organizations' => ['org-a']], date: '2024-08-01', blueprint: 'post');

    expect(nsqIds(nsqService()->queryTypeSection(['news'], ['org-a'], 'post', 0, 0)))->toBe(['a-old-sticky', 'b-new', 'c-mid'])
        ->and(nsqIds(nsqService()->queryTypeSection(['news'], [], 'post', 0, 0)))->toBe(['a-old-sticky', 'e-other-org', 'b-new', 'c-mid']);
});

it('offsets a type section and caps it at the limit, returning a list', function (int $offset, int $limit, array $expected): void {
    nsqPost('p1', '2024-04-01');
    nsqPost('p2', '2024-03-01');
    nsqPost('p3', '2024-02-01');
    nsqPost('p4', '2024-01-01');

    $section = nsqService()->queryTypeSection(['news'], [], 'post', $offset, $limit);

    expect(nsqIds($section))->toBe($expected)
        ->and(array_keys($section->all()))->toBe(array_keys($expected));
})->with([
    'no offset, no limit' => [0, 0, ['p1', 'p2', 'p3', 'p4']],
    'an offset of 1' => [1, 0, ['p2', 'p3', 'p4']],
    'an offset of 2' => [2, 0, ['p3', 'p4']],
    'a limit of 1' => [0, 1, ['p1']],
    'an offset of 1 and a limit of 2' => [1, 2, ['p2', 'p3']],
]);

// ---------------------------------------------------------------------------
// findArticle()
// ---------------------------------------------------------------------------

it('finds a published post by a padded id', function (): void {
    nsqPost('the-post', '2024-01-01');

    expect(nsqService()->findArticle('  the-post  ')?->id())->toBe('the-post');
});

it('finds no article for a draft, a page or an unknown id', function (string $id): void {
    nsqPost('draft-post', '2024-01-01', published: false);
    nsqEntry('pages', 'a-page', 'news', ['title' => 'A page'], date: '2024-01-01');

    expect(nsqService()->findArticle($id))->toBeNull();
})->with([
    'a draft' => ['draft-post'],
    'a page' => ['a-page'],
    'an unknown id' => ['missing'],
]);

it('looks nothing up for a missing or blank article id', function (?string $id): void {
    EntryFacade::shouldReceive('find')->never();

    expect(nsqService()->findArticle($id))->toBeNull();
})->with([
    'no id' => [null],
    'an empty id' => [''],
    'a whitespace id' => ['   '],
]);

// ---------------------------------------------------------------------------
// resolveCategoryLink()
// ---------------------------------------------------------------------------

it('links no category when none is selected', function (): void {
    expect(nsqService()->resolveCategoryLink([]))->toBe(['name' => null, 'url' => null]);
});

it('links the first selected category by its sanitized title and archive URL', function (): void {
    nsqCategory('cat-first', title: '<b>Heart & "Lungs"</b> it\'s');
    nsqCategory('cat-second', title: 'Second');

    $link = nsqService()->resolveCategoryLink(['cat-first', 'cat-second']);

    expect($link['name'])->toBe('Heart &amp; &quot;Lungs&quot; it&#039;s')
        ->and($link['url'])->toBe('/category/slug-cat-first')
        ->and(array_keys($link))->toBe(['name', 'url']);
});

it('links nothing for an unknown id or an entry that is not a category', function (string $id): void {
    nsqPost('a-post', '2024-01-01');

    expect(nsqService()->resolveCategoryLink([$id]))->toBe(['name' => null, 'url' => null]);
})->with([
    'an unknown id' => ['missing'],
    'a post' => ['a-post'],
]);

it('leaves out a title that is not text and a URL the category does not have', function (): void {
    // A category on `news` has no route, so it has no URL; and it has no title
    nsqCategory('cat-bare', site: 'news');

    expect(nsqService()->resolveCategoryLink(['cat-bare']))->toBe(['name' => null, 'url' => null]);

    // The same entry with a title still has no URL
    nsqCategory('cat-titled', title: 'Titled', site: 'news');

    expect(nsqService()->resolveCategoryLink(['cat-titled']))->toBe(['name' => 'Titled', 'url' => null]);
});

// ---------------------------------------------------------------------------
// Editors Only
// ---------------------------------------------------------------------------

it('leaves an Editors Only post out of every listing', function (): void {
    nsqPost('unset', '2026-01-01');
    nsqPost('off', '2026-01-02', ['editors_only' => false]);
    nsqPost('on', '2026-01-03', ['editors_only' => true]);
    $service = nsqService();
    $listed = ['off', 'unset'];

    expect(nsqIds($service->query(['news'], [], 0, 0)))->toBe($listed)
        ->and(nsqIds($service->paginateArchive(['news'], [], [], [], 10, 1)->items()))->toBe($listed)
        ->and(nsqIds($service->queryLead(['news'], [], 0)))->toBe($listed)
        ->and(nsqIds($service->queryTypeSection(['news'], [], 'post', 0, 0)))->toBe($listed)
        ->and($service->findArticle('on'))->toBeNull()
        ->and($service->findArticle('off')?->id())->toBe('off');
});
