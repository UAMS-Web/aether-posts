<?php

declare(strict_types=1);

namespace UAMSWebAetherPosts;

use Illuminate\Support\Facades\View;
use Statamic\Facades\Blueprint;
use Statamic\Providers\AddonServiceProvider;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;
use UAMSWebAetherPosts\Services\ComputedFields\Registration\PostsReverseReferenceComputedsRegistrar;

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
    }

    /**
     * Register the News block with the page builder, unless the page builder already holds it.
     *
     * `aether-page-builder` 0.1.0 still registers `uamsweb_block_news` with its own copy of the
     * fieldset, and a registry refuses a second fieldset for a handle. So the block is registered
     * from here only when the handle is free; a later page builder release that drops its copy
     * leaves this registration in effect.
     *
     * @param  BlockRegistry  $registry  The page builder's registry.
     */
    public function registerNewsBlock(BlockRegistry $registry): void
    {
        // Leave a block the page builder registered itself alone
        if (\in_array(self::NEWS_BLOCK, $registry->handles(BlockRegistry::BLOCK), true)) {
            return;
        }

        $registry->registerBlock(self::NEWS_BLOCK, 'aether-posts::'.self::NEWS_BLOCK, [
            'display' => 'News',
            'instructions' => 'Dynamic news content',
            'icon' => 'dashboard-layout',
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
