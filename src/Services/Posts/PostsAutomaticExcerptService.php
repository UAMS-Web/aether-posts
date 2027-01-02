<?php

declare(strict_types=1);

namespace UAMSWebAetherPosts\Services\Posts;

use Statamic\Entries\Entry;
use Statamic\Modifiers\Modify;
use Statamic\Statamic;

/**
 * Builds the excerpt a category page prints for a post that stores none (UAMS-Web/aether-posts#263).
 *
 * The excerpt is the post body as plain text, cut by Statamic's `safe_truncate` modifier at 160
 * characters: the cut falls on a word boundary, never inside a word, and adds no ending. A body of
 * 160 characters or fewer is kept whole. A post with no body text has no excerpt.
 */
class PostsAutomaticExcerptService
{
    /**
     * The `safe_truncate` length.
     */
    public const int LENGTH = 160;

    /**
     * @param  PostsReadingMetricsService  $metrics  Reads the post body as plain text.
     */
    public function __construct(
        private readonly PostsReadingMetricsService $metrics
    ) {}

    /**
     * The automatic excerpt of a post.
     *
     * @param  Entry  $entry  Post entry
     * @return string The body cut by `safe_truncate` at 160 characters, or an empty string for no text
     */
    public function excerpt(
        Entry $entry
    ): string {
        // Cut the plain body text with the modifier the site's own templates would use
        /** @var Modify<array-key, mixed> $modify */
        $modify = Statamic::modify($this->metrics->bodyText($entry));
        $excerpt = $modify->modify('safe_truncate', [self::LENGTH]);

        // `safe_truncate` returns a string for a string, so the fallback is never reached
        // owner: @joshdaugherty, review: 2027-06-28
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        return \is_string($excerpt) ? $excerpt : '';
    }
}
