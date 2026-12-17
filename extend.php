<?php

/*
 * This file is part of fof/seo.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace FoF\Seo;

use Flarum\Api\Endpoint;
use Flarum\Api\Resource\DiscussionResource;
use Flarum\Api\Resource\ForumResource;
use Flarum\Api\Schema;
use Flarum\Database\AbstractModel;
use Flarum\Discussion\Discussion as FlarumDiscussion;
use Flarum\Extend;
use FoF\Seo\Api\AttachForumResourceFields;
use FoF\Seo\Extend\SEO;
use FoF\Seo\Formatter\FormatLinks;
use FoF\Seo\Integration\Sitemap\ConstrainDiscussions;
use FoF\Seo\Integration\Sitemap\ConstrainPages;
use FoF\Seo\Integration\Sitemap\ConstrainStaticUrls;
use FoF\Seo\Integration\Sitemap\ConstrainTags;
use FoF\Seo\Integration\Sitemap\ConstrainUsers;
use FoF\Seo\Integration\Sitemap\Robots;
use FoF\Seo\Listeners\PageListener;
use FoF\Seo\Page as SeoPage;
use FoF\Seo\SeoMeta\SeoMeta;

return [
    (new Extend\ServiceProvider())->register(Provider\DiscussionContextProvider::class),
    (new Extend\Frontend('forum'))
      ->content(PageListener::class)
      ->js(__DIR__.'/js/dist/forum.js')
      ->css(__DIR__.'/less/Forum.less'),

    (new Extend\Frontend('admin'))
      ->js(__DIR__.'/js/dist/admin.js')
      ->css(__DIR__.'/less/Admin.less')
      ->jsDirectory(__DIR__.'/js/dist/admin'),

    (new Extend\Frontend('common'))
      ->jsDirectory(__DIR__.'/js/dist/common'),

    (new Extend\Routes('api'))
      ->post('/seo_social_media_image', 'seo.socialmedia.upload', Api\Controllers\UploadSocialMediaImageController::class)
      ->delete('/seo_social_media_image', 'seo.socialmedia.delete', Api\Controllers\DeleteSocialMediaImageController::class)
      ->get('/seo_meta', 'seo_meta.overview', Api\Controllers\ListSeoMetaController::class)
      // `{id}` accepts either a numeric primary key or an `{object_type}-{id}`
      // pair (e.g. `discussions-123`); the resource's find() handles both.
      ->get('/seo_meta/{id}', 'seo_meta.get', Api\Controllers\ShowSeoMetaController::class)
      ->patch('/seo_meta/{id}', 'seo_meta.update', Api\Controllers\UpdateSeoMetaController::class),

    new Extend\Locales(__DIR__.'/locale'),

    (new Extend\Console())
      ->command(Console\FixSvgSocialImagesCommand::class),

    (new Extend\Settings())
      // Cap how many replies are emitted as schema.org Comment nodes when the
      // post crawler is enabled. Rendering each reply is the dominant cost on
      // page load, so bound it; Google only needs the comments shown on the page.
      ->default('seo_post_crawler_limit', 100)
      // The admin page counts a setting with no value as an unsaved change.
      ->default('forum_keywords', '')
      ->default('seo_twitter_card_size', 'large')
      ->default('seo_noindex_profiles', false),

    // FormatLinks sets rel/target on URL tags at render time. Core's
    // Formatter::configureExternalLinks() is what copies them onto the
    // rendered anchor, so no template configuration is needed here.
    (new Extend\Formatter())
      ->render(FormatLinks::class),

    // Add SEO Meta model relation
    (new Extend\Model(FlarumDiscussion::class))
      ->relationship('seoMeta', function (AbstractModel $model) {
          return $model->hasOne(SeoMeta::class, 'object_id', 'id')
            ->where('object_type', 'discussions');
      }),

    new Extend\ApiResource(Api\Resource\SeoMetaResource::class),

    // Expose the discussion's SEO meta as an includable relationship, included
    // by default on the single-discussion endpoint (as in 1.x).
    (new Extend\ApiResource(DiscussionResource::class))
      ->fields(fn () => [
          Schema\Relationship\ToOne::make('seoMeta')
            ->type('seoMeta')
            ->includable(),
      ])
      ->endpoint(Endpoint\Show::class, fn (Endpoint\Show $endpoint) => $endpoint->addDefaultInclude(['seoMeta'])),

    // Expose the forum-level SEO admin attributes.
    (new Extend\ApiResource(ForumResource::class))
      ->fields(AttachForumResourceFields::class),

    (new SEO())
      ->addExtender('index', SeoPage\IndexPage::class)
      ->addExtender('profile', SeoPage\ProfilePage::class)
      ->addExtender('discussion', SeoPage\DiscussionPage::class),

    (new Extend\Event())
      ->subscribe(Subscribers\DiscussionSubscriber::class)
      ->subscribe(Subscribers\PostSubscriber::class),

    (new Extend\Conditional())
      ->whenExtensionEnabled('flarum-tags', fn () => [
          (new Extend\Event())
            ->subscribe(Subscribers\TagSubscriber::class),

          (new SEO())
            ->addExtender('tag', SeoPage\TagPage::class)
            ->addExtender('tags', SeoPage\TagsPage::class),
      ])
      ->whenExtensionEnabled('fof-best-answer', fn () => [
          (new SEO())
            ->addExtender('discussion_best_answer', SeoPage\DiscussionBestAnswerPage::class),
      ])
      ->whenExtensionEnabled('fof-pages', fn () => [
          (new SEO())
            ->addExtender('page_extension', SeoPage\PageExtensionPage::class),
      ])
      ->whenExtensionEnabled('fof-user-directory', fn () => [
          (new SEO())
            ->addExtender('fof_user_directory', SeoPage\UserDirectoryPage::class),
      ])
      ->whenExtensionEnabled('flarum-mcp', fn () => [
          (new \Flarum\Mcp\Extend\Mcp())
            ->describe('seoMeta', 'Per-page SEO overrides (title, meta description, keywords, robots directives, Open Graph and Twitter titles, descriptions and images) for a discussion, tag or fof/pages page, identified by objectType (its table, such as discussions) and objectId. Listing, fetching or updating them directly needs the permission to configure SEO; a discussion includes its own.'),
      ])
      ->whenExtensionEnabled('fof-merge-discussions', fn () => [
          (new Extend\Event())
            ->subscribe(Subscribers\MergeDiscussionsSubscriber::class),
      ])
      // fof/seo decides what may be indexed (Indexability\IndexabilityPolicy);
      // fof/sitemap only lists what fof/seo lets through. The closure keeps
      // fof/sitemap's classes from loading while it is disabled.
      ->whenExtensionEnabled('fof-sitemap', fn () => [
          (new \FoF\Sitemap\Extend\Sitemap())
            ->modifyResourceQuery(\FoF\Sitemap\Resources\Discussion::class, ConstrainDiscussions::class)
            ->modifyResourceQuery(\FoF\Sitemap\Resources\Tag::class, ConstrainTags::class)
            ->modifyResourceQuery(\FoF\Sitemap\Resources\User::class, ConstrainUsers::class),

          (new Extend\Conditional())
            ->whenExtensionEnabled('fof-pages', fn () => [
                (new \FoF\Sitemap\Extend\Sitemap())
                  ->modifyResourceQuery(\FoF\Sitemap\Resources\Page::class, ConstrainPages::class)
                  ->modifyResourceQuery(\FoF\Sitemap\Resources\StaticUrls::class, ConstrainStaticUrls::class),
            ]),

          // Crawlers can only obey a noindex on a page they may fetch. The
          // user entry drops fof/sitemap's `Disallow: /u/` while fof/seo
          // noindexes profiles; the tag entry keeps fof/sitemap's tag
          // Disallows and adds an Allow for each noindexed tag page. Both
          // behave exactly like fof/sitemap's otherwise. fof/sitemap boots
          // first (optional dependency), so the TagEntry it adds under
          // flarum-tags exists when this runs.
          (new \FoF\Sitemap\Extend\Robots())
            ->replace(\FoF\Sitemap\Robots\Entries\UserEntry::class, Robots\UserEntry::class)
            ->replace(\FoF\Sitemap\Robots\Entries\TagEntry::class, Robots\TagEntry::class),
      ]),
];
