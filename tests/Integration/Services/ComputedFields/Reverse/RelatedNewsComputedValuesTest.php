<?php

declare(strict_types=1);

use Statamic\Entries\Entry;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Site;
use UAMSWebAetherPosts\Services\ComputedFields\Reverse\RelatedNewsComputedValues;
use UAMSWebAetherPosts\Tests\Support\TemporaryPaths;

covers(RelatedNewsComputedValues::class);

/**
 * Behavioral coverage for {@see RelatedNewsComputedValues} over real entries: which posts an area
 * of expertise and a clinical location read, their order and number, and the entries and hosts that
 * read none.
 *
 * @command  vendor/bin/pest tests/Integration/Services/ComputedFields/Reverse/RelatedNewsComputedValuesTest.php
 */
beforeEach(function (): void {
    Site::setSites([
        'default' => ['name' => 'Default', 'url' => '/', 'locale' => 'en_US'],
        'news' => ['name' => 'News', 'url' => '/news', 'locale' => 'en_US'],
    ]);
    config(['statamic.system.multisite' => true]);

    foreach (['clinical_expertise', 'clinical_locations', 'pages'] as $handle) {
        $collection = Collection::make($handle);
        $collection->sites(['default', 'news']);
        $collection->save();
    }

    // A post blueprint of this test's own, in place of the add-on's, which import the host's fieldsets
    $directory = TemporaryPaths::make('aether-posts-rnc');
    mkdir($directory);
    file_put_contents("{$directory}/post.yaml", <<<'YAML'
title: Post
sections:
  main:
    display: Main
    fields:
      - { handle: title, field: { type: text } }
YAML);
    Blueprint::addNamespace('collections.posts', $directory);
});

/**
 * Create the dated `posts` collection on both sites, hiding posts dated in the future.
 */
function rncPostsCollection(): void
{
    $posts = Collection::make('posts');
    $posts->sites(['default', 'news']);
    $posts->dated(true);
    $posts->futureDateBehavior('private');
    $posts->save();
}

/**
 * Save an entry a post can name.
 */
function rncTarget(string $collection, string $id, ?string $origin = null, string $site = 'default'): Entry
{
    /** @var Entry $entry */
    $entry = EntryFacade::make();
    $entry->collection($collection);
    $entry->locale($site);
    $entry->id($id);
    $entry->slug($id);
    if ($origin !== null) {
        $entry->origin($origin);
    }
    $entry->data(['title' => $id]);
    $entry->saveQuietly();

    return $entry;
}

/**
 * Save a post, published unless told otherwise.
 *
 * @param  array<string, mixed>  $data
 */
function rncPost(string $id, string $date, array $data, bool $published = true, string $site = 'news'): void
{
    /** @var Entry $entry */
    $entry = EntryFacade::make();
    $entry->collection('posts');
    $entry->blueprint('post');
    $entry->locale($site);
    $entry->id($id);
    $entry->slug($id);
    $entry->date($date);
    $entry->published($published);
    $entry->data(['title' => $id, ...$data]);
    $entry->saveQuietly();
}

/**
 * The ids of the posts an entry reads, in order.
 *
 * @return array<int, mixed>
 */
function rncIds(Entry $entry): array
{
    $ids = [];
    foreach ((new RelatedNewsComputedValues)->resolve($entry) as $post) {
        $ids[] = $post->id();
    }

    return $ids;
}

it('names the post field that points at each clinical collection, and the most posts a page lists', function (): void {
    expect(RelatedNewsComputedValues::POST_FIELDS)->toBe([
        'clinical_expertise' => 'areas_of_expertise',
        'clinical_locations' => 'clinical_locations',
    ])->and(RelatedNewsComputedValues::LIMIT)->toBe(4);
});

