Written against v0.1.0.

What the add-on provides. It has no settings of its own: `config/aether-posts.php` holds no keys, and publishing it with `php artisan vendor:publish --tag=aether-posts-config` only places the file in the host.

## Blueprints

Served as each collection's own blueprints, with the handles unchanged.

| Collection | Blueprints |
| --- | --- |
| `posts` | `post`, `news_release`, `audio`, `video` |
| `post_categories` | `post_category` |
| `post_tags` | `post_tag` |

A host's own `resources/blueprints/vendor/collections/<collection>/` still wins over the add-on's copy.

## Fieldsets

`uamsweb_post_curation`, `uamsweb_post_subject_matter` and `uamsweb_block_news`. The blueprints also import the host's shared fieldsets by bare handle (`uamsweb_common`, `uamsweb_post_settings`, `uamsweb_post_behavior` and others), so the host keeps those.

## Query scopes

| Scope handle | Parameter | Effect |
| --- | --- | --- |
| `posts_in_post_category` | `category`, an entry id | Posts filed under that category. A blank id lists none. |
| `posts_in_post_category_by_slug` | `category_slug` | Posts under the category with that slug on the current site. A blank slug adds no filter; an unknown slug lists none. |
| `posts_in_post_tag` | `tag`, an entry id | Posts with that tag. A blank id lists none. |
| `posts_in_post_tag_by_slug` | `tag_slug` | Posts with the tag of that slug on the current site. A blank slug adds no filter; an unknown slug lists none. |
| `top_level_post_categories` | none | Categories with no parent, for a browse-all index. |

## Tag

`{{ posts_category_link_url }}` returns the archive URL of the category a navigation item selected, read from the `:handle` parameter or from the `category` value in the current context. It returns an empty string for an item with no category, so the caller can fall back to the item's own URL.

## Computed field

Each post exposes the posts that name it in their `related_posts` override, derived when the entry is read. The editor of one post sets `related_posts`; the other post gains the reverse link without being edited.

## News block

The add-on registers the `uamsweb_block_news` page builder block, with its fieldset and view, only when `aether-page-builder` has not registered that handle already. `aether-page-builder` 0.1.0 still registers it, and the add-on takes over when a page builder release drops its copy.

## Templates

Added after the host's views, so a copy of one in the host's `resources/views` wins.

- `posts`: `index`, `post`, `news_release`, `audio`, `video`, and the partials `_card`, `_listing`, `_news_archive` and `components/`.
- `post_categories`: `show`.
- `post_tags`: `show`.
- `page_builder`: `_uamsweb_block_news`.

## Example

Query the posts under a category from its archive template:

```antlers
{{ collection:posts query_scope="posts_in_post_category" category="{{ id }}" }}
  {{ title }}
{{ /collection:posts }}
```
