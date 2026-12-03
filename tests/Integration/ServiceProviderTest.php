<?php

declare(strict_types=1);

use Illuminate\Support\Collection as SupportCollection;
use Statamic\Assets\Asset;
use Statamic\Entries\Entry;
use Statamic\Facades\Addon;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Collection;
use UAMSWebAetherPosts\ServiceProvider;
use UAMSWebAetherPosts\Support\Statamic\Assets\NewsReleases\AugmentedAsset;
use UAMSWebAetherPosts\Tags\DepartmentHub;
use UAMSWebAetherPosts\Tags\NewsArchive;
use UAMSWebAetherPosts\Tags\UamsNews;

/**
 * The add-on boots inside a minimal Statamic.
 *
 * @command  vendor/bin/pest tests/Integration/ServiceProviderTest.php
 */
it('is discovered by Statamic as an add-on', function (): void {
    // Expect the add-on among those Statamic booted
    expect(Addon::all()->map->package()->all())->toContain('uams-web/aether-posts');
});

it('publishes its config file under the tag the README names', function (): void {
    // Read the paths published under the config tag
    $paths = ServiceProvider::pathsToPublish(null, 'aether-posts-config');

    // Expect the package config to publish to the app's config directory
    expect(array_map(realpath(...), array_keys($paths)))->toBe([realpath(__DIR__.'/../../config/aether-posts.php')])
        ->and(array_values($paths))->toBe([config_path('aether-posts.php')]);
});

it('registers the uams_news tag', function (): void {
    // Expect Statamic to resolve the tag handle to the add-on's class
    expect(app('statamic.tags')->get('uams_news'))->toBe(UamsNews::class);
});

it('exposes word_count and reading_time on a post', function (): void {
    // Expect the computed keys the boot registers on the posts collection
    $posts = Collection::make('posts');
    $entry = new Entry;
    $entry->collection($posts);

    $keys = mustBe(SupportCollection::class, $entry->computedKeys(), 'the computed keys');

    expect($keys->all())->toContain('word_count')
        ->and($keys->all())->toContain('reading_time');
});

it('gives a news_releases asset the add-on augmented class', function (): void {
    $container = AssetContainer::make('news_releases');
    $asset = new Asset;
    $asset->container($container);
    $asset->path('release.pdf');

    expect($asset->augmented())->toBeInstanceOf(AugmentedAsset::class);
});

it('registers the news_archive tag', function (): void {
    // Expect Statamic to resolve the tag handle to the add-on's class
    expect(app('statamic.tags')->get('news_archive'))->toBe(NewsArchive::class);
});

it('registers the department_hub tag', function (): void {
    // Expect Statamic to resolve the tag handle to the add-on's class
    expect(app('statamic.tags')->get('department_hub'))->toBe(DepartmentHub::class);
});
