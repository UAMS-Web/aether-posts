<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Statamic\Facades\Collection;
use Statamic\Facades\Site;
use UAMSWebAetherPosts\Http\Controllers\Feed\PostsFeedController;
use UAMSWebAetherPosts\ServiceProvider;

covers(ServiceProvider::class);

/**
 * Route-wiring coverage for the outbound `posts` feed (UAMS-Web/uams-statamic-archive#1042): that
 * `{site}/feed.xml` is registered under every site's prefix without reading the `posts` collection
 * (UAMS-Web/aether-posts#66). Whether a site serves the feed is decided per request, and the feed's
 * item behavior is covered in PostsFeedControllerTest.
 *
 * @command  vendor/bin/pest tests/Integration/Http/Controllers/Feed/PostsFeedRouteTest.php
 */

/**
 * The URIs of every registered route that serves the posts feed.
 *
 * @return list<string> The route URIs, sorted.
 */
function feedRouteUris(): array
{
    $uris = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        if ($route->getActionName() === PostsFeedController::class) {
            $uris[] = $route->uri();
        }
    }

    sort($uris);

    return $uris;
}

/**
 * Define the sites and the `posts` collection, then register the feed routes.
 *
 * @param  list<string>  $collectionSites  The sites the `posts` collection is enabled on.
 */
function registerFeedFor(array $collectionSites): void
{
    // A collection reads its own sites list only on a multisite install
    config(['statamic.system.multisite' => true]);

    Site::setSites([
        'default' => ['name' => 'Default', 'url' => '/', 'locale' => 'en_US'],
        'news' => ['name' => 'News', 'url' => '/news', 'locale' => 'en_US'],
        'other' => ['name' => 'Other', 'url' => '/other', 'locale' => 'en_US'],
    ]);

    $collection = Collection::make('posts');
    $collection->title('Posts');
    $collection->sites($collectionSites);
    $collection->save();

    app(ServiceProvider::class, ['app' => app()])->registerFeedRoutes();
}

it('registers the feed under every site, whichever sites the posts collection is enabled on', function (): void {
    registerFeedFor(['default', 'news']);

    expect(feedRouteUris())->toBe(['feed.xml', 'news/feed.xml', 'other/feed.xml']);
});

it('registers the feed when the host has no posts collection', function (): void {
    config(['statamic.system.multisite' => true]);
    Site::setSites([
        'default' => ['name' => 'Default', 'url' => '/', 'locale' => 'en_US'],
        'news' => ['name' => 'News', 'url' => '/news', 'locale' => 'en_US'],
    ]);

    app(ServiceProvider::class, ['app' => app()])->registerFeedRoutes();

    expect(feedRouteUris())->toBe(['feed.xml', 'news/feed.xml']);
});

it('reads no collection while registering, so a cached collection that cannot load cannot break the boot', function (): void {
    config(['statamic.system.multisite' => true]);
    Site::setSites([
        'default' => ['name' => 'Default', 'url' => '/', 'locale' => 'en_US'],
        'news' => ['name' => 'News', 'url' => '/news', 'locale' => 'en_US'],
    ]);

    // Stand in for the Stache failing to unserialize a stale cached collection: any collection
    // read throws, and any other call on the facade is refused
    Collection::shouldReceive('findByHandle')->andThrow(new Error('The script tried to call a method on an incomplete object.'));

    app(ServiceProvider::class, ['app' => app()])->registerFeedRoutes();

    expect(feedRouteUris())->toBe(['feed.xml', 'news/feed.xml']);
});

it('registers each shared site prefix once', function (): void {
    config(['statamic.system.multisite' => true]);
    Site::setSites([
        'default' => ['name' => 'Default', 'url' => '/', 'locale' => 'en_US'],
        'twin' => ['name' => 'Twin', 'url' => '/', 'locale' => 'en_US'],
    ]);
    $collection = Collection::make('posts');
    $collection->sites(['default', 'twin']);
    $collection->save();

    app(ServiceProvider::class, ['app' => app()])->registerFeedRoutes();

    expect(feedRouteUris())->toBe(['feed.xml']);
});

it('skips a site that has no URL', function (): void {
    config(['statamic.system.multisite' => true]);

    $collection = Collection::make('posts');
    $collection->sites(['default', 'ghost']);
    $collection->save();

    $ghost = Mockery::mock(Statamic\Sites\Site::class);
    $ghost->shouldReceive('handle')->andReturn('ghost');
    $ghost->shouldReceive('url')->andReturn(null);

    $default = Site::default();
    $sites = Site::partialMock();
    $sites->shouldReceive('all')->andReturn(collect([$default, $ghost]));
    $sites->shouldReceive('multiEnabled')->andReturn(true);
    $sites->shouldReceive('default')->andReturn($default);

    app(ServiceProvider::class, ['app' => app()])->registerFeedRoutes();

    expect(feedRouteUris())->toBe(['feed.xml']);
});
