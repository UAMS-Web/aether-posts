<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Facades\Site;
use Statamic\Sites\Site as SiteObject;
use UAMSWebAetherPosts\Services\Posts\NewsSpringboardService;
use UAMSWebAetherPosts\Tags\NewsSpringboard;

uses(MockeryPHPUnitIntegration::class);

covers(NewsSpringboard::class);

/**
 * Narrow mutate coverage for UAMSWebAetherPosts\Tags\NewsSpringboard ternary / coalesce arms.
 *
 * Mutation: 100% on UAMSWebAetherPosts\Tags\NewsSpringboard.
 *
 * @command  php artisan test --compact tests/Integration/Tags/NewsSpringboardMutationTest.php
 */
it('passes an empty site handle when Site::current()->handle() is not a string', function (): void {
    // TernaryNegated / EmptyStringToNotEmpty on ``is_string($handle) ? $handle : ''``.
    $site = Mockery::mock(SiteObject::class);
    $site->shouldReceive('handle')->once()->andReturn(123);
    Site::shouldReceive('current')->once()->andReturn($site);

    $service = Mockery::mock(NewsSpringboardService::class);
    $service->shouldReceive('resolveSections')
        ->once()
        ->with([], '')
        ->andReturn([]);
    app()->instance(NewsSpringboardService::class, $service);

    $tag = new NewsSpringboard;
    $tag->setContext(['sections' => []]);
    $tag->setParameters([]);

    expect($tag->index())->toBe([
        'sections' => [],
        'no_results' => true,
    ]);
});

it('prefers the explicit sections param over the context field', function (): void {
    // CoalesceRemoveLeft on ``$param ?? $context->get('sections')``.
    $site = Mockery::mock(SiteObject::class);
    $site->shouldReceive('handle')->once()->andReturn('news');
    Site::shouldReceive('current')->once()->andReturn($site);

    $fromParam = [
        ['section_heading' => 'From param', 'category' => ['cat-a'], 'count' => 1],
    ];
    $fromContext = [
        ['section_heading' => 'From context', 'category' => ['cat-b'], 'count' => 1],
    ];

    $service = Mockery::mock(NewsSpringboardService::class);
    $service->shouldReceive('resolveSections')
        ->once()
        ->withArgs(
            // NewsSectionGrid::normalize maps section_heading to heading.
            fn (array $sections, string $handle): bool => $handle === 'news'
            && data_get($sections, '0.heading') === 'From param'
        )
        ->andReturn([
            ['heading' => 'From param', 'posts' => []],
        ]);
    app()->instance(NewsSpringboardService::class, $service);

    $tag = new NewsSpringboard;
    $tag->setContext(['sections' => $fromContext]);
    $tag->setParameters(['sections' => $fromParam]);

    $result = $tag->index();

    expect($result['no_results'])->toBeFalse()
        ->and(data_get($result, 'sections.0.heading'))->toBe('From param');
});
