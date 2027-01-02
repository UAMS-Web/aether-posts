<?php

declare(strict_types=1);

namespace UAMSWebAetherPosts\Tests;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Statamic\Addons\Manifest;
use Statamic\Testing\AddonTestCase;
use UAMSWeb\Aether\Fieldtypes\ServiceProvider as FieldtypesServiceProvider;
use UAMSWebAetherPosts\ServiceProvider;
use UAMSWebAetherPosts\Tests\Support\TemporaryPaths;

/**
 * Base class for the Integration suite: boots a minimal Statamic through
 * Orchestra Testbench with this add-on's provider registered.
 */
abstract class TestCase extends AddonTestCase
{
    /**
     * The add-on provider Statamic's test case registers before each test.
     *
     * @var string Class name of this add-on's service provider.
     */
    protected string $addonServiceProvider = ServiceProvider::class;

    /**
     * Collection files the Stache finds when the application boots, by handle.
     *
     * A route the add-on registers from a collection exists only if the collection does when the
     * add-on boots, which is before a test body runs. A test that needs one sets it in `beforeAll()`
     * and clears it in `afterAll()`; the state is per process, so a parallel worker never sees
     * another worker's.
     *
     * @var array<string, string> The collection file contents, keyed by collection handle.
     */
    public static array $bootCollections = [];

    /**
     * Whether the application boots with `uams-web/aether-fieldtypes` discovered as an add-on, the
     * way a host has it, so its fieldtypes replace core's under the same handles.
     *
     * Add-on discovery happens while the application boots, so a test file sets this in
     * `beforeAll()` and clears it in `afterAll()`, as with the collections above.
     *
     * @var bool Whether the host's fieldtype add-on is booted.
     */
    public static bool $bootFieldtypes = false;

    /**
     * The Stache stores whose files live under the test's own directory, with their sub-paths.
     * Entries sit beside their collections, as in a host's content directory.
     *
     * @var array<string, string>
     */
    private const array STACHE_STORE_DIRECTORIES = [
        'collections' => 'collections',
        'entries' => 'collections',
        'taxonomies' => 'taxonomies',
        'terms' => 'taxonomies',
        'navigation' => 'navigation',
        'globals' => 'globals',
        'global-variables' => 'globals',
        'asset-containers' => 'assets',
        'nav-trees' => 'structures/navigation',
        'collection-trees' => 'structures/collections',
        'form-submissions' => 'submissions',
        'users' => 'users',
    ];

    /**
     * The directory this test's Stache files live in, removed when the test ends.
     */
    private string $stacheDirectory = '';

    /**
     * Give each parallel worker its own license-check cache, after Statamic's
     * test case sets the shared one.
     *
     * Every authenticated Control Panel page asks Statamic's license check, which
     * takes a file lock in the `outpost` cache store. Statamic's `AddonTestCase`
     * points that store at one directory for every worker, so on Windows a worker
     * opening the lock file while another holds it fails with "Permission denied",
     * failing whichever test was rendering a page (#126). A directory per worker
     * keeps the lock and the cached response apart, and still keeps the response
     * between tests, so the check does not reach the network on every test.
     *
     * Statamic sets the store here rather than in `defineEnvironment()`, which runs
     * first, so the override must follow the parent call.
     *
     * @param  Application  $app  The application being configured.
     */
    #[\Override]
    protected function getEnvironmentSetUp($app): void
    {
        // Let Statamic's test case configure the environment first
        parent::getEnvironmentSetUp($app);

        // List the fieldtype add-on beside this one, as a host's add-on discovery does
        if (self::$bootFieldtypes) {
            $manifest = $app->make(Manifest::class);
            $manifest->manifest = [
                ...(array) $manifest->manifest,
                'uams-web/aether-fieldtypes' => [
                    'id' => 'uams-web/aether-fieldtypes',
                    'slug' => null,
                    'version' => 'dev-main',
                    'namespace' => 'UAMSWeb\\Aether\\Fieldtypes',
                    'autoload' => 'src/',
                    'provider' => FieldtypesServiceProvider::class,
                ],
            ];
        }

        // Keep the Stache's files in a directory of this test's own, so a test that saves content
        // writes nowhere else and no parallel worker reads or deletes another's
        $this->stacheDirectory = sys_get_temp_dir().'/aether-posts-stache-'.uniqid('', true);
        foreach (self::STACHE_STORE_DIRECTORIES as $store => $path) {
            $app['config']->set("statamic.stache.stores.{$store}.directory", "{$this->stacheDirectory}/{$path}");
        }

        // Give the Stache the collections this process's tests ask for at boot
        mkdir("{$this->stacheDirectory}/collections", recursive: true);
        foreach (self::$bootCollections as $handle => $contents) {
            file_put_contents("{$this->stacheDirectory}/collections/{$handle}.yaml", $contents);
        }

        // Point the license-check cache at this worker's directory, if any
        $path = self::outpostCachePath($_SERVER['TEST_TOKEN'] ?? null);
        if ($path !== null) {
            $app['config']->set('cache.stores.outpost.path', $path);
        }
    }

