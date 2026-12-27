<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;
use Statamic\Entries\Collection as EntriesCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Site;
use Statamic\Structures\CollectionStructure;
use Statamic\Structures\CollectionTree;
use Statamic\Structures\Page;
use UAMSWebAetherPosts\Tags\UamsNews;

covers(UamsNews::class);

/**
 * The News block as a page renders it (#166): inside `{{ page_builder scope="block" }}`, where
 * Antlers gives every set a loop variable named `count` that replaces the block's saved `count`.
 *
 * The page is rendered from a view file, not from a source string, because Antlers parses a string
 * in its user-content sandbox and a page is not rendered that way.
 *
 * Helpers are prefixed `nbc*` so they never collide with another file's helpers.
 *
 * @command  vendor/bin/pest tests/Integration/Tags/UamsNewsBlockCountTest.php
 */

/**
 * A directory of this test's own holding the loop a host renders its blocks with.
 */
function nbcViews(): string
{
    $directory = sys_get_temp_dir().'/aether-posts-nbc-'.uniqid('', true);
    mkdir($directory);
    file_put_contents(
        "{$directory}/nbc_page.antlers.html",
        '{{ page_builder scope="block" }}{{ if type == "uamsweb_block_news" }}{{ partial src="page_builder/_uamsweb_block_news" }}{{ /if }}{{ /page_builder }}'
    );

    return $directory;
}

/**
 * A saved News block set.
 *
 * @param  array<string, mixed>  $settings  The set's settings beside its id and type.
 * @return array<string, mixed>
 */
function nbcBlock(string $id, string $format, array $settings): array
{
    return [
        'id' => $id,
        'type' => 'uamsweb_block_news',
        'format' => $format,
        'block_heading' => 'News',
        'source_sites' => ['news'],
        'hide_img' => true,
        'hide_meta' => true,
    ] + $settings;
}

/**
 * The headings of a page's News items, in the order they render.
 *
 * @param  array<int, array<string, mixed>>  $sets  The page's page builder sets.
 * @param  bool  $structured  Whether the page sits in a tree, which a request resolves to a `Page`.
 * @return array<int, string>
 */
function nbcRenderedTitles(array $sets, string $viewDirectory, bool $structured = false): array
{
    /** @var Entry $page */
    $page = EntryFacade::make();
    $page->collection('pages');
    $page->id('nbc-page');
    $page->slug('nbc-page');
    $page->locale('news');
    $page->data(['title' => 'Page', 'page_builder' => $sets]);
    $page->saveQuietly();

    // A request for a page in a tree puts the tree's `Page` in `page`, not the entry
    if ($structured) {
        /** @var EntriesCollection $pages */
        $pages = CollectionFacade::findByHandle('pages');
        $pages->routes('{slug}');
        $pages->structureContents(['root' => false]);
        $pages->save();

        $structure = mustBe(CollectionStructure::class, $pages->structure(), 'the pages structure');
        $tree = mustBe(CollectionTree::class, $structure->in('news'), 'the news tree');
        $tree->tree([['entry' => 'nbc-page']]);
        $tree->save();

        $page = mustBe(Page::class, EntryFacade::findByUri('/nbc-page', 'news'), 'the structured page');
    }

    View::addLocation($viewDirectory);
    View::addLocation(\dirname(__DIR__, 3).'/vendor/uams-web/aether-page-builder/resources/views');

    $html = View::first(['nbc_page'], ['page' => $page, 'page_builder' => $sets])->render();
    preg_match_all('/(?:news-syndication-item"><a href="[^"]*">|itemprop="headline">)(Post p\d)</', $html, $matches);

    return $matches[1];
}

/**
 * A page that holds no page builder sets.
 */
function nbcEmptyPage(): Entry
{
    /** @var Entry $page */
    $page = EntryFacade::make();
    $page->collection('pages');
    $page->locale('news');

    return $page;
}

/**
 * Filler sets that only move the blocks after them down the page.
 *
 * @return array<int, array<string, mixed>>
 */
function nbcFillers(int $number): array
{
    return array_map(
        static fn (int $position): array => ['id' => "filler-{$position}", 'type' => 'filler'],
        $number > 0 ? range(1, $number) : []
    );
}

