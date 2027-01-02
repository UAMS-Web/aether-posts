<?php

declare(strict_types=1);

namespace UAMSWebAetherPosts\Services\ComputedFields\Registration;

use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use UAMSWebAetherPosts\Services\Posts\PostsAutomaticExcerptService;

/**
 * Registers the `automatic_excerpt` computed for the `posts` collection, which a category page
 * prints for a post that stores no `excerpt` (UAMS-Web/aether-posts#263).
 */
final readonly class PostsAutomaticExcerptCollectionComputedRegistrar
{
    /**
     * @param  PostsAutomaticExcerptService  $excerpts  Builds the 160-character excerpt from the post body.
     */
    public function __construct(
        private PostsAutomaticExcerptService $excerpts
    ) {}

    /**
     * Register the `automatic_excerpt` computed with Statamic.
     */
    public function register(): void
    {
        Collection::computed(
            'posts',
            'automatic_excerpt',
            fn (Entry $entry, mixed $_stored): string => $this->excerpts->excerpt($entry)
        );
    }
}
