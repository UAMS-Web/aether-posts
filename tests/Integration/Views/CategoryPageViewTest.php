<?php

declare(strict_types=1);

use Illuminate\Support\Facades\View;
use Illuminate\View\FileViewFinder;
use Statamic\Entries\Collection as EntriesCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry as EntryFacade;
use UAMSWebAetherPosts\Tests\Support\TemporaryPaths;

/**
 * A category page prints the category's name as its heading and each post as WordPress lists it
 * (UAMS-Web/aether-posts#253).
 *
 * @command  vendor/bin/pest tests/Integration/Views/CategoryPageViewTest.php
 */

/**
 * Save an entry in a collection.
 *
 * @param  array<string, mixed>  $data
 */
function categoryPageEntry(string $collection, string $id, array $data): void
{
    /** @var Entry $entry */
    $entry = EntryFacade::make();
    $entry->collection($collection);
    $entry->id($id);
    $entry->slug($id);
    $entry->data($data);

    if ($collection === 'posts') {
        $entry->date('2026-01-01');
    }

    $entry->saveQuietly();
}

beforeEach(function (): void {
    /** @var EntriesCollection $posts */
    $posts = CollectionFacade::make('posts');
    $posts->dated(true);
    $posts->save();
    CollectionFacade::make('post_categories')->save();

    // A blueprint of this test's own, in place of the add-on's, which imports the host's fieldsets
    $blueprints = TemporaryPaths::make('aether-posts-category-blueprint');
    mkdir($blueprints);
    file_put_contents($blueprints.'/post.yaml', <<<'YAML'
title: Post
sections:
  main:
    display: Main
    fields:
      - { handle: title, field: { type: text } }
      - { handle: excerpt, field: { type: textarea } }
      - { handle: editors_only, field: { type: toggle } }
      - { handle: post_categories, field: { type: entries, collections: [post_categories] } }
YAML);
    Blueprint::addNamespace('collections.posts', $blueprints);

    // The host supplies these partials; each stub prints only its slot
    $stubs = TemporaryPaths::make('aether-posts-category-views');
    $partials = [
        'page_builder/components/container_row' => '{{ slot }}',
        'layout/_article' => '<main>{{ slot }}</main>',
        'layout/_entry-content' => '{{ slot }}',
        // The host's own term archive, which the page no longer uses; kept so a regression to it fails on what it prints
        'taxonomies/_term_archive' => '<h1 class="page-title">Posts in Category {{ title }}</h1>{{ slot }}',
        'taxonomies/_term_archive_posts' => '{{ posts }}<div class="card"><h2 class="card-title">{{ title }}</h2><a class="btn">Read more</a></div>{{ /posts }}',
    ];
    foreach ($partials as $name => $template) {
        $file = "{$stubs}/{$name}.antlers.html";
        if (! is_dir(dirname($file))) {
            mkdir(dirname($file), recursive: true);
        }
        file_put_contents($file, $template);
    }

    $finder = View::getFinder();
    if (! $finder instanceof FileViewFinder) {
        throw new RuntimeException('The view finder cannot prepend a location.');
    }
    $finder->prependLocation(dirname(__DIR__, 3).'/resources/views');
    $finder->prependLocation($stubs);

    categoryPageEntry('post_categories', 'cat', ['title' => 'Ask a Doctor']);
    categoryPageEntry('post_categories', 'other', ['title' => 'Nutrition']);
    categoryPageEntry('posts', 'one', ['title' => 'Lung Care Basics', 'excerpt' => 'Plain facts about lungs.', 'post_categories' => ['cat', 'other']]);
});

/**
 * The category page's markup with its whitespace collapsed.
 */
function categoryPageHtml(): string
{
    /** @var view-string $view */
    $view = 'aether-posts::post_categories.show';

    return trim((string) preg_replace('/\s+/', ' ', View::make($view, ['id' => 'cat', 'title' => 'Ask a Doctor'])->render()));
}

it('prints the category name alone as the heading', function (): void {
    expect(categoryPageHtml())->toContain('<h1 class="page-title">Ask a Doctor</h1>')
        ->not->toContain('Posts in Category');
});

it('prints each post as a linked title, its excerpt and the categories it is filed under', function (): void {
    $html = categoryPageHtml();

    expect($html)->toContain('<h2 class="entry-title"><a href=')
        ->not->toContain('Uncategorized Note')
        ->toContain('>Lung Care Basics</a></h2>')
        ->toContain('<p>Plain facts about lungs.</p>')
        ->toContain('Filed Under:')
        ->toContain('rel="category tag">Ask a Doctor</a>, <a')
        ->toContain('rel="category tag">Nutrition</a>');
});

it('prints the body cut at 160 characters for a post that stores no excerpt, and nothing for one with no text', function (): void {
    $body = 'Lung cancer screening is recommended for adults aged fifty to eighty who smoke or quit within the last fifteen years. Talk with your doctor about whether a low dose scan is right for you and what the results mean.';
    categoryPageEntry('posts', 'two', ['title' => 'Long Body Post', 'content' => '<p>'.$body.'</p>', 'post_categories' => ['cat']]);
    categoryPageEntry('posts', 'three', ['title' => 'Empty Body Post', 'post_categories' => ['cat']]);
    categoryPageEntry('posts', 'four', ['title' => 'Stored Wins Post', 'excerpt' => 'Stored words.', 'content' => '<p>Body words.</p>', 'post_categories' => ['cat']]);

    $html = categoryPageHtml();

    expect($html)->toContain('<div class="entry-content clearfix"><p>Lung cancer screening is recommended for adults aged fifty to eighty who smoke or quit within the last fifteen years. Talk with your doctor about whether a low</p></div>')
        ->not->toContain('dose scan')
        ->toContain('<p>Stored words.</p>')
        ->not->toContain('Body words.');
    // The post with no excerpt and no body prints its title and no excerpt block
    $empty = strstr((string) strstr($html, 'Empty Body Post'), '</article>', true);
    expect($empty)->not->toContain('entry-content');
});
