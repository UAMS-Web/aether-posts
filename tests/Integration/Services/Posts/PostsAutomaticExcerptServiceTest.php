<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Entries\Entry;
use Statamic\Modifiers\Modify;
use Statamic\Statamic;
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
 * What Statamic's `safe_truncate` modifier gives for the text at 160 characters.
 */
function automaticExcerptModifier(string $text): mixed
{
    /** @var Modify<array-key, mixed> $modify */
    $modify = Statamic::modify($text);

    return $modify->modify('safe_truncate', [160]);
}

/**
 * A posts entry whose `content` field holds the given value.
 */
function automaticExcerptEntry(mixed $content): Entry
{
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('get')->with('content')->andReturn($content);

    return $entry;
}

it('keeps a body of 160 characters or fewer whole', function (): void {
    $service = new PostsAutomaticExcerptService(new PostsReadingMetricsService);
    $body = str_repeat('a', 159).'b';

    expect($service->excerpt(automaticExcerptEntry($body)))->toBe($body)
        ->and($service->excerpt(automaticExcerptEntry('short text')))->toBe('short text');
});

it('cuts a longer body as safe_truncate does at 160 characters, on a word boundary and with no ending', function (): void {
    $service = new PostsAutomaticExcerptService(new PostsReadingMetricsService);
    $body = 'Lung cancer screening is recommended for adults aged fifty to eighty who smoke or quit within the last fifteen years. Talk with your doctor about whether a low dose scan is right for you and what the results mean.';

    $excerpt = $service->excerpt(automaticExcerptEntry($body));

    expect($excerpt)->toBe('Lung cancer screening is recommended for adults aged fifty to eighty who smoke or quit within the last fifteen years. Talk with your doctor about whether a low')
        ->and(mb_strlen($excerpt))->toBeLessThanOrEqual(160)
        ->and($excerpt)->toBe(automaticExcerptModifier($body));
});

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
