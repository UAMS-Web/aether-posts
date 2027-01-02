<?php

declare(strict_types=1);

namespace UAMSWebAetherPosts;

use Illuminate\Support\Collection as IlluminateCollection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Statamic\Events\EntryDeleted;
use Statamic\Events\EntrySaved;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Site;
use Statamic\Facades\URL;
use Statamic\Providers\AddonServiceProvider;
use Statamic\Sites\Site as SiteObject;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;
use UAMSWeb\Aether\Shared\Assets\AugmentedAssetHook;
use UAMSWebAetherPosts\Http\Controllers\Feed\PostsFeedController;
use UAMSWebAetherPosts\Listeners\GenerateNewsReleasePdf;
use UAMSWebAetherPosts\Listeners\RemoveNewsReleasePdfOnDelete;
use UAMSWebAetherPosts\Services\ComputedFields\Registration\PostsAutomaticExcerptCollectionComputedRegistrar;
use UAMSWebAetherPosts\Services\ComputedFields\Registration\PostsReadingMetricsCollectionComputedsRegistrar;
use UAMSWebAetherPosts\Services\ComputedFields\Registration\PostsReverseReferenceComputedsRegistrar;
use UAMSWebAetherPosts\Services\ComputedFields\Registration\RelatedNewsComputedsRegistrar;
use UAMSWebAetherPosts\Support\Statamic\Assets\NewsReleases\AugmentedAsset as NewsReleasesAugmentedAsset;

/**
 * Service provider for the add-on.
 *
 * The host application discovers it through `extra.laravel.providers` in
 * `composer.json`. Register the add-on's tags, fieldtypes, listeners, routes and
 * the like here, using the properties `AddonServiceProvider` documents, or in
 * `bootAddon()` for anything that needs Statamic booted first.
 */
class ServiceProvider extends AddonServiceProvider
{
    /**
     * The collections whose blueprints this add-on serves, each from its own
     * directory under `resources/collection-blueprints/`.
     *
     * @var list<string>
     */
    public const array COLLECTION_BLUEPRINT_DIRECTORIES = ['posts', 'post_categories', 'post_tags'];

    /**
     * The page builder block this add-on offers.
     */
    public const string NEWS_BLOCK = 'uamsweb_block_news';

    /**
     * The Vite build of the Control Panel assets. `input` and `publicDirectory`
     * must match `vite.config.js`; the built files are committed under
     * `resources/dist`.
     *
     * @var array{input: list<string>, publicDirectory: string}
     */
    // A property default holds no executable line, so coverage reports each item as uncovered
    // although tests/Unit/ViteBuildTest.php pins the whole array against vite.config.js.
    // @pest-mutate-ignore: RemoveArrayItem
    protected $vite = [
        'input' => [
            'resources/js/cp.js',
            'resources/css/cp.css',
        ],
        'publicDirectory' => 'resources/dist',
    ];

    /**
     * The news release PDF listeners: a saved release gets its PDF made or removed, and a
     * deleted one loses its PDF.
     *
     * @var array<class-string, list<class-string>>
     */
    // Statamic also registers these from `src/Listeners` by each `handle()` parameter type, so no
    // test can tell an item removed from this default while discovery finds the same listener.
    // @pest-mutate-ignore: RemoveArrayItem
    protected $listen = [
        EntrySaved::class => [GenerateNewsReleasePdf::class],
        EntryDeleted::class => [RemoveNewsReleasePdfOnDelete::class],
    ];

