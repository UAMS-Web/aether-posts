<?php

declare(strict_types=1);

use Illuminate\Support\Facades\View;
use Statamic\Facades\Blueprint;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;
use UAMSWeb\Aether\PageBuilder\DefaultRegistrations;
use UAMSWebAetherPosts\ServiceProvider;

/**
 * What the posts move ships: the collection blueprints, their fieldsets, the views and the News block.
 *
 * @command  vendor/bin/pest tests/Integration/PostsMoveTest.php
 */
covers(ServiceProvider::class);

it('serves every posts collection blueprint from the add-on directory', function (string $collection): void {
    // The blueprints each collection has, unchanged from the site
    $expected = [
        'posts' => ['audio', 'news_release', 'post', 'video'],
        'post_categories' => ['post_category'],
        'post_tags' => ['post_tag'],
    ][$collection];

    // Expect Statamic to serve exactly the blueprints the add-on directory holds, with their handles unchanged
    $blueprints = Blueprint::in("collections/{$collection}");
    expect($blueprints->keys()->sort()->values()->all())->toBe($expected);

    // Expect each one to carry its own handle, from a file the add-on ships
    foreach ($expected as $handle) {
        expect(is_file(ServiceProvider::collectionBlueprintPath($collection)."/{$handle}.yaml"))->toBeTrue();
    }

})->with(['posts', 'post_categories', 'post_tags']);

it('lists the three collections it serves, and no others', function (): void {
    expect(ServiceProvider::COLLECTION_BLUEPRINT_DIRECTORIES)->toBe(['posts', 'post_categories', 'post_tags']);
});

it('ships the fieldsets the blueprints name for the moved collections', function (string $handle): void {
    // Expect Statamic to serve the fieldset under the add-on namespace
    expect(file_exists(__DIR__."/../../resources/fieldsets/{$handle}.yaml"))->toBeTrue();
})->with(['uamsweb_post_curation', 'uamsweb_post_subject_matter', 'uamsweb_block_news']);

it('adds its views as a lookup location for the posts templates', function (): void {
    // Expect a posts template the add-on ships to resolve by name
    expect(View::exists('posts.post'))->toBeTrue()
        ->and(View::exists('post_categories.show'))->toBeTrue()
        ->and(View::exists('post_tags.show'))->toBeTrue();
});

it('ships the news fallback image partial the News block calls', function (): void {
    // Expect the partial to resolve from this add-on's views, and the block to call it by that name
    $block = file_get_contents(__DIR__.'/../../resources/views/page_builder/_uamsweb_block_news.antlers.html');

    expect(View::exists('page_builder.components._news_fallback_image'))->toBeTrue()
        ->and(substr_count((string) $block, '{{ partial:page_builder/components/news_fallback_image }}'))->toBe(2);
});

it('renders the news fallback image for a news item with no cover image', function (): void {
    // Render the partial file the block calls, with no copy from the page builder in play
    $html = View::first(['page_builder.components._news_fallback_image'])->render();

    expect($html)->toContain('news-item-fallback-image')
        ->and($html)->toContain('viewBox="0 0 560 315"')
        ->and($html)->toContain('aria-hidden="true"');
});

it('registers the News block with the page builder when the page builder does not hold it', function (): void {
    // Register on an empty registry
    $registry = new BlockRegistry;
    app(ServiceProvider::class, ['app' => app()])->registerNewsBlock($registry);

    // Expect the block, under this add-on's fieldset
    expect($registry->handles(BlockRegistry::BLOCK))->toBe([ServiceProvider::NEWS_BLOCK]);
});

it('leaves the News block alone when the page builder already registered it', function (): void {
    // Hold the block with the page builder's own fieldset, as aether-page-builder 0.1.0 does
    $registry = new BlockRegistry;
    $registry->registerBlock(ServiceProvider::NEWS_BLOCK, 'aether-page-builder::uamsweb_block_news');

    // Register from this add-on, which must not throw on the second fieldset
    app(ServiceProvider::class, ['app' => app()])->registerNewsBlock($registry);

    // Expect the handle held once
    expect($registry->handles(BlockRegistry::BLOCK))->toBe([ServiceProvider::NEWS_BLOCK]);
});

it('serves the News block from this add-on against the installed page builder', function (): void {
    // Fill a registry with the installed page builder's own blocks, then register from this add-on
    $registry = new BlockRegistry;
    DefaultRegistrations::register($registry);
    app(ServiceProvider::class, ['app' => app()])->registerNewsBlock($registry);

    // Expect the page builder to leave the block free, so this add-on's fieldset serves it once
    $grouped = json_encode($registry->grouped(BlockRegistry::BLOCK), JSON_THROW_ON_ERROR);

    expect(array_count_values($registry->handles(BlockRegistry::BLOCK))[ServiceProvider::NEWS_BLOCK] ?? 0)->toBe(1)
        ->and($grouped)->toContain('aether-posts::'.ServiceProvider::NEWS_BLOCK)
        ->and($grouped)->not->toContain('aether-page-builder::'.ServiceProvider::NEWS_BLOCK);
});
