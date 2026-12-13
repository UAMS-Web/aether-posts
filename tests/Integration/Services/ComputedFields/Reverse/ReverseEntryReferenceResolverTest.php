<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Facade;
use Statamic\Contracts\Entries\EntryRepository;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWebAetherPosts\Services\ComputedFields\Reverse\ReverseEntryReferenceResolver;

covers(ReverseEntryReferenceResolver::class);

/**
 * Behavioral coverage for {@see ReverseEntryReferenceResolver} against real saved entries in the test's
 * own Stache, not a mock, because the risk is storage shape: one `entries` handle is stored as a scalar
 * by the Control Panel and as an array by the WordPress import. These cases assert it matches an id
 * stored as a scalar, a single-element array and a multi-element array, honors the published filter,
 * spans several source collections, keeps its memoized results apart, and, for `resolveNested()`,
 * matches an id nested inside a group or replicator value that a shallow `resolve()` does not.
 *
 * Ported from `UAMS-Web/aether-campus`, which carries the same class, and extended for this copy's
 * cache key. Helpers and constants are prefixed `reverseRef` so they never collide with another file's.
 *
 * @command  vendor/bin/pest tests/Integration/Services/ComputedFields/Reverse/ReverseEntryReferenceResolverTest.php
 */
const REVERSE_REF_PREFIX = 'zz-rev-';

const REVERSE_REF_PROBE_FIELD = 'zz_reverse_probe';

const REVERSE_REF_NESTED_PROBE_FIELD = 'zz_reverse_nested_probe';

const REVERSE_REF_SEGMENTS_PROBE_FIELD = 'zz_reverse_segments_probe';

const REVERSE_REF_COLLECTION_A = 'reusable_content';

const REVERSE_REF_COLLECTION_B = 'tables';

/**
 * Save an entry into a flat collection carrying the probe field set to the given
 * raw value (scalar, array, or null), published unless told otherwise.
 */
function reverseRefMakeEntry(string $collection, string $suffix, mixed $probeValue, bool $published = true): Statamic\Entries\Entry
{
    $data = ['title' => 'Rev '.$suffix];

    if ($probeValue !== null) {
        $data[REVERSE_REF_PROBE_FIELD] = $probeValue;
    }

    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    $entry->collection($collection);
    $entry->locale('default');
    $entry->slug(REVERSE_REF_PREFIX.$suffix);
    $entry->published($published);
    $entry->data($data);
    $entry->save();

    return $entry;
}

/**
 * Save an entry into a flat collection carrying the NESTED probe field set to the
 * given (associative or multi-level) value, modeling a `creator`-style group whose
 * per-role sub-fields each hold entry ids.
 */
function reverseRefMakeNestedEntry(string $collection, string $suffix, mixed $nestedValue, bool $published = true): Statamic\Entries\Entry
{
    $data = ['title' => 'Rev nested '.$suffix];

    if ($nestedValue !== null) {
        $data[REVERSE_REF_NESTED_PROBE_FIELD] = $nestedValue;
    }

    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    $entry->collection($collection);
    $entry->locale('default');
    $entry->slug(REVERSE_REF_PREFIX.$suffix);
    $entry->published($published);
    $entry->data($data);
    $entry->save();

    return $entry;
}

/**
 * The sorted slugs of a resolved reverse set.
 *
 * @param  iterable<Statamic\Entries\Entry>  $set
 * @return array<int, string>
 */
function reverseRefSlugs(iterable $set): array
{
    $slugs = [];
    foreach ($set as $entry) {
        /** @var string $slug */
        $slug = $entry->slug();
        $slugs[] = $slug;
    }

    sort($slugs);

    return $slugs;
}

beforeEach(function (): void {
    // Testbench ships no content, so create the two flat source collections the cases write into
    foreach ([REVERSE_REF_COLLECTION_A, REVERSE_REF_COLLECTION_B] as $handle) {
        if (! Collection::find($handle)) {
            Collection::make($handle)->save();
        }
    }

    Blink::flush();
});

