<?php

/*
 * This file is part of fof/seo.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace FoF\Seo\Page;

use Flarum\Discussion\Discussion;
use Flarum\Extension\ExtensionManager;
use Flarum\Foundation\DispatchEventsTrait;
use Flarum\Foundation\ErrorHandling\LogReporter;
use Flarum\Http\RequestUtil;
use Flarum\Http\SlugManager;
use Flarum\Http\UrlGenerator;
use Flarum\Settings\SettingsRepositoryInterface;
use FoF\Seo\Breadcrumb\TagBreadcrumb;
use FoF\Seo\SeoMeta\SeoMeta;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Psr\Http\Message\ServerRequestInterface;
use WeakMap;

/** @internal Shared by the drivers, with lifetime bounded by the request/model. */
class DiscussionContext
{
    use DispatchEventsTrait;

    protected Dispatcher $events;

    /** @var WeakMap<ServerRequestInterface, Discussion|false> */
    private WeakMap $discussions;

    /** @var WeakMap<Discussion, TagBreadcrumb> */
    private WeakMap $breadcrumbs;

    /** @var WeakMap<Discussion, PageWindow> */
    private WeakMap $windows;

    /** @var WeakMap<Discussion, SeoMeta> */
    private WeakMap $seoMeta;

    public function __construct(
        private readonly SlugManager $slugs,
        private readonly UrlGenerator $url,
        private readonly ExtensionManager $extensions,
        private readonly LogReporter $log,
        private readonly SettingsRepositoryInterface $settings,
        Dispatcher $events,
    ) {
        $this->events = $events;
        $this->discussions = new WeakMap();
        $this->breadcrumbs = new WeakMap();
        $this->windows = new WeakMap();
        $this->seoMeta = new WeakMap();
    }

    public function seoMeta(Discussion $discussion): SeoMeta
    {
        if (!isset($this->seoMeta[$discussion])) {
            $seoMeta = SeoMeta::findByModelOrCreate($discussion);

            // A new row is filled in by the listeners of its Created event.
            $this->dispatchEventsFor($seoMeta);

            $this->seoMeta[$discussion] = $seoMeta;
        }

        return $this->seoMeta[$discussion];
    }

    /** The discussion's own choice, or the forum-wide setting when it has none. */
    public function includesReplies(Discussion $discussion): bool
    {
        return $this->seoMeta($discussion)->include_replies ?? (bool) $this->settings->get('seo_post_crawler');
    }

    public function resolve(ServerRequestInterface $request): ?Discussion
    {
        $key = $request->getAttribute('fofSeoOriginalRequest', $request);
        if (!isset($this->discussions[$key])) {
            $slug = $request->getQueryParams()['id'] ?? null;
            $discussion = false;

            if ($slug !== null) {
                try {
                    // Preserve the configured slug driver and its actor visibility.
                    $discussion = $this->slugs->forResource(Discussion::class)->fromSlug($slug, RequestUtil::getActor($request));
                } catch (ModelNotFoundException) {
                    // Cache misses as well as successful lookups.
                }
            }

            $this->discussions[$key] = $discussion;
        }

        $discussion = $this->discussions[$key];
        // An earlier window() call may have stored a guest window before the document existed.
        if ($discussion !== false && $request->getAttribute('fofSeoDocument') !== null
            && !($this->windows[$discussion] ?? null)?->hasRequest()) {
            $this->windows[$discussion] = new PageWindow($discussion, $this->extensions, $this->log, $request);
        }

        return $discussion ?: null;
    }

    public function breadcrumb(Discussion $discussion): TagBreadcrumb
    {
        return $this->breadcrumbs[$discussion] ??= new TagBreadcrumb($this->url, $this->slugs);
    }

    public function window(Discussion $discussion): PageWindow
    {
        return $this->windows[$discussion] ??= new PageWindow($discussion, $this->extensions, $this->log, null);
    }
}
