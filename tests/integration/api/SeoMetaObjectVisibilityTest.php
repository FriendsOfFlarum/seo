<?php

/*
 * This file is part of fof/seo.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace FoF\Seo\Tests\integration\api;

use Carbon\Carbon;
use Flarum\Discussion\Discussion;
use Flarum\Extend;
use Flarum\Group\Group;
use Flarum\Post\Post;
use Flarum\Tags\Tag;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use FoF\Seo\Extend\SEO;
use FoF\Seo\SeoMeta\SeoMeta;
use PHPUnit\Framework\Attributes\Test;

class SeoMetaObjectVisibilityTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    private const SEO_MANAGER_GROUP_ID = 10;
    private const SEO_MANAGER_ID = 3;

    private const PUBLIC_TAG_ID = 1;
    private const RESTRICTED_TAG_ID = 2;
    private const PUBLIC_DISCUSSION_ID = 1;
    private const RESTRICTED_DISCUSSION_ID = 2;

    private const PUBLIC_DISCUSSION_META_ID = 1;
    private const RESTRICTED_DISCUSSION_META_ID = 2;
    private const RESTRICTED_TAG_META_ID = 3;
    private const UNREGISTERED_META_ID = 4;
    private const PUBLIC_PAGE_META_ID = 5;
    private const HIDDEN_PAGE_META_ID = 6;
    private const PAGE_TYPE_META_ID = 7;

    private const PUBLIC_PAGE_ID = 1;
    private const HIDDEN_PAGE_ID = 2;

    public function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags', 'fof-pages', 'fof-seo');

        $this->extend((new Extend\Csrf())->exemptRoute('seo_meta.update'));

        $this->prepareDatabase([
            User::class => [
                [
                    'id'                 => self::SEO_MANAGER_ID,
                    'username'           => 'seomanager',
                    'password'           => '$2y$10$LO59tiT7uggl6Oe23o/O6.utnF6ipngYjvMvaxo1TciKqBttDNKim', // "too-obscure"
                    'email'              => 'seomanager@machine.local',
                    'is_email_confirmed' => 1,
                ],
            ],
            Group::class => [
                ['id' => self::SEO_MANAGER_GROUP_ID, 'name_singular' => 'SEO Manager', 'name_plural' => 'SEO Managers', 'is_hidden' => 0],
            ],
            'group_user' => [
                ['user_id' => self::SEO_MANAGER_ID, 'group_id' => self::SEO_MANAGER_GROUP_ID],
            ],
            'group_permission' => [
                ['group_id' => self::SEO_MANAGER_GROUP_ID, 'permission' => 'fof-seo.canConfigure'],
            ],
            // A restricted tag with no permissions granted: only admins see it.
            Tag::class => [
                ['id' => self::PUBLIC_TAG_ID, 'name' => 'General', 'slug' => 'general', 'position' => 0, 'is_restricted' => false],
                ['id' => self::RESTRICTED_TAG_ID, 'name' => 'Staff', 'slug' => 'staff', 'position' => 1, 'is_restricted' => true],
            ],
            Discussion::class => [
                ['id' => self::PUBLIC_DISCUSSION_ID, 'title' => 'Public discussion', 'user_id' => 1, 'created_at' => Carbon::now(), 'comment_count' => 1, 'first_post_id' => 1, 'last_post_number' => 1],
                ['id' => self::RESTRICTED_DISCUSSION_ID, 'title' => 'Staff discussion', 'user_id' => 1, 'created_at' => Carbon::now(), 'comment_count' => 1, 'first_post_id' => 2, 'last_post_number' => 1],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => self::PUBLIC_DISCUSSION_ID, 'number' => 1, 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>Public</p></t>', 'created_at' => Carbon::now()],
                ['id' => 2, 'discussion_id' => self::RESTRICTED_DISCUSSION_ID, 'number' => 1, 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>Staff only</p></t>', 'created_at' => Carbon::now()],
            ],
            'pages' => [
                ['id' => self::PUBLIC_PAGE_ID, 'title' => 'About', 'slug' => 'about', 'content' => '<p>About</p>', 'is_html' => 1, 'is_hidden' => 0, 'is_restricted' => 0, 'created_at' => Carbon::now()],
                ['id' => self::HIDDEN_PAGE_ID, 'title' => 'Draft', 'slug' => 'draft', 'content' => '<p>Draft</p>', 'is_html' => 1, 'is_hidden' => 1, 'is_restricted' => 0, 'created_at' => Carbon::now()],
            ],
            'discussion_tag' => [
                ['discussion_id' => self::PUBLIC_DISCUSSION_ID, 'tag_id' => self::PUBLIC_TAG_ID],
                ['discussion_id' => self::RESTRICTED_DISCUSSION_ID, 'tag_id' => self::RESTRICTED_TAG_ID],
            ],
            'seo_meta' => [
                $this->meta(self::PUBLIC_DISCUSSION_META_ID, 'discussions', self::PUBLIC_DISCUSSION_ID, 'Public discussion'),
                $this->meta(self::RESTRICTED_DISCUSSION_META_ID, 'discussions', self::RESTRICTED_DISCUSSION_ID, 'Staff discussion'),
                $this->meta(self::RESTRICTED_TAG_META_ID, 'tags', self::RESTRICTED_TAG_ID, 'Staff'),
                $this->meta(self::UNREGISTERED_META_ID, 'widgets', 1, 'Widget'),
                $this->meta(self::PUBLIC_PAGE_META_ID, 'pages', self::PUBLIC_PAGE_ID, 'About'),
                $this->meta(self::HIDDEN_PAGE_META_ID, 'pages', self::HIDDEN_PAGE_ID, 'Draft'),
                $this->meta(self::PAGE_TYPE_META_ID, 'blog_overview', -1, 'Blog'),
            ],
        ]);
    }

    #[Test]
    public function permitted_user_can_still_reach_meta_of_a_discussion_they_can_see(): void
    {
        $byType = $this->send($this->get('/api/seo_meta/discussions-'.self::PUBLIC_DISCUSSION_ID, self::SEO_MANAGER_ID));
        $byId = $this->send($this->get('/api/seo_meta/'.self::PUBLIC_DISCUSSION_META_ID, self::SEO_MANAGER_ID));
        $update = $this->send($this->patch(self::PUBLIC_DISCUSSION_META_ID, self::SEO_MANAGER_ID));

        $this->assertSame(200, $byType->getStatusCode());
        $this->assertSame(200, $byId->getStatusCode());
        $this->assertSame(200, $update->getStatusCode(), (string) $update->getBody());
        $this->assertSame('Changed', SeoMeta::find(self::PUBLIC_DISCUSSION_META_ID)->title);
    }

    #[Test]
    public function meta_of_a_discussion_the_user_cannot_see_is_not_found(): void
    {
        $byType = $this->send($this->get('/api/seo_meta/discussions-'.self::RESTRICTED_DISCUSSION_ID, self::SEO_MANAGER_ID));
        $byId = $this->send($this->get('/api/seo_meta/'.self::RESTRICTED_DISCUSSION_META_ID, self::SEO_MANAGER_ID));

        $this->assertSame(404, $byType->getStatusCode());
        $this->assertSame(404, $byId->getStatusCode());
        $this->assertStringNotContainsString('Staff discussion', (string) $byType->getBody().$byId->getBody());
    }

    #[Test]
    public function meta_of_a_discussion_the_user_cannot_see_cannot_be_updated(): void
    {
        $response = $this->send($this->patch(self::RESTRICTED_DISCUSSION_META_ID, self::SEO_MANAGER_ID));

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame('Staff discussion', SeoMeta::find(self::RESTRICTED_DISCUSSION_META_ID)->title);
    }

    #[Test]
    public function meta_of_a_tag_the_user_cannot_see_is_not_found(): void
    {
        $byType = $this->send($this->get('/api/seo_meta/tags-'.self::RESTRICTED_TAG_ID, self::SEO_MANAGER_ID));
        $byId = $this->send($this->get('/api/seo_meta/'.self::RESTRICTED_TAG_META_ID, self::SEO_MANAGER_ID));

        $this->assertSame(404, $byType->getStatusCode());
        $this->assertSame(404, $byId->getStatusCode());
    }

    #[Test]
    public function listing_leaves_out_meta_of_objects_the_user_cannot_see(): void
    {
        $response = $this->send($this->get('/api/seo_meta', self::SEO_MANAGER_ID));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertEqualsCanonicalizing(
            [(string) self::PUBLIC_DISCUSSION_META_ID, (string) self::PUBLIC_PAGE_META_ID],
            $this->ids($response)
        );
    }

    #[Test]
    public function meta_is_not_created_for_an_object_that_does_not_exist(): void
    {
        $response = $this->send($this->get('/api/seo_meta/discussions-999', self::SEO_MANAGER_ID));

        $this->assertSame(404, $response->getStatusCode());
        $this->assertNull(SeoMeta::where(['object_type' => 'discussions', 'object_id' => 999])->first());
    }

    #[Test]
    public function meta_of_an_unregistered_object_type_is_not_found(): void
    {
        $byType = $this->send($this->get('/api/seo_meta/gadgets-1', self::SEO_MANAGER_ID));
        $byId = $this->send($this->get('/api/seo_meta/'.self::UNREGISTERED_META_ID, self::SEO_MANAGER_ID));

        $this->assertSame(404, $byType->getStatusCode());
        $this->assertSame(404, $byId->getStatusCode());
        $this->assertNull(SeoMeta::where(['object_type' => 'gadgets'])->first());
    }

    #[Test]
    public function an_extension_can_register_an_object_type_backed_by_a_model(): void
    {
        $this->extend((new SEO())->objectType('widgets', Discussion::class));

        $visible = $this->send($this->get('/api/seo_meta/'.self::UNREGISTERED_META_ID, self::SEO_MANAGER_ID));
        $hidden = $this->send($this->get('/api/seo_meta/widgets-'.self::RESTRICTED_DISCUSSION_ID, self::SEO_MANAGER_ID));

        $this->assertSame(200, $visible->getStatusCode());
        $this->assertSame(404, $hidden->getStatusCode());
        $this->assertNull(SeoMeta::where(['object_type' => 'widgets', 'object_id' => self::RESTRICTED_DISCUSSION_ID])->first());
    }

    #[Test]
    public function an_extension_can_register_a_page_type_with_no_model(): void
    {
        $this->extend((new SEO())->objectType('blog_overview'));

        $page = $this->send($this->get('/api/seo_meta/blog_overview--1', self::SEO_MANAGER_ID));
        $byId = $this->send($this->get('/api/seo_meta/'.self::PAGE_TYPE_META_ID, self::SEO_MANAGER_ID));
        $update = $this->send($this->patch(self::PAGE_TYPE_META_ID, self::SEO_MANAGER_ID));
        $other = $this->send($this->get('/api/seo_meta/blog_overview-5', self::SEO_MANAGER_ID));

        $this->assertSame(200, $page->getStatusCode(), (string) $page->getBody());
        $this->assertSame(200, $byId->getStatusCode());
        $this->assertSame(200, $update->getStatusCode(), (string) $update->getBody());
        $this->assertSame('Changed', SeoMeta::find(self::PAGE_TYPE_META_ID)->title);
        $this->assertSame(404, $other->getStatusCode());
        $this->assertNull(SeoMeta::where(['object_type' => 'blog_overview', 'object_id' => 5])->first());
    }

    #[Test]
    public function meta_of_a_page_the_user_cannot_see_is_not_found(): void
    {
        $visible = $this->send($this->get('/api/seo_meta/pages-'.self::PUBLIC_PAGE_ID, self::SEO_MANAGER_ID));
        $hiddenByType = $this->send($this->get('/api/seo_meta/pages-'.self::HIDDEN_PAGE_ID, self::SEO_MANAGER_ID));
        $hiddenById = $this->send($this->get('/api/seo_meta/'.self::HIDDEN_PAGE_META_ID, self::SEO_MANAGER_ID));

        $this->assertSame(200, $visible->getStatusCode());
        $this->assertSame(404, $hiddenByType->getStatusCode());
        $this->assertSame(404, $hiddenById->getStatusCode());
    }

    #[Test]
    public function an_object_id_beyond_the_key_range_is_not_found(): void
    {
        $response = $this->send($this->get('/api/seo_meta/discussions-99999999999999999999', self::SEO_MANAGER_ID));

        $this->assertSame(404, $response->getStatusCode());
    }

    #[Test]
    public function a_guest_still_gets_the_meta_of_a_discussion_they_can_see(): void
    {
        $response = $this->send($this->request('GET', '/api/discussions/'.self::PUBLIC_DISCUSSION_ID));

        $this->assertSame(200, $response->getStatusCode());
        $body = json_decode((string) $response->getBody(), true);
        $this->assertSame((string) self::PUBLIC_DISCUSSION_META_ID, $body['data']['relationships']['seoMeta']['data']['id'] ?? null);
    }

    #[Test]
    public function admin_still_reaches_meta_of_restricted_objects(): void
    {
        $discussion = $this->send($this->get('/api/seo_meta/discussions-'.self::RESTRICTED_DISCUSSION_ID, 1));
        $tag = $this->send($this->get('/api/seo_meta/'.self::RESTRICTED_TAG_META_ID, 1));
        $list = $this->send($this->get('/api/seo_meta', 1));

        $this->assertSame(200, $discussion->getStatusCode());
        $this->assertSame(200, $tag->getStatusCode());
        $this->assertEqualsCanonicalizing(
            [
                (string) self::PUBLIC_DISCUSSION_META_ID, (string) self::RESTRICTED_DISCUSSION_META_ID, (string) self::RESTRICTED_TAG_META_ID,
                (string) self::PUBLIC_PAGE_META_ID, (string) self::HIDDEN_PAGE_META_ID,
            ],
            $this->ids($list)
        );
    }

    private function meta(int $id, string $type, int $objectId, string $title): array
    {
        return ['id' => $id, 'object_type' => $type, 'object_id' => $objectId, 'auto_update_data' => 0, 'title' => $title, 'created_at' => Carbon::now(), 'updated_at' => Carbon::now()];
    }

    private function get(string $path, int $userId)
    {
        return $this->request('GET', $path, ['authenticatedAs' => $userId]);
    }

    private function patch(int $metaId, int $userId)
    {
        return $this->request('PATCH', '/api/seo_meta/'.$metaId, [
            'authenticatedAs' => $userId,
            'json'            => ['data' => ['type' => 'seoMeta', 'id' => (string) $metaId, 'attributes' => ['autoUpdateData' => false, 'title' => 'Changed']]],
        ]);
    }

    /** @return list<string> */
    private function ids($response): array
    {
        return array_map(fn (array $item) => $item['id'], json_decode((string) $response->getBody(), true)['data']);
    }
}