it('matches a reference stored as a scalar, a single-element array, and a multi-element array', function (): void {
    $targetId = 'zz-target-facility-id';

    // Three pointing entries, each storing the SAME target id in a different YAML shape.
    reverseRefMakeEntry(REVERSE_REF_COLLECTION_A, 'scalar', $targetId);                      // probe: <id>
    reverseRefMakeEntry(REVERSE_REF_COLLECTION_A, 'single-array', [$targetId]);             // probe:\n  - <id>
    reverseRefMakeEntry(REVERSE_REF_COLLECTION_A, 'multi-array', ['other-id', $targetId]);  // probe:\n  - other\n  - <id>

    // A non-matching entry (different id) must be excluded.
    reverseRefMakeEntry(REVERSE_REF_COLLECTION_A, 'unrelated', ['some-other-id']);

    $resolved = app(ReverseEntryReferenceResolver::class)
        ->resolve(REVERSE_REF_COLLECTION_A, REVERSE_REF_PROBE_FIELD, $targetId);

    expect(reverseRefSlugs($resolved))->toBe([
        REVERSE_REF_PREFIX.'multi-array',
        REVERSE_REF_PREFIX.'scalar',
        REVERSE_REF_PREFIX.'single-array',
    ]);
});

it('spans multiple source collections in one reverse', function (): void {
    $targetId = 'zz-shared-target';

    reverseRefMakeEntry(REVERSE_REF_COLLECTION_A, 'a', $targetId);
    reverseRefMakeEntry(REVERSE_REF_COLLECTION_B, 'b', [$targetId]);

    $resolved = app(ReverseEntryReferenceResolver::class)
        ->resolve([REVERSE_REF_COLLECTION_A, REVERSE_REF_COLLECTION_B], REVERSE_REF_PROBE_FIELD, $targetId);

    expect(reverseRefSlugs($resolved))->toBe([REVERSE_REF_PREFIX.'a', REVERSE_REF_PREFIX.'b']);
});

it('restricts to published pointing entries by default and includes drafts when asked', function (): void {
    $targetId = 'zz-pub-target';

    reverseRefMakeEntry(REVERSE_REF_COLLECTION_A, 'published', $targetId, published: true);
    reverseRefMakeEntry(REVERSE_REF_COLLECTION_A, 'draft', $targetId, published: false);

    $resolver = app(ReverseEntryReferenceResolver::class);

    // Default: published only.
    expect(reverseRefSlugs($resolver->resolve(REVERSE_REF_COLLECTION_A, REVERSE_REF_PROBE_FIELD, $targetId)))
        ->toBe([REVERSE_REF_PREFIX.'published']);

    // Same request, no flush: the draft-inclusive reverse must not reuse the published-only set.
    // Explicitly include drafts.
    expect(reverseRefSlugs($resolver->resolve(REVERSE_REF_COLLECTION_A, REVERSE_REF_PROBE_FIELD, $targetId, publishedOnly: false)))
        ->toBe([REVERSE_REF_PREFIX.'draft', REVERSE_REF_PREFIX.'published']);
});

it('returns an empty set for a target that nothing references', function (): void {
    reverseRefMakeEntry(REVERSE_REF_COLLECTION_A, 'unrelated', ['some-other-id']);

    $resolved = app(ReverseEntryReferenceResolver::class)
        ->resolve(REVERSE_REF_COLLECTION_A, REVERSE_REF_PROBE_FIELD, 'zz-nobody-points-here');

    expect(reverseRefSlugs($resolved))->toBe([]);
});

it('skips a source collection that does not exist but still queries the real ones (#1458)', function (): void {
    // A configured source collection can be absent from the current Stache (e.g. a
    // minimal/isolated test root that provisions only some collections). Querying
    // it made `whereStatus('published')` apply per-collection status logic over a
    // handle with no live collection and fatal ("Call to a member function handle()
    // on null"). The resolver must skip the missing handle (a collection that does
    // not exist holds no reverse references) and still query the real ones.
    $targetId = 'zz-mixed-target';
    reverseRefMakeEntry(REVERSE_REF_COLLECTION_A, 'real-match', $targetId);

    $resolver = app(ReverseEntryReferenceResolver::class);

    // A missing handle alone: empty set, no fatal.
    expect(reverseRefSlugs($resolver->resolve('zz_no_such_collection', REVERSE_REF_PROBE_FIELD, $targetId)))
        ->toBe([]);

    Blink::flush();

    // A missing handle mixed with a real one: the real match still resolves (the
    // missing collection is dropped, not allowed to crash or void the whole query).
    expect(reverseRefSlugs($resolver->resolve([REVERSE_REF_COLLECTION_A, 'zz_no_such_collection'], REVERSE_REF_PROBE_FIELD, $targetId)))
        ->toBe([REVERSE_REF_PREFIX.'real-match']);
});

