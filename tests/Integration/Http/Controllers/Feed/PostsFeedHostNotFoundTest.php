<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use UAMSWebAetherPosts\Http\Controllers\Feed\PostsFeedController;
use UAMSWebAetherPosts\Tests\TestCase;

use function Pest\Laravel\get;

covers(PostsFeedController::class);

/**
 * A request for the feed on a site without posts is answered by the host's own `errors.404` view
 * (UAMS-Web/aether-posts#74), not by the framework's bare page.
 *
 * @command  vendor/bin/pest tests/Integration/Http/Controllers/Feed/PostsFeedHostNotFoundTest.php
 */
beforeAll(function (): void {
    // Give the Stache no collection to find when the add-on boots
    TestCase::$bootCollections = [];
});

beforeEach(function (): void {
    // A views directory of this worker's own, holding the host's themed 404
    $this->hostViews = sys_get_temp_dir().'/aether-posts-404-'.uniqid('', true);
    File::ensureDirectoryExists($this->hostViews.'/errors');
    File::put($this->hostViews.'/errors/404.antlers.html', 'HOST-THEMED-404');
    View::addLocation($this->hostViews);
});

afterEach(function (): void {
    File::deleteDirectory($this->hostViews);
});

it('renders the host 404 page for /feed.xml on a site without posts', function (): void {
    get('/feed.xml')
        ->assertNotFound()
        ->assertSee('HOST-THEMED-404');
});
