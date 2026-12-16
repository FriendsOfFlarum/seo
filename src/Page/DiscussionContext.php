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
use Flarum\Foundation\ErrorHandling\LogReporter;
use Flarum\Http\RequestUtil;
use Flarum\Http\SlugManager;
use Flarum\Http\UrlGenerator;
use FoF\Seo\Breadcrumb\TagBreadcrumb;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Psr\Http\Message\ServerRequestInterface;
use WeakMap;

/** @internal Shared by the drivers, with lifetime bounded by the request/model. */
class DiscussionContext
{
    /** @var WeakMap<ServerRequestInterface, Discussion|false> */
    private WeakMap $discussions;

    /** @var WeakMap<Discussion, TagBreadcrumb> */
    private WeakMap $breadcrumbs;

    /** @var WeakMap<Discussion, PageWindow> */
    private WeakMap $windows;

    public function __construct(
        private readonly SlugManager $slugs,
        private readonly UrlGenerator $url,
        private readonly ExtensionManager $extensions,
        private readonly LogReporter $log,
    ) {
        $this->discussions = new WeakMap();
        $this->breadcrumbs = new WeakMap();
        $this->windows = new WeakMap();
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
        // A window built earlier without the page's document (window() called
        // before PageListener ran) is a guest fallback: replace it once the
        // document is known, so the page's own posts are used.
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
