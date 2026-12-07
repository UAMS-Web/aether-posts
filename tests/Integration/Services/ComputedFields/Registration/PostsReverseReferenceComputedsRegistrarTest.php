<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Entries\Entry;
use Statamic\Entries\EntryCollection;
use Statamic\Facades\Collection;
use UAMSWebAetherPosts\Services\ComputedFields\Registration\PostsReverseReferenceComputedsRegistrar;
use UAMSWebAetherPosts\Services\ComputedFields\Reverse\PostsReverseReferenceComputedValues;

uses(MockeryPHPUnitIntegration::class);

covers(PostsReverseReferenceComputedsRegistrar::class);

/**
 * Behavioral coverage for {@see PostsReverseReferenceComputedsRegistrar}: it registers one
 * `referenced_by_posts` computed on the posts collection, backed by the reverse-reference service.
 *
 * @command  vendor/bin/pest tests/Integration/Services/ComputedFields/Registration/PostsReverseReferenceComputedsRegistrarTest.php
 */
it('registers referenced_by_posts on the posts collection, answered by the reverse lookup', function (): void {
    $registrar = new PostsReverseReferenceComputedsRegistrar(
        app()->make(PostsReverseReferenceComputedValues::class)
    );

    $registered = null;
    Collection::shouldReceive('computed')
        ->once()
        ->withArgs(function (mixed $collection, mixed $key, mixed $callback) use (&$registered): bool {
            $registered = $callback;

            return $collection === 'posts' && $key === 'referenced_by_posts' && \is_callable($callback);
        });

    $registrar->register();

    // An unsaved post has no id to be referenced by, so the lookup answers an empty set
    expect($registered)->toBeCallable()
        ->and(\is_callable($registered) ? $registered(new Entry) : null)->toBeInstanceOf(EntryCollection::class);
});
