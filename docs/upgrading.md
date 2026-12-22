# Upgrading

## To 4.1.2

### For developers: a discussion's `seoMeta` appears only when included

API responses with discussions no longer carry the id of each one's SEO meta
unless `seoMeta` is included. A single discussion (`GET /api/discussions/{id}`)
still includes it by default; elsewhere, request it with `include=seoMeta`.

## To 4.1.1

### For developers: register your SEO meta object types

The SEO meta API (`/api/seo_meta`, behind the *Configure SEO* dialog) now serves
meta only for object types registered with FoF SEO, and only for objects the
user can see. Discussions, tags and fof/pages pages are registered already. If
your extension opens the dialog for its own objects, register their type, or the
dialog can't load or save their meta:

```php
(new \FoF\Seo\Extend\SEO())
    ->objectType('blog_articles', \Acme\Blog\Article::class)
```

A `seoMeta` relationship on your own API resource is empty for an unregistered
type too. If your extension supports FoF SEO before 4.1.1 as well, guard the call
with `method_exists()`. See
[Registering an object type](developers/seometa-objects.md#registering-an-object-type).

## To 4.0

### For forum admins: fof/sitemap and robots.txt

With [fof/sitemap](sitemap-and-robots.md) enabled (3.1.0 or later is
required; Composer refuses older versions next to FoF SEO):

- **The sitemap follows FoF SEO's noindex settings.** Discussions and tags
  selected under **De-index tags** (and their child tags), profiles while
  **De-index profile pages** is on, and discussions, tags and Pages whose own
  SEO meta has `noindex` are no longer listed. In fof/sitemap's cached modes
  this takes effect at its next scheduled build.
- **robots.txt lets crawlers fetch noindexed profiles and tag pages.**
  Search engines need to fetch a page to read its `noindex`.
  - If fof/sitemap's **exclude users** is on, `Disallow: /u/` is dropped
    while **De-index profile pages** is on.
  - If **exclude tags** is on, `Disallow: /t/` and `/tags` stay, and an
    `Allow: /t/<slug>$` and `Allow: /t/<slug>?` line is added for each
    noindexed tag (selected under **De-index tags**, a child of a selected
    tag, or with its own `noindex`) that guests can open. Every other tag
    page stays blocked.

  If you relied on these blocks to keep compliant crawlers off profiles or
  those tag pages (for example for members' privacy), note that they are
  then fetched, though kept out of search results by `noindex`; guests could
  always see them anyway.
- Nothing changes when those FoF SEO settings are off and no item has its own
  `noindex`: the sitemap and robots.txt stay exactly as fof/sitemap makes
  them.

See [Noindex, the sitemap and robots.txt](sitemap-and-robots.md#noindex-the-sitemap-and-robotstxt).

### For forum admins: replies in structured data

**Include replies** (previously "Discussion post crawl settings") is now on by
default, so discussion pages also describe the replies they show to search
engines. If you saved a choice before, it is kept. Opening the old dialog
without changing anything saved nothing, so replies are included then too. To
leave them out, turn the setting off under *Search & sharing → Structured data*.

The `seo_post_crawler_limit` setting is gone, and a saved value is ignored: a
page describes all the replies it shows, which Flarum limits to 20.

### For forum admins: upvote counts

With fof/gamification, upvotes are now counted only where the visitor may see
them: groups with its "See up/down vote count" permission, and only on the
opening post while votes are limited to it. Grant the permission to guests to
keep upvotes in what search engines see. Likes are counted as before.

### For forum admins: forum keywords

The **Forum keywords** setting and the `keywords` meta tag it added to the
discussion list are gone: Google ignores the tag. Keywords set on a single
item in the [Configure SEO dialog](meta-management.md) are still output.

### For developers: page drivers

If you extend one of FoF SEO's page drivers and override its constructor:

- `FoF\Seo\Page\DiscussionPage`, `DiscussionBestAnswerPage` and `TagPage`
  take `FoF\Seo\Indexability\IndexabilityPolicy $indexability` where they
  took `FoF\Seo\TagIndexingPolicy $tagIndexingPolicy`. Use
  `$this->indexability->tagsNoindexed($tags)` instead of
  `$this->tagIndexingPolicy->shouldNoindex($tags)`.
- `FoF\Seo\Page\ProfilePage` takes an additional
  `IndexabilityPolicy $indexability` as its last argument.

`TagIndexingPolicy` itself is unchanged and can still be injected.

`DiscussionPage` and `DiscussionBestAnswerPage` also take
`FoF\Seo\Page\DiscussionContext $context` immediately after `$authorSchema`.
Pass it through when overriding the constructor. This internal service shares
lookups between the drivers for a single request.

`DiscussionPage::buildForumPosting()` still accepts an optional `$replies`
collection. It now filters replies within the current page window. Replies outside the window are dropped. With a custom
discussion view, no replies are emitted. Pass it the discussion returned by
`$this->context->resolve($request)`: one loaded another way isn't tied to the
page, so it gets no replies, and its opening post and author are looked up as
a guest.

`DiscussionPage` and `DiscussionBestAnswerPage` no longer use the
`LoadsMentionRelations` trait, so a subclass that called
`$this->mentionRelations(...)` must `use` the trait itself. Its
`mentionRelations()` now takes the viewing `Flarum\User\User` in place of the
previous boolean, and returns relations scoped to what that user may see.
