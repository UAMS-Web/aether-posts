By the end of this page you will have a post, a post category and a post tag created from the add-on's blueprints in the Control Panel.

It assumes the add-on is installed (see [Installation (README)](https://github.com/UAMS-Web/aether-posts#installation)) in a Statamic 6.43.2 or later site that has the `posts`, `post_categories` and `post_tags` collections, and that the host meets the requirement described in [Troubleshooting](Troubleshooting.md#a-collection-that-lists-its-blueprints-fails-with-undefined-array-key-0).

## 1. Create a category

Open **Collections**, then **Post Categories**, and create an entry. The form is the Post Category blueprint (`post_category`), with a title and a slug. A category with no parent is a top-level category.

To make a sub-category, drag the category under another in the collection's tree. Statamic keeps the parent in that tree rather than in the entry, and the add-on reads it from there (a `parent` value stored in an imported entry still counts). Since v0.6.0, a News block, the news archive and the home and springboard sections that select a category also list the posts of its sub-categories, at every depth.

## 2. Create a tag

Open **Post Tags** and create an entry. The form is the Post Tag blueprint (`post_tag`), which has the same title and slug fields.

## 3. Create a post

Open **Posts** and create an entry. The collection offers four blueprints, which the Control Panel names Standard Post (`post`), News Release (`news_release`), Audio Post (`audio`) and Video Post (`video`). Choose Standard Post for an ordinary article.

Fill in the title, then pick the category and the tag you created in steps 1 and 2. They are the `post_categories` and `post_tags` fields, from the `uamsweb_post_subject_matter` fieldset.

## 4. View it

Publish the post and open its URL. The page renders through the add-on's `posts/post` template. A category's archive renders through `post_categories/show`, and a tag's through `post_tags/show`. The category archive prints the category's name alone as its heading, and each post as a linked title, its excerpt and the categories it is filed under, as the WordPress category page does (a post that stores no excerpt shows its body cut by the `safe_truncate` modifier at 160 characters, on a word boundary and with no ending, through the `automatic_excerpt` computed value; a post with no body text shows none); a site that wants another layout overrides `post_categories/show`.

**Note:** the templates call the host's own partials and fieldsets by name, so a site that lacks them fails where one is called. See [Host requirements (README)](https://github.com/UAMS-Web/aether-posts#host-requirements).

## Go further

- [Task guide](Task-guide.md): list the posts in one category or under one tag.
- [Reference](Reference.md): the full list of what the add-on provides.
