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
use Flarum\User\User;
use FoF\Seo\Tests\integration\ForumHtmlTestCase;
use Illuminate\Database\ConnectionInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * When "crawl all posts" is enabled, a discussion's replies are exposed as
 * schema.org `Comment` nodes on the `DiscussionForumPosting`, each carrying a
 * `LikeAction` upvote count. The count is sourced from flarum/likes or, when
 * present, fof/gamification's votes — restoring the per-reply approval signal
 * lost when the old QAPage-everywhere behaviour was removed (GH #130).
 */
class DiscussionCommentsTest extends ForumHtmlTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        $this->extension('fof-seo');

        $this->setting('forum_title', 'Example Forum');
        $this->setting('seo_post_crawler', '1');
    }

    private const UPLOAD_UUID = '00000000-0000-0000-0000-000000000000';

    /**
     * The stored TextFormatter XML fof/upload produces for an uploaded image,
     * which its image-preview formatter renders to an `<img src={thumbnail}>`.
     */
    private function imagePreviewMarkup(string $name): string
    {
        $url = "http://localhost/assets/files/{$name}.png";
        $thumbnailUrl = "http://localhost/assets/files/{$name}-thumb.webp";

        return '<p><UPL-IMAGE-PREVIEW alt="'.$name.'.png" thumbnail_url="'.$thumbnailUrl.'" url="'.$url.'" uuid="'.self::UPLOAD_UUID.'">'
            .'[upl-image-preview uuid='.self::UPLOAD_UUID.' url='.$url.' alt='.$name.'.png thumbnail_url='.$thumbnailUrl.']'
            .'</UPL-IMAGE-PREVIEW></p>';
    }

    /**
     * The upload itself: fof/upload renders no image for a uuid without a file.
     *
     * @return array<string, mixed>
     */
    private function uploadedImage(string $name): array
    {
        return [
            'id'  => 1, 'actor_id' => 2, 'uuid' => self::UPLOAD_UUID, 'base_name' => "{$name}.png", 'path' => "{$name}.png", 'thumbnail_path' => "{$name}-thumb.webp",
            'url' => "http://localhost/assets/files/{$name}.png", 'type' => 'image/png', 'size' => 1, 'upload_method' => 'local', 'created_at' => Carbon::now(),
        ];
    }

    private function seedThread(): void
    {
        $this->prepareDatabase([
            User::class => [
                ['id' => 2, 'username' => 'alice', 'email' => 'a@example.com', 'password' => '$2y$10$LO59tiT7uggl6Oe23o/O6.utnF6ipngYjvMvaxo1TciKqBttDNKim', 'is_email_confirmed' => 1],
                ['id' => 3, 'username' => 'bob', 'email' => 'b@example.com', 'password' => '$2y$10$LO59tiT7uggl6Oe23o/O6.utnF6ipngYjvMvaxo1TciKqBttDNKim', 'is_email_confirmed' => 1],
            ],
            Discussion::class => [
                ['id' => 1, 'title' => 'How do I bake bread', 'slug' => 'bake-bread', 'user_id' => 2, 'first_post_id' => 1, 'comment_count' => 3, 'created_at' => Carbon::now()],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>The question.</p></t>', 'created_at' => Carbon::now()],
                ['id' => 2, 'discussion_id' => 1, 'number' => 2, 'user_id' => 3, 'type' => 'comment', 'content' => '<t><p>The popular reply.</p></t>', 'created_at' => Carbon::now()],
                ['id' => 3, 'discussion_id' => 1, 'number' => 3, 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>Another reply.</p></t>', 'created_at' => Carbon::now()],
            ],
        ]);
    }

    #[Test]
    public function replies_are_not_exposed_when_post_crawler_is_disabled(): void
    {
        $this->setting('seo_post_crawler', '0');
        $this->seedThread();

        $entry = $this->findSchemaEntry($this->fetchForumHtml('/d/1-bake-bread'), 'DiscussionForumPosting');

        $this->assertNotNull($entry);
        $this->assertArrayNotHasKey('comment', $entry);
    }

    #[Test]
    public function replies_are_emitted_as_comment_nodes_when_crawler_enabled(): void
    {
        $this->extension('flarum-likes');
        $this->seedThread();

        $entry = $this->findSchemaEntry($this->fetchForumHtml('/d/1-bake-bread'), 'DiscussionForumPosting');

        $comments = $entry['comment'] ?? null;
        $this->assertIsArray($comments);
        $this->assertCount(2, $comments, 'Expected both replies as Comment nodes (the first post is the posting itself).');

        $first = $comments[0];
        $this->assertSame('Comment', $first['@type'] ?? null);
        $this->assertSame('Person', $first['author']['@type'] ?? null);
        $this->assertSame('bob', $first['author']['name'] ?? null);
        $this->assertStringContainsString('The popular reply.', $first['text'] ?? '');
        $this->assertStringContainsString('/d/1-bake-bread', $first['url'] ?? '');
        // Google requires `datePublished` on Comment nodes (ISO 8601).
        $this->assertNotEmpty($first['datePublished'] ?? null);
        $this->assertSame(Carbon::parse($first['datePublished'])->toIso8601String(), $first['datePublished']);
    }

    /**
     * Google: a Comment's `dateModified` is "the date and time the comment was
     * last edited", so an edited reply carries its own edit time.
     */
    #[Test]
    public function edited_reply_has_date_modified(): void
    {
        $this->seedThread();
        $this->database()->table('posts')->where('id', 2)->update([
            'created_at'     => Carbon::parse('2025-01-01 10:00:00'),
            'edited_at'      => Carbon::parse('2025-01-02 11:30:00'),
            'edited_user_id' => 3,
        ]);

        $entry = $this->findSchemaEntry($this->fetchForumHtml('/d/1-bake-bread'), 'DiscussionForumPosting');
        $reply = $entry['comment'][0] ?? [];

        $this->assertSame('2025-01-01T10:00:00+00:00', $reply['datePublished'] ?? null);
        $this->assertSame('2025-01-02T11:30:00+00:00', $reply['dateModified'] ?? null);
        $this->assertArrayNotHasKey('dateCreated', $reply);
    }

    /**
     * A reply never edited has no `dateModified`; `dateCreated` (not in
     * Google's forum guide) gives way to the required `datePublished`.
     */
    #[Test]
    public function unedited_reply_has_neither_date_modified_nor_date_created(): void
    {
        $this->seedThread();

        $entry = $this->findSchemaEntry($this->fetchForumHtml('/d/1-bake-bread'), 'DiscussionForumPosting');

        $this->assertCount(2, $entry['comment'] ?? []);

        foreach ($entry['comment'] as $reply) {
            $this->assertNotEmpty($reply['datePublished'] ?? null);
            $this->assertArrayNotHasKey('dateModified', $reply);
            $this->assertArrayNotHasKey('dateCreated', $reply);
        }
    }

    /**
     * A reply that has been deleted is hidden from readers, so its content must
     * not reach the page through the structured data either.
     */
    #[Test]
    public function deleted_replies_are_not_emitted(): void
    {
        $this->seedThread();
        $this->database()->table('posts')->where('id', 3)->update(['hidden_at' => Carbon::now(), 'hidden_user_id' => 2]);

        $html = $this->fetchForumHtml('/d/1-bake-bread');

        $comments = $this->findSchemaEntry($html, 'DiscussionForumPosting')['comment'] ?? [];
        $this->assertSame(['The popular reply.'], array_column($comments, 'text'));
        $this->assertStringNotContainsString('Another reply.', $html);
    }

    /**
     * The number of emitted Comment nodes is capped by the
     * `seo_post_crawler_limit` setting, keeping the lowest-numbered replies
     * (the order they appear on the page). Rendering every reply is the
     * dominant page-load cost, so the cap bounds it.
     */
    /**
     * `author` is REQUIRED on a schema.org Comment. A reply by a deleted user
     * must still emit a "[deleted]" Person (with a name, no url) rather than
     * omitting `author` — omission is a critical error.
     */
    #[Test]
    public function comment_by_deleted_user_still_has_a_named_author(): void
    {
        $this->prepareDatabase([
            User::class => [
                ['id' => 2, 'username' => 'alice', 'email' => 'a@example.com', 'password' => '$2y$10$LO59tiT7uggl6Oe23o/O6.utnF6ipngYjvMvaxo1TciKqBttDNKim', 'is_email_confirmed' => 1],
            ],
            Discussion::class => [
                ['id' => 1, 'title' => 'How do I bake bread', 'slug' => 'bake-bread', 'user_id' => 2, 'first_post_id' => 1, 'comment_count' => 2, 'created_at' => Carbon::now()],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>The question.</p></t>', 'created_at' => Carbon::now()],
                // Reply by a user that no longer exists (user_id 99 has no row).
                ['id' => 2, 'discussion_id' => 1, 'number' => 2, 'user_id' => 99, 'type' => 'comment', 'content' => '<t><p>Orphaned reply.</p></t>', 'created_at' => Carbon::now()],
            ],
        ]);

        $entry = $this->findSchemaEntry($this->fetchForumHtml('/d/1-bake-bread'), 'DiscussionForumPosting');

        $comment = $entry['comment'][0] ?? null;
        $this->assertIsArray($comment);
        $this->assertSame('Comment', $comment['@type'] ?? null);
        // author present: a Person with a name, no url.
        $this->assertSame('Person', $comment['author']['@type'] ?? null);
        $this->assertNotEmpty($comment['author']['name'] ?? null);
        $this->assertArrayNotHasKey('url', $comment['author']);
    }

    #[Test]
    public function comment_count_is_capped_by_the_limit_setting(): void
    {
        // The seeded thread has two replies; a limit of 1 should emit only the
        // first (lowest-numbered) reply, in the order it appears on the page.
        $this->setting('seo_post_crawler_limit', '1');
        $this->seedThread();

        $entry = $this->findSchemaEntry($this->fetchForumHtml('/d/1-bake-bread'), 'DiscussionForumPosting');

        $comments = $entry['comment'] ?? null;
        $this->assertIsArray($comments);
        $this->assertCount(1, $comments);
        $this->assertStringContainsString('The popular reply.', $comments[0]['text'] ?? '');
    }

    /**
     * Comment `text` must be plain text rendered from the stored markup — not
     * the raw TextFormatter representation. A reply containing bold, a link and
     * an HTML entity should come through with the formatting stripped, the link
     * reduced to its visible label, and the entity decoded.
     */
    #[Test]
    public function comment_text_is_rendered_to_plain_text(): void
    {
        $this->prepareDatabase([
            User::class => [
                ['id' => 2, 'username' => 'alice', 'email' => 'a@example.com', 'password' => '$2y$10$LO59tiT7uggl6Oe23o/O6.utnF6ipngYjvMvaxo1TciKqBttDNKim', 'is_email_confirmed' => 1],
                ['id' => 3, 'username' => 'bob', 'email' => 'b@example.com', 'password' => '$2y$10$LO59tiT7uggl6Oe23o/O6.utnF6ipngYjvMvaxo1TciKqBttDNKim', 'is_email_confirmed' => 1],
            ],
            Discussion::class => [
                ['id' => 1, 'title' => 'How do I bake bread', 'slug' => 'bake-bread', 'user_id' => 2, 'first_post_id' => 1, 'comment_count' => 2, 'created_at' => Carbon::now()],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>The question.</p></t>', 'created_at' => Carbon::now()],
                ['id' => 2, 'discussion_id' => 1, 'number' => 2, 'user_id' => 3, 'type' => 'comment', 'content' => '<r><p><STRONG>Bold</STRONG> and Tom &amp; Jerry visit <URL url="https://example.com">example.com</URL></p></r>', 'created_at' => Carbon::now()],
            ],
        ]);

        $entry = $this->findSchemaEntry($this->fetchForumHtml('/d/1-bake-bread'), 'DiscussionForumPosting');

        $text = $entry['comment'][0]['text'] ?? '';

        // Plain text: markup stripped, link as its label, entity decoded.
        $this->assertSame('Bold and Tom & Jerry visit example.com', $text);
        // No raw TextFormatter markup or undecoded entities leaked through.
        $this->assertStringNotContainsString('STRONG', $text);
        $this->assertStringNotContainsString('URL', $text);
        $this->assertStringNotContainsString('https://example.com', $text);
        $this->assertStringNotContainsString('&amp;', $text);
    }

    /**
     * Google's forum guidance requires a `comment` to specify at least one of
     * `text`, `image` or `video`. A reply that is only an image has no plain
     * text, so instead of emitting an empty `text` (which trips Search
     * Console's "Either 'text', 'image' or 'video' should be specified") we
     * emit the rendered image URL as `image` and omit `text`.
     *
     * Rendered end-to-end through fof/upload's image-preview formatter, which
     * (like every image source) produces a standard `<img src>` we extract —
     * exercising the real render → extract → schema path.
     */
    #[Test]
    public function image_only_comment_emits_image_and_no_empty_text(): void
    {
        $this->extension('fof-upload');

        $this->prepareDatabase([
            User::class => [
                ['id' => 2, 'username' => 'alice', 'email' => 'a@example.com', 'password' => '$2y$10$LO59tiT7uggl6Oe23o/O6.utnF6ipngYjvMvaxo1TciKqBttDNKim', 'is_email_confirmed' => 1],
            ],
            Discussion::class => [
                ['id' => 1, 'title' => 'How do I bake bread', 'slug' => 'bake-bread', 'user_id' => 2, 'first_post_id' => 1, 'comment_count' => 2, 'created_at' => Carbon::now()],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>The question.</p></t>', 'created_at' => Carbon::now()],
                // Reply that is only an uploaded image, no caption.
                ['id' => 2, 'discussion_id' => 1, 'number' => 2, 'user_id' => 2, 'type' => 'comment', 'content' => '<r>'.$this->imagePreviewMarkup('bread').'</r>', 'created_at' => Carbon::now()],
            ],
            'fof_upload_files' => [$this->uploadedImage('bread')],
        ]);

        $comment = $this->findSchemaEntry($this->fetchForumHtml('/d/1-bake-bread'), 'DiscussionForumPosting')['comment'][0] ?? null;

        $this->assertIsArray($comment);
        $this->assertSame('Comment', $comment['@type'] ?? null);
        // No empty `text` field.
        $this->assertArrayNotHasKey('text', $comment);
        // The rendered image (the thumbnail src fof/upload emits) is present.
        $this->assertSame('http://localhost/assets/files/bread-thumb.webp', $comment['image'] ?? null);
    }

    /**
     * A reply that contains both text and an image keeps its `text` and also
     * exposes the `image`.
     */
    #[Test]
    public function comment_with_text_and_image_emits_both(): void
    {
        $this->extension('fof-upload');

        $this->prepareDatabase([
            User::class => [
                ['id' => 2, 'username' => 'alice', 'email' => 'a@example.com', 'password' => '$2y$10$LO59tiT7uggl6Oe23o/O6.utnF6ipngYjvMvaxo1TciKqBttDNKim', 'is_email_confirmed' => 1],
            ],
            Discussion::class => [
                ['id' => 1, 'title' => 'How do I bake bread', 'slug' => 'bake-bread', 'user_id' => 2, 'first_post_id' => 1, 'comment_count' => 2, 'created_at' => Carbon::now()],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>The question.</p></t>', 'created_at' => Carbon::now()],
                ['id' => 2, 'discussion_id' => 1, 'number' => 2, 'user_id' => 2, 'type' => 'comment', 'content' => '<r><p>Here is my loaf</p>'.$this->imagePreviewMarkup('loaf').'</r>', 'created_at' => Carbon::now()],
            ],
            'fof_upload_files' => [$this->uploadedImage('loaf')],
        ]);

        $comment = $this->findSchemaEntry($this->fetchForumHtml('/d/1-bake-bread'), 'DiscussionForumPosting')['comment'][0] ?? null;

        $this->assertIsArray($comment);
        $this->assertStringContainsString('Here is my loaf', $comment['text'] ?? '');
        $this->assertSame('http://localhost/assets/files/loaf-thumb.webp', $comment['image'] ?? null);
    }

    /**
     * Image extraction is not fof/upload-specific: a plain markdown image
     * (rendered by flarum/markdown to a standard `<img>`) is picked up the same
     * way. Locks in that the source is the rendered HTML, not any one plugin.
     */
    #[Test]
    public function markdown_image_only_comment_emits_image(): void
    {
        $this->extension('flarum-markdown');

        $this->prepareDatabase([
            User::class => [
                ['id' => 2, 'username' => 'alice', 'email' => 'a@example.com', 'password' => '$2y$10$LO59tiT7uggl6Oe23o/O6.utnF6ipngYjvMvaxo1TciKqBttDNKim', 'is_email_confirmed' => 1],
            ],
            Discussion::class => [
                ['id' => 1, 'title' => 'How do I bake bread', 'slug' => 'bake-bread', 'user_id' => 2, 'first_post_id' => 1, 'comment_count' => 2, 'created_at' => Carbon::now()],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>The question.</p></t>', 'created_at' => Carbon::now()],
                // Stored markdown-image XML, as flarum/markdown parses `![](url)`.
                ['id' => 2, 'discussion_id' => 1, 'number' => 2, 'user_id' => 2, 'type' => 'comment', 'content' => '<r><p><IMG alt="" src="https://example.com/md.png"><s>![</s><e>](https://example.com/md.png)</e></IMG></p></r>', 'created_at' => Carbon::now()],
            ],
        ]);

        $comment = $this->findSchemaEntry($this->fetchForumHtml('/d/1-bake-bread'), 'DiscussionForumPosting')['comment'][0] ?? null;

        $this->assertIsArray($comment);
        $this->assertArrayNotHasKey('text', $comment);
        $this->assertSame('https://example.com/md.png', $comment['image'] ?? null);
    }

    /**
     * A reply with neither plain text nor any image cannot form a valid
     * `comment` node, so it is omitted entirely rather than emitted with an
     * empty `text`.
     */
    #[Test]
    public function comment_with_neither_text_nor_image_is_omitted(): void
    {
        $this->prepareDatabase([
            User::class => [
                ['id' => 2, 'username' => 'alice', 'email' => 'a@example.com', 'password' => '$2y$10$LO59tiT7uggl6Oe23o/O6.utnF6ipngYjvMvaxo1TciKqBttDNKim', 'is_email_confirmed' => 1],
            ],
            Discussion::class => [
                ['id' => 1, 'title' => 'How do I bake bread', 'slug' => 'bake-bread', 'user_id' => 2, 'first_post_id' => 1, 'comment_count' => 3, 'created_at' => Carbon::now()],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>The question.</p></t>', 'created_at' => Carbon::now()],
                // Reply that renders to nothing (whitespace only).
                ['id' => 2, 'discussion_id' => 1, 'number' => 2, 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p> </p></t>', 'created_at' => Carbon::now()],
                // A normal reply, so the comment[] block is still emitted.
                ['id' => 3, 'discussion_id' => 1, 'number' => 3, 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>A real reply.</p></t>', 'created_at' => Carbon::now()],
            ],
        ]);

        $comments = $this->findSchemaEntry($this->fetchForumHtml('/d/1-bake-bread'), 'DiscussionForumPosting')['comment'] ?? [];

        // The empty reply (post 2) is dropped; only the real reply remains.
        $this->assertCount(1, $comments);
        $this->assertStringContainsString('A real reply.', $comments[0]['text'] ?? '');
    }

    #[Test]
    public function comment_like_count_is_exposed_from_flarum_likes(): void
    {
        $this->extension('flarum-likes');
        $this->seedThread();

        // Two users like the first reply (post 2).
        $this->database()->table('post_likes')->insert([
            ['post_id' => 2, 'user_id' => 2],
            ['post_id' => 2, 'user_id' => 3],
        ]);

        $entry = $this->findSchemaEntry($this->fetchForumHtml('/d/1-bake-bread'), 'DiscussionForumPosting');

        $stat = $entry['comment'][0]['interactionStatistic'] ?? null;
        $this->assertSame('InteractionCounter', $stat['@type'] ?? null);
        $this->assertSame('https://schema.org/LikeAction', $stat['interactionType'] ?? null);
        $this->assertSame(2, $stat['userInteractionCount'] ?? null);
    }

    /**
     * With only fof/gamification enabled, the count comes from its votes and
     * only positive votes count (downvotes are excluded).
     */
    #[Test]
    public function comment_upvote_count_is_exposed_from_gamification_votes(): void
    {
        $this->extension('fof-gamification');
        $this->seedThread();

        // Post 2: two upvotes (+1) and one downvote (-1) => upvoteCount 2.
        $this->database()->table('post_votes')->insert([
            ['post_id' => 2, 'user_id' => 1, 'value' => 1],
            ['post_id' => 2, 'user_id' => 3, 'value' => 1],
            ['post_id' => 2, 'user_id' => 2, 'value' => -1],
        ]);

        $entry = $this->findSchemaEntry($this->fetchForumHtml('/d/1-bake-bread'), 'DiscussionForumPosting');

        $stat = $entry['comment'][0]['interactionStatistic'] ?? null;
        $this->assertSame('https://schema.org/LikeAction', $stat['interactionType'] ?? null);
        $this->assertSame(2, $stat['userInteractionCount'] ?? null, 'Only positive gamification votes should count.');
    }

    /**
     * When BOTH flarum/likes and fof/gamification are enabled, the counts are
     * combined (they are independent signals stored in separate tables).
     */
    #[Test]
    public function comment_count_combines_likes_and_gamification_when_both_enabled(): void
    {
        $this->extension('flarum-likes');
        $this->extension('fof-gamification');
        $this->seedThread();

        // Post 2: one like + two upvotes (one downvote ignored) => 1 + 2 = 3.
        $this->database()->table('post_likes')->insert([
            ['post_id' => 2, 'user_id' => 1],
        ]);
        $this->database()->table('post_votes')->insert([
            ['post_id' => 2, 'user_id' => 2, 'value' => 1],
            ['post_id' => 2, 'user_id' => 3, 'value' => 1],
            ['post_id' => 2, 'user_id' => 1, 'value' => -1],
        ]);

        $entry = $this->findSchemaEntry($this->fetchForumHtml('/d/1-bake-bread'), 'DiscussionForumPosting');

        $stat = $entry['comment'][0]['interactionStatistic'] ?? null;
        $this->assertSame(3, $stat['userInteractionCount'] ?? null, 'Likes and gamification upvotes should be summed.');
    }

    /**
     * Rendering a reply runs flarum/mentions' formatter, which looks up what
     * each mention refers to unless the reply has its mentions loaded. Loading
     * them with the replies keeps that from costing queries per reply. With
     * tags enabled, replies can mention tags too.
     */
    #[Test]
    #[DataProvider('withAndWithoutTags')]
    public function rendering_replies_does_not_look_up_their_mentions_one_by_one(bool $tags): void
    {
        $this->extension(...($tags ? ['flarum-tags', 'flarum-mentions'] : ['flarum-mentions']));

        $posts = [
            ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>The question.</p></t>', 'created_at' => Carbon::now()],
        ];
        $postMentions = [];
        $userMentions = [];
        $tagMentions = [];

        // Each reply mentions a post in another discussion, and its author.
        for ($i = 2; $i <= 7; $i++) {
            $mentioned = 100 + $i;

            $posts[] = ['id' => $mentioned, 'discussion_id' => 2, 'number' => $i, 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>Elsewhere.</p></t>', 'created_at' => Carbon::now()];
            $posts[] = [
                'id'      => $i, 'discussion_id' => 1, 'number' => $i, 'user_id' => 3, 'type' => 'comment', 'created_at' => Carbon::now(),
                'content' => '<r><p><POSTMENTION displayname="alice" id="'.$mentioned.'" number="'.$i.'" discussionid="2">@"alice"#p'.$mentioned.'</POSTMENTION> '
                    .'<USERMENTION displayname="alice" id="2">@"alice"#2</USERMENTION> '
                    .($tags ? '<TAGMENTION id="1" slug="bread" tagname="Bread">#bread</TAGMENTION> ' : '')
                    .'Reply '.$i.'.</p></r>',
            ];
            $postMentions[] = ['post_id' => $i, 'mentions_post_id' => $mentioned];
            $userMentions[] = ['post_id' => $i, 'mentions_user_id' => 2];

            if ($tags) {
                $tagMentions[] = ['post_id' => $i, 'mentions_tag_id' => 1];
            }
        }

        $this->prepareDatabase([
            User::class => [
                ['id' => 2, 'username' => 'alice', 'email' => 'a@example.com', 'password' => '$2y$10$LO59tiT7uggl6Oe23o/O6.utnF6ipngYjvMvaxo1TciKqBttDNKim', 'is_email_confirmed' => 1],
                ['id' => 3, 'username' => 'bob', 'email' => 'b@example.com', 'password' => '$2y$10$LO59tiT7uggl6Oe23o/O6.utnF6ipngYjvMvaxo1TciKqBttDNKim', 'is_email_confirmed' => 1],
            ],
            Discussion::class => [
                ['id' => 1, 'title' => 'How do I bake bread', 'slug' => 'bake-bread', 'user_id' => 2, 'first_post_id' => 1, 'comment_count' => 7, 'created_at' => Carbon::now()],
                ['id' => 2, 'title' => 'Sourdough starters', 'slug' => 'sourdough', 'user_id' => 2, 'first_post_id' => 102, 'comment_count' => 6, 'created_at' => Carbon::now()],
            ],
            Post::class          => $posts,
            'post_mentions_post' => $postMentions,
            'post_mentions_user' => $userMentions,
        ] + ($tags ? [
            Tag::class          => [['id' => 1, 'name' => 'Bread', 'slug' => 'bread', 'position' => 0]],
            'post_mentions_tag' => $tagMentions,
        ] : []));

        $html = null;
        $queries = $this->queriesDuring(function () use (&$html) {
            $html = $this->fetchForumHtml('/d/1-bake-bread');
        });

        // Six replies: anything run once per reply is per-reply work. How
        // flarum/mentions looks a mention up differs between its versions, so
        // count every repeated query rather than one particular shape.
        $this->assertSame([], $this->repeatedQueries($queries, 6), 'Queries were run once per reply.');

        $comments = $this->findSchemaEntry($html, 'DiscussionForumPosting')['comment'] ?? null;
        $this->assertIsArray($comments);
        $this->assertCount(6, $comments);
        $this->assertStringContainsString('alice', $comments[0]['text'] ?? '');
        $this->assertStringContainsString('Reply 2.', $comments[0]['text'] ?? '');

        if ($tags) {
            $this->assertStringContainsString('Bread', $comments[0]['text'] ?? '');
        }
    }

    public static function withAndWithoutTags(): array
    {
        return ['without tags' => [false], 'with tags' => [true]];
    }

    /**
     * @return string[] the SQL run while the callback executed
     */
    private function queriesDuring(callable $callback): array
    {
        $queries = [];
        $listening = true;

        $this->app()->getContainer()->make(ConnectionInterface::class)
            ->listen(function ($query) use (&$queries, &$listening) {
                if ($listening) {
                    $queries[] = $query->sql;
                }
            });

        $callback();
        $listening = false;

        return $queries;
    }

    /**
     * @param string[] $queries
     *
     * @return array<string, int> the queries run at least $times times, with their counts
     */
    private function repeatedQueries(array $queries, int $times): array
    {
        // Lists of bound values vary in length between otherwise identical queries.
        $shapes = array_map(fn (string $sql) => preg_replace('/\bin \([?, ]+\)/i', 'in (?)', $sql), $queries);

        return array_filter(array_count_values($shapes), fn (int $count) => $count >= $times);
    }
}