it('returns an empty set (and no query) for a null or empty target id', function (): void {
    // A not-yet-saved target has no id to be referenced by; must short-circuit.
    $resolver = app(ReverseEntryReferenceResolver::class);

    Entry::shouldReceive('query')->never();

    expect($resolver->resolve(REVERSE_REF_COLLECTION_A, REVERSE_REF_PROBE_FIELD, null)->all())->toBe([])
        ->and($resolver->resolve(REVERSE_REF_COLLECTION_A, REVERSE_REF_PROBE_FIELD, '')->all())->toBe([])
        ->and($resolver->resolveNested(REVERSE_REF_COLLECTION_A, REVERSE_REF_NESTED_PROBE_FIELD, '')->all())->toBe([]);

    // Restore the real facade so the suite teardown can query entries.
    app()->forgetInstance(EntryRepository::class);
    Facade::clearResolvedInstance(EntryRepository::class);
});

it('resolveNested matches an id nested anywhere inside a group value, spanning roles', function (): void {
    $targetId = 'zz-nested-person';

    // A `creator`-style group: the target id appears under one role sub-field.
    reverseRefMakeNestedEntry(REVERSE_REF_COLLECTION_A, 'as-writer', ['writer' => [$targetId], 'editor' => ['someone-else']]);
    // Same target under a different role, stored as a scalar rather than an array.
    reverseRefMakeNestedEntry(REVERSE_REF_COLLECTION_A, 'as-host', ['host' => $targetId, 'guest' => null]);
    // A group that never names the target must be excluded.
    reverseRefMakeNestedEntry(REVERSE_REF_COLLECTION_A, 'no-match', ['writer' => ['other-1'], 'editor' => ['other-2']]);

    $resolved = app(ReverseEntryReferenceResolver::class)
        ->resolveNested(REVERSE_REF_COLLECTION_A, REVERSE_REF_NESTED_PROBE_FIELD, $targetId);

    expect(reverseRefSlugs($resolved))->toBe([REVERSE_REF_PREFIX.'as-host', REVERSE_REF_PREFIX.'as-writer']);
});

it('keeps shallow and nested matching distinct within one request (no cache-key collision)', function (): void {
    $targetId = 'zz-mode-distinct';

    // The id is buried inside a group value, so only the nested matcher should find it.
    reverseRefMakeNestedEntry(REVERSE_REF_COLLECTION_A, 'nested-only', ['writer' => [$targetId]]);

    $resolver = app(ReverseEntryReferenceResolver::class);

    // Shallow resolve over the same field sees an array-of-arrays and matches nothing,
    // memoizing the empty set under its key.
    expect(reverseRefSlugs($resolver->resolve(REVERSE_REF_COLLECTION_A, REVERSE_REF_NESTED_PROBE_FIELD, $targetId)))
        ->toBe([]);

    // In the SAME request (no Blink flush): the nested resolve must still deep-collect
    // and match. This only holds because resolveNested namespaces its memo key ('nested:'
    // discriminator) distinctly from the shallow resolve; without that namespace the
    // nested call would reuse the shallow empty set cached above and wrongly return [].
    expect(reverseRefSlugs($resolver->resolveNested(REVERSE_REF_COLLECTION_A, REVERSE_REF_NESTED_PROBE_FIELD, $targetId)))
        ->toBe([REVERSE_REF_PREFIX.'nested-only']);
});

