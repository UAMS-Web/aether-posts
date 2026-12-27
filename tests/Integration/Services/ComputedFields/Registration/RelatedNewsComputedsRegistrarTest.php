<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Entries\Entry;
use Statamic\Entries\EntryCollection;
use Statamic\Facades\Collection;
use UAMSWebAetherPosts\Services\ComputedFields\Registration\RelatedNewsComputedsRegistrar;
use UAMSWebAetherPosts\Services\ComputedFields\Reverse\RelatedNewsComputedValues;

uses(MockeryPHPUnitIntegration::class);

covers(RelatedNewsComputedsRegistrar::class);

/**
 * Behavioral coverage for {@see RelatedNewsComputedsRegistrar}: it registers one `related_news`
 * computed on both clinical collections, answered by the news lookup.
 *
 * @command  vendor/bin/pest tests/Integration/Services/ComputedFields/Registration/RelatedNewsComputedsRegistrarTest.php
 */
it('registers related_news on the clinical collections, answered by the news lookup', function (): void {
    $registered = null;
    Collection::shouldReceive('computed')
        ->once()
        ->withArgs(function (mixed $collections, mixed $key, mixed $callback) use (&$registered): bool {
            $registered = $callback;

            return $collections === ['clinical_expertise', 'clinical_locations'] && $key === 'related_news' && \is_callable($callback);
        });

    $registrar = new RelatedNewsComputedsRegistrar(new RelatedNewsComputedValues);
    $registrar->register();

    // An unsaved entry has no id to be named by, so the lookup answers an empty set
    expect(\is_callable($registered) ? $registered(new Entry) : null)->toBeInstanceOf(EntryCollection::class);
});
