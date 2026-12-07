<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Site;
use Statamic\Query\Builder;
use UAMSWebAetherPosts\Scopes\PostsInPostTagBySlug;

uses(MockeryPHPUnitIntegration::class);

covers(PostsInPostTagBySlug::class);

/**
 * Behavioral coverage for {@see PostsInPostTagBySlug} over real `post_tags` entries in the test's
 * own Stache on two sites: a blank slug adds no constraint, and any other slug filters the posts
 * query by the id of the tag with that slug on the current site, or by a null id when there is
 * none there. The posts query is a mock, so each case asserts the exact constraint.
 *
 * @command  vendor/bin/pest tests/Integration/Scopes/PostsInPostTagBySlugTest.php
 */
beforeEach(function (): void {
    Site::setSites([
        'default' => ['name' => 'Default', 'url' => '/', 'locale' => 'en_US'],
        'other' => ['name' => 'Other', 'url' => '/other/', 'locale' => 'en_US'],
    ]);

    $tags = Collection::make('post_tags');
    $tags->sites(['default', 'other']);
    $tags->save();

    Collection::make('pages')->save();

    tagSlugEntry('post_tags', 'tag-cardiology', 'cardiology', 'default');
    tagSlugEntry('post_tags', 'tag-oncology', 'oncology', 'default');
    tagSlugEntry('post_tags', 'tag-other-only', 'pediatrics', 'other');
    tagSlugEntry('pages', 'page-radiology', 'radiology', 'default');
});

/**
 * Save an entry with a fixed id and slug on a site.
 */
function tagSlugEntry(string $collection, string $id, string $slug, string $site): Entry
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
 * Apply the scope to a posts query that expects exactly one tag constraint.
 *
 * @param  array<string, mixed>  $values
 */
function tagSlugExpectTag(array $values, ?string $tagId): void
{
    $query = Mockery::mock(Builder::class);
    $query->shouldReceive('whereJsonContains')->once()->with('post_tags', $tagId)->andReturnSelf();

    (new PostsInPostTagBySlug)->apply($query, $values);
}

it('filters by the id of the tag with the slug on the current site', function (): void {
    tagSlugExpectTag(['tag_slug' => 'oncology'], 'tag-oncology');
    tagSlugExpectTag(['tag_slug' => 'cardiology'], 'tag-cardiology');
});

it('filters by a null id when no tag on the current site has the slug', function (string $slug): void {
    tagSlugExpectTag(['tag_slug' => $slug], null);
})->with([
    'an unknown slug' => ['neurology'],
    'a tag only on another site' => ['pediatrics'],
    'an entry of another collection' => ['radiology'],
]);

it('adds no constraint for a blank, absent or non-string slug', function (array $values): void {
    /** @var array<string, mixed> $values */
    $query = Mockery::mock(Builder::class);
    $query->shouldNotReceive('whereJsonContains');

    (new PostsInPostTagBySlug)->apply($query, $values);
})->with([
    'absent' => [[]],
    'empty' => [['tag_slug' => '']],
    'null' => [['tag_slug' => null]],
    'an array' => [['tag_slug' => ['oncology']]],
]);