it('unions multiple nested fields, matching an id nested under a replicator field only', function (): void {
    $targetId = 'zz-segment-person';

    // Model a video post: NO top-level `creator` group, the credit is nested inside a
    // `segments`-style replicator (each set carries its own creator group). Only a scan
    // that unions the segments field reaches it.
    /** @var Statamic\Entries\Entry $segmentEntry */
    $segmentEntry = Entry::make();
    $segmentEntry->collection(REVERSE_REF_COLLECTION_A);
    $segmentEntry->locale('default');
    $segmentEntry->slug(REVERSE_REF_PREFIX.'segment-credit');
    $segmentEntry->published(true);
    $segmentEntry->data([
        'title' => 'Rev segment',
        REVERSE_REF_SEGMENTS_PROBE_FIELD => [
            ['type' => 'box', 'url' => 'https://app.box.com/x', 'creator' => ['photographer' => [$targetId]]],
            ['type' => 'youtube', 'url' => 'https://youtu.be/x', 'creator' => ['host' => ['someone-else']]],
        ],
    ]);
    $segmentEntry->save();

    // A segments entry that never credits the target must be excluded.
    reverseRefMakeNestedEntry(REVERSE_REF_COLLECTION_A, 'no-credit', ['writer' => ['other']]);

    $resolved = app(ReverseEntryReferenceResolver::class)
        ->resolveNested(REVERSE_REF_COLLECTION_A, [REVERSE_REF_NESTED_PROBE_FIELD, REVERSE_REF_SEGMENTS_PROBE_FIELD], $targetId);

    expect(reverseRefSlugs($resolved))->toBe([REVERSE_REF_PREFIX.'segment-credit']);
});

it('memoizes the reverse set per request (one Stache query for repeated reads)', function (): void {
    $targetId = 'zz-memo-target';
    reverseRefMakeEntry(REVERSE_REF_COLLECTION_A, 'memo', $targetId);

    $resolver = app(ReverseEntryReferenceResolver::class);

    $first = $resolver->resolve(REVERSE_REF_COLLECTION_A, REVERSE_REF_PROBE_FIELD, $targetId);

    // Delete the underlying entry; a re-query would now return empty, but the
    // memoized set for this request must still hold the original result.
    /** @var EntryQueryBuilder $query */
    $query = Entry::query();
    $query->where('collection', REVERSE_REF_COLLECTION_A);

    /** @var Illuminate\Support\Collection<int, Statamic\Entries\Entry> $entries */
    $entries = $query->get();
    $entries
        ->filter(fn (Statamic\Entries\Entry $entry): bool => $entry->slug() === REVERSE_REF_PREFIX.'memo')
        ->each(fn (Statamic\Entries\Entry $entry) => $entry->delete());

    $second = $resolver->resolve(REVERSE_REF_COLLECTION_A, REVERSE_REF_PROBE_FIELD, $targetId);

    expect(reverseRefSlugs($first))->toBe([REVERSE_REF_PREFIX.'memo'])
        ->and(reverseRefSlugs($second))->toBe([REVERSE_REF_PREFIX.'memo']);
});

it('excludes draft pointing entries from a nested reverse by default', function (): void {
    $targetId = 'zz-nested-draft-target';

    reverseRefMakeNestedEntry(REVERSE_REF_COLLECTION_A, 'nested-live', ['writer' => [$targetId]], published: true);
    reverseRefMakeNestedEntry(REVERSE_REF_COLLECTION_A, 'nested-draft', ['writer' => [$targetId]], published: false);

    $resolver = app(ReverseEntryReferenceResolver::class);

    expect(reverseRefSlugs($resolver->resolveNested(REVERSE_REF_COLLECTION_A, REVERSE_REF_NESTED_PROBE_FIELD, $targetId)))
        ->toBe([REVERSE_REF_PREFIX.'nested-live'])
        ->and(reverseRefSlugs($resolver->resolveNested(REVERSE_REF_COLLECTION_A, REVERSE_REF_NESTED_PROBE_FIELD, $targetId, publishedOnly: false)))
        ->toBe([REVERSE_REF_PREFIX.'nested-draft', REVERSE_REF_PREFIX.'nested-live']);
});

it('keeps nested reverses over different fields apart within one request', function (): void {
    $targetId = 'zz-nested-fields-target';

    reverseRefMakeNestedEntry(REVERSE_REF_COLLECTION_A, 'nested-field-hit', ['writer' => [$targetId]]);

    $resolver = app(ReverseEntryReferenceResolver::class);

    expect(reverseRefSlugs($resolver->resolveNested(REVERSE_REF_COLLECTION_A, REVERSE_REF_NESTED_PROBE_FIELD, $targetId)))
        ->toBe([REVERSE_REF_PREFIX.'nested-field-hit'])
        ->and(reverseRefSlugs($resolver->resolveNested(REVERSE_REF_COLLECTION_A, REVERSE_REF_SEGMENTS_PROBE_FIELD, $targetId)))
        ->toBe([]);
});

