<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Query\Builder;
use UAMSWebAetherPosts\Scopes\PostsInPostTag;

uses(MockeryPHPUnitIntegration::class);

covers(PostsInPostTag::class);

/**
 * The reverse lookup behind a `post_tags` archive: "the posts tagged with this tag". A post
 * references its tags through the `post_tags` entries field, so the scope is a
 * `whereJsonContains` over that array.
 *
 * @command  vendor/bin/pest tests/Unit/Scopes/PostsInPostTagScopeTest.php
 */
it('constrains the query to posts whose post_tags field contains the tag id', function (): void {
    $query = Mockery::mock(Builder::class);
    $query->shouldReceive('whereJsonContains')->once()->with('post_tags', 'tag-cardiology')->andReturnSelf();

    (new PostsInPostTag)->apply($query, ['tag' => 'tag-cardiology']);
});

it('matches nothing when no tag id is supplied, so an id-less context never lists every post', function (): void {
    // A null needle intersects no post's tag array, so the query stays constrained (empty)
    $query = Mockery::mock(Builder::class);
    $query->shouldReceive('whereJsonContains')->once()->with('post_tags', null)->andReturnSelf();

    (new PostsInPostTag)->apply($query, []);
});
