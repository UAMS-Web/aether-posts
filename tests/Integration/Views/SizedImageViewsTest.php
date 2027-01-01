<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\View;
use Illuminate\View\FileViewFinder;
use Statamic\Tags\Tags;

/**
 * The post card and the five layouts of the News block print each image resized to the width the
 * page shows it at (UAMS-Web/aether-posts#249), and an SVG or a GIF as it is stored.
 *
 * @command  vendor/bin/pest tests/Integration/Views/SizedImageViewsTest.php
 */

/**
 * Stands in for the `glide` tag: prints the asset id and the requested width, so a test reads the size.
 */
class SizedImageGlide extends Tags
{
    /**
     * The handle templates use.
     *
     * @var list<string>|string
     */
    protected static $handle = 'glide';

    /**
     * The resized address.
     */
    public function index(): string
    {
        $source = $this->params->get('src');
        $width = $this->params->get('w');

        return '/img/'.(is_scalar($source) ? $source : '').'/w'.(is_scalar($width) ? $width : '');
    }
}

/**
 * Stands in for the `uams_news` tag: yields the items a test sets.
 */
class SizedImageNews extends Tags
{
    /**
     * The items to yield.
     *
     * @var array<int, array<string, mixed>>
     */
    public static array $items = [];

    /**
     * The handle templates use.
     *
     * @var list<string>|string
     */
    protected static $handle = 'uams_news';

    /**
     * The items, under the alias the template asks for.
     *
     * @return array<string, mixed>
     */
    public function index(): array
    {
        /** @var array<string, mixed> $scope */
        $scope = $this->aliasedResult(self::$items);

        return $scope;
    }
}

/**
 * Stands in for the page builder's block id tag.
 */
class SizedImageBlockId extends Tags
{
    /**
     * The handle templates use.
     *
     * @var list<string>|string
     */
    protected static $handle = 'page_builder_block_auto_id';

    /**
     * A fixed id.
     */
    public function index(): string
    {
        return 'b1';
    }
}

/**
 * A stored image.
 *
 * @return array<string, mixed>
 */
function sizedImageAsset(string $id, string $extension = 'jpg'): array
{
    return ['id' => $id, 'url' => "/assets/{$id}.{$extension}", 'extension' => $extension, 'alt' => 'A clinic', 'creator' => null];
}

/**
 * A post carrying the given images.
 *
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function sizedImagePost(array $extra = []): array
{
    return $extra + [
        'id' => 'p1',
        'title' => 'Clinic opens',
        'url' => '/news/clinic-opens',
        'cover_image_query' => true,
        'featured_image_16_9' => sizedImageAsset('photo'),
        'blueprint' => 'post',
    ];
}

beforeEach(function (): void {
    $stubs = sys_get_temp_dir().'/aether-posts-sized-'.uniqid('', true);
    $views = [
        'page_builder/_uamsweb_block.antlers.html' => '<section>{{ slot }}</section>',
        'typography/_media_credit.antlers.html' => '',
        'sized_news.antlers.html' => '{{ partial src="page_builder/_uamsweb_block_news" }}',
        'sized_card.antlers.html' => '{{ partial src="posts/_card" }}',
    ];
    foreach ($views as $name => $template) {
        @mkdir(dirname("{$stubs}/{$name}"), 0777, true);
        file_put_contents("{$stubs}/{$name}", $template);
    }

    $finder = View::getFinder();
    if (! $finder instanceof FileViewFinder) {
        throw new RuntimeException('The view finder cannot prepend a location.');
    }
    $finder->prependLocation(dirname(__DIR__, 3).'/resources/views');
    $finder->prependLocation($stubs);
    View::addLocation(dirname(__DIR__, 3).'/vendor/uams-web/aether-page-builder/resources/views');

    /** @var Collection<string, string> $registry */
    $registry = app('statamic.tags');
    $registry->put('glide', SizedImageGlide::class);
    $registry->put('uams_news', SizedImageNews::class);
    $registry->put('page_builder_block_auto_id', SizedImageBlockId::class);
});

