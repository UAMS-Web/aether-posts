<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Statamic\Contracts\Query\Builder;
use Statamic\Entries\Collection as EntriesCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Site;
use UAMSWebAetherPosts\Tags\UamsNews;

covers(UamsNews::class);

/**
 * How the `uams_news` tag finds the category ids of a News block (#198).
 *
 * The block's `category` value reaches the tag as the augmented value of an `entries` field, a
 * query builder that finds the selected entries by filtering the whole index. A block named on the
 * page holds the ids as stored, so the tag reads them there and the builder is never run.
 *
 * The builder in these tests is a stand-in that counts its `get()` calls, so a test can tell a run
 * that read the stored ids from one that executed the query.
 *
 * Helpers are prefixed `ncq*` so they never collide with another file's helpers.
 *
 * @command  vendor/bin/pest tests/Integration/Tags/UamsNewsCategoryIdsTest.php
 */

/**
 * A stand-in for the augmented value of an `entries` field, which counts how often it is executed.
 */
final class NcqCountingBuilder implements Builder
{
    public int $runs = 0;

    /**
     * @param  Collection<int, Entry>  $entries  What the query would find.
     */
    public function __construct(private readonly Collection $entries) {}

    /**
     * @return Collection<int, Entry>
     */
    public function get(): Collection
    {
        $this->runs++;

        return $this->entries;
    }
}

/**
 * Save an entry.
 *
 * @param  array<string, mixed>  $data
 */
function ncqEntry(string $collection, string $id, string $site, array $data, bool $published = true, ?string $date = null): Entry
{
    /** @var Entry $entry */
    $entry = EntryFacade::make();
    $entry->collection($collection);
    $entry->id($id);
    $entry->slug($id);
    $entry->locale($site);
    $entry->published($published);
    if ($date !== null) {
        $entry->date(Carbon::parse($date));
        $entry->blueprint('post');
    }

    $entry->data($data);
    $entry->saveQuietly();

    return $entry;
}

/**
 * The category entry with the given id.
 */
function ncqCategory(string $id): Entry
{
    return mustBe(Entry::class, EntryFacade::find($id), "the {$id} category");
}

/**
 * A page holding one News block, which is how the tag finds the block's stored values.
 *
 * @param  array<array-key, mixed>  $stored  The block's own settings beside its id and type.
 */
function ncqPage(array $stored): Entry
{
    $block = ['id' => 'b1', 'type' => 'uamsweb_block_news', 'format' => 'headlines', 'count' => 10] + $stored;

    /** @var Entry $page */
    $page = EntryFacade::make();
    $page->collection('pages');
    $page->locale('news');
    $page->data(['page_builder' => [$block]]);

    return $page;
}

/**
 * Run the tag as the block's template does, with the given page and the augmented category value.
 *
 * @return array<string, mixed>
 */
function ncqRun(?Entry $page, mixed $category, string $blockId = 'b1'): array
{
    $tag = app(UamsNews::class);
    $tag->setContext(['page' => $page]);
    $tag->setParameters(['format' => 'headlines', 'source_sites' => ['news'], 'category' => $category, 'block_id' => $blockId]);

    return $tag->index();
}

/**
 * The titles a run listed, in order.
 *
 * @param  array<string, mixed>  $result
 * @return array<int, string>
 */
function ncqTitles(array $result): array
{
    $items = $result['news_item'];
    $titles = [];

    foreach (\is_array($items) ? $items : [] as $item) {
        $titles[] = mustBeString(mustBe(Entry::class, $item, 'a listed post')->get('title'), 'a post title');
    }

    return $titles;
}