beforeEach(function (): void {
    Site::setSites([
        'default' => ['name' => 'Default', 'url' => '/', 'locale' => 'en_US'],
        'news' => ['name' => 'News', 'url' => '/news', 'locale' => 'en_US'],
    ]);
    config(['statamic.system.multisite' => true]);

    foreach (['posts', 'pages'] as $handle) {
        /** @var EntriesCollection $collection */
        $collection = CollectionFacade::make($handle);
        $collection->sites(['default', 'news']);
        $collection->dated($handle === 'posts');
        $collection->save();
    }

    $this->viewDirectory = nbcViews();

    // A post blueprint of this test's own, in place of the add-on's, which imports the host's fieldsets
    $blueprints = $this->viewDirectory.'/blueprints';
    mkdir($blueprints);
    file_put_contents("{$blueprints}/post.yaml", "title: Post\nsections:\n  main:\n    display: Main\n    fields:\n      - { handle: title, field: { type: text } }\n");
    Blueprint::addNamespace('collections.posts', $blueprints);

    // Eight posts, the newest first: p1, p2, and so on
    foreach (range(1, 8) as $number) {
        /** @var Entry $post */
        $post = EntryFacade::make();
        $post->collection('posts');
        $post->id("p{$number}");
        $post->slug("p{$number}");
        $post->locale('news');
        $post->blueprint('post');
        $post->date(Carbon::parse('2026-01-'.(20 - $number)));
        $post->data(['title' => "Post p{$number}"]);
        $post->saveQuietly();
    }
});

afterEach(function (): void {
    (new Filesystem)->deleteDirectory(mustBeString($this->viewDirectory, 'the view directory'));
});

it('lists the saved count and offset wherever the block sits on the page', function (int $above): void {
    // Arrange a Headlines block and an Excerpts block below the given number of other sets
    $sets = [
        ...nbcFillers($above),
        nbcBlock('headlines', 'headlines', ['count' => 2, 'offset' => 1]),
        nbcBlock('excerpts', 'excerpts', ['count' => 4, 'offset' => 2]),
    ];

    $titles = nbcRenderedTitles($sets, mustBeString($this->viewDirectory, 'the view directory'));

    expect($titles)->toBe(['Post p2', 'Post p3', 'Post p3', 'Post p4', 'Post p5', 'Post p6']);
})->with([
    'at the top of the page' => [0],
    'fifth and sixth' => [4],
]);

it('lists the saved count on a page that sits in a tree', function (): void {
    $sets = [...nbcFillers(4), nbcBlock('headlines', 'headlines', ['count' => 2, 'offset' => 1])];

    $titles = nbcRenderedTitles($sets, mustBeString($this->viewDirectory, 'the view directory'), structured: true);

    expect($titles)->toBe(['Post p2', 'Post p3']);
});

it('lists three posts for a block that saved no count', function (): void {
    $sets = [...nbcFillers(4), nbcBlock('headlines', 'headlines', [])];

    $titles = nbcRenderedTitles($sets, mustBeString($this->viewDirectory, 'the view directory'));

    expect($titles)->toBe(['Post p1', 'Post p2', 'Post p3']);
});

it('finds the saved count of a block nested inside another set', function (): void {
    // Arrange a page whose stored sets hold the News block one level down
    $block = nbcBlock('nested', 'headlines', ['count' => 2]);
    $stored = [['id' => 'outer', 'type' => 'filler', 'page_builder' => [$block]]];

    /** @var Entry $page */
    $page = EntryFacade::make();
    $page->collection('pages');
    $page->locale('news');
    $page->data(['page_builder' => $stored]);

    $tag = app(UamsNews::class);
    $tag->setContext(['page' => $page]);
    $tag->setParameters(['format' => 'headlines', 'source_sites' => ['news'], 'count' => 5, 'block_id' => 'nested']);

    $result = $tag->index();

    expect($result['total_results'])->toBe(2);
});

it('keeps the count parameter when the page holds no such block', function (bool $hasPage): void {
    $tag = app(UamsNews::class);
    $tag->setContext(['page' => $hasPage ? nbcEmptyPage() : null]);
    $tag->setParameters(['format' => 'headlines', 'source_sites' => ['news'], 'count' => 5, 'block_id' => 'absent']);

    $result = $tag->index();

    expect($result['total_results'])->toBe(5);
})->with([
    'no page in context' => [false],
    'a page without the block' => [true],
]);

it('prints a post title as text in the News block formats', function (string $format): void {
    // Give the newest post a title that holds typed markup and an entity
    $post = mustBe(Entry::class, EntryFacade::find('p1'), 'the newest post');
    $post->set('title', 'Post<b>x</b>&amp;');
    $post->saveQuietly();

    // Render a page holding one News block
    $directory = mustBeString($this->viewDirectory, 'the view directory');
    View::addLocation($directory);
    View::addLocation(\dirname(__DIR__, 3).'/vendor/uams-web/aether-page-builder/resources/views');
    $sets = [nbcBlock('marked', $format, ['count' => 1])];
    $html = View::first(['nbc_page'], ['page' => nbcEmptyPage(), 'page_builder' => $sets])->render();

    // Expect the title as typed, escaped once, with no tag of its own
    expect($html)->toContain('Post&lt;b&gt;x&lt;/b&gt;&amp;')
        ->not->toContain('<b>')
        ->not->toContain('&amp;amp;');
})->with(['headlines', 'excerpts']);