/**
 * A view name the test's own stub folder serves.
 *
 * @return view-string
 */
function sizedImageView(string $name): string
{
    /** @var view-string $view */
    $view = $name;

    return $view;
}

/**
 * The markup of the News block in a layout, with whitespace collapsed.
 *
 * @param  array<string, mixed>  $post
 */
function sizedImageNews(string $format, array $post): string
{
    SizedImageNews::$items = [$post];

    return (string) preg_replace('/\s+/', ' ', View::make(sizedImageView('sized_news'), ['format' => $format, 'hide_img' => false, 'hide_meta' => true])->render());
}

it('sizes the image of each News layout to the width it is shown at', function (string $format, string $fragment): void {
    expect(sizedImageNews($format, sizedImagePost()))->toContain($fragment);
})->with([
    'excerpt list' => ['excerpts', 'src="/img/photo/w300" srcset="/img/photo/w300 300w, /img/photo/w510 510w, /img/photo/w600 600w" sizes="(min-width: 768px) 300px, 100vw"'],
    'cards' => ['cards', 'src="/img/photo/w455" srcset="/img/photo/w455 455w, /img/photo/w910 910w" sizes="(min-width: 456px) 455px, 100vw"'],
    'featured item' => ['grid', 'src="/img/photo/w630" srcset="/img/photo/w630 630w, /img/photo/w930 930w, /img/photo/w1260 1260w, /img/photo/w1860 1860w"'],
    'full' => ['full', 'src="/img/photo/w630" srcset="/img/photo/w630 630w, /img/photo/w1260 1260w" sizes="630px"'],
]);

it('sizes the background of the side by side layout, and uses the 4:3 image where an editor supplied one', function (): void {
    $plain = sizedImageNews('side', sizedImagePost());

    expect($plain)->toContain('class="col-12 col-md-6 image-container news-side-image-p1"')
        ->toContain('.news-side-image-p1 { background-image: url("/img/photo/w576")')
        ->toContain('image-set(url("/img/photo/w768") 1x, url("/img/photo/w1536") 2x)')
        ->not->toContain('style="background-image');

    $four = sizedImageNews('side', sizedImagePost(['featured_image_4_3' => sizedImageAsset('square')]));

    expect($four)->toContain('/img/square/w576')
        ->not->toContain('/img/photo/');
});

it('sizes the post card image and keeps its lazy loading and alternative text', function (): void {
    $html = (string) preg_replace('/\s+/', ' ', View::make(sizedImageView('sized_card'), sizedImagePost())->render());

    expect($html)->toContain('src="/img/photo/w455" srcset="/img/photo/w455 455w, /img/photo/w910 910w" sizes="(min-width: 456px) 455px, 100vw"')
        ->toContain('alt="A clinic"')
        ->toContain('loading="lazy"');
});

it('prints an SVG or a GIF as it is stored, in every template', function (string $extension): void {
    $post = sizedImagePost(['featured_image_16_9' => sizedImageAsset('logo', $extension)]);
    $stored = "/assets/logo.{$extension}";

    foreach (['excerpts', 'cards', 'grid', 'full'] as $format) {
        expect(sizedImageNews($format, $post))->toContain("src=\"{$stored}\"")
            ->not->toContain('srcset')
            ->not->toContain('/img/');
    }

    expect(sizedImageNews('side', $post))->toContain(".news-side-image-p1 { background-image: url(\"{$stored}\"); }")
        ->not->toContain('image-set');

    $card = (string) preg_replace('/\s+/', ' ', View::make(sizedImageView('sized_card'), $post)->render());

    expect($card)->toContain("src=\"{$stored}\"")->not->toContain('srcset');
})->with(['svg', 'gif', 'SVG']);
