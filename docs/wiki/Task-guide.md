List the posts filed under one category, or tagged with one tag, in an Antlers template.

## Steps

1. Open the template that should show the list, for example a category's archive.
2. Query the `posts` collection with the category scope and the category entry's id:

   ```antlers
   {{ collection:posts query_scope="posts_in_post_category" category="{{ id }}" editors_only:not="true" }}
     <a href="{{ url }}">{{ title }}</a>
   {{ /collection:posts }}
   ```

3. For a tag, use the tag scope and the tag entry's id:

   ```antlers
   {{ collection:posts query_scope="posts_in_post_tag" tag="{{ id }}" editors_only:not="true" }}
     <a href="{{ url }}">{{ title }}</a>
   {{ /collection:posts }}
   ```

4. To filter by a slug taken from the query string, such as `?category=news`, use the slug scopes instead: `posts_in_post_category_by_slug` with `category_slug`, and `posts_in_post_tag_by_slug` with `tag_slug`. A blank slug lists every post; a slug that matches no entry on the current site lists none.

**Note:** the scopes do not filter out "Editors Only" posts, so keep `editors_only:not="true"` on any list a visitor can see.

**Note:** the id scopes list nothing when the id is blank, while the slug scopes list everything when the slug is blank. The posts listing relies on that difference.

## Reference

- [Reference](Reference.md): every scope, its parameter and its behavior.