it('reads the posts that name an area of expertise or a location, from every site, newest first', function (): void {
    rncPostsCollection();
    $area = rncTarget('clinical_expertise', 'area');
    $location = rncTarget('clinical_locations', 'location');

    // Ids sort oldest first, so only the date order puts the newest first
    rncPost('a-old', '2024-01-01', ['areas_of_expertise' => ['area']]);
    rncPost('b-both', '2024-02-01', ['areas_of_expertise' => ['other', 'area'], 'clinical_locations' => ['location']], site: 'default');
    rncPost('c-new', '2024-03-01', ['areas_of_expertise' => ['area']]);
    rncPost('d-other', '2024-04-01', ['areas_of_expertise' => ['other']]);
    rncPost('e-none', '2024-05-01', []);

    expect(rncIds($area))->toBe(['c-new', 'b-both', 'a-old'])
        ->and(rncIds($location))->toBe(['b-both']);
});

it('lists the four newest posts', function (): void {
    rncPostsCollection();
    $area = rncTarget('clinical_expertise', 'area');

    foreach (range(1, 5) as $day) {
        rncPost("post-{$day}", "2024-01-0{$day}", ['areas_of_expertise' => ['area']]);
    }

    expect(rncIds($area))->toBe(['post-5', 'post-4', 'post-3', 'post-2']);
});

it('leaves out a draft, a scheduled, an Editors Only or a password-protected post, and an entry that is not a post', function (): void {
    rncPostsCollection();
    $area = rncTarget('clinical_expertise', 'area');
    $names = ['areas_of_expertise' => ['area']];

    rncPost('shown', '2024-01-01', [...$names, 'editors_only' => false, 'password_protected' => false]);
    rncPost('draft', '2024-01-02', $names, published: false);
    rncPost('editors', '2024-01-03', [...$names, 'editors_only' => true]);
    rncPost('locked', '2024-01-04', [...$names, 'password_protected' => true]);
    rncPost('editors-number', '2024-01-05', [...$names, 'editors_only' => 1]);
    rncPost('locked-number', '2024-01-06', [...$names, 'password_protected' => 1]);
    rncPost('scheduled', '2999-01-01', $names);

    $page = rncTarget('pages', 'page');
    $page->set('areas_of_expertise', ['area']);
    $page->saveQuietly();

    expect(rncIds($area))->toBe(['shown']);
});

it('reads the posts that name the entry a localized entry came from, with its own', function (): void {
    rncPostsCollection();
    $origin = rncTarget('clinical_expertise', 'area');
    $localized = rncTarget('clinical_expertise', 'area-news', 'area', 'news');

    rncPost('names-origin', '2024-01-01', ['areas_of_expertise' => ['area']]);
    rncPost('names-localized', '2024-01-02', ['areas_of_expertise' => ['area-news']]);

    expect(rncIds($localized))->toBe(['names-localized', 'names-origin'])
        ->and(rncIds($origin))->toBe(['names-origin']);
});

it('reads nothing for an unnamed entry and a collection no post field names', function (): void {
    rncPostsCollection();
    rncPost('post', '2024-01-01', ['areas_of_expertise' => ['page'], 'clinical_locations' => ['page']]);

    expect(rncIds(rncTarget('clinical_expertise', 'area')))->toBe([])
        ->and(rncIds(rncTarget('pages', 'page')))->toBe([]);
});

it('runs no query for an entry that has no id yet', function (): void {
    rncPostsCollection();
    $unsaved = new Entry;
    $unsaved->collection('clinical_expertise');
    EntryFacade::shouldReceive('query')->never();

    expect((new RelatedNewsComputedValues)->resolve($unsaved))->toHaveCount(0);
});

it('runs no query on a host that has no posts collection', function (): void {
    $area = rncTarget('clinical_expertise', 'area');
    EntryFacade::shouldReceive('query')->never();

    expect((new RelatedNewsComputedValues)->resolve($area))->toHaveCount(0);
});

it('queries once for an entry read twice, and again for another entry', function (): void {
    rncPostsCollection();
    $area = rncTarget('clinical_expertise', 'area');
    $other = rncTarget('clinical_expertise', 'other');
    rncPost('first', '2024-01-01', ['areas_of_expertise' => ['area']]);
    rncPost('second', '2024-01-02', ['areas_of_expertise' => ['other']]);

    $news = new RelatedNewsComputedValues;

    expect($news->resolve($area))->toBe($news->resolve($area))
        ->and(rncIds($area))->toBe(['first'])
        ->and(rncIds($other))->toBe(['second']);
});
