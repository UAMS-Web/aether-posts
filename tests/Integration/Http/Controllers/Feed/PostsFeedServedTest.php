<?php

declare(strict_types=1);

use UAMSWebAetherPosts\ServiceProvider;
use UAMSWebAetherPosts\Tests\TestCase;

use function Pest\Laravel\get;

covers(ServiceProvider::class);

/**
 * The feed reaches a request when the host has a `posts` collection at boot, which is when the
 * add-on registers its route ahead of Statamic's catch-all. The collection file is handed to the
 * base test case before the application boots, so the Stache reads it the way a host's content
 * directory is read.
 *
 * @command  vendor/bin/pest tests/Integration/Http/Controllers/Feed/PostsFeedServedTest.php
 */
beforeAll(function (): void {
    // Give the Stache a `posts` collection to find when the add-on boots
    TestCase::$bootCollections = ['posts' => 'title: Posts'];
});

afterAll(function (): void {
    // Leave no collection behind for another test file
    TestCase::$bootCollections = [];
});

it('serves the default site feed at /feed.xml as RSS 2.0', function (): void {
    $response = get('/feed.xml');

    $response->assertOk();
    $response->assertHeader('Content-Type', 'application/rss+xml; charset=UTF-8');

    /** @var SimpleXMLElement $xml */
    $xml = simplexml_load_string((string) $response->getContent());
    expect($xml->getName())->toBe('rss');
    expect(isset($xml->channel))->toBeTrue();
});