    /**
     * The providers the application registers, with the fieldtype add-on's when a test asks for it.
     *
     * This method also gives each parallel worker its own add-on manifest. Testbench gives each
     * worker its own `services.php` and `packages.php` but not Statamic's `addons.php`, and on
     * Windows two workers rewriting that file at once can fail with "Access is denied"
     * (UAMS-Web/aether-logo-list#89). Statamic reads `STATAMIC_ADDONS_CACHE` when its provider
     * registers, so it is set here, which Testbench calls before registering providers;
     * `getEnvironmentSetUp()` runs after they have registered.
     *
     * @param  Application  $app  The application being configured.
     * @return array<array-key, mixed> The provider class names.
     */
    #[\Override]
    protected function getPackageProviders($app): array
    {
        // Point Statamic's add-on manifest at this worker's file, if any
        $manifest = self::addonsCachePath($_SERVER['TEST_TOKEN'] ?? null);
        if ($manifest !== null) {
            $_SERVER['STATAMIC_ADDONS_CACHE'] = $manifest;
        }

        $providers = parent::getPackageProviders($app);

        if (self::$bootFieldtypes) {
            $providers[] = FieldtypesServiceProvider::class;
        }

        return $providers;
    }

    /**
     * Remove the Stache directory this test created.
     */
    #[\Override]
    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            // The files are throwaway: remove them with the test, whether it passed or failed
            (new Filesystem)->deleteDirectory($this->stacheDirectory);
            TemporaryPaths::removeAll();
        }
    }

    /**
     * The license-check cache directory for a parallel worker token, or null
     * outside a parallel run.
     *
     * @param  mixed  $token  The parallel worker token, or null outside a parallel run.
     * @return ?string The worker's cache directory, or null without a usable token.
     */
    public static function outpostCachePath(mixed $token): ?string
    {
        return is_string($token) || is_int($token) ? storage_path("framework/cache/outpost-data-{$token}") : null;
    }

    /**
     * The add-on manifest path for a parallel worker token, relative to the application's base
     * path, or null outside a parallel run.
     *
     * @param  mixed  $token  The parallel worker token, or null outside a parallel run.
     * @return ?string The worker's manifest path, or null without a usable token.
     */
    public static function addonsCachePath(mixed $token): ?string
    {
        return is_string($token) || is_int($token) ? "bootstrap/cache/test_{$token}_addons.php" : null;
    }

    /**
     * Give the application an encryption key, which a Control Panel request
     * needs for its session, and register the REST and GraphQL routes.
     *
     * @param  Application  $app  The application being configured.
     */
    protected function defineEnvironment($app): void
    {
        // Set an encryption key for the session
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));

        // Statamic registers the REST and GraphQL routes while booting, and only when
        // enabled, so they are enabled here; which resources they expose, and the Pro
        // edition they require, are read per request and left to each test.
        $app['config']->set('statamic.api.enabled', true);
        $app['config']->set('statamic.graphql.enabled', true);
    }
}
