<?php

/*
 * This file is part of fof/seo.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace FoF\Seo\Tests\integration\forum;

use Flarum\Extend;
use Flarum\Forum\Content\Index;
use Flarum\Tags\Content\Tags;
use FoF\Seo\Tests\integration\ForumHtmlTestCase;
use FoF\UserDirectory\Content\UserDirectory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class ListingPageRoutesTest extends ForumHtmlTestCase
{
    public static function listingRoutes(): array
    {
        return [
            'discussion list' => ['flarum-tags', '/tags', 'index', '/discussions', Index::class],
            'tags page'       => ['flarum-tags', '/all', 'tags', '/topics', Tags::class],
            'user directory'  => ['fof-user-directory', '/all', 'fof_user_directory', '/members', UserDirectory::class],
        ];
    }

    #[Test]
    #[DataProvider('listingRoutes')]
    public function listing_metadata_uses_the_named_route(string $extension, string $defaultRoute, string $route, string $path, string $content): void
    {
        $this->extension($extension, 'fof-seo');
        $this->setting('default_route', $defaultRoute);
        $this->extend(
            (new Extend\Frontend('forum'))
                ->removeRoute($route)
                ->route($path, $route, $content)
        );

        $html = $this->fetchForumHtml($path, 1);

        $this->assertSame('http://localhost'.$path, $this->findCanonicalUrl($html));
        $this->assertSame('http://localhost'.$path, $this->findMetaByProperty($html, 'og:url'));
    }
}