    /**
     * Boot the add-on once Statamic has booted.
     */
    public function bootAddon(): void
    {
        // Serve the posts blueprints as the collections' own, with their handles unchanged
        foreach (self::COLLECTION_BLUEPRINT_DIRECTORIES as $collection) {
            Blueprint::addNamespace("collections.{$collection}", self::collectionBlueprintPath($collection));
        }

        // Serve the posts templates under their own names, after the host's views: a host that
        // still carries a copy keeps its copy
        View::addLocation(__DIR__.'/../resources/views');

        // Offer the News block in the page builder
        $this->registerNewsBlock($this->app->make(BlockRegistry::class));

        // Expose the posts that name a post in their `related_posts` override
        $this->app->make(PostsReverseReferenceComputedsRegistrar::class)->register();

        // Expose the newest posts that name an area of expertise or a clinical location
        $this->app->make(RelatedNewsComputedsRegistrar::class)->register();

        // Expose each post's word count and reading time
        $this->app->make(PostsReadingMetricsCollectionComputedsRegistrar::class)->register();

        // Give a post that stores no excerpt the automatic one WordPress printed
        $this->app->make(PostsAutomaticExcerptCollectionComputedRegistrar::class)->register();

        // Give the `news_releases` assets their `in_use` and `used_by` values
        AugmentedAssetHook::registerPipelineHook(
            AugmentedAssetHook::pipelineHook('news_releases', NewsReleasesAugmentedAsset::class)
        );

        // Serve the posts feed at `{site}/feed.xml` on each site that carries posts
        $this->registerFeedRoutes();
    }

    /**
     * Register `feed.xml` under every site's URL prefix.
     *
     * No collection is read here. Reading `posts` at boot fails every boot, console commands
     * included, when the cached collection cannot be read back, and it fixes the route list at
     * boot. {@see PostsFeedController} decides per request whether the current site serves a feed
     * and answers 404 where it does not. A fixed path is matched before Statamic's catch-all, so
     * `/feed.xml` always reaches the controller.
     */
    public function registerFeedRoutes(): void
    {
        /** @var IlluminateCollection<string, SiteObject> $sites */
        $sites = Site::all();

        // Collect each site's URL prefix; sites that share one register the same route, which the router keeps once
        $prefixes = [];
        foreach ($sites as $site) {
            $url = $site->url();

            if (\is_string($url)) {
                $prefixes[] = URL::makeRelative($url);
            }
        }

        foreach ($prefixes as $prefix) {
            Route::prefix($prefix)->group(function (): void {
                Route::get('feed.xml', PostsFeedController::class);
            });
        }
    }

    /**
     * Register the News block with the page builder, unless the page builder already holds it.
     *
     * `aether-page-builder` 0.1.x registered `uamsweb_block_news` with its own copy of the
     * fieldset, and a registry refuses a second fieldset for a handle. 0.2.0 dropped that copy and
     * this add-on requires `>=0.2`, so the block is registered from here. The check stays so a
     * registry that already holds the handle, from any source, is left alone.
     *
     * @param  BlockRegistry  $registry  The page builder's registry.
     */
    public function registerNewsBlock(BlockRegistry $registry): void
    {
        // Leave a block the page builder registered itself alone. Every handle is a non-numeric
        // string, which loose and strict comparison treat alike, so the strict flag cannot change
        // the result.
        // @pest-mutate-ignore: TrueToFalse
        if (\in_array(self::NEWS_BLOCK, $registry->handles(BlockRegistry::BLOCK), true)) {
            return;
        }

        $registry->registerBlock(self::NEWS_BLOCK, 'aether-posts::'.self::NEWS_BLOCK, [
            'display' => 'News',
            'instructions' => 'Dynamic news content',
            'icon' => 'dashboard-layout',
            // The registry's own default group is `interactive` (aether-page-builder v0.5.0,
            // BlockRegistry::registerBlock()), so dropping this item lists the block in the same
            // group. It stays explicit so the listing does not depend on that default.
            // @pest-mutate-ignore: RemoveArrayItem
            'group' => 'interactive',
            'order' => 110,
        ]);
    }

    /**
     * The directory holding a collection's blueprints in this add-on.
     *
     * A collection's blueprints are read from here in place of the host's
     * `resources/blueprints/collections/<collection>/`, which Statamic then no
     * longer reads. A host's `resources/blueprints/vendor/collections/<collection>/`
     * still wins. Serving a collection blueprint from an add-on needs the
     * `uams-web/patches-statamic-cms` patch the `statamic/cms` versions this add-on
     * supports carry (UAMS-Web/patches-statamic-cms#6).
     *
     * @param  string  $collection  The collection handle.
     * @return string The directory path.
     */
    public static function collectionBlueprintPath(string $collection): string
    {
        return \dirname(__DIR__)."/resources/collection-blueprints/{$collection}";
    }
}
