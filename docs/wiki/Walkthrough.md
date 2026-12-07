Written against v0.3.4.

By the end of this page you will have a post, a post category and a post tag created from the add-on's blueprints in the Control Panel.

It assumes the add-on is installed (see [Installation (README)](https://github.com/UAMS-Web/aether-posts#installation)) in a Statamic 6.35 or later site that has the `posts`, `post_categories` and `post_tags` collections, and that the host meets the requirement described in [Troubleshooting](Troubleshooting.md#a-collection-that-lists-its-blueprints-fails-with-undefined-array-key-0).

## 1. Create a category

Open **Collections**, then **Post Categories**, and create an entry. The form is the `post_category` blueprint, with a title and a slug. A category with no parent is a top-level category.

## 2. Create a tag

Open **Post Tags** and create an entry. The form is the `post_tag` blueprint, which has the same title and slug fields.

## 3. Create a post

Open **Posts** and create an entry. The collection offers four blueprints: `post`, `news_release`, `audio` and `video`. Choose `post` for an ordinary article.

Fill in the title, then pick the category and the tag you created in steps 1 and 2. They are the `post_categories` and `post_tags` fields, from the `uamsweb_post_subject_matter` fieldset.

## 4. View it

Publish the post and open its URL. The page renders through the add-on's `posts/post` template. A category's archive renders through `post_categories/show`, and a tag's through `post_tags/show`.

**Note:** the templates call the host's own partials and fieldsets by name, so a site that lacks them fails where one is called. See [Host requirements (README)](https://github.com/UAMS-Web/aether-posts#host-requirements).

## Go further

- [Task guide](Task-guide.md): list the posts in one category or under one tag.
- [Reference](Reference.md): the full list of what the add-on provides.
