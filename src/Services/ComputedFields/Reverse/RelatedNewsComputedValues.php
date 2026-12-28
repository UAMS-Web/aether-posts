<?php

declare(strict_types=1);

namespace UAMSWebAetherPosts\Services\ComputedFields\Reverse;

use Statamic\Entries\Entry;
use Statamic\Entries\EntryCollection;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Stache\Query\EntryQueryBuilder;

/**
 * The newest posts that name a clinical entry (UAMS-Web/uams-statamic#57).
 *
 * The posts are matched by an indexed query on the post's own field, as the department hub matches
 * organizations, and not through {@see ReverseEntryReferenceResolver}, which reads every post. A
 * newsroom holds tens of thousands of posts, and a clinical page wants the newest few. The query
 * needs the field stored as a list, which both fields are: each accepts any number of entries.
 */
final class RelatedNewsComputedValues
{
    /**
     * The post field that names entries of each clinical collection.
     *
     * @var array<string, string>
     */
    public const array POST_FIELDS = [
        'clinical_expertise' => 'areas_of_expertise',
        'clinical_locations' => 'clinical_locations',
    ];

    /**
     * The most posts a page lists.
     */
    public const int LIMIT = 4;

    /**
     * The collection the posts are in.
     */
    private const string POSTS_COLLECTION = 'posts';

    /**
     * The newest published posts that name an entry, from every site.
     *
     * "Editors Only" and password-protected posts are left out for every reader, editors included,
     * because a clinical page can be cached and served to everyone.
     *
     * @param  Entry  $entry  A clinical entry.
     * @return EntryCollection<int, Entry>
     */
    public function resolve(Entry $entry): EntryCollection
    {
        /** @var string $collection */
        $collection = $entry->collectionHandle();
        $field = self::POST_FIELDS[$collection] ?? null;

        // A localized entry is also about whatever names the entry it came from
        /** @var Entry $root */
        $root = $entry->root();
        $ids = array_filter([$entry->id(), $root->id()], is_string(...));

        // A host without posts has no news, and an unsaved entry cannot be named yet
        if ($field === null || $ids === [] || Collection::findByHandle(self::POSTS_COLLECTION) === null) {
            return EntryCollection::make();
        }

        /** @var EntryCollection<int, Entry> $posts */
        $posts = Blink::once(sprintf('related_news|%s', json_encode($ids)), fn (): EntryCollection => $this->query($field, $ids));

        return $posts;
    }

    /**
     * Query the posts whose field names any of the ids.
     *
     * @param  string  $field  The post field to match.
     * @param  array<int, string>  $ids  The ids of the clinical entry.
     * @return EntryCollection<int, Entry>
     */
    private function query(string $field, array $ids): EntryCollection
    {
        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', self::POSTS_COLLECTION);
        $query->whereStatus('published');
        // List a post only when both switches are off or not stored: any other value hides it
        $query->whereIn('editors_only', [null, false]);
        $query->whereIn('password_protected', [null, false]);
        $query->whereJsonOverlaps($field, $ids);
        $query->orderBy('date', 'desc');
        $query->limit(self::LIMIT);

        /** @var EntryCollection<int, Entry> $posts */
        $posts = $query->get();

        return $posts;
    }
}
