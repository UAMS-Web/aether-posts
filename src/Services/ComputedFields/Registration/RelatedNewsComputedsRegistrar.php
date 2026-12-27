<?php

declare(strict_types=1);

namespace UAMSWebAetherPosts\Services\ComputedFields\Registration;

use Statamic\Facades\Collection;
use UAMSWebAetherPosts\Services\ComputedFields\Reverse\RelatedNewsComputedValues;

/**
 * Registers `related_news` on the clinical collections a post can name (UAMS-Web/uams-statamic#57).
 *
 * It is a computed value rather than a tag because the clinical templates live in a package that
 * does not require this one. On a host without this add-on the value is absent and reads as empty,
 * where a tag that is not installed would fail the page.
 */
final readonly class RelatedNewsComputedsRegistrar
{
    /**
     * @param  RelatedNewsComputedValues  $news  Finds the posts that name an entry.
     */
    public function __construct(
        private RelatedNewsComputedValues $news
    ) {}

    /**
     * Register the value on each clinical collection a post can name.
     */
    public function register(): void
    {
        Collection::computed(
            array_keys(RelatedNewsComputedValues::POST_FIELDS),
            'related_news',
            $this->news->resolve(...)
        );
    }
}
