<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Entries\Entry as EntryObject;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Statamic\Query\Builder;
use Statamic\Sites\Site as SiteObject;
use UAMSWebAetherPosts\Scopes\PostsInPostCategoryBySlug;

covers(PostsInPostCategoryBySlug::class);

uses(MockeryPHPUnitIntegration::class);

/**
 * Narrow mutate coverage for UAMSWebAetherPosts\Scopes\PostsInPostCategoryBySlug.
 *
 * Mutation: 100% on UAMSWebAetherPosts\Scopes\PostsInPostCategoryBySlug (11 mutants), measured on macOS 26.5 (arm64) on 2026-11-26 with PHP 8.4.28 and Herd's Xdebug 3.5.3, without --covered-only,
 * over this file, PostsInPostCategoryBySlugScopeTest and ClassifiedsBoardTest
 * (UAMS-Web/uams-statamic#842). No mutant is annotated.
 *
 * @command  php artisan test --compact tests/Unit/Scopes/PostsInPostCategoryBySlugMutationTest.php
 */
it('is a no-op for a missing or blank category_slug', function (array $values): void {
    /** @var array<string, mixed> $values */
    Entry::shouldReceive('query')->never();

    $query = Mockery::mock(Builder::class);
    $query->shouldReceive('whereJsonContains')->never();

    (new PostsInPostCategoryBySlug)->apply(
        $query,
        $values,
    );
})->with([
    'absent key' => [[]],
    'null' => [['category_slug' => null]],
    'empty string' => [['category_slug' => '']],
    'non-string' => [['category_slug' => 12]],
]);

it('filters posts by the resolved category id on the current site', function (): void {
    $site = Mockery::mock(SiteObject::class);
    $site->shouldReceive('handle')->once()->andReturn('news');
    Site::shouldReceive('current')->once()->andReturn($site);

    $category = Mockery::mock(EntryObject::class);
    $category->shouldReceive('id')->once()->andReturn('cat-9');

    $categoryQuery = Mockery::mock();
    $categoryQuery->shouldReceive('where')->with('collection', 'post_categories')->once()->andReturnSelf();
    $categoryQuery->shouldReceive('where')->with('site', 'news')->once()->andReturnSelf();
    $categoryQuery->shouldReceive('where')->with('slug', 'cardiology')->once()->andReturnSelf();
    $categoryQuery->shouldReceive('first')->once()->andReturn($category);

    Entry::shouldReceive('query')->once()->andReturn($categoryQuery);

    $query = Mockery::mock(Builder::class);
    $query->shouldReceive('whereJsonContains')
        ->once()
        ->with(
            'post_categories',
            'cat-9',
        )
        ->andReturnSelf();

    (new PostsInPostCategoryBySlug)->apply(
        $query,
        ['category_slug' => 'cardiology'],
    );
});

it('filters by null when the slug resolves to no category', function (): void {
    // Unknown slug → nullsafe id → empty listing.
    $site = Mockery::mock(SiteObject::class);
    $site->shouldReceive('handle')->once()->andReturn('default');
    Site::shouldReceive('current')->once()->andReturn($site);

    $categoryQuery = Mockery::mock();
    $categoryQuery->shouldReceive('where')->andReturnSelf();
    $categoryQuery->shouldReceive('first')->once()->andReturnNull();

    Entry::shouldReceive('query')->once()->andReturn($categoryQuery);

    $query = Mockery::mock(Builder::class);
    $query->shouldReceive('whereJsonContains')
        ->once()
        ->with(
            'post_categories',
            null,
        )
        ->andReturnSelf();

    (new PostsInPostCategoryBySlug)->apply(
        $query,
        ['category_slug' => 'missing-slug'],
    );
});
