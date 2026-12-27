<?php

declare(strict_types=1);

use Illuminate\Support\Collection as SupportCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;
use UAMSWebAetherPosts\ServiceProvider;

covers(ServiceProvider::class);

/**
 * Behavioral coverage for what {@see ServiceProvider::bootAddon()} registers that no other test
 * pins: the `referenced_by_posts` computed on a post, the News block in the page builder's own
 * registry, and how the News block is listed in the picker.
 *
 * The test application does not load the page builder's provider, which binds its registry as a
 * singleton, so the block case binds one and boots the add-on again into it.
 *
 * @command  vendor/bin/pest tests/Integration/ServiceProviderBootTest.php
 */
it('exposes referenced_by_posts on a post', function (): void {
    $entry = new Entry;
    $entry->collection(Collection::make('posts'));

    $keys = mustBe(SupportCollection::class, $entry->computedKeys(), 'the computed keys');

    expect($keys->all())->toContain('referenced_by_posts');
});

it('exposes related_news on an area of expertise and a clinical location', function (string $collection): void {
    $entry = new Entry;
    $entry->collection(Collection::make($collection));

    $keys = mustBe(SupportCollection::class, $entry->computedKeys(), 'the computed keys');

    expect($keys->all())->toContain('related_news');
})->with(['clinical_expertise', 'clinical_locations']);

it('registers the News block in the bound page builder registry when it boots', function (): void {
    app()->singleton(BlockRegistry::class);

    app(ServiceProvider::class, ['app' => app()])->bootAddon();

    expect(app(BlockRegistry::class)->handles(BlockRegistry::BLOCK))->toBe([ServiceProvider::NEWS_BLOCK]);
});

it('lists the News block in the interactive group, between orders 109 and 111', function (): void {
    // A neighbor on each side whose display name would sort it past the News block on a tie
    $registry = new BlockRegistry;
    $registry->registerBlock('zz_before', 'aether-posts::'.ServiceProvider::NEWS_BLOCK, ['display' => 'Zulu', 'group' => 'interactive', 'order' => 109]);
    $registry->registerBlock('zz_after', 'aether-posts::'.ServiceProvider::NEWS_BLOCK, ['display' => 'Alpha', 'group' => 'interactive', 'order' => 111]);

    app(ServiceProvider::class, ['app' => app()])->registerNewsBlock($registry);

    $sets = $registry->grouped(BlockRegistry::BLOCK)['interactive']['sets'] ?? null;

    expect($sets)->toBeArray()
        ->and(array_keys((array) $sets))->toBe(['zz_before', ServiceProvider::NEWS_BLOCK, 'zz_after'])
        ->and(((array) $sets)[ServiceProvider::NEWS_BLOCK])->toBe([
            'display' => 'News',
            'instructions' => 'Dynamic news content',
            'icon' => 'dashboard-layout',
            'fields' => [['import' => 'aether-posts::'.ServiceProvider::NEWS_BLOCK]],
        ]);
});
