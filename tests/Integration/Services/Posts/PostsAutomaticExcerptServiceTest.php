<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Entries\Entry;
use UAMSWebAetherPosts\Services\Posts\PostsAutomaticExcerptService;
use UAMSWebAetherPosts\Services\Posts\PostsReadingMetricsService;

uses(MockeryPHPUnitIntegration::class);

covers(PostsAutomaticExcerptService::class);

/**
 * The automatic excerpt WordPress printed for a post that stores none (UAMS-Web/aether-posts#263).
 *
 * @command  vendor/bin/pest tests/Integration/Services/Posts/PostsAutomaticExcerptServiceTest.php
 */

/**
 * A posts entry whose `content` field holds the given value.
 */
function automaticExcerptEntry(mixed $content): Entry
{
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('get')->with('content')->andReturn($content);

    return $entry;
}

/**
 * The text of the given number of numbered words: "w1 w2 ... wN".
 */
function automaticExcerptWords(int $count): string
{
    return implode(' ', array_map(static fn (int $n): string => 'w'.$n, range(1, $count)));
}

it('keeps the whole body when it holds no more than 55 words', function (int $count): void {
    $service = new PostsAutomaticExcerptService(new PostsReadingMetricsService);

    expect($service->excerpt(automaticExcerptEntry(automaticExcerptWords($count))))->toBe(automaticExcerptWords($count));
})->with([1, 54, 55]);

it('cuts a longer body at 55 words and marks the cut', function (int $count): void {
    $service = new PostsAutomaticExcerptService(new PostsReadingMetricsService);

    $excerpt = $service->excerpt(automaticExcerptEntry(automaticExcerptWords($count)));

    expect($excerpt)->toBe(automaticExcerptWords(55).' […]')
        ->and(explode(' ', $excerpt))->toHaveCount(56);
})->with([56, 200]);

it('reads the body as plain text with markup and runs of whitespace collapsed', function (): void {
    $service = new PostsAutomaticExcerptService(new PostsReadingMetricsService);

    expect($service->excerpt(automaticExcerptEntry("<p>One   <strong>two</strong></p>\n\n<p>three</p>")))->toBe('One two three');
});

it('gives no excerpt for a post with no body text', function (mixed $content): void {
    $service = new PostsAutomaticExcerptService(new PostsReadingMetricsService);

    expect($service->excerpt(automaticExcerptEntry($content)))->toBe('');
})->with([[null], [''], ['   '], ['<p></p>']]);

it('leaves boilerplates, segment titles and transcripts out of the excerpt', function (): void {
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('get')->with('content')->andReturn('Body only');
    // Any other field read would be a mock failure: the excerpt is the body alone
    $service = new PostsAutomaticExcerptService(new PostsReadingMetricsService);

    expect($service->excerpt($entry))->toBe('Body only');
});