it('does not let a shallow reverse over a look-alike field handle answer for a nested one', function (): void {
    $targetId = 'zz-lookalike-target';

    reverseRefMakeNestedEntry(REVERSE_REF_COLLECTION_A, 'nested-lookalike', ['writer' => [$targetId]]);

    $resolver = app(ReverseEntryReferenceResolver::class);

    // The shallow handle spells the nested key's tail, so only the key's shape keeps the two apart.
    expect(reverseRefSlugs($resolver->resolve(REVERSE_REF_COLLECTION_A, REVERSE_REF_NESTED_PROBE_FIELD.'nested:', $targetId)))
        ->toBe([])
        ->and(reverseRefSlugs($resolver->resolveNested(REVERSE_REF_COLLECTION_A, REVERSE_REF_NESTED_PROBE_FIELD, $targetId)))
        ->toBe([REVERSE_REF_PREFIX.'nested-lookalike']);
});

it('ignores entries in collections outside the requested sources', function (): void {
    $targetId = 'zz-source-scope-target';

    reverseRefMakeEntry(REVERSE_REF_COLLECTION_A, 'in-scope', $targetId);
    reverseRefMakeEntry(REVERSE_REF_COLLECTION_B, 'out-of-scope', $targetId);

    expect(reverseRefSlugs(app(ReverseEntryReferenceResolver::class)->resolve(REVERSE_REF_COLLECTION_A, REVERSE_REF_PROBE_FIELD, $targetId)))
        ->toBe([REVERSE_REF_PREFIX.'in-scope']);
});

it('skips an entry that does not carry the pointer field at all', function (): void {
    $targetId = 'zz-missing-field-target';

    reverseRefMakeEntry(REVERSE_REF_COLLECTION_A, 'has-field', $targetId);
    reverseRefMakeEntry(REVERSE_REF_COLLECTION_A, 'lacks-field', null);

    expect(reverseRefSlugs(app(ReverseEntryReferenceResolver::class)->resolve(REVERSE_REF_COLLECTION_A, REVERSE_REF_PROBE_FIELD, $targetId)))
        ->toBe([REVERSE_REF_PREFIX.'has-field']);
});

it('keeps reverses apart whose collection and field handles join to the same text', function (): void {
    // Joined with `_`, collection `zz_a` with field `b_c` and collection `zz_a_b` with field `c`
    // would share one memoized result; only the separator keeps them apart.
    Collection::make('zz_a')->save();
    Collection::make('zz_a_b')->save();

    $targetId = 'zz-joined-key-target';

    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    $entry->collection('zz_a');
    $entry->locale('default');
    $entry->slug(REVERSE_REF_PREFIX.'joined-hit');
    $entry->published(true);
    $entry->data(['title' => 'Rev joined', 'b_c' => $targetId]);
    $entry->save();

    $resolver = app(ReverseEntryReferenceResolver::class);

    expect(reverseRefSlugs($resolver->resolve('zz_a', 'b_c', $targetId)))->toBe([REVERSE_REF_PREFIX.'joined-hit'])
        ->and(reverseRefSlugs($resolver->resolve('zz_a_b', 'c', $targetId)))->toBe([]);
});

it('leaves an Editors Only entry out of the published reverse', function (): void {
    reverseRefMakeEntry(REVERSE_REF_COLLECTION_A, 'open', 'target');
    $hidden = reverseRefMakeEntry(REVERSE_REF_COLLECTION_A, 'hidden', 'target');
    $hidden->set('editors_only', true);
    $hidden->save();
    Blink::flush();
    $resolver = new ReverseEntryReferenceResolver;

    expect($resolver->resolve(REVERSE_REF_COLLECTION_A, REVERSE_REF_PROBE_FIELD, 'target')->map->slug()->all())
        ->toBe([REVERSE_REF_PREFIX.'open'])
        ->and($resolver->resolve(REVERSE_REF_COLLECTION_A, REVERSE_REF_PROBE_FIELD, 'target', false))->toHaveCount(2);
});
