<?php

declare(strict_types=1);

use Illuminate\Support\Collection as SupportCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Site;
use Statamic\Fields\Value;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWebAetherPosts\Tags\PostsCategoryLinkUrl;

covers(PostsCategoryLinkUrl::class);

/**
 * Behavioral coverage for `{{ posts_category_link_url }}` over real `post_categories` and `pages`
 * entries in the test's own Stache: where the value is read from (the `handle` parameter, then the
 * `category` context value), each shape a `category` value arrives in, and the empty string for
 * anything that is not a routed post category.
 *
 * @command  vendor/bin/pest tests/Integration/Tags/PostsCategoryLinkUrlTest.php
 */
beforeEach(function (): void {
    Site::setSites([
        'default' => ['name' => 'Default', 'url' => '/', 'locale' => 'en_US'],
        'other' => ['name' => 'Other', 'url' => '/other/', 'locale' => 'en_US'],
    ]);

    $categories = Collection::make('post_categories');
    $categories->sites(['default', 'other']);
    $categories->routes(['default' => '/category/{slug}']);
    $categories->save();

    $pages = Collection::make('pages');
    $pages->routes('/{slug}');
    $pages->save();

    pclEntry('post_categories', 'cat-research', 'research');
    pclEntry('post_categories', 'cat-education', 'education');
    pclEntry('post_categories', 'cat-no-route', 'no-route', 'other');
    pclEntry('pages', 'page-about', 'about');
});

/**
 * Save an entry with a fixed id and slug.
 */
function pclEntry(string $collection, string $id, string $slug, string $site = 'default'): Entry
{
    /** @var Entry $entry */
    $entry = EntryFacade::make();
    $entry->collection($collection);
    $entry->locale($site);
    $entry->id($id);
    $entry->slug($slug);
    $entry->data(['title' => ucfirst($slug)]);
    $entry->saveQuietly();

    return $entry;
}

/**
 * Run the tag with the given parameters and context.
 *
 * @param  array<string, mixed>  $params
 * @param  array<string, mixed>  $context
 */
function pclRun(array $params = [], array $context = []): string
{
    $tag = new PostsCategoryLinkUrl;
    $tag->setProperties([
        'parser' => null,
        'content' => '',
        'context' => $context,
        'params' => $params,
        'tag' => 'posts_category_link_url',
        'tag_method' => 'index',
    ]);

    return $tag->index();
}

/**
 * Find a saved entry by id.
 */
function pclFind(string $id): Entry
{
    $entry = EntryFacade::find($id);
    if (! $entry instanceof Entry) {
        throw new RuntimeException("No saved entry has the id {$id}.");
    }

    return $entry;
}

/**
 * An unexecuted query for the entry with the given id.
 */
function pclQuery(string $id): EntryQueryBuilder
{
    /** @var EntryQueryBuilder $query */
    $query = EntryFacade::query();
    $query->where('id', $id);

    return $query;
}

it("links the category named by the handle parameter, ahead of the context's", function (): void {
    expect(pclRun(['handle' => 'cat-research']))->toBe('/category/research')
        ->and(pclRun(['handle' => 'cat-research'], ['category' => 'cat-education']))->toBe('/category/research');
});

it('falls back to the category in the context when no handle parameter is given', function (): void {
    expect(pclRun([], ['category' => 'cat-education']))->toBe('/category/education');
});

it('returns an empty string when there is no category at all', function (): void {
    expect(pclRun())->toBe('');
});

it('resolves each shape a category value arrives in', function (Closure $value, string $expected): void {
    expect(pclRun([], ['category' => $value()]))->toBe($expected);
})->with([
    'an entry' => [fn (): Entry => pclFind('cat-research'), '/category/research'],
    'a Value-wrapped entry' => [fn (): Value => new Value(pclFind('cat-research')), '/category/research'],
    'a Value-wrapped id' => [fn (): Value => new Value('cat-education'), '/category/education'],
    'an unexecuted query' => [fn (): EntryQueryBuilder => pclQuery('cat-education'), '/category/education'],
    'a collection of entries' => [fn (): SupportCollection => collect([pclFind('cat-research')]), '/category/research'],
    'a list led by an unknown id' => [fn (): array => ['missing', 'cat-education', 'cat-research'], '/category/education'],
    'a list of unknown ids' => [fn (): array => ['missing', 'gone'], ''],
    'an unknown id' => [fn (): string => 'missing', ''],
    'an integer' => [fn (): int => 7, ''],
]);

it('never looks up an empty id', function (): void {
    EntryFacade::shouldReceive('find')->never();

    expect(pclRun(['handle' => '']))->toBe('');
});

it('links nothing for an entry outside post_categories, or a category with no URL', function (string $id): void {
    expect(pclRun(['handle' => $id]))->toBe('');
})->with([
    'a page' => ['page-about'],
    'a category on a site with no route' => ['cat-no-route'],
]);
