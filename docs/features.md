# Features & configuration

Open the extension's settings from *Administration → Extensions → FoF SEO*. The
page is organised into tabs:

- **Health check** — an audit of your SEO setup (see below).
- **Search & sharing**, **Indexing** and **Links** — the settings, described below. Admin search finds each setting and opens its tab.
- **Search engines** — how to submit your forum and its sitemap to Google, Bing (which also covers Yahoo) and Yandex.
- **Permissions** — who may configure SEO.

## Health check

The health check lists each SEO technique and shows whether it passes. Items that
need attention link to the tab that fixes them. It checks, among other
things, that you have a forum description, a secure (HTTPS)
connection, a social-media image, a sitemap and robots.txt
([via fof/sitemap](sitemap-and-robots.md)), and that you've registered with search
engines.

The dashboard widget will also prompt you to re-review your settings every couple
of months.

## Settings

The forum description, social image, X card size and **Include replies** are under **Search & sharing**; the de-index settings under **Indexing**; the do-follow list under **Links**.

| Setting | What it controls |
| --- | --- |
| **Forum description** | The site-wide `description` / `og:description` / `twitter:description`. (Shared with Flarum core's basic settings.) |
| **Twitter card size** | Whether shared links render as a large image card (`summary_large_image`) or a small summary card (`summary`). |
| **Social media image** | The image used when a page is shared on Facebook, Twitter/X, Reddit, etc. A 1200×630 landscape PNG or JPEG is recommended. Without one, the forum's app icon (*Appearance*) is used with a small `summary` card on X; without an app icon, pages have no social image. The logo and favicon are never used: Flarum stores them far smaller than social platforms accept, or as `.ico`/SVG. |
| **Include replies** | Whether structured data also describes the replies shown on each discussion page. On by default. See below. |
| **De-index profile pages** | When enabled, user profile pages emit `noindex, follow` so thin profile pages are kept out of search results, and are left out of the [sitemap](sitemap-and-robots.md). See below. |
| **De-index tags** | Discussions in chosen tags — and those tags' own listing pages — emit `noindex, follow` and are left out of the [sitemap](sitemap-and-robots.md). Requires [flarum/tags](https://github.com/flarum/tags). See below. |
| **Do-follow domains** | Links in posts to other sites get `rel="ugc nofollow"` and open in a new tab. Links to the domains in the [do-follow list](do-follow-links.md) are followed. |

### Include replies

Discussion structured data describes the opening post and the replies shown on
each discussion page. Turn **Include replies** off to leave the replies out.
Hidden, private and unapproved posts are always left out.

A discussion can make an exception, whichever way the setting is: choose
**Include** or **Exclude** under **Include replies** in its
[*Configure SEO* dialog](meta-management.md#replies-in-structured-data).

Discussion markup links to page one and reports the total number of replies
across the thread. Pages without the opening post describe it by reference.
Replies carry an approval count from [flarum/likes](https://github.com/flarum/likes)
and [fof/gamification](https://github.com/FriendsOfFlarum/gamification) when enabled.
Upvotes are counted only where fof/gamification lets the visitor see them: the
"See up/down vote count" permission, only on the opening post while votes are
limited to it, and only in the tags voting is enabled for.
With [fof/best-answer](https://github.com/FriendsOfFlarum/best-answer), the
accepted answer can appear in the markup on its own page and on page one,
where it is previewed. It is eligible even with **Include replies** off.

Page-specific reply markup requires Flarum's standard discussion view. A
custom discussion view gets the opening post and accepted answer when eligible.
An extension's content callback with a priority of zero or below can still change
the discussion view after SEO has generated the markup.

### Indexing controls

**De-index profile pages** keeps user profiles (`/u/*`) out of search results.
Profile pages are often thin, near-duplicate content, and dropping them can raise
the overall proportion of "quality" pages a search engine indexes. When enabled,
profiles add `noindex` to the robots meta tag while preserving other directives.
Links remain followed unless another directive explicitly sets `nofollow`.

With [fof/sitemap](sitemap-and-robots.md) enabled, profiles are also left out
of the sitemap while this is on, and robots.txt stops blocking `/u/` (if
fof/sitemap's **exclude users** blocked it): a search engine can only see the
`noindex` on a page it is allowed to fetch. See
[Noindex, the sitemap and robots.txt](sitemap-and-robots.md#noindex-the-sitemap-and-robotstxt).

**De-index tags** (shown when [flarum/tags](https://github.com/flarum/tags) is
enabled) lets you pick tags whose content should stay out of the index. Every
discussion in a selected tag, and the tag's own listing page, adds `noindex`
while keeping its other robots settings, including `nofollow`, `noarchive`,
`noimageindex` and `nosnippet`. Selecting a parent tag also covers its child tags. Excluding
low-value or noisy sections this way raises the overall proportion of quality
pages a search engine indexes, which can help the rest of the forum rank. With
fof/sitemap enabled, the same discussions and tags are left out of the sitemap,
and if fof/sitemap's **exclude tags** blocks tag pages in robots.txt, the
noindexed ones are allowed again so search engines can read their `noindex`.

## What gets rendered

For every page, the extension outputs:

- `<title>`, `description` and a `robots` directive, plus `keywords` for an item that has its own
- `og:*` (Open Graph) and `twitter:*` meta tags, including an image
- a `<link rel="canonical">`
- a `schema.org` JSON-LD block

The JSON-LD is tailored per page type and carries `inLanguage` on every page:

| Page | schema.org type | Notable properties |
| --- | --- | --- |
| Index | `WebPage` + `WebSite` | `publisher`, `SearchAction` (sitelinks search box) |
| Discussion | `DiscussionForumPosting` | `author`, `headline`, `text`, `datePublished` (when the discussion was started), `dateModified` (when the opening post was last edited; left out if it never was), breadcrumb, `isPartOf` (the primary tag the discussion is filed under: the deepest tag of its first primary-tag lineage, in the forum's tag order; `BuildingBreadcrumb` listeners don't change it), `interactionStatistic` for comments, likes and views, and (unless **Include replies** is off) a `comment[]` of replies from that page. `url` is always page one; on pages without the opening post, its `text`, `image`, `dateModified` and likes are left out. Each reply has its own `datePublished`, `dateModified` when edited, and like/upvote count |
| Q&A discussion | `QAPage` | `Question` with `acceptedAnswer`/`suggestedAnswer`, `upvoteCount`, `answerCount` (needs fof/best-answer). The question and each answer carry `datePublished`, and `dateModified` when that post was edited. Only when at least one answer with text, an image or a video is included: the accepted answer, or (unless **Include replies** is off) a reply on that page. Otherwise the discussion is described like any other, as `DiscussionForumPosting` |
| Tag | `CollectionPage` | `name`, and a `mainEntity` `ItemList` of the tag's recent discussions |
| User profile | `ProfilePage` | `Person` with `alternateName`, `identifier`, `agentInteractionStatistic` (posts/discussions) |

Discussions, user profiles and tag pages each receive their own title,
description and image derived from their content. To override any of these for a
specific item, use the [Configure SEO dialog](meta-management.md).

### Optional extension integrations

The structured data is enriched automatically when these are installed — no
configuration needed:

- **[fof/discussion-views](https://github.com/FriendsOfFlarum/discussion-views)** — adds a view-count `ViewAction` to discussion structured data.
- **[fof/discussion-language](https://github.com/FriendsOfFlarum/discussion-language)** — sets `inLanguage` per discussion from its assigned language (multi-language forums).
- **[fof/best-answer](https://github.com/FriendsOfFlarum/best-answer)** — renders Q&A discussions as a `QAPage`.
- **[flarum/likes](https://github.com/flarum/likes)** — adds like counts to the interaction statistics, including per-reply `LikeAction` counts unless **Include replies** is off.
- **[fof/gamification](https://github.com/FriendsOfFlarum/gamification)** — adds upvote counts to the `LikeAction`s (combined with likes when both are enabled), where the visitor may see votes.

Developers can add their own data via the `PreparingPageMeta` event — see
[Extending & intercepting the metadata](developers/extending-metadata.md).
