<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use UAMSWebAetherPosts\Http\Controllers\Feed\PostsFeedController;
use UAMSWebAetherPosts\ServiceProvider;
use UAMSWebAetherPosts\Tests\TestCase;

use function Pest\Laravel\get;

covers(ServiceProvider::class);
covers(PostsFeedController::class);

/**
 * A host with no `posts` collection at boot still has the feed route, and a request to it answers
 * as a missing page (UAMS-Web/aether-posts#66). The route is not registered from a collection read at
 * boot, so there is nothing for a collection that has since gone to leave behind, and the request
 * reaches the controller rather than failing inside the entry query.
 *
 * @command  vendor/bin/pest tests/Integration/Http/Controllers/Feed/PostsFeedWithoutCollectionTest.php
 */
beforeAll(function (): void {
    // Give the Stache no collection to find when the add-on boots
    TestCase::$bootCollections = [];
});

it('registers the feed route although the host has no posts collection', function (): void {
    $uris = [];
    foreach (Route::getRoutes()->getRoutes() as $route) {
        if ($route->getActionName() === PostsFeedController::class) {
            $uris[] = $route->uri();
        }
    }

    expect($uris)->toBe(['feed.xml']);
});

it('answers /feed.xml with a 404, not a 500, when the host has no posts collection', function (): void {
    get('/feed.xml')->assertNotFound();
});
