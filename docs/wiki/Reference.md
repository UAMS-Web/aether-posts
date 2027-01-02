What the add-on provides. It has no settings of its own: `config/aether-posts.php` holds no keys, and publishing it with `php artisan vendor:publish --tag=aether-posts-config` only places the file in the host.

The add-on requires [`uams-web/aether-shared`](https://github.com/UAMS-Web/aether-shared) 0.15 or later (below 1.0), which holds the contracts the department hub tags read through, the helpers the news tags use and the shared status fields the post blueprints reference. It requires [`uams-web/aether-seo`](https://github.com/UAMS-Web/aether-seo) 0.4.1 or later (below 1.0), which serves the SEO and sitemap fieldsets.

- [Blueprints](#blueprints)
- [Fieldsets](#fieldsets)
- [Query scopes](#query-scopes)
- [Tags](#tags)
- [The posts feed](#the-posts-feed)
- [Computed fields](#computed-fields)
- [News release PDFs](#news-release-pdfs)
- [News release assets](#news-release-assets)
- [News release media contacts](#news-release-media-contacts)
- [News block](#news-block)
- [Templates](#templates)
- [Example](#example)

## Blueprints

Served as each collection's own blueprints, with the handles unchanged.

| Collection | Blueprints, as the Control Panel names them |
| --- | --- |
| `posts` | Standard Post (`post`), News Release (`news_release`), Audio Post (`audio`), Video Post (`video`) |
| `post_categories` | Post Category (`post_category`) |
| `post_tags` | Post Tag (`post_tag`) |

A host's own `resources/blueprints/vendor/collections/<collection>/` still wins over the add-on's copy.

## Fieldsets

`uamsweb_post_curation`, `uamsweb_post_subject_matter`, `uamsweb_post_settings` and `uamsweb_block_news`. The blueprints also import the host's shared fieldsets by bare handle (`uamsweb_post_entry_header`, `uamsweb_post_behavior` and others), so the host keeps those.

The post blueprints import the SEO and sitemap fields from `aether-seo`, as `aether-seo::uamsweb_entry_seo_meta`, `aether-seo::uamsweb_entry_seo_robots` and `aether-seo::uamsweb_entry_sitemap`. Since v0.5.0.

`uamsweb_post_settings` carries the `hide_creator_query` toggle (Hide Creator Information), which the News block reuses. Since v0.2.0.

The `content` field of the `post` and `news_release` blueprints is the `article_with_sets` field of the `aether-page-builder` fieldset of that name, which the add-on requires, rather than a field of the host's `uamsweb_common` fieldset. Since v0.3.2.

## Query scopes

| Scope handle | Parameter | Effect |
| --- | --- | --- |
| `posts_in_post_category` | `category`, an entry id | Posts filed under that category. A blank id lists none. |
| `posts_in_post_category_by_slug` | `category_slug` | Posts under the category with that slug on the current site. A blank slug adds no filter; an unknown slug lists none. |
| `posts_in_post_tag` | `tag`, an entry id | Posts with that tag. A blank id lists none. |
| `posts_in_post_tag_by_slug` | `tag_slug` | Posts with the tag of that slug on the current site. A blank slug adds no filter; an unknown slug lists none. |
| `top_level_post_categories` | none | Categories with no parent, for a browse-all index. |

## Tags

| Tag | Since | Purpose |
| --- | --- | --- |
| [`posts_category_link_url`](#posts_category_link_url) | v0.1.0 | The archive URL of a navigation item's category. |
| [`news_home`](#news_home) | v0.2.0 | The newsroom home: a lead band and category sections. |
| [`news_springboard`](#news_springboard) | v0.2.0 | Category sections from a springboard entry's grid. |
| [`uams_news`](#uams_news) | v0.3.0 | The posts behind the News block. |
| [`news_archive`](#news_archive) | v0.3.0 | The paginated, filterable news archive. |
| [`department_hub`](#department_hub) | v0.3.0 | A department's news hub: lead, type sections and leadership. |

### posts_category_link_url

`{{ posts_category_link_url }}` returns the archive URL of the category a navigation item selected, read from the `:handle` parameter or from the `category` value in the current context. It returns an empty string for an item with no category, so the caller can hide the link.

### news_home

`{{ news_home }}` backs the newsroom home template. It reads the home entry's `sections` grid and `lead_count` and returns the `lead` posts, the resolved `sections` and a `no_results` flag. A post shown in the lead is not repeated in a section, and an earlier section wins over a later one.

| Parameter | Effect |
| --- | --- |
| `lead_count` | The number of lead posts. A tag parameter wins over the home entry's `lead_count` field; a missing value, or one below 1, gives 5. |
| `sections` | The section rows. A tag parameter wins over the home entry's `sections` field. |

Each section row holds a `section_heading`, a `category` (a `post_categories` entry) and a `count`; a row with no positive `count` shows 4 posts. A section lists the posts of its category and of that category's sub-categories. Each resolved section returns `heading`, `posts`, `category_name` and `category_url`, the last two for the "View the Full List" link.

```antlers
{{ news_home }}
  {{ if no_results }} ... {{ else }}
    {{ lead }} ... {{ /lead }}
    {{ sections }} <h2>{{ heading }}</h2> {{ posts }} ... {{ /posts }} {{ /sections }}
  {{ /if }}
{{ /news_home }}
```

### news_springboard

`{{ news_springboard }}` reads the springboard entry's `sections` grid, each row a category slot with a `section_heading`, a `post_categories` `category` and a `count` of 4 when none is set. A `sections` tag parameter wins over the entry's field. It returns the resolved `sections` (each with `heading`, `posts`, `category_name` and `category_url`, and the posts of the category's sub-categories included) and a `no_results` flag, with no post repeated across sections.

### uams_news

`{{ uams_news }}` queries the `posts` collection for the News block, across the selected source sites (`news`, the current site, or both), filtered by category and paged by count and offset. The `full` format resolves the selected published post without querying the news feed. Since v0.3.6, the tag reads the saved layout from the Statamic radio field. Since v0.4.1, a News block passes its set id as `block_id`, and the tag reads the saved count from that set on the current page, because the page builder loop replaces `count` with the block's position. When the page holds no such block, the `count` parameter applies.

| Parameter | Effect |
| --- | --- |
| `format` | The block's format; `full` resolves one entry. |
| `source_sites` | The sites to read from: `news`, `current` (the site being rendered), or both. An empty selection reads the `news` site, and a handle that is not a configured site is dropped. |
| `category` | Limits the posts to one category or to several, each with its sub-categories as they are arranged in the category tree (sub-categories are included from v0.6.0). With no category, the posts are not filtered. |
| `count`, `offset` | Maximum results and the number to skip. Cards, Grid, and Side-by-Side use fixed limits of four, three, and one; any other format uses `count`, or 3 when none is given. |
| `block_id` | The id of the News block's set. The tag reads the saved count and category from that set on the current page. Since v0.4.1. |
| `require_featured_image` | When true, keeps only the posts that would show a cover image in the chosen format, before the count and offset apply. |
| `article_id` | The post to resolve in the `full` format. |
| `article_from_context` | When true, Full reads the saved article ID from the block if `article_id` was omitted. The bundled News block sets this flag. Since v0.3.6. |
| `as` | The alias the entries are returned under. It defaults to `news_item`. |

It also returns `no_results`, `total_results`, and `category_name` and `category_url` for the "View the Full List" link.

### news_archive

`{{ news_archive }}` is the paginated listing that every hub "More" link resolves to: published posts, sticky first and then newest, filterable by organization, by type (`post`, `audio`, `video` or `news_release`), by category and by source (newsroom, local or both).

| Parameter | Effect |
| --- | --- |
| `source` | `newsroom`, `local` or `both`. Any other value reads as `both`, which is also the default. |
| `type` | One post blueprint handle. Any other value, or none, applies no type filter. |
| `organization` | The organization entry to list. See the default below. |
| `category` | A category entry, or several. Lists the posts of those categories and of their sub-categories. |
| `per_page` | Posts per page. A positive number; the default is 10. |
| `page` | The page number, read from `?page=` when the parameter is absent. |
| `as` | The alias the posts are returned under. It defaults to `posts`. |

For `source` and `type`, a non-empty tag parameter wins, and the query string (`?type=video&source=newsroom`) is read only when the parameter is absent or blank. Both are trimmed and lower-cased. The `organization`, `category` and `per_page` parameters are tag parameters only.

The tag returns the posts under the alias, `no_results`, `total_results`, `active_type` (the recognized type, else empty), `active_source` and a `paginate` set with `current_page`, `total_pages`, `prev_page` and `next_page`. The pagination links carry the filters that arrived in the query string.

The organization defaults to the current site's department organization, read through the `DepartmentHubOrganizationLookup` contract from `aether-shared`. A site with no organization, or a host that binds no lookup, gets a listing not filtered by organization rather than an empty page.

```antlers
{{ news_archive as="posts" }}
  {{ if no_results }} ... {{ else }}
    {{ posts }} ... {{ /posts }}
    {{ if paginate:total_pages > 1 }} ... {{ paginate:prev_page }} ... {{ /if }}
  {{ /if }}
{{ /news_archive }}
```

### department_hub

`{{ department_hub }}` backs the departmental news hub. It reads the current site's department organization through the `DepartmentHubOrganizationLookup` contract and, for a hub site, returns the organization's posts with the leadership of the department.

| Value | Meaning |
| --- | --- |
| `is_hub` | True when the site has a department organization. |
| `organization` | The organization entry, for a hub site. |
| `lead` | The lead posts, sticky first. |
| `sections` | One section per post type, each with `type`, `heading` and `posts`, offset past the lead. The four sections are News (`post`), Videos (`video`), Podcasts (`audio`) and News Releases (`news_release`), four posts each; a type with no posts is left out. |
| `leadership` | The people who hold a mapped leadership role, read through `DepartmentHubPeopleLookup::resolveLeadership()`. |
| `has_people` | True when `leadership` is not empty. |
| `no_results` | True when the lead and every section are empty. |

The lead count is the `lead_count` parameter, else the hub entry's `lead_count` field, else 5; a value below 1 or a non-number falls back to 5. On a site that is not a hub, `is_hub` and `has_people` are false, `no_results` is true, and `lead`, `sections` and `leadership` are empty.

**A host with no lookups bound.** A host that binds no organization lookup has no hub sites: `is_hub` is false and the template shows its base listing. A host that binds an organization lookup but no people lookup renders the hub with no leadership zone. Neither case raises an error. `aether-people` provides both lookups.

```antlers
{{ department_hub }}
  {{ if is_hub }}
    {{ lead }} ... {{ /lead }}
    {{ sections }} <h2>{{ heading }}</h2> {{ posts }} ... {{ /posts }} {{ /sections }}
    {{ if has_people }}{{ leadership }} ... {{ /leadership }}{{ /if }}
  {{ else }}
    ...
  {{ /if }}
{{ /department_hub }}
```

## The posts feed

Since v0.2.0. Each site that the `posts` collection is enabled on serves `{site}/feed.xml`: the 10 most recent published posts, newest first, each with its stored excerpt (empty when the post has none) rather than its full content. Draft and scheduled posts are left out, and so are "Editors Only" and password-protected posts, because their linked pages would 404 or ask for a password.

"Editors Only" posts are also left out of the News block, the news archive, the News home, springboard and department hub sections, the posts listing, the category and tag archives, and the Related Stories list. They are left out for every reader, editors included, because a cached listing page is served to everyone.

The route is registered under every site's URL prefix, and each request decides whether to serve the feed. A site the `posts` collection is not enabled on, and a host that has no `posts` collection, answer 404 through the host's own 404 page. Nothing reads the collection while the add-on boots, so a cached collection that cannot be loaded no longer stops the application from starting.

## Computed fields

- **Reverse references.** Each post exposes `referenced_by_posts`: the posts that name it in their `related_posts` field, derived when the entry is read. The editor of one post sets `related_posts`; the other post gains the reverse link without being edited.
- **Related news.** Since v0.6.0. On a host that has the `clinical_expertise` and `clinical_locations` collections, each of their entries exposes `related_news`: the four newest published posts, from any site, that name the entry in their `areas_of_expertise` or `clinical_locations` field. "Editors Only" and password-protected posts are left out for every reader. A localized entry also reads the posts that name the entry it came from. The value is empty when no post names the entry.
- **Reading metrics.** Since v0.3.0. Each post exposes `word_count` and `reading_time`, derived when the entry is read.
- **Automatic excerpt.** Since v0.8.0. Each post exposes `automatic_excerpt`: its `content` as plain text, cut by `safe_truncate` at 160 characters. It is empty for a post with no body text. The category archive prints it when a post stores no excerpt.

## News release media contacts

The media contacts of a news release are the published people in the chosen group that the shared person check accepts. The heading counts the people listed.

## News release PDFs

Since v0.2.0. Saving a published `news_release` entry makes its PDF; removing the entry from public view, or deleting it, removes the PDF. A release that is Editors Only or password protected has no PDF: saving it removes one made earlier. The file is stored in the `news_releases` asset container as `{date}_{slug}.pdf`, and the entry's `news_release_pdf` field points at it.

| Needs | Why |
| --- | --- |
| An asset container with the handle `news_releases` | Where the PDFs are written. Its asset blueprint has a `news_release_entry` field holding the owning entry's id. |
| Node and Chrome on the server that saves releases | Browsershot drives headless Chrome through Node. See [Browsershot's requirements](https://spatie.be/docs/browsershot/v5/requirements). |
| `laravel-pdf.browsershot.node_binary` and `chrome_path` | The config keys that point at Node and Chrome when they are not on the default path. |

When Chrome or Node cannot draw the PDF, or it cannot be stored, the release still saves, the error is written to the application log as `NewsReleasePdfGenerator: failed to generate or store PDF`, and the Control Panel shows an error toast. Other failures, such as a missing `news_releases` asset container (`NewsReleasePdfGenerator: asset container not found`), a release with no publish date or slug (`NewsReleasePdfGenerator: could not build PDF storage path`) and a PDF template that cannot be rendered (`GenerateNewsReleasePdf: listener failed`), log a warning and show no toast. See [Troubleshooting](Troubleshooting.md#a-news-release-saves-but-its-pdf-could-not-be-generated).

Photos in the release's text are left out of the PDF, with their captions: an image block, a gallery, or an image inside running text. The release's web page still shows them, and the logo at the top of the PDF still prints.

The PDF template is `resources/views/pdf/news_release.antlers.html`. Like the other templates, it yields to a copy at the same path in the host's `resources/views`. A copy keeps the class `pdf-generator-entry-content` on the element that holds the release's text, because photos are removed only inside it.

## News release assets

Since v0.3.0. Assets in the `news_releases` container expose the `in_use` and `used_by` values: the post the file belongs to, read from the asset's `news_release_entry` link, and whether that post still exists and is published.

## News block

The add-on registers the `uamsweb_block_news` page builder block, with its fieldset and view, only when `aether-page-builder` has not registered that handle already. `aether-page-builder` 0.2 and later no longer register it, so the add-on registers it there, and it requires that release or later.

## Templates

Added after the host's views, so a copy of one in the host's `resources/views` wins.

- `posts`: `index`, `post`, `news_release`, `audio`, `video`, and the partials `_card`, `_listing`, `_news_archive` and `components/`.
- `post_categories`: `show` and the partial `_category_entries`.
- `post_tags`: `show`.
- `page_builder`: `_uamsweb_block_news` and `components/_news_fallback_image`.
- `pdf`: `news_release`.

## Example

Query the posts under a category from its archive template:

```antlers
{{ collection:posts query_scope="posts_in_post_category" category="{{ id }}" editors_only:not="true" }}
  {{ title }}
{{ /collection:posts }}
```
