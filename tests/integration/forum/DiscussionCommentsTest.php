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
use Flarum\Extend;
use Flarum\Formatter\Formatter;
use Flarum\Frontend\Document;
use Flarum\Group\Group;
use Flarum\Post\Post;
use Flarum\Tags\Tag;
use Flarum\User\User;
use FoF\Seo\Page\DiscussionContext;
use FoF\Seo\Tests\integration\ForumHtmlTestCase;
use Illuminate\Database\ConnectionInterface;
use Monolog\Handler\TestHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Unless the forum or the discussion leaves them out, the replies shown on a
 * discussion page are schema.org `Comment` nodes on the `DiscussionForumPosting`. With flarum/likes,
 * or fof/gamification votes the visitor may see, each carries a `LikeAction`
 * count (GH #130).
 */
class DiscussionCommentsTest extends ForumHtmlTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        $this->extension('fof-seo');

        $this->setting('forum_title', 'Example Forum');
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

    private function seedThread(bool $long = false): void
    {
        $posts = $long ? array_map(fn (int $number) => [
            'id'            => $number,
            'discussion_id' => 1,
            'number'        => $number,
            'user_id'       => 2,
            'type'          => 'comment',
            'content'       => "<t><p>Window post $number.</p></t>",
            'created_at'    => Carbon::now(),
        ], range(1, 63)) : [
            ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>The question.</p></t>', 'created_at' => Carbon::now()],
            ['id' => 2, 'discussion_id' => 1, 'number' => 2, 'user_id' => 3, 'type' => 'comment', 'content' => '<t><p>The popular reply.</p></t>', 'created_at' => Carbon::now()],
            ['id' => 3, 'discussion_id' => 1, 'number' => 3, 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>Another reply.</p></t>', 'created_at' => Carbon::now()],
        ];

        $this->prepareDatabase([
            User::class => [
                ['id' => 2, 'username' => 'alice', 'email' => 'a@example.com', 'password' => '$2y$10$LO59tiT7uggl6Oe23o/O6.utnF6ipngYjvMvaxo1TciKqBttDNKim', 'is_email_confirmed' => 1],
                ['id' => 3, 'username' => 'bob', 'email' => 'b@example.com', 'password' => '$2y$10$LO59tiT7uggl6Oe23o/O6.utnF6ipngYjvMvaxo1TciKqBttDNKim', 'is_email_confirmed' => 1],
            ],
            Discussion::class => [
                ['id' => 1, 'title' => 'How do I bake bread', 'slug' => 'bake-bread', 'user_id' => 2, 'first_post_id' => 1, 'comment_count' => count($posts), 'created_at' => Carbon::now()],
            ],
            Post::class => $posts,
        ]);
    }

    public static function windows(): array
    {
        return [
            'first'                                => ['?page=1', 2, 20],
            'third'                                => ['?page=3', 41, 60],
            'post link to the last post of a page' => ['/40', 21, 40],
            'post link overrides page'             => ['/45?page=1', 41, 60],
            'post link on page one'                => ['/3', 2, 20],
            'last'                                 => ['?page=4', 61, 63],
        ];
    }

    #[Test]
    #[DataProvider('windows')]
    public function page_markup_matches_the_rendered_window(string $path, int $first, int $last): void
    {
        $this->extension('flarum-mentions');
        $this->seedThread(long: true);
        // The reply to #60 is included by the API on page 3.
        $this->database()->table('post_mentions_post')->insert(['post_id' => 61, 'mentions_post_id' => 60]);

        $html = $this->fetchForumHtml('/d/1-bake-bread'.$path);
        if ($path === '?page=3') {
            $this->assertStringContainsString('Window post 61.', $html);
        }
        $this->assertWindow($html, range($first, $last));
    }

    private function assertWindow(string $html, array $expected): void
    {
        $this->assertSame(1, preg_match('~<noscript id="flarum-content">(.*?)</noscript>~s', $html, $noscript));
        preg_match_all('~<article>.*?Window post (\d+)\..*?</article>~s', $noscript[1], $articles);
        $visible = array_values(array_diff(array_map('intval', $articles[1]), [1]));
        $this->assertSame($expected, $visible);

        $schema = $this->findSchemaEntry($html, 'DiscussionForumPosting');
        $this->assertNotNull($schema);
        $comments = array_column($schema['comment'] ?? [], 'url');
        $this->assertSame(
            array_map(fn (int $id) => "/d/1-bake-bread/$id#post-$id", $visible),
            array_map(fn (string $url) => parse_url($url, PHP_URL_PATH).'#'.parse_url($url, PHP_URL_FRAGMENT), $comments)
        );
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

    public static function discussionOverrides(): array
    {
        return [
            'included while the forum leaves replies out' => ['0', true, true],
            'excluded while the forum includes replies'   => ['1', false, false],
            'follows a forum that includes replies'       => ['1', null, true],
            'follows a forum that leaves replies out'     => ['0', null, false],
        ];
    }

    #[Test]
    #[DataProvider('discussionOverrides')]
    public function a_discussion_can_override_the_forum_wide_setting(string $forum, ?bool $discussion, bool $expected): void
    {
        $this->setting('seo_post_crawler', $forum);
        $this->seedThread();
        $this->prepareDatabase([
            'seo_meta' => [
                ['object_type' => 'discussions', 'object_id' => 1, 'include_replies' => $discussion, 'created_at' => Carbon::now()],
            ],
        ]);

        $entry = $this->findSchemaEntry($this->fetchForumHtml('/d/1-bake-bread'), 'DiscussionForumPosting');

        $this->assertNotNull($entry);
        $this->assertCount($expected ? 2 : 0, $entry['comment'] ?? []);
        // The total is about the thread, not about what is described.
        $this->assertSame(2, $entry['commentCount'] ?? null);
    }

    #[Test]
    public function replies_are_emitted_as_comment_nodes_by_default(): void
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

    /** `posts.number` is nullable, and imported posts may not have one. */
    #[Test]
    public function a_reply_without_a_number_links_to_the_discussion(): void
    {
        $this->seedThread();
        $this->database()->table('posts')->where('id', 2)->update(['number' => null]);

        $entry = $this->findSchemaEntry($this->fetchForumHtml('/d/1-bake-bread'), 'DiscussionForumPosting');

        $this->assertContains('http://localhost/d/1-bake-bread#post-2', array_column($entry['comment'] ?? [], 'url'));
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
     * `author` is required on a schema.org Comment, so a reply whose account
     * can't be found still names one. "[deleted]" is only for a post without a user id.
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
        $this->assertSame('Unknown author', $comment['author']['name'] ?? null);
        $this->assertArrayNotHasKey('url', $comment['author']);
    }

    #[Test]
    public function event_posts_and_number_gaps_shift_the_window_like_core(): void
    {
        $this->seedThread(long: true);
        $this->database()->table('posts')->where('id', 5)->update([
            'type'    => 'discussionRenamed',
            'content' => json_encode(['Old title', 'New title']),
        ]);
        $this->database()->table('posts')->where('id', 10)->delete();

        $this->assertWindow($this->fetchForumHtml('/d/1-bake-bread?page=2'), range(22, 41));
        $this->assertWindow($this->fetchForumHtml('/d/1-bake-bread/43'), range(42, 61));
    }

    #[Test]
    public function later_page_references_the_op_without_body(): void
    {
        $this->extension('flarum-likes');
        $this->seedThread(long: true);
        $this->prepareDatabase(['seo_meta' => [['object_type' => 'discussions', 'object_id' => 1, 'title' => 'Bread', 'description' => 'Excerpt', 'open_graph_image' => 'https://example.com/a.png', 'created_at' => Carbon::now(), 'updated_at' => Carbon::now()]]]);
        $this->database()->table('posts')->where('id', 1)->update(['edited_at' => Carbon::now()->addDay()]);
        $this->database()->table('post_likes')->insert(['post_id' => 1, 'user_id' => 3]);

        $pageOne = $this->findSchemaEntry($this->fetchForumHtml('/d/1-bake-bread'), 'DiscussionForumPosting');
        $this->assertSame('https://example.com/a.png', $pageOne['image'] ?? null);

        $html = $this->fetchForumHtml('/d/1-bake-bread?page=3');
        $posting = $this->findSchemaEntry($html, 'DiscussionForumPosting');
        $this->assertNotNull($posting);
        foreach (['text', 'image', 'video', 'description', 'dateModified'] as $key) {
            $this->assertArrayNotHasKey($key, $posting);
        }
        $this->assertSame('/d/1-bake-bread', parse_url($posting['url'], PHP_URL_PATH));
        $this->assertSame(62, $posting['commentCount']);
        $this->assertSame('alice', $posting['author']['name']);
        $this->assertNotContains('https://schema.org/LikeAction', array_column($posting['interactionStatistic'], 'interactionType'));
        $this->assertNull($this->findMetaByProperty($html, 'article:modified_time'));
    }

    public static function viewers(): array
    {
        return ['guest' => [null], 'admin' => [1]];
    }

    #[Test]
    #[DataProvider('viewers')]
    public function hidden_private_and_unapproved_posts_are_never_marked_up(?int $viewer): void
    {
        // Both pending approval and private-post integrations store is_private.
        // Allow admins to see them so filtering before pagination is detectable.
        $this->extend((new Extend\ModelVisibility(Post::class))->scope(function ($actor, $query) {
            if ($actor->isAdmin()) {
                $query->orWhereRaw('1 = 1');
            }
        }, 'viewPrivate'));
        $this->seedThread(long: true);
        $this->database()->table('posts')->whereIn('id', [3, 4])->update(['is_private' => true]);
        $this->database()->table('posts')->where('id', 2)->update(['hidden_at' => Carbon::now()]);

        $html = $this->fetchForumHtml('/d/1-bake-bread', $viewer);
        if ($viewer !== null) {
            $this->assertStringContainsString('Window post 4.', $html);
        }
        $posting = $this->findSchemaEntry($html, 'DiscussionForumPosting');
        $this->assertSame(
            array_map(fn (int $id) => "Window post $id.", range(5, $viewer === null ? 23 : 20)),
            array_column($posting['comment'], 'text')
        );
    }

    #[Test]
    #[DataProvider('viewers')]
    public function a_hidden_opening_post_is_never_marked_up(?int $viewer): void
    {
        $this->seedThread();
        $this->database()->table('posts')->where('id', 1)->update(['hidden_at' => Carbon::now(), 'hidden_user_id' => 1]);
        // As core refreshes it when a post is hidden.
        $this->database()->table('discussions')->where('id', 1)->update(['comment_count' => 2]);

        $posting = $this->findSchemaEntry($this->fetchForumHtml('/d/1-bake-bread', $viewer), 'DiscussionForumPosting');
        $this->assertNotNull($posting);
        $this->assertStringNotContainsString('The question.', (string) json_encode($posting));
        $this->assertSame(['The popular reply.', 'Another reply.'], array_column($posting['comment'] ?? [], 'text'));
        $this->assertSame(2, $posting['commentCount']);
    }

    #[Test]
    public function later_pages_count_every_reply_when_the_opening_post_is_hidden(): void
    {
        $this->seedThread(long: true);
        $this->database()->table('posts')->where('id', 1)->update(['hidden_at' => Carbon::now(), 'hidden_user_id' => 1]);
        $this->database()->table('discussions')->where('id', 1)->update(['comment_count' => 62]);

        $posting = $this->findSchemaEntry($this->fetchForumHtml('/d/1-bake-bread?page=2'), 'DiscussionForumPosting');
        $this->assertSame(62, $posting['commentCount'] ?? null);
    }

    #[Test]
    public function a_hidden_opening_post_stays_out_when_the_discussion_view_is_replaced(): void
    {
        $this->extend((new Extend\Frontend('forum'))->content(function (Document $document) {
            $document->content = '<p>Custom discussion body.</p>';
        }, 10));
        $this->seedThread();
        $this->database()->table('posts')->where('id', 1)->update(['hidden_at' => Carbon::now(), 'hidden_user_id' => 1]);
        $this->database()->table('discussions')->where('id', 1)->update(['comment_count' => 2]);

        $posting = $this->findSchemaEntry($this->fetchForumHtml('/d/1-bake-bread', 1), 'DiscussionForumPosting');
        $this->assertNotNull($posting);
        $this->assertArrayNotHasKey('text', $posting);
        $this->assertSame(2, $posting['commentCount']);
    }

    /**
     * Another content callback can ask for the window before fof/seo has the
     * page's document, which stores a guest window.
     */
    #[Test]
    public function an_early_window_lookup_does_not_hide_the_page_comments(): void
    {
        $this->extend((new Extend\Frontend('forum'))->content(function (Document $document, ServerRequestInterface $request) {
            $context = $this->app()->getContainer()->make(DiscussionContext::class);
            $context->window($context->resolve($request));
        }, 10));
        $this->seedThread();

        $entry = $this->findSchemaEntry($this->fetchForumHtml('/d/1-bake-bread'), 'DiscussionForumPosting');
        $this->assertNotEmpty($entry['comment'] ?? []);
    }

    #[Test]
    public function replaced_discussion_content_emits_no_page_comments(): void
    {
        $this->extend((new Extend\Frontend('forum'))->content(function (Document $document) {
            $document->content = '<p>Custom discussion body.</p>';
        }, 10));
        $this->seedThread();

        $html = $this->fetchForumHtml('/d/1-bake-bread');
        $this->assertStringContainsString('<p>Custom discussion body.</p>', $html);
        $entry = $this->findSchemaEntry($html, 'DiscussionForumPosting');
        $this->assertSame('The question.', $entry['text'] ?? null);
        $this->assertArrayNotHasKey('comment', $entry);
    }

    #[Test]
    public function a_model_render_failure_is_reported_and_the_body_is_omitted(): void
    {
        $failure = new \RuntimeException('Cannot render the opening post.');
        $this->extend((new Extend\Frontend('forum'))->content(function (Document $document) use ($failure) {
            $document->content = '<p>Custom discussion body.</p>';
            // Core has finished building its payload.
            $this->app()->getContainer()->make(Formatter::class)->addRenderingCallback(function () use ($failure) {
                throw $failure;
            });
        }, 10));
        $this->seedThread();
        $this->prepareDatabase(['seo_meta' => [[
            'object_type' => 'discussions',
            'object_id'   => 1,
            'created_at'  => Carbon::now(),
            'updated_at'  => Carbon::now(),
        ]]]);

        $log = new TestHandler();
        $this->app()->getContainer()->make('log')->pushHandler($log);

        $html = $this->fetchForumHtml('/d/1-bake-bread');
        $this->assertTrue($log->hasErrorThatContains($failure->getMessage()));
        $this->assertStringContainsString('<p>Custom discussion body.</p>', $html);
        $entry = $this->findSchemaEntry($html, 'DiscussionForumPosting');
        $this->assertNotNull($entry);
        $this->assertArrayNotHasKey('text', $entry);
    }

    #[Test]
    public function missing_user_resource_is_not_a_deleted_author(): void
    {
        $this->extend((new Extend\Frontend('forum'))->content(function (Document $document) {
            $api = clone $document->payload['apiDocument'];
            $api->included = array_values(array_filter($api->included, fn ($resource) => $resource->type !== 'users'));
            $document->payload['apiDocument'] = $api;
        }, 10));
        $this->seedThread();

        $entry = $this->findSchemaEntry($this->fetchForumHtml('/d/1-bake-bread'), 'DiscussionForumPosting');
        $this->assertSame('alice', $entry['author']['name'] ?? null);
        $this->assertSame(['bob', 'alice'], array_column(array_column($entry['comment'], 'author'), 'name'));
    }

    public static function unavailableBodies(): array
    {
        return ['missing body' => [false], 'render failed' => [true]];
    }

    #[Test]
    #[DataProvider('unavailableBodies')]
    public function an_unavailable_payload_body_is_omitted(bool $renderFailed): void
    {
        $this->extend((new Extend\Frontend('forum'))->content(function (Document $document) use ($renderFailed) {
            $api = clone $document->payload['apiDocument'];
            foreach ($api->included as $index => $resource) {
                if ($resource->type === 'posts' && (int) $resource->id === 2) {
                    $copy = clone $resource;
                    $copy->attributes = clone $resource->attributes;
                    if ($renderFailed) {
                        $copy->attributes->renderFailed = true;
                    } else {
                        unset($copy->attributes->contentHtml);
                    }
                    $api->included[$index] = $copy;
                }
            }
            $document->payload['apiDocument'] = $api;

            // Simulate the view's post list when the API withholds this body.
            // It shares resources with the payload, so adjust the list independently.
            $view = $document->content;
            $view->with('posts', array_filter($view->getData()['posts'], fn ($post) => (int) $post->id !== 2));
        }, 10));
        $this->seedThread();

        $html = $this->fetchForumHtml('/d/1-bake-bread');
        $this->assertSame(1, preg_match('~<noscript id="flarum-content">(.*?)</noscript>~s', $html, $noscript));
        $this->assertStringNotContainsString('The popular reply.', $noscript[1]);
        $this->assertStringContainsString('Another reply.', $noscript[1]);
        $entry = $this->findSchemaEntry($html, 'DiscussionForumPosting');
        $this->assertSame(['Another reply.'], array_column($entry['comment'] ?? [], 'text'));
    }

    #[Test]
    public function a_meta_image_takes_precedence_over_the_opening_post_image(): void
    {
        $this->extension('fof-upload');
        $this->seedThread();
        $this->prepareDatabase(['seo_meta' => [[
            'object_type'      => 'discussions',
            'object_id'        => 1,
            'open_graph_image' => 'https://example.com/admin.png',
            'created_at'       => Carbon::now(),
            'updated_at'       => Carbon::now(),
        ]], 'fof_upload_files' => [$this->uploadedImage('op')]]);
        $this->database()->table('posts')->where('id', 1)->update([
            'content' => '<r><p>The question.</p>'.$this->imagePreviewMarkup('op').'</r>',
        ]);

        $html = $this->fetchForumHtml('/d/1-bake-bread');
        $entry = $this->findSchemaEntry($html, 'DiscussionForumPosting');
        $this->assertSame('The question.', $entry['text'] ?? null);
        $this->assertSame('https://example.com/admin.png', $entry['image'] ?? null);

        $this->database()->table('seo_meta')->where('object_id', 1)->update(['open_graph_image' => null]);
        $entry = $this->findSchemaEntry($this->fetchForumHtml('/d/1-bake-bread'), 'DiscussionForumPosting');
        $this->assertSame('http://localhost/assets/files/op-thumb.webp', $entry['image'] ?? null);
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
     * Without flarum/likes, the count comes from fof/gamification's upvotes
     * alone (downvotes are excluded).
     */
    #[Test]
    public function comment_upvote_count_is_exposed_from_gamification_votes(): void
    {
        $this->enableGamification();
        $this->seedThread();
        $this->letGuestsSeeEveryVote();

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
        $this->enableGamification();
        $this->seedThread();
        $this->letGuestsSeeEveryVote();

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

    /** Votes apply only in the tags chosen in fof/gamification's settings. */
    private function enableGamification(int $enabledTag = 1): void
    {
        $this->extension('flarum-tags', 'fof-gamification');
        $this->setting('fof-gamification.enabled-tags', json_encode([(string) $enabledTag]));
        $this->prepareDatabase([
            Tag::class => [
                ['id' => 1, 'name' => 'General', 'slug' => 'general', 'position' => 0],
                ['id' => 2, 'name' => 'Other', 'slug' => 'other', 'position' => 1],
            ],
            'discussion_tag' => [['discussion_id' => 1, 'tag_id' => 1]],
        ]);
    }

    private function letGuestsSeeEveryVote(): void
    {
        $this->setting('fof-gamification.firstPostOnly', '0');
        $this->prepareDatabase(['group_permission' => [['permission' => 'discussion.canSeeVotes', 'group_id' => Group::GUEST_ID]]]);
    }

    private function seedVotes(): void
    {
        $this->database()->table('post_votes')->insert([
            ['post_id' => 1, 'user_id' => 3, 'value' => 1],
            ['post_id' => 2, 'user_id' => 2, 'value' => 1],
        ]);
    }

    /** @return array<string, mixed>|null */
    private function likeStatistic(?array $node): ?array
    {
        $stats = $node['interactionStatistic'] ?? [];
        foreach (isset($stats['@type']) ? [$stats] : $stats as $stat) {
            if (($stat['interactionType'] ?? null) === 'https://schema.org/LikeAction') {
                return $stat;
            }
        }

        return null;
    }

    #[Test]
    public function upvotes_are_left_out_for_a_visitor_who_cannot_see_votes(): void
    {
        $this->enableGamification();
        $this->setting('fof-gamification.firstPostOnly', '0');
        $this->seedThread();
        $this->seedVotes();

        $entry = $this->findSchemaEntry($this->fetchForumHtml('/d/1-bake-bread'), 'DiscussionForumPosting');

        $this->assertNotNull($entry);
        $this->assertNull($this->likeStatistic($entry));
        $this->assertCount(2, $entry['comment'] ?? []);
        $this->assertArrayNotHasKey('interactionStatistic', $entry['comment'][0]);
    }

    #[Test]
    public function only_likes_are_counted_for_a_visitor_who_cannot_see_votes(): void
    {
        $this->extension('flarum-likes');
        $this->enableGamification();
        $this->setting('fof-gamification.firstPostOnly', '0');
        $this->seedThread();
        $this->seedVotes();
        $this->database()->table('post_likes')->insert([['post_id' => 2, 'user_id' => 3]]);

        $entry = $this->findSchemaEntry($this->fetchForumHtml('/d/1-bake-bread'), 'DiscussionForumPosting');

        $this->assertSame(0, $this->likeStatistic($entry)['userInteractionCount'] ?? null);
        $this->assertSame(1, $this->likeStatistic($entry['comment'][0] ?? null)['userInteractionCount'] ?? null);
    }

    #[Test]
    #[DataProvider('viewers')]
    public function upvotes_are_left_out_in_a_tag_without_votes(?int $viewer): void
    {
        $this->enableGamification(2);
        $this->seedThread();
        $this->letGuestsSeeEveryVote();
        $this->seedVotes();

        $entry = $this->findSchemaEntry($this->fetchForumHtml('/d/1-bake-bread', $viewer), 'DiscussionForumPosting');

        $this->assertNotNull($entry);
        $this->assertNull($this->likeStatistic($entry));
        $this->assertCount(2, $entry['comment'] ?? []);
        $this->assertArrayNotHasKey('interactionStatistic', $entry['comment'][0]);
    }

    #[Test]
    public function reply_upvotes_are_left_out_when_votes_are_on_the_opening_post_only(): void
    {
        $this->enableGamification();
        $this->seedThread();
        $this->prepareDatabase(['group_permission' => [['permission' => 'discussion.canSeeVotes', 'group_id' => Group::GUEST_ID]]]);
        $this->seedVotes();

        $entry = $this->findSchemaEntry($this->fetchForumHtml('/d/1-bake-bread'), 'DiscussionForumPosting');

        $this->assertSame(1, $this->likeStatistic($entry)['userInteractionCount'] ?? null);
        $this->assertCount(2, $entry['comment'] ?? []);
        $this->assertArrayNotHasKey('interactionStatistic', $entry['comment'][0]);
    }

    #[Test]
    public function upvotes_follow_the_permissions_of_the_visitor(): void
    {
        $this->enableGamification();
        $this->setting('fof-gamification.firstPostOnly', '0');
        $this->seedThread();
        $this->prepareDatabase(['group_permission' => [['permission' => 'discussion.canSeeVotes', 'group_id' => Group::MEMBER_ID]]]);
        $this->seedVotes();

        $guest = $this->findSchemaEntry($this->fetchForumHtml('/d/1-bake-bread'), 'DiscussionForumPosting');
        $member = $this->findSchemaEntry($this->fetchForumHtml('/d/1-bake-bread', 3), 'DiscussionForumPosting');

        $this->assertNull($this->likeStatistic($guest));
        $this->assertArrayNotHasKey('interactionStatistic', $guest['comment'][0] ?? []);
        $this->assertSame(1, $this->likeStatistic($member)['userInteractionCount'] ?? null);
        $this->assertSame(1, $this->likeStatistic($member['comment'][0] ?? null)['userInteractionCount'] ?? null);
    }

    /** Tag mentions load through a relation of their own, so both setups count. */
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
