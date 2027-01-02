<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use UAMSWebAetherPosts\Services\ComputedFields\Registration\PostsAutomaticExcerptCollectionComputedRegistrar;
use UAMSWebAetherPosts\Services\Posts\PostsAutomaticExcerptService;
use UAMSWebAetherPosts\Services\Posts\PostsReadingMetricsService;

uses(MockeryPHPUnitIntegration::class);

covers(PostsAutomaticExcerptCollectionComputedRegistrar::class);

/**
 * @covers \UAMSWebAetherPosts\Services\ComputedFields\Registration\PostsAutomaticExcerptCollectionComputedRegistrar
 *
 * @command  vendor/bin/pest tests/Integration/Services/ComputedFields/Registration/PostsAutomaticExcerptCollectionComputedRegistrarTest.php
 */
it('registers an automatic_excerpt computed on the posts collection that returns the service excerpt', function (): void {
    $registrar = new PostsAutomaticExcerptCollectionComputedRegistrar(
        new PostsAutomaticExcerptService(new PostsReadingMetricsService)
    );

    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('get')->with('content')->andReturn('alpha beta');

    // Call the registered callback as Statamic would, with the entry and its stored value
    $result = null;
    Collection::shouldReceive('computed')
        ->withArgs(function ($collection, $key, $cb) use (&$result, $entry): bool {
            if (\is_callable($cb)) {
                $result = $cb($entry, null);
            }

            return $collection === 'posts' && $key === 'automatic_excerpt' && \is_callable($cb);
        })
        ->once();

    $registrar->register();

    expect($result)->toBe('alpha beta');
});
