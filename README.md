# Aether Posts

A Statamic add-on that holds posts, post categories and post tags: the `posts`, `post_categories` and `post_tags` collections that UAMS sites share. It is its own add-on so that every site installing it gets one definition of those collections. It is part of the Aether ecosystem of UAMS Statamic add-ons.

The add-on ships the three collections' blueprints (`post`, `news_release`, `audio` and `video` for posts, `post_category` and `post_tag`), the fieldsets and templates that belong to them, the `PostsInPostCategory`, `PostsInPostTag` and `TopLevelPostCategories` scopes, the news query services and the `posts_category_link_url` tag. Every handle is unchanged from the site's. The page builder's News block is registered from here: `aether-page-builder` 0.2.0 dropped its copy, and the add-on requires `>=0.2`.

## Requirements

- PHP 8.4 or later
- Statamic 6.43.2 or later
- [`uams-web/aether-page-builder`](https://github.com/UAMS-Web/aether-page-builder), which the add-on requires so the News block and the Bard sets in the post blueprints resolve
- [`uams-web/aether-seo`](https://github.com/UAMS-Web/aether-seo) 0.4.1 or later, which serves the SEO and sitemap fieldsets the post blueprints import
- [`uams-web/aether-shared`](https://github.com/UAMS-Web/aether-shared) 0.15 or later, which holds the contracts the `department_hub` and `news_archive` tags read through and the helpers the news tags use

## Installation

```bash
composer require uams-web/aether-posts
```

Publish the add-on's configuration file if you want to change its settings:

```bash
php artisan vendor:publish --tag=aether-posts-config
```

## Host requirements

The add-on serves its collection blueprints from its own directories, which needs the `statamic-blueprint-namespace-slash` patch for `statamic/cms` from [`uams-web/patches-statamic-cms`](https://github.com/UAMS-Web/patches-statamic-cms). Without it, a collection that lists its blueprints fails with "Undefined array key 0". A host application requires that package and lists the patch in its own patch configuration; this repository applies it as a dev patch for its tests.

The blueprints and templates import the host's own fieldsets (`uamsweb_common`, `uamsweb_post_settings`, `uamsweb_post_behavior` and others) and call the host's partials (`layout/article`, `typography/media_credit` and others) by bare name, so the host keeps them. The templates are added after the host's views, so a copy of one in the host's `resources/views` wins.

### News release PDFs

Saving a published `news_release` entry makes its PDF with `spatie/laravel-pdf` and `spatie/browsershot`, both required by this add-on; removing the entry from public view or deleting it removes the PDF. Browsershot drives headless Chrome through Node, so the server that saves news releases needs [Node and Chrome installed](https://spatie.be/docs/browsershot/v5/requirements). When they are missing, the entry still saves, the Control Panel shows an error toast and the application log records an error naming the cause.

The host provides what the add-on writes into: an asset container with the handle `news_releases`, whose asset blueprint has a `news_release_entry` field (the owning entry's id), and the `news_release_pdf` assets field on the `news_release` blueprint that this add-on ships. The PDF template is `resources/views/pdf/news_release.antlers.html`; like the other templates, it yields to a copy at the same path in the host's `resources/views`, and it calls the host's modifiers and partials.

## Development

[The development guide](docs/DEVELOPMENT.md) covers running the add-on inside a host application, and [the submission checklist](docs/SUBMISSION.md) covers the Packagist and Marketplace steps. The gate is `composer ci`.

## License

MIT. See [`LICENSE`](LICENSE).
