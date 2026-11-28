# Aether Posts

A Statamic add-on that holds posts, post categories and post tags: the `posts`, `post_categories` and `post_tags` collections that UAMS sites share. It is its own add-on so that every site installing it gets one definition of those collections. It is part of the Aether ecosystem of UAMS Statamic add-ons.

This repository is the add-on's starting point, created from the UAMS add-on template. It holds the service provider and the tooling; the collections arrive in later changes.

## Requirements

- PHP 8.4 or later
- Statamic 6.35 or later

## Installation

```bash
composer require uams-web/aether-posts
```

Publish the add-on's configuration file if you want to change its settings:

```bash
php artisan vendor:publish --tag=aether-posts-config
```

## Development

[The development guide](docs/DEVELOPMENT.md) covers running the add-on inside a host application, and [the submission checklist](docs/SUBMISSION.md) covers the Packagist and Marketplace steps. The gate is `composer ci`.

## License

The add-on has no license yet; the choice waits on the general decision from UAMS legal in [`UAMS-Web/uams-statamic#261`](https://github.com/UAMS-Web/uams-statamic/issues/261).
