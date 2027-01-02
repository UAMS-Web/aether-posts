<?php

declare(strict_types=1);

namespace UAMSWebAetherPosts\Services\Posts;

use Statamic\Entries\Entry;

/**
 * Builds the excerpt WordPress printed for a post that stores none (UAMS-Web/aether-posts#263).
 *
 * WordPress takes the first 55 whitespace-delimited words of the post body and, only when the
 * body is longer, follows them with ` [&hellip;]` (`wp_trim_excerpt()` over `wp_trim_words()`).
 * A post with no body text has no excerpt.
 */
class PostsAutomaticExcerptService
{
    /**
     * The number of words WordPress keeps, the `excerpt_length` default.
     */
    public const int WORDS = 55;

    /**
     * What WordPress appends to a cut excerpt, the `excerpt_more` default, with the entity decoded.
     */
    public const string MORE = ' […]';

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
     * @return string The body when it holds at most 55 words, else its first 55 words and ` […]`, or an empty string for no text
     */
    public function excerpt(
        Entry $entry
    ): string {
        // Split the plain body text on whitespace. A limit of -1 and of 0 both mean no limit, so the
        // incremented value cannot change the result.
        // @pest-mutate-ignore: IncrementInteger
        $words = preg_split('/\s+/u', $this->metrics->bodyText($entry), -1, PREG_SPLIT_NO_EMPTY);

        // `preg_split()` returns false only on invalid UTF-8, which `bodyText()` has already replaced, so
        // the false arm is never reached and a true in its place changes nothing.
        // @pest-mutate-ignore: FalseToTrue
        $list = $words === false ? [] : $words;

        // Keep a body that fits as it is
        if (\count($list) <= self::WORDS) {
            return implode(' ', $list);
        }

        // Cut at 55 words and mark the cut
        return implode(' ', \array_slice($list, 0, self::WORDS)).self::MORE;
    }
}
