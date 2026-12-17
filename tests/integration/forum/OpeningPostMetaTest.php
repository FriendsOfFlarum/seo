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

use Carbon\Carbon;
use Flarum\Discussion\Discussion;
use Flarum\Post\Post;
use Flarum\Tags\Tag;
use FoF\Seo\SeoMeta\SeoMeta;
use FoF\Seo\Tests\integration\ForumHtmlTestCase;
use Illuminate\Database\Schema\Builder;
use PHPUnit\Framework\Attributes\Test;

/**
 * A discussion's stored meta is taken from its opening post, so it follows
 * that post being hidden, restored or deleted.
 */
class OpeningPostMetaTest extends ForumHtmlTestCase
{
    private const IMAGE = 'https://example.com/opening.png';

    public function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-markdown', 'fof-seo');

        $now = Carbon::parse('2025-01-01 00:00:00');

        $this->prepareDatabase([
            Discussion::class => [
                ['id' => 1, 'title' => 'Topic', 'slug' => 'topic', 'user_id' => 1, 'first_post_id' => 1, 'last_post_id' => 2, 'comment_count' => 2, 'created_at' => $now, 'last_posted_at' => $now],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 1, 'type' => 'comment', 'content' => '<r><p>The opening words. <IMG alt="" src="'.self::IMAGE.'"><s>![</s><e>]('.self::IMAGE.')</e></IMG></p></r>', 'created_at' => $now],
                ['id' => 2, 'discussion_id' => 1, 'number' => 2, 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>A reply.</p></t>', 'created_at' => $now],
            ],
        ]);
    }

    #[Test]
    public function meta_follows_the_opening_post_being_hidden_and_restored(): void
    {
        $this->assertDescribed();

        $this->patchPost(1, ['isHidden' => true]);
        $this->assertNotDescribed();

        $this->patchPost(1, ['isHidden' => false]);
        $this->assertDescribed();
    }

    /**
     * Saving the SEO dialog stores an automatic image without a source.
     */
    #[Test]
    public function an_automatic_image_without_a_source_is_cleared(): void
    {
        $this->assertDescribed();
        $this->database()->table('seo_meta')->update(['open_graph_image_source' => null]);

        $this->patchPost(1, ['isHidden' => true]);

        $this->assertNotDescribed();
    }

    #[Test]
    public function a_question_whose_post_is_hidden_is_marked_up_without_its_body(): void
    {
        $this->extension('flarum-tags', 'fof-best-answer');
        $this->prepareDatabase([
            Tag::class       => [['id' => 1, 'name' => 'Help', 'slug' => 'help', 'position' => 0, 'is_qna' => true]],
            'discussion_tag' => [['discussion_id' => 1, 'tag_id' => 1]],
        ]);
        $this->database()->table('discussions')->update(['best_answer_post_id' => 2]);
        $this->database()->table('posts')->where('id', 1)->update(['hidden_at' => Carbon::now()]);

        $page = $this->findSchemaEntry($this->fetchForumHtml('/d/1-topic'), 'QAPage');

        $this->assertSame('A reply.', $page['mainEntity']['acceptedAnswer']['text'] ?? null);
        $this->assertArrayNotHasKey('text', $page['mainEntity']);
        $this->assertArrayNotHasKey('image', $page['mainEntity']);
        $this->assertArrayNotHasKey('image', $page);
    }

    #[Test]
    public function a_new_reply_does_not_describe_a_hidden_opening_post(): void
    {
        $this->assertDescribed();
        $this->patchPost(1, ['isHidden' => true]);

        $response = $this->send($this->request('POST', '/api/posts', [
            'authenticatedAs' => 1,
            'json'            => ['data' => ['type' => 'posts', 'attributes' => ['content' => 'Another reply.'], 'relationships' => ['discussion' => ['data' => ['type' => 'discussions', 'id' => '1']]]]],
        ]));
        $this->assertSame(201, $response->getStatusCode(), (string) $response->getBody());

        $this->assertNotDescribed();
    }

    #[Test]
    public function meta_created_after_the_opening_post_was_hidden_does_not_describe_it(): void
    {
        $this->database()->table('posts')->where('id', 1)->update(['hidden_at' => Carbon::now()]);

        $this->assertNotDescribed();
    }

    #[Test]
    public function meta_is_cleared_when_the_opening_post_is_deleted(): void
    {
        $this->assertDescribed();
        $this->patchPost(1, ['isHidden' => true]);
        $this->patchPost(1, ['isHidden' => false]);

        $response = $this->send($this->request('DELETE', '/api/posts/1', ['authenticatedAs' => 1]));
        $this->assertSame(204, $response->getStatusCode(), (string) $response->getBody());

        $this->assertNotDescribed();
    }

    #[Test]
    public function hiding_a_reply_keeps_the_description(): void
    {
        $this->assertDescribed();
        $this->patchPost(2, ['isHidden' => true]);
        $this->assertDescribed();
    }

    #[Test]
    public function hand_written_meta_survives_hiding_the_opening_post(): void
    {
        $this->prepareDatabase(['seo_meta' => [
            ['object_type' => 'discussions', 'object_id' => 1, 'auto_update_data' => false, 'title' => 'Topic', 'description' => 'Written by hand.', 'created_at' => Carbon::now(), 'updated_at' => Carbon::now()],
        ]]);

        $this->patchPost(1, ['isHidden' => true]);

        $this->assertSame('Written by hand.', $this->findMetaByName($this->fetchForumHtml('/d/1-topic'), 'description'));
    }

    #[Test]
    public function the_migration_clears_meta_stored_before(): void
    {
        $row = ['auto_update_data' => true, 'description' => 'Stored words.', 'open_graph_image' => self::IMAGE, 'open_graph_image_source' => 'auto', 'title' => 'T', 'created_at' => Carbon::now(), 'updated_at' => Carbon::now()];
        $this->prepareDatabase([
            Discussion::class => [
                ['id' => 2, 'title' => 'Shown', 'slug' => 'shown', 'user_id' => 1, 'first_post_id' => 3, 'comment_count' => 1, 'created_at' => Carbon::now(), 'last_posted_at' => Carbon::now()],
                ['id' => 3, 'title' => 'By hand', 'slug' => 'by-hand', 'user_id' => 1, 'first_post_id' => 4, 'comment_count' => 1, 'created_at' => Carbon::now(), 'last_posted_at' => Carbon::now()],
                ['id' => 4, 'title' => 'Uploaded image', 'slug' => 'uploaded', 'user_id' => 1, 'first_post_id' => 5, 'comment_count' => 1, 'created_at' => Carbon::now(), 'last_posted_at' => Carbon::now()],
                ['id' => 5, 'title' => 'Deleted opener', 'slug' => 'deleted', 'user_id' => 1, 'first_post_id' => null, 'comment_count' => 1, 'created_at' => Carbon::now(), 'last_posted_at' => Carbon::now()],
            ],
            Post::class => array_map(fn (int $id) => ['id' => $id, 'discussion_id' => $id - 1, 'number' => 1, 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>Words.</p></t>', 'created_at' => Carbon::now(), 'hidden_at' => $id === 3 ? null : Carbon::now()], [3, 4, 5]),
            'seo_meta'  => [
                ['object_type' => 'discussions', 'object_id' => 1] + $row,
                ['object_type' => 'discussions', 'object_id' => 2] + $row,
                ['object_type' => 'discussions', 'object_id' => 3, 'auto_update_data' => false] + $row,
                ['object_type' => 'discussions', 'object_id' => 4, 'open_graph_image_source' => 'upload'] + $row,
                ['object_type' => 'discussions', 'object_id' => 5, 'open_graph_image_source' => null] + $row,
                ['object_type' => 'tags', 'object_id' => 1] + $row,
            ],
        ]);
        $this->database()->table('posts')->where('id', 1)->update(['hidden_at' => Carbon::now()]);

        $migration = require __DIR__.'/../../../migrations/2026_12_16_000000_clear_meta_of_hidden_opening_posts.php';
        $migration['up']($this->app()->getContainer()->make(Builder::class));

        $stored = SeoMeta::query()->orderBy('id')->get()->mapWithKeys(fn (SeoMeta $meta) => [
            $meta->object_type.$meta->object_id => [$meta->description !== null, $meta->open_graph_image !== null],
        ])->all();

        $this->assertSame([
            'discussions1' => [false, false],
            'discussions2' => [true, true],
            'discussions3' => [true, true],
            'discussions4' => [false, true],
            'discussions5' => [false, false],
            'tags1'        => [true, true],
        ], $stored);
    }

    private function patchPost(int $id, array $attributes): void
    {
        $response = $this->send($this->request('PATCH', "/api/posts/$id", [
            'authenticatedAs' => 1,
            'json'            => ['data' => ['type' => 'posts', 'id' => (string) $id, 'attributes' => $attributes]],
        ]));

        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
    }

    private function assertDescribed(): void
    {
        $html = $this->fetchForumHtml('/d/1-topic');

        $this->assertSame('The opening words.', trim((string) $this->findMetaByName($html, 'description')));
        $this->assertSame(self::IMAGE, $this->findMetaByProperty($html, 'og:image'));
    }

    private function assertNotDescribed(): void
    {
        preg_match_all('~<meta\b[^>]*>|<script type="application/ld\+json"[^>]*>.*?</script>~s', $this->fetchForumHtml('/d/1-topic'), $matches);
        $tags = str_replace('\/', '/', implode("\n", $matches[0]));

        $this->assertStringContainsString('DiscussionForumPosting', $tags);

        $this->assertStringNotContainsString('The opening words', $tags);
        $this->assertStringNotContainsString(self::IMAGE, $tags);
    }
}