beforeEach(function (): void {
    Site::setSites([
        'default' => ['name' => 'Default', 'url' => '/', 'locale' => 'en_US'],
        'news' => ['name' => 'News', 'url' => '/news', 'locale' => 'en_US'],
    ]);
    config(['statamic.system.multisite' => true]);

    foreach (['posts', 'pages', 'post_categories'] as $handle) {
        /** @var EntriesCollection $collection */
        $collection = CollectionFacade::make($handle);
        $collection->sites(['default', 'news']);
        $collection->dated($handle === 'posts');
        if ($handle === 'post_categories') {
            $collection->routes(['default' => '/category/{slug}']);
        }
        $collection->save();
    }

    // A post blueprint of this test's own, in place of the add-on's, which imports the host's fieldsets
    $this->directory = sys_get_temp_dir().'/aether-posts-ncq-'.uniqid('', true);
    mkdir($this->directory);
    file_put_contents("{$this->directory}/post.yaml", "title: Post\nsections:\n  main:\n    display: Main\n    fields:\n      - { handle: title, field: { type: text } }\n");
    Blueprint::addNamespace('collections.posts', $this->directory);

    // Two published categories and one that is a draft, with a post or two in each
    ncqEntry('post_categories', 'c1', 'default', ['title' => 'Research']);
    ncqEntry('post_categories', 'c2', 'default', ['title' => 'Care']);
    ncqEntry('post_categories', 'cu', 'default', ['title' => 'Draft'], published: false);
    ncqEntry('posts', 'p1', 'news', ['title' => 'Post p1', 'post_categories' => ['c1']], date: '2026-01-04');
    ncqEntry('posts', 'p2', 'news', ['title' => 'Post p2', 'post_categories' => ['c1']], date: '2026-01-03');
    ncqEntry('posts', 'p3', 'news', ['title' => 'Post p3', 'post_categories' => ['c2']], date: '2026-01-02');
    ncqEntry('posts', 'p4', 'news', ['title' => 'Post p4'], date: '2026-01-01');
});

afterEach(function (): void {
    (new Filesystem)->deleteDirectory(mustBeString($this->directory, 'the directory'));
});

it('lists the posts of the stored categories without running the query', function (mixed $stored): void {
    $builder = new NcqCountingBuilder(collect([ncqCategory('c1')]));

    $result = ncqRun(ncqPage(['category' => $stored]), $builder);

    expect(ncqTitles($result))->toBe(['Post p1', 'Post p2'])
        ->and($result['category_name'])->toBe('Research')
        ->and($result['category_url'])->toBe('/category/c1')
        ->and($builder->runs)->toBe(0);
})->with([
    'one id stored as a list' => [['c1']],
    'one id stored as a string' => ['c1'],
]);

it('lists the posts of every stored category, and links the first', function (): void {
    $builder = new NcqCountingBuilder(collect());

    $result = ncqRun(ncqPage(['category' => ['c2', 'c1']]), $builder);

    expect(ncqTitles($result))->toBe(['Post p1', 'Post p2', 'Post p3'])
        ->and($result['category_name'])->toBe('Care')
        ->and($builder->runs)->toBe(0);
});

it('lists every post, with no category link, for a block that stored no category', function (array $stored): void {
    $builder = new NcqCountingBuilder(collect());

    $result = ncqRun(ncqPage($stored), $builder);

    expect(ncqTitles($result))->toBe(['Post p1', 'Post p2', 'Post p3', 'Post p4'])
        ->and($result['category_name'])->toBeNull()
        ->and($builder->runs)->toBe(0);
})->with([
    'no category key' => [[]],
    'a null category' => [['category' => null]],
    'an empty list' => [['category' => []]],
    'an empty string' => [['category' => '']],
]);

it('leaves out a stored category that is not published or does not exist, as the query did', function (): void {
    $builder = new NcqCountingBuilder(collect());

    $result = ncqRun(ncqPage(['category' => ['cu', 'gone', 'c2', ' ']]), $builder);

    expect(ncqTitles($result))->toBe(['Post p3'])
        ->and($result['category_name'])->toBe('Care')
        ->and($builder->runs)->toBe(0);
});

it('lists every post when every stored category is left out', function (): void {
    $builder = new NcqCountingBuilder(collect());

    $result = ncqRun(ncqPage(['category' => ['cu']]), $builder);

    expect(ncqTitles($result))->toBe(['Post p1', 'Post p2', 'Post p3', 'Post p4'])
        ->and($builder->runs)->toBe(0);
});

it('counts a category stored twice once', function (): void {
    $result = ncqRun(ncqPage(['category' => ['c1', 'c1']]), new NcqCountingBuilder(collect()));

    expect(ncqTitles($result))->toBe(['Post p1', 'Post p2']);
});

it('runs the query when the page holds no such block', function (?Entry $page): void {
    $builder = new NcqCountingBuilder(collect([ncqCategory('c2')]));

    $result = ncqRun($page, $builder, 'absent');

    expect(ncqTitles($result))->toBe(['Post p3'])
        ->and($builder->runs)->toBe(1);
})->with([
    'a page without the block' => [fn (): Entry => ncqPage(['category' => ['c1']])],
    'no page in context' => [null],
]);

it('runs the query when the stored category is not a list of ids', function (): void {
    $builder = new NcqCountingBuilder(collect([ncqCategory('c2')]));

    $result = ncqRun(ncqPage(['category' => [['id' => 'c1']]]), $builder);

    expect(ncqTitles($result))->toBe(['Post p3'])
        ->and($builder->runs)->toBe(1);
});
