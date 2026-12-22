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
use Flarum\Post\Post;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class DiscussionSeoMetaQueryTest extends TestCase
{
    private const DISCUSSION_IDS = [1, 2, 3];
    private const DISCUSSION_WITHOUT_META_ID = 4;

    public function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags', 'fof-pages', 'fof-seo');

        $this->prepareDatabase([
            Discussion::class => array_map($this->discussion(...), [...self::DISCUSSION_IDS, self::DISCUSSION_WITHOUT_META_ID]),
            Post::class       => array_map($this->post(...), [...self::DISCUSSION_IDS, self::DISCUSSION_WITHOUT_META_ID]),
            'seo_meta'        => array_map($this->meta(...), self::DISCUSSION_IDS),
        ]);
    }

    /** @return array<string, array{string}> */
    public static function lists(): array
    {
        return [
            'discussions'                => ['/api/discussions'],
            'posts and their discussion' => ['/api/posts'],
        ];
    }

    #[Test]
    #[DataProvider('lists')]
    public function lists_do_not_query_seo_meta_they_do_not_include(string $path): void
    {
        [$body, $queries] = $this->fetch($path);

        $this->assertCount(4, $body['data']);
        $this->assertSame([], $queries);
    }

    /** @return array<string, array{string, string}> */
    public static function includes(): array
    {
        return [
            'on discussions'          => ['/api/discussions', 'seoMeta'],
            'on the posts discussion' => ['/api/posts', 'discussion.seoMeta'],
        ];
    }

    #[Test]
    #[DataProvider('includes')]
    public function included_seo_meta_is_loaded_with_one_query(string $path, string $include): void
    {
        [$body, $queries] = $this->fetch($path, ['include' => $include]);

        $this->assertEqualsCanonicalizing(['11', '12', '13'], $this->includedMeta($body));
        $this->assertCount(1, $queries);
    }

    #[Test]
    public function seo_meta_included_at_two_depths_is_loaded_with_one_query_for_each(): void
    {
        $this->extension('flarum-mentions');

        // Each listed post is mentioned from a discussion outside the list.
        $this->prepareDatabase([
            User::class           => [['id' => 5, 'username' => 'mentioner', 'email' => 'mentioner@machine.local', 'is_email_confirmed' => 1]],
            Discussion::class     => array_map($this->discussion(...), [21, 22, 23]),
            Post::class           => array_map(fn (int $id) => ['user_id' => 5] + $this->post($id), [21, 22, 23]),
            'seo_meta'            => array_map($this->meta(...), [21, 22, 23]),
            'post_mentions_post'  => array_map(fn (int $id) => ['post_id' => $id + 20, 'mentions_post_id' => $id], self::DISCUSSION_IDS),
        ]);

        [$body, $queries] = $this->fetch('/api/posts', [
            'filter'  => ['author' => 'admin'],
            'include' => 'discussion.seoMeta,mentionedBy.discussion.seoMeta',
        ]);

        $this->assertEqualsCanonicalizing(['11', '12', '13', '31', '32', '33'], $this->includedMeta($body));
        $this->assertCount(2, $queries);
    }

    #[Test]
    public function a_discussion_includes_its_seo_meta_without_checking_the_visibility_of_object_types(): void
    {
        [$body, $queries] = $this->fetch('/api/discussions/1');

        $this->assertSame('11', $body['data']['relationships']['seoMeta']['data']['id'] ?? null);
        $this->assertCount(1, $queries);
        $this->assertStringNotContainsString('exists', $queries[0]['query']);
    }

    private function discussion(int $id): array
    {
        return ['id' => $id, 'title' => "Discussion $id", 'user_id' => 1, 'created_at' => Carbon::now(), 'last_posted_at' => Carbon::now(), 'comment_count' => 1, 'first_post_id' => $id, 'last_post_id' => $id, 'last_post_number' => 1];
    }

    private function post(int $id): array
    {
        return ['id' => $id, 'discussion_id' => $id, 'number' => 1, 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>Body</p></t>', 'created_at' => Carbon::now()];
    }

    private function meta(int $discussionId): array
    {
        return ['id' => $discussionId + 10, 'object_type' => 'discussions', 'object_id' => $discussionId, 'title' => "Discussion $discussionId", 'created_at' => Carbon::now(), 'updated_at' => Carbon::now()];
    }

    /** @return list<string> */
    private function includedMeta(array $body): array
    {
        return array_column(array_filter($body['included'], fn (array $item) => $item['type'] === 'seoMeta'), 'id');
    }

    /**
     * @return array{array<string, mixed>, list<array{query: string, bindings: array<mixed>}>} The response body and its seo_meta queries
     */
    private function fetch(string $path, array $query = []): array
    {
        $this->app();
        $this->database()->enableQueryLog();
        $this->database()->flushQueryLog();

        $response = $this->send($this->request('GET', $path)->withQueryParams($query));
        $body = (string) $response->getBody();

        $this->assertSame(200, $response->getStatusCode(), $body);

        return [
            json_decode($body, true),
            array_values(array_filter($this->database()->getQueryLog(), fn (array $entry) => str_contains($entry['query'], 'seo_meta'))),
        ];
    }
}
