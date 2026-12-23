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
use Flarum\Frontend\Document;
use Flarum\Group\Group;
use Flarum\Post\Post;
use Flarum\Tags\Tag;
use Flarum\User\User;
use FoF\Seo\Extend\SEO;
use FoF\Seo\Listeners\PageListener;
use FoF\Seo\Page\PageDriverInterface;
use FoF\Seo\SeoMeta\SeoMeta;
use FoF\Seo\SeoProperties;
use FoF\Seo\Tests\integration\ForumHtmlTestCase;
use Illuminate\Database\Events\QueryExecuted;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Tests the optional fof/best-answer integration.
 *
 * When a discussion in a Q&A tag has an answer to mark up on the page (the
 * accepted one, or a reply where those are included), the
 * DiscussionBestAnswerPage driver emits a schema.org `QAPage` — instead of the
 * regular `DiscussionForumPosting`. This is what lets Google show the accepted
 * answer in search results, so the structure matters.
 */
class BestAnswerPageTest extends ForumHtmlTestCase
{
    private const QNA_TAG_ID = 1;
    private const PLAIN_TAG_ID = 2;

    public function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags', 'fof-best-answer', 'fof-seo');

        $this->setting('forum_title', 'Example Forum');
        $this->setting('forum_description', 'An example forum.');
    }

    /**
     * Seed a Q&A discussion: a question (post 1), an accepted answer (post 2)
     * and a further suggested answer (post 3).
     *
     * @param array<string, mixed> $extra extra discussion column overrides
     */
    private function seedQnaDiscussion(array $extra = []): void
    {
        $now = Carbon::now();

        $this->prepareDatabase([
            Tag::class => [
                ['id' => self::QNA_TAG_ID, 'name' => 'Questions', 'slug' => 'questions', 'description' => null, 'color' => '#000', 'position' => 0, 'is_restricted' => false, 'is_hidden' => false, 'is_qna' => true],
                ['id' => self::PLAIN_TAG_ID, 'name' => 'Chatter', 'slug' => 'chatter', 'description' => null, 'color' => '#000', 'position' => 1, 'is_restricted' => false, 'is_hidden' => false, 'is_qna' => false],
            ],
            Discussion::class => [
                array_merge([
                    'id'                  => 1,
                    'title'               => 'How do I bake bread?',
                    'slug'                => 'how-do-i-bake-bread',
                    'user_id'             => 1,
                    'first_post_id'       => 1,
                    'comment_count'       => 3,
                    'best_answer_post_id' => 2,
                    'created_at'          => $now,
                    'last_posted_at'      => $now,
                ], $extra),
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>How do I bake bread?</p></t>', 'created_at' => $now],
                ['id' => 2, 'discussion_id' => 1, 'number' => 2, 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>Use flour, water and yeast.</p></t>', 'created_at' => $now],
                ['id' => 3, 'discussion_id' => 1, 'number' => 3, 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>Try a sourdough starter.</p></t>', 'created_at' => $now],
            ],
            'discussion_tag' => [
                ['discussion_id' => 1, 'tag_id' => self::QNA_TAG_ID],
            ],
        ]);
    }

    #[Test]
    public function qa_discussion_emits_qapage_schema_when_post_crawler_enabled(): void
    {
        $this->setting('seo_post_crawler', '1');
        $this->seedQnaDiscussion();

        $html = $this->fetchForumHtml('/d/1-how-do-i-bake-bread');

        $qaPage = $this->findSchemaEntry($html, 'QAPage');
        $this->assertNotNull($qaPage, 'Expected a QAPage entry for a Q&A discussion.');

        // The regular discussion schema should NOT also be present.
        $this->assertNull(
            $this->findSchemaEntry($html, 'DiscussionForumPosting'),
            'A Q&A page should not also emit DiscussionForumPosting.'
        );

        $this->assertSame('article', $this->findMetaByProperty($html, 'og:type'));

        // GH #92 — the QAPage must carry a top-level `url`.
        $this->assertSame('http://localhost/d/1-how-do-i-bake-bread', $qaPage['url'] ?? null);

        $question = $qaPage['mainEntity'] ?? [];
        $this->assertSame('Question', $question['@type'] ?? null);
        $this->assertSame('How do I bake bread?', $question['name'] ?? null);
        // answerCount = comment_count - 1
        $this->assertSame(2, $question['answerCount'] ?? null);
    }

    /**
     * A discussion tagged only with a *child* of a Q&A tag should still be
     * treated as Q&A and emit a QAPage. Regression lock for GH #108.
     */
    #[Test]
    public function qa_page_emitted_for_discussion_in_child_of_qna_tag(): void
    {
        $this->setting('seo_post_crawler', '1');

        $now = Carbon::now();

        $this->prepareDatabase([
            Tag::class => [
                ['id' => 10, 'name' => 'Support', 'slug' => 'support', 'description' => null, 'color' => '#000', 'position' => 0, 'is_restricted' => false, 'is_hidden' => false, 'is_qna' => true],
                ['id' => 11, 'name' => 'Install', 'slug' => 'install', 'description' => null, 'color' => '#000', 'position' => 0, 'parent_id' => 10, 'is_restricted' => false, 'is_hidden' => false, 'is_qna' => false],
            ],
            Discussion::class => [
                ['id' => 1, 'title' => 'How to install?', 'slug' => 'how-to-install', 'user_id' => 1, 'first_post_id' => 1, 'comment_count' => 2, 'best_answer_post_id' => 2, 'created_at' => $now, 'last_posted_at' => $now],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>How?</p></t>', 'created_at' => $now],
                ['id' => 2, 'discussion_id' => 1, 'number' => 2, 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>Like this.</p></t>', 'created_at' => $now],
            ],
            // Tagged only with the child tag (#11), whose parent (#10) is the Q&A tag.
            'discussion_tag' => [
                ['discussion_id' => 1, 'tag_id' => 11],
            ],
        ]);

        $this->assertNotNull(
            $this->findSchemaEntry($this->fetchForumHtml('/d/1-how-to-install'), 'QAPage'),
            'A discussion in a child of a Q&A tag should emit a QAPage.'
        );
    }

    /**
     * `isPartOf` is a DiscussionForumPosting property; neither QAPage nor its
     * Question gets one, even when the discussion has a primary tag.
     */
    #[Test]
    public function qa_page_has_no_is_part_of(): void
    {
        $this->setting('seo_post_crawler', '1');
        $this->seedQnaDiscussion();

        $html = $this->fetchForumHtml('/d/1-how-do-i-bake-bread');
        $qaPage = $this->findSchemaEntry($html, 'QAPage');

        $this->assertNotNull($qaPage);
        $this->assertArrayNotHasKey('isPartOf', $qaPage);
        $this->assertArrayNotHasKey('isPartOf', $qaPage['mainEntity'] ?? []);
    }

    #[Test]
    public function qa_page_marks_accepted_and_suggested_answers(): void
    {
        $this->setting('seo_post_crawler', '1');
        $this->seedQnaDiscussion();

        $html = $this->fetchForumHtml('/d/1-how-do-i-bake-bread');

        $question = $this->findSchemaEntry($html, 'QAPage')['mainEntity'] ?? [];

        // Post 2 is the best answer.
        $accepted = $question['acceptedAnswer'] ?? null;
        $this->assertSame('Answer', $accepted['@type'] ?? null);
        $this->assertStringContainsString('Use flour, water and yeast.', $accepted['text'] ?? '');

        // Without flarum-likes enabled, the upvote count is always zero.
        $this->assertSame(0, $accepted['upvoteCount'] ?? null);

        // Post 3 is a non-accepted (suggested) answer.
        $suggested = $question['suggestedAnswer'] ?? [];
        $this->assertCount(1, $suggested);
        $this->assertStringContainsString('Try a sourdough starter.', $suggested[0]['text'] ?? '');
    }

    /**
     * Question and Answer carry Google's `datePublished` in ISO 8601 (not a
     * raw Carbon string), and no `dateCreated`, which the Q&A guide doesn't
     * list. Nothing was edited, so there is no `dateModified` anywhere.
     */
    #[Test]
    public function question_and_answers_use_iso_date_published(): void
    {
        $this->setting('seo_post_crawler', '1');
        $this->seedQnaDiscussion(['created_at' => Carbon::parse('2025-01-01 10:00:00')]);
        // A stored SEO row whose creation time differs from the discussion's.
        $this->prepareDatabase([
            'seo_meta' => [
                ['id' => 1, 'object_type' => 'discussions', 'object_id' => 1, 'auto_update_data' => 1, 'title' => 'How do I bake bread?', 'description' => null, 'created_at' => Carbon::parse('2025-03-01 00:00:00'), 'updated_at' => Carbon::parse('2025-03-01 00:00:00')],
            ],
        ]);
        $this->database()->table('posts')->where('id', 2)->update(['created_at' => Carbon::parse('2025-01-01 11:00:00')]);
        $this->database()->table('posts')->where('id', 3)->update(['created_at' => Carbon::parse('2025-01-01 12:00:00')]);

        $html = $this->fetchForumHtml('/d/1-how-do-i-bake-bread');
        $qaPage = $this->findSchemaEntry($html, 'QAPage');
        $question = $qaPage['mainEntity'] ?? [];

        $this->assertSame('2025-01-01T10:00:00+00:00', $question['datePublished'] ?? null);
        $this->assertSame('2025-01-01T11:00:00+00:00', $question['acceptedAnswer']['datePublished'] ?? null);
        $this->assertSame('2025-01-01T12:00:00+00:00', $question['suggestedAnswer'][0]['datePublished'] ?? null);

        foreach ([$question, $question['acceptedAnswer'], $question['suggestedAnswer'][0]] as $node) {
            $this->assertArrayNotHasKey('dateCreated', $node);
            $this->assertArrayNotHasKey('dateModified', $node);
        }

        // The page's dates are the question's: not the stored SEO row's
        // creation time, and its last activity is not a modification date.
        $this->assertSame('2025-01-01T10:00:00+00:00', $qaPage['datePublished'] ?? null);
        $this->assertSame('2025-01-01T10:00:00+00:00', $this->findMetaByProperty($html, 'article:published_time'));
        $this->assertArrayNotHasKey('dateModified', $qaPage);
        $this->assertNull($this->findMetaByProperty($html, 'article:modified_time'));
    }

    /**
     * An edited answer carries its own edit time; an edited question carries
     * the opening post's edit time, on the Question and on the page.
     */
    #[Test]
    public function edited_answer_has_date_modified(): void
    {
        $this->setting('seo_post_crawler', '1');
        $this->seedQnaDiscussion(['created_at' => Carbon::parse('2025-01-01 10:00:00')]);
        $this->database()->table('posts')->where('id', 1)->update(['created_at' => Carbon::parse('2025-01-01 10:00:00'), 'edited_at' => Carbon::parse('2025-01-04 09:00:00'), 'edited_user_id' => 1]);
        $this->database()->table('posts')->where('id', 2)->update([
            'created_at'     => Carbon::parse('2025-01-01 11:00:00'),
            'edited_at'      => Carbon::parse('2025-01-02 08:15:00'),
            'edited_user_id' => 1,
        ]);

        $html = $this->fetchForumHtml('/d/1-how-do-i-bake-bread');
        $qaPage = $this->findSchemaEntry($html, 'QAPage');
        $question = $qaPage['mainEntity'] ?? [];

        $this->assertSame('2025-01-02T08:15:00+00:00', $question['acceptedAnswer']['dateModified'] ?? null);
        $this->assertArrayNotHasKey('dateModified', $question['suggestedAnswer'][0] ?? []);
        $this->assertSame('2025-01-04T09:00:00+00:00', $question['dateModified'] ?? null);
        $this->assertSame('2025-01-04T09:00:00+00:00', $qaPage['dateModified'] ?? null);
        $this->assertSame('2025-01-04T09:00:00+00:00', $this->findMetaByProperty($html, 'article:modified_time'));
    }

    /**
     * An answer author who can't be found still yields a Person (with a name,
     * no url) rather than omitting `author` — `author.name` is required, and an
     * omitted author trips "Missing field 'author' (in suggestedAnswer)".
     */
    #[Test]
    public function answer_by_deleted_user_still_has_a_named_author(): void
    {
        $this->setting('seo_post_crawler', '1');

        $now = Carbon::now();

        $this->prepareDatabase([
            Tag::class => [
                ['id' => self::QNA_TAG_ID, 'name' => 'Questions', 'slug' => 'questions', 'description' => null, 'color' => '#000', 'position' => 0, 'is_restricted' => false, 'is_hidden' => false, 'is_qna' => true],
            ],
            Discussion::class => [
                ['id' => 1, 'title' => 'How do I bake bread?', 'slug' => 'how-do-i-bake-bread', 'user_id' => 1, 'first_post_id' => 1, 'comment_count' => 2, 'best_answer_post_id' => 2, 'created_at' => $now, 'last_posted_at' => $now],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>How do I bake bread?</p></t>', 'created_at' => $now],
                // Accepted answer by a user that no longer exists (no row id 99).
                ['id' => 2, 'discussion_id' => 1, 'number' => 2, 'user_id' => 99, 'type' => 'comment', 'content' => '<t><p>Use flour and water.</p></t>', 'created_at' => $now],
            ],
            'discussion_tag' => [
                ['discussion_id' => 1, 'tag_id' => self::QNA_TAG_ID],
            ],
        ]);

        $accepted = $this->findSchemaEntry($this->fetchForumHtml('/d/1-how-do-i-bake-bread'), 'QAPage')['mainEntity']['acceptedAnswer'] ?? [];

        $this->assertSame('Answer', $accepted['@type'] ?? null);
        // author present: Person with a name, no url.
        $this->assertSame('Person', $accepted['author']['@type'] ?? null);
        $this->assertNotEmpty($accepted['author']['name'] ?? null);
        $this->assertArrayNotHasKey('url', $accepted['author']);
    }

    /**
     * The question author (`mainEntity.author`) follows the same rule: a
     * starter who can't be found still yields a Person (name, no url).
     */
    #[Test]
    public function question_by_deleted_user_still_has_a_named_author(): void
    {
        $this->setting('seo_post_crawler', '1');

        $now = Carbon::now();

        $this->prepareDatabase([
            Tag::class => [
                ['id' => self::QNA_TAG_ID, 'name' => 'Questions', 'slug' => 'questions', 'description' => null, 'color' => '#000', 'position' => 0, 'is_restricted' => false, 'is_hidden' => false, 'is_qna' => true],
            ],
            Discussion::class => [
                // Started by a user that no longer exists (no row id 99).
                ['id' => 1, 'title' => 'How do I bake bread?', 'slug' => 'how-do-i-bake-bread', 'user_id' => 99, 'first_post_id' => 1, 'comment_count' => 2, 'best_answer_post_id' => 2, 'created_at' => $now, 'last_posted_at' => $now],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 99, 'type' => 'comment', 'content' => '<t><p>How do I bake bread?</p></t>', 'created_at' => $now],
                ['id' => 2, 'discussion_id' => 1, 'number' => 2, 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>Use flour and water.</p></t>', 'created_at' => $now],
            ],
            'discussion_tag' => [
                ['discussion_id' => 1, 'tag_id' => self::QNA_TAG_ID],
            ],
        ]);

        $question = $this->findSchemaEntry($this->fetchForumHtml('/d/1-how-do-i-bake-bread'), 'QAPage')['mainEntity'] ?? [];

        $this->assertSame('Question', $question['@type'] ?? null);
        // author present: Person with a name, no url.
        $this->assertSame('Person', $question['author']['@type'] ?? null);
        $this->assertNotEmpty($question['author']['name'] ?? null);
        $this->assertArrayNotHasKey('url', $question['author']);
    }

    /**
     * A live author must still carry a `url` pointing at their profile page —
     * the property Google recommends and that satisfies Search Console.
     */
    #[Test]
    public function author_of_a_live_user_carries_a_profile_url(): void
    {
        $this->setting('seo_post_crawler', '1');
        $this->seedQnaDiscussion();

        $question = $this->findSchemaEntry($this->fetchForumHtml('/d/1-how-do-i-bake-bread'), 'QAPage')['mainEntity'] ?? [];

        $questionAuthor = $question['author'] ?? null;
        $this->assertIsArray($questionAuthor);
        $this->assertSame('Person', $questionAuthor['@type'] ?? null);
        $this->assertArrayHasKey('url', $questionAuthor);
        $this->assertNotEmpty($questionAuthor['url']);

        $answerAuthor = $question['acceptedAnswer']['author'] ?? null;
        $this->assertIsArray($answerAuthor);
        $this->assertArrayHasKey('url', $answerAuthor);
        $this->assertNotEmpty($answerAuthor['url']);
    }

    /**
     * The Question and Answer `text` must be plain text rendered from the
     * stored markup — not the raw source. Markup is stripped, links reduce to
     * their visible label, and HTML entities are decoded (matching the
     * DiscussionForumPosting comment behaviour).
     */
    #[Test]
    public function question_and_answer_text_is_rendered_to_plain_text(): void
    {
        $this->setting('seo_post_crawler', '1');

        $now = Carbon::now();

        // The accepted answer contains a labelled markdown link. The raw stored
        // source keeps the `[label](url)` syntax, so the old strip_tags(content)
        // path would leak it; rendering to HTML reduces it to the label.
        $this->prepareDatabase([
            Tag::class => [
                ['id' => self::QNA_TAG_ID, 'name' => 'Questions', 'slug' => 'questions', 'description' => null, 'color' => '#000', 'position' => 0, 'is_restricted' => false, 'is_hidden' => false, 'is_qna' => true],
            ],
            Discussion::class => [
                ['id' => 1, 'title' => 'How do I bake bread?', 'slug' => 'how-do-i-bake-bread', 'user_id' => 1, 'first_post_id' => 1, 'comment_count' => 2, 'best_answer_post_id' => 2, 'created_at' => $now, 'last_posted_at' => $now],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 1, 'type' => 'comment', 'content' => '<r><p>Flour <STRONG>and</STRONG> water?</p></r>', 'created_at' => $now],
                ['id' => 2, 'discussion_id' => 1, 'number' => 2, 'user_id' => 1, 'type' => 'comment', 'content' => '<r><p>Yes &amp; yeast, read <URL url="https://example.com"><s>[</s>the docs<e>](https://example.com)</e></URL></p></r>', 'created_at' => $now],
            ],
            'discussion_tag' => [
                ['discussion_id' => 1, 'tag_id' => self::QNA_TAG_ID],
            ],
        ]);

        $question = $this->findSchemaEntry($this->fetchForumHtml('/d/1-how-do-i-bake-bread'), 'QAPage')['mainEntity'] ?? [];

        // Question text: markup stripped, plain text only.
        $this->assertSame('Flour and water?', $question['text'] ?? null);

        // Answer text: link reduced to its label, entity decoded, no markdown
        // link syntax leaked.
        $answer = $question['acceptedAnswer']['text'] ?? '';
        $this->assertSame('Yes & yeast, read the docs', $answer);
        $this->assertStringNotContainsString('](', $answer);
        $this->assertStringNotContainsString('https://example.com', $answer);
        $this->assertStringNotContainsString('&amp;', $answer);
    }

    /**
     * Google's "Either 'text', 'image' or 'video' should be specified" applies
     * to QAPage Question/Answer nodes too. An image-only accepted answer must
     * carry `image` rather than an empty `text`.
     */
    #[Test]
    public function image_only_answer_emits_image_and_no_empty_text(): void
    {
        $this->extension('flarum-markdown');
        $this->setting('seo_post_crawler', '1');

        $now = Carbon::now();

        $this->prepareDatabase([
            Tag::class => [
                ['id' => self::QNA_TAG_ID, 'name' => 'Questions', 'slug' => 'questions', 'description' => null, 'color' => '#000', 'position' => 0, 'is_restricted' => false, 'is_hidden' => false, 'is_qna' => true],
            ],
            Discussion::class => [
                ['id' => 1, 'title' => 'How do I bake bread?', 'slug' => 'how-do-i-bake-bread', 'user_id' => 1, 'first_post_id' => 1, 'comment_count' => 2, 'best_answer_post_id' => 2, 'created_at' => $now, 'last_posted_at' => $now],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>How?</p></t>', 'created_at' => $now],
                // Accepted answer that is only an image, no caption.
                ['id' => 2, 'discussion_id' => 1, 'number' => 2, 'user_id' => 1, 'type' => 'comment', 'content' => '<r><p><IMG alt="" src="https://example.com/loaf.png"><s>![</s><e>](https://example.com/loaf.png)</e></IMG></p></r>', 'created_at' => $now],
            ],
            'discussion_tag' => [
                ['discussion_id' => 1, 'tag_id' => self::QNA_TAG_ID],
            ],
        ]);

        $accepted = $this->findSchemaEntry($this->fetchForumHtml('/d/1-how-do-i-bake-bread'), 'QAPage')['mainEntity']['acceptedAnswer'] ?? [];

        $this->assertSame('Answer', $accepted['@type'] ?? null);
        // No empty `text`; the image is emitted instead.
        $this->assertArrayNotHasKey('text', $accepted);
        $this->assertSame('https://example.com/loaf.png', $accepted['image'] ?? null);
    }

    /**
     * The same rule applies to the Question node: an image-only first post
     * emits `image` (alongside the always-present `name`/title) rather than an
     * empty `text`.
     */
    #[Test]
    public function image_only_question_emits_image_and_no_empty_text(): void
    {
        $this->extension('flarum-markdown');
        $this->setting('seo_post_crawler', '1');

        $now = Carbon::now();

        $this->prepareDatabase([
            Tag::class => [
                ['id' => self::QNA_TAG_ID, 'name' => 'Questions', 'slug' => 'questions', 'description' => null, 'color' => '#000', 'position' => 0, 'is_restricted' => false, 'is_hidden' => false, 'is_qna' => true],
            ],
            Discussion::class => [
                ['id' => 1, 'title' => 'Spot the difference', 'slug' => 'spot-the-difference', 'user_id' => 1, 'first_post_id' => 1, 'comment_count' => 2, 'best_answer_post_id' => 2, 'created_at' => $now, 'last_posted_at' => $now],
            ],
            Post::class => [
                // First post (the question) is only an image.
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 1, 'type' => 'comment', 'content' => '<r><p><IMG alt="" src="https://example.com/q.png"><s>![</s><e>](https://example.com/q.png)</e></IMG></p></r>', 'created_at' => $now],
                ['id' => 2, 'discussion_id' => 1, 'number' => 2, 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>It is the left one.</p></t>', 'created_at' => $now],
            ],
            'discussion_tag' => [
                ['discussion_id' => 1, 'tag_id' => self::QNA_TAG_ID],
            ],
        ]);

        $question = $this->findSchemaEntry($this->fetchForumHtml('/d/1-spot-the-difference'), 'QAPage')['mainEntity'] ?? [];

        $this->assertSame('Question', $question['@type'] ?? null);
        // The title is always present as `name`...
        $this->assertSame('Spot the difference', $question['name'] ?? null);
        // ...and the image stands in for the absent text.
        $this->assertArrayNotHasKey('text', $question);
        $this->assertSame('https://example.com/q.png', $question['image'] ?? null);
    }

    /**
     * When the question body renders to the same string as the title, the
     * `text` is dropped so it doesn't duplicate `name` — Google rejects
     * identical sibling values ("unique values are required (in mainEntity)").
     */
    #[Test]
    public function question_text_equal_to_name_is_dropped(): void
    {
        $this->setting('seo_post_crawler', '1');

        $now = Carbon::now();

        $this->prepareDatabase([
            Tag::class => [
                ['id' => self::QNA_TAG_ID, 'name' => 'Questions', 'slug' => 'questions', 'description' => null, 'color' => '#000', 'position' => 0, 'is_restricted' => false, 'is_hidden' => false, 'is_qna' => true],
            ],
            Discussion::class => [
                // Title equals the first post body once rendered to plain text.
                ['id' => 1, 'title' => 'Is it broken?', 'slug' => 'is-it-broken', 'user_id' => 1, 'first_post_id' => 1, 'comment_count' => 2, 'best_answer_post_id' => 2, 'created_at' => $now, 'last_posted_at' => $now],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>Is it broken?</p></t>', 'created_at' => $now],
                ['id' => 2, 'discussion_id' => 1, 'number' => 2, 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>Yes.</p></t>', 'created_at' => $now],
            ],
            'discussion_tag' => [
                ['discussion_id' => 1, 'tag_id' => self::QNA_TAG_ID],
            ],
        ]);

        $question = $this->findSchemaEntry($this->fetchForumHtml('/d/1-is-it-broken'), 'QAPage')['mainEntity'] ?? [];

        $this->assertSame('Is it broken?', $question['name'] ?? null);
        // text is omitted because it would equal name.
        $this->assertArrayNotHasKey('text', $question);
    }

    /**
     * A suggested answer that renders to no text/image/video can't form a valid
     * Answer node, so it's dropped rather than emitted without `text` ("Missing
     * field 'text' (in suggestedAnswer)"). The accepted answer is unaffected.
     */
    #[Test]
    public function contentless_suggested_answer_is_dropped(): void
    {
        $this->setting('seo_post_crawler', '1');

        $now = Carbon::now();

        $this->prepareDatabase([
            Tag::class => [
                ['id' => self::QNA_TAG_ID, 'name' => 'Questions', 'slug' => 'questions', 'description' => null, 'color' => '#000', 'position' => 0, 'is_restricted' => false, 'is_hidden' => false, 'is_qna' => true],
            ],
            Discussion::class => [
                ['id' => 1, 'title' => 'How do I bake bread?', 'slug' => 'how-do-i-bake-bread', 'user_id' => 1, 'first_post_id' => 1, 'comment_count' => 3, 'best_answer_post_id' => 2, 'created_at' => $now, 'last_posted_at' => $now],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>How?</p></t>', 'created_at' => $now],
                ['id' => 2, 'discussion_id' => 1, 'number' => 2, 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>Use flour.</p></t>', 'created_at' => $now],
                // Suggested answer that renders to nothing.
                ['id' => 3, 'discussion_id' => 1, 'number' => 3, 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p> </p></t>', 'created_at' => $now],
            ],
            'discussion_tag' => [
                ['discussion_id' => 1, 'tag_id' => self::QNA_TAG_ID],
            ],
        ]);

        $question = $this->findSchemaEntry($this->fetchForumHtml('/d/1-how-do-i-bake-bread'), 'QAPage')['mainEntity'] ?? [];

        // Accepted answer present; the empty suggested answer is dropped.
        $this->assertArrayHasKey('text', $question['acceptedAnswer'] ?? []);
        $this->assertArrayNotHasKey('suggestedAnswer', $question);
    }

    /**
     * Answer URLs carry a per-post `#post-{id}` fragment so they are unique by
     * construction. On legacy discussions post `number` can collide (two
     * answers → same `near=` URL), which made Google report "Identical property
     * values ... unique values are required (in mainEntity)"; anchoring on the
     * always-unique post id removes that risk regardless of numbering.
     */
    #[Test]
    public function answer_urls_are_anchored_on_the_unique_post_id(): void
    {
        $this->setting('seo_post_crawler', '1');
        $this->seedQnaDiscussion();

        $question = $this->findSchemaEntry($this->fetchForumHtml('/d/1-how-do-i-bake-bread'), 'QAPage')['mainEntity'] ?? [];

        $accepted = $question['acceptedAnswer'] ?? [];
        $suggested = $question['suggestedAnswer'] ?? [];

        // The accepted answer is post 2, the suggested answer post 3.
        $this->assertStringEndsWith('#post-2', $accepted['url'] ?? '');
        $this->assertStringEndsWith('#post-3', $suggested[0]['url'] ?? '');

        // Every answer URL is unique.
        $urls = array_merge([$accepted['url'] ?? null], array_column($suggested, 'url'));
        $this->assertSame($urls, array_values(array_unique($urls)));
    }

    /**
     * The optional flarum/likes integration: when it's enabled, an answer's
     * `upvoteCount` reflects its like count.
     */
    #[Test]
    public function upvote_count_reflects_likes_when_likes_enabled(): void
    {
        $this->extension('flarum-likes');
        $this->setting('seo_post_crawler', '1');

        $this->seedQnaDiscussion();

        // One like on the accepted answer (post 2), from the admin user.
        $this->prepareDatabase([
            'post_likes' => [
                ['post_id' => 2, 'user_id' => 1],
            ],
        ]);

        $html = $this->fetchForumHtml('/d/1-how-do-i-bake-bread');

        $accepted = $this->findSchemaEntry($html, 'QAPage')['mainEntity']['acceptedAnswer'] ?? [];

        $this->assertSame(1, $accepted['upvoteCount'] ?? null);
    }

    /**
     * Seed a Q&A discussion with `$answers` answer posts, each by a different
     * author and each with a like, so that anything resolved per answer — the
     * author, their groups, the likes relation — repeats often enough for the
     * harness's N+1 detection to see it.
     *
     * With `$mentions`, each answer mentions a post in another discussion and
     * the admin. `$acceptedAnswer` is the accepted answer's position.
     */
    private function seedQnaWithAnswers(int $discussionId, string $slug, int $answers, bool $mentions = false, int $acceptedAnswer = 1): void
    {
        $now = Carbon::now();
        $base = $discussionId * 100;

        $posts = [
            ['id' => $base + 1, 'discussion_id' => $discussionId, 'number' => 1, 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>Question?</p></t>', 'created_at' => $now],
        ];
        $users = [];
        $likes = [];
        $discussions = [];
        $postMentions = [];
        $userMentions = [];

        if ($mentions) {
            $discussions[] = ['id' => $discussionId + 50, 'title' => 'Elsewhere', 'slug' => 'elsewhere', 'user_id' => 1, 'first_post_id' => $base + 51, 'comment_count' => $answers, 'created_at' => $now, 'last_posted_at' => $now];
        }

        for ($i = 1; $i <= $answers; $i++) {
            $postId = $base + 1 + $i;
            $userId = $base + 100 + $i;

            // A distinct author per answer: a relation loaded per author then
            // repeats with a different binding each time, which is what
            // distinguishes an N+1 from the same value fetched twice.
            //
            // `best_answer_count` is seeded because fof/best-answer backfills a
            // null count per serialized user (a count + an update, once each).
            // That is a real per-user query, but it is one-time bookkeeping that
            // a live forum has already done — leaving it null here would
            // manufacture an N+1 in a dependency and mask ours.
            $users[] = ['id' => $userId, 'username' => 'answerer'.$userId, 'email' => 'answerer'.$userId.'@machine.local', 'is_email_confirmed' => true, 'password' => 'secret', 'best_answer_count' => 0];
            $content = "<t><p>Answer {$i}.</p></t>";

            if ($mentions) {
                $mentioned = $base + 50 + $i;
                $posts[] = ['id' => $mentioned, 'discussion_id' => $discussionId + 50, 'number' => $i, 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>Elsewhere.</p></t>', 'created_at' => $now];
                $content = '<r><p><POSTMENTION displayname="admin" id="'.$mentioned.'" number="'.$i.'" discussionid="'.($discussionId + 50).'">@"admin"#p'.$mentioned.'</POSTMENTION> '
                    .'<USERMENTION displayname="admin" id="1">@"admin"#1</USERMENTION> Answer '.$i.'.</p></r>';
                $postMentions[] = ['post_id' => $postId, 'mentions_post_id' => $mentioned];
                $userMentions[] = ['post_id' => $postId, 'mentions_user_id' => 1];
            }

            $posts[] = ['id' => $postId, 'discussion_id' => $discussionId, 'number' => $i + 1, 'user_id' => $userId, 'type' => 'comment', 'content' => $content, 'created_at' => $now];
            // A like on every answer — exercises the per-post likes relation.
            $likes[] = ['post_id' => $postId, 'user_id' => 1];
        }

        $this->prepareDatabase([
            User::class => $users,
            Tag::class  => [
                ['id' => self::QNA_TAG_ID, 'name' => 'Questions', 'slug' => 'questions', 'description' => null, 'color' => '#000', 'position' => 0, 'is_restricted' => false, 'is_hidden' => false, 'is_qna' => true],
            ],
            Discussion::class => [
                ['id' => $discussionId, 'title' => 'Q '.$slug, 'slug' => $slug, 'user_id' => 1, 'first_post_id' => $base + 1, 'comment_count' => $answers + 1, 'best_answer_post_id' => $base + 1 + $acceptedAnswer, 'created_at' => $now, 'last_posted_at' => $now],
                ...$discussions,
            ],
            Post::class          => $posts,
            'discussion_tag'     => [['discussion_id' => $discussionId, 'tag_id' => self::QNA_TAG_ID]],
            'post_likes'         => $likes,
            'post_mentions_post' => $postMentions,
            'post_mentions_user' => $userMentions,
        ]);
    }

    /**
     * Regression guard against an N+1 over answer posts (their `user` and
     * `likes` relations).
     *
     * The check itself is the harness's: every request sent through
     * {@see \Flarum\Testing\integration\TestCase} is inspected for one query
     * shape repeated across many different values, and fails the test when it
     * finds one. So this test only has to render a Q&A page over enough answers
     * that a per-answer query would stand out — the assertion is implicit, and
     * the failure names the offending SQL rather than a query-count delta.
     *
     * That replaced a hand-rolled version which compared the count for a
     * 2-answer page against an 8-answer one. Counting totals meant the
     * tolerance had to absorb per-request variance that has nothing to do with
     * answers, and on PHP 8.5 the real delta sat right on that tolerance —
     * green on one run, red on the next. Detecting the *shape* of the repeat
     * has no threshold to drift across.
     */
    #[Test]
    public function qa_page_does_not_issue_per_answer_queries(): void
    {
        $this->extension('flarum-likes');
        $this->setting('seo_post_crawler', '1');

        $this->seedQnaWithAnswers(1, 'answers', 8);

        $html = $this->fetchForumHtml('/d/1-answers');

        // The render has to have actually produced the QAPage over every answer,
        // or there would be no per-answer serialization to find an N+1 in. Post
        // 2 is the accepted answer, so it lands in `acceptedAnswer` and the
        // remaining 7 in `suggestedAnswer`.
        $this->assertCount(
            7,
            $this->findSchemaEntry($html, 'QAPage')['mainEntity']['suggestedAnswer'] ?? [],
            'Expected the 7 non-accepted answers in the QAPage schema.'
        );
    }

    /**
     * Counted directly: the harness would only warn about repeated queries.
     */
    #[Test]
    public function answers_with_mentions_do_not_look_them_up_per_answer(): void
    {
        $this->extension('flarum-mentions');
        $this->setting('seo_post_crawler', '1');

        $this->seedQnaWithAnswers(1, 'answers', 8, mentions: true);

        $this->app();
        $this->database()->enableQueryLog();
        $html = $this->fetchForumHtml('/d/1-answers');
        $queries = array_column($this->database()->getQueryLog(), 'query');

        // Eight answers: anything run eight times or more is per-answer work.
        $repeated = array_filter(array_count_values($queries), fn (int $count) => $count >= 8);
        $this->assertSame([], $repeated, 'Queries were run once per answer.');

        $suggested = $this->findSchemaEntry($html, 'QAPage')['mainEntity']['suggestedAnswer'] ?? [];
        $this->assertCount(7, $suggested);
        $this->assertStringStartsWith('admin @admin Answer 2.', $suggested[0]['text'] ?? '', 'The mentions should be rendered.');
    }

    #[Test]
    public function every_answer_on_the_page_is_marked_up_by_default_whatever_limit_was_saved(): void
    {
        $this->setting('seo_post_crawler_limit', '2');
        $this->seedQnaWithAnswers(1, 'answers', 4, acceptedAnswer: 4);

        $question = $this->findSchemaEntry($this->fetchForumHtml('/d/1-answers'), 'QAPage')['mainEntity'] ?? [];

        $this->assertCount(3, $question['suggestedAnswer'] ?? []);
        $this->assertStringContainsString('Answer 4.', $question['acceptedAnswer']['text'] ?? '');
    }

    /**
     * A deleted answer is hidden from readers, so its content must not reach
     * the page through the structured data either.
     */
    #[Test]
    public function deleted_answers_are_not_emitted(): void
    {
        $this->setting('seo_post_crawler', '1');

        $this->seedQnaWithAnswers(1, 'answers', 3);
        $this->database()->table('posts')->where('id', 103)->update(['hidden_at' => Carbon::now(), 'hidden_user_id' => 1]);

        $html = $this->fetchForumHtml('/d/1-answers');
        $question = $this->findSchemaEntry($html, 'QAPage')['mainEntity'] ?? [];

        $this->assertStringContainsString('Answer 1.', $question['acceptedAnswer']['text'] ?? '');
        $this->assertSame(['Answer 3.'], array_column($question['suggestedAnswer'] ?? [], 'text'));
        $this->assertStringNotContainsString('Answer 2.', $html);
    }

    #[Test]
    #[DataProvider('acceptedAnswerViewers')]
    public function hidden_accepted_answer_is_not_emitted(?int $viewer): void
    {
        $this->extension('flarum-likes');
        $this->setting('seo_post_crawler', '1');

        $this->seedQnaWithAnswers(1, 'answers', 2);
        $this->database()->table('posts')->where('id', 102)->update(['hidden_at' => Carbon::now(), 'hidden_user_id' => 1]);

        $question = $this->findSchemaEntry($this->fetchForumHtml('/d/1-answers', $viewer), 'QAPage')['mainEntity'] ?? [];

        $this->assertSame(['Answer 2.'], array_column($question['suggestedAnswer'] ?? [], 'text'));
        $this->assertArrayNotHasKey('acceptedAnswer', $question);
        $this->assertStringNotContainsString('Answer 1.', (string) json_encode($question));
    }

    public static function acceptedAnswerViewers(): array
    {
        return ['guest' => [null], 'admin' => [1]];
    }

    /**
     * An answer's upvote count only needs a count of its likes, not everyone
     * who liked it.
     */
    #[Test]
    public function answer_upvotes_are_counted_without_loading_who_liked_them(): void
    {
        $this->extension('flarum-likes');
        $this->setting('seo_post_crawler', '1');

        $this->seedQnaWithAnswers(1, 'answers', 3);

        $this->app();
        $this->database()->enableQueryLog();
        $html = $this->fetchForumHtml('/d/1-answers');

        // Identifier quoting and table prefixes vary between test setups.
        $likerLoads = array_filter(
            array_column($this->database()->getQueryLog(), 'query'),
            fn (string $sql) => (bool) preg_match('/^select \w*users\.\*, \w*post_likes\.post_id as pivot_post_id/', str_replace(['`', '"'], '', $sql))
        );
        $this->assertSame([], array_values($likerLoads), 'Everyone who liked each answer was loaded.');

        $question = $this->findSchemaEntry($html, 'QAPage')['mainEntity'] ?? [];
        $this->assertSame(1, $question['acceptedAnswer']['upvoteCount'] ?? null);
        $this->assertSame([1, 1], array_column($question['suggestedAnswer'] ?? [], 'upvoteCount'));
    }

    /**
     * Optional fof/discussion-views integration on the Q&A path.
     */
    #[Test]
    public function qa_page_includes_view_count_when_discussion_views_enabled(): void
    {
        $this->extension('fof-discussion-views');
        $this->setting('seo_post_crawler', '1');

        $this->seedQnaDiscussion(['view_count' => 999]);

        $qaPage = $this->findSchemaEntry($this->fetchForumHtml('/d/1-how-do-i-bake-bread'), 'QAPage');

        $view = null;
        foreach ((array) ($qaPage['interactionStatistic'] ?? []) as $stat) {
            if (($stat['interactionType'] ?? null) === 'https://schema.org/ViewAction') {
                $view = $stat;
            }
        }

        $this->assertNotNull($view, 'Expected a ViewAction InteractionCounter on the QAPage.');
        // 999 seeded + 1: rendering the page is itself a view, which
        // fof/discussion-views counts before we read the (current) count.
        $this->assertSame(1000, $view['userInteractionCount'] ?? null);
    }

    /**
     * Optional fof/discussion-language integration on the Q&A path.
     *
     * @TODO Disabled until fof/discussion-language is released for Flarum 2.0.
     */
    /*
    #[Test]
    public function qa_page_in_language_reflects_discussion_language_when_enabled(): void
    {
        $this->extension('fof-discussion-language');
        $this->setting('seo_post_crawler', '1');

        $this->prepareDatabase([
            'discussion_languages' => [
                ['id' => 1, 'code' => 'fr'],
            ],
        ]);
        $this->seedQnaDiscussion(['language_id' => 1]);

        $qaPage = $this->findSchemaEntry($this->fetchForumHtml('/d/1-how-do-i-bake-bread'), 'QAPage');

        $this->assertSame('fr', $qaPage['inLanguage'] ?? null);
    }
    */

    #[Test]
    public function qa_question_upvote_count_reflects_first_post_likes(): void
    {
        $this->extension('flarum-likes');
        $this->setting('seo_post_crawler', '1');

        $this->seedQnaDiscussion();

        // A like on the question itself (the first post).
        $this->prepareDatabase([
            'post_likes' => [
                ['post_id' => 1, 'user_id' => 1],
            ],
        ]);

        $question = $this->findSchemaEntry($this->fetchForumHtml('/d/1-how-do-i-bake-bread'), 'QAPage')['mainEntity'] ?? [];

        $this->assertSame(1, $question['upvoteCount'] ?? null);
    }

    /**
     * The accepted answer is marked up with the post crawler off too, on the
     * pages that show it.
     */
    #[Test]
    public function qa_discussion_with_accepted_answer_emits_qapage_even_with_crawler_off(): void
    {
        $this->setting('seo_post_crawler', '0');
        $this->seedQnaDiscussion(); // best_answer_post_id => 2

        $html = $this->fetchForumHtml('/d/1-how-do-i-bake-bread');

        $qaPage = $this->findSchemaEntry($html, 'QAPage');
        $this->assertNotNull($qaPage, 'A Q&A discussion with an accepted answer should emit QAPage even with the crawler off.');
        $this->assertNull(
            $this->findSchemaEntry($html, 'DiscussionForumPosting'),
            'QAPage and DiscussionForumPosting must not both be emitted.'
        );

        $accepted = $qaPage['mainEntity']['acceptedAnswer'] ?? null;
        $this->assertSame('Answer', $accepted['@type'] ?? null);
        $this->assertStringContainsString('Use flour, water and yeast.', $accepted['text'] ?? '');

        $this->assertArrayNotHasKey('suggestedAnswer', $qaPage['mainEntity']);
    }

    /**
     * A Q&A discussion with NO accepted answer stays a plain
     * DiscussionForumPosting when the crawler is off (decided behaviour: we do
     * not emit a QAPage without an answer).
     */
    #[Test]
    public function qa_discussion_without_accepted_answer_falls_back_to_forum_posting_when_crawler_off(): void
    {
        $this->setting('seo_post_crawler', '0');
        $this->seedQnaDiscussion(['best_answer_post_id' => null]);

        $html = $this->fetchForumHtml('/d/1-how-do-i-bake-bread');

        $this->assertNull(
            $this->findSchemaEntry($html, 'QAPage'),
            'No QAPage should be emitted for a Q&A discussion without an accepted answer.'
        );
        $this->assertNotNull(
            $this->findSchemaEntry($html, 'DiscussionForumPosting'),
            'Without an accepted answer the discussion falls back to DiscussionForumPosting.'
        );
    }

    #[Test]
    #[DataProvider('crawlerStates')]
    public function accepted_answer_on_its_own_page_and_page_one_only(bool $crawler): void
    {
        $this->extension('flarum-likes', 'flarum-mentions');
        $this->setting('seo_post_crawler', $crawler ? '1' : '0');
        $this->seedQnaWithAnswers(1, 'long', 45, acceptedAnswer: 44);
        $this->prepareDatabase(['seo_meta' => [['object_type' => 'discussions', 'object_id' => 1, 'title' => 'Long', 'description' => 'Excerpt', 'open_graph_image' => 'https://example.com/a.png', 'created_at' => Carbon::now(), 'updated_at' => Carbon::now()]]]);

        foreach (['', '?page=3', '?page=2'] as $suffix) {
            $html = $this->fetchForumHtml('/d/1-long'.$suffix);
            $question = $this->findSchemaEntry($html, 'QAPage')['mainEntity'] ?? null;
            if ($suffix === '?page=2') {
                $this->assertArrayNotHasKey('acceptedAnswer', $question ?? []);
                if (!$crawler) {
                    $this->assertNull($question);
                    $this->assertNotNull($this->findSchemaEntry($html, 'DiscussionForumPosting'));
                }
            } else {
                $this->assertSame('Answer 44.', $question['acceptedAnswer']['text'] ?? null);
                $this->assertSame(45, $question['answerCount']);
                $this->assertSame($suffix === '' ? 'Question?' : null, $question['text'] ?? null);
                foreach (['description', 'image'] as $field) {
                    $this->assertSame($suffix === '', isset($this->findSchemaEntry($html, 'QAPage')[$field]), $field);
                }
            }
        }
    }

    #[Test]
    public function a_hidden_accepted_answer_on_another_page_is_not_marked_up(): void
    {
        $this->extension('flarum-likes', 'flarum-mentions');
        $this->setting('seo_post_crawler', '0');
        $this->seedQnaWithAnswers(1, 'long', 45, acceptedAnswer: 44);
        $this->database()->table('posts')->where('discussion_id', 1)->where('number', 45)->update(['hidden_at' => Carbon::now(), 'hidden_user_id' => 1]);

        $html = $this->fetchForumHtml('/d/1-long', 1);
        $this->assertNull($this->findSchemaEntry($html, 'QAPage'));
        $this->assertStringNotContainsString('Answer 44.', (string) json_encode($this->findSchemaEntry($html, 'DiscussionForumPosting')));
    }

    #[Test]
    public function an_off_page_answer_the_api_could_not_render_is_not_rendered_again(): void
    {
        $this->extension('flarum-likes', 'flarum-mentions');
        $this->setting('seo_post_crawler', '0');
        $this->extend((new Extend\Frontend('forum'))->content(function (Document $document) {
            foreach ($document->payload['apiDocument']->included as $resource) {
                if ($resource->type === 'posts' && ($resource->attributes->number ?? null) === 45) {
                    $resource->attributes->renderFailed = true;
                }
            }
        }, 10));
        $this->seedQnaWithAnswers(1, 'long', 45, acceptedAnswer: 44);

        $html = $this->fetchForumHtml('/d/1-long');
        $this->assertNull($this->findSchemaEntry($html, 'QAPage'));
        $this->assertNotNull($this->findSchemaEntry($html, 'DiscussionForumPosting'));
    }

    #[Test]
    public function an_answer_without_a_number_links_to_the_discussion(): void
    {
        $this->seedQnaDiscussion();
        $this->database()->table('posts')->where('id', 2)->update(['number' => null]);

        $question = $this->findSchemaEntry($this->fetchForumHtml('/d/1-how-do-i-bake-bread'), 'QAPage')['mainEntity'] ?? [];

        $this->assertSame('http://localhost/d/1-how-do-i-bake-bread#post-2', $question['acceptedAnswer']['url'] ?? null);
    }

    #[Test]
    public function answers_are_counted_in_full_when_the_question_is_hidden(): void
    {
        $this->seedQnaDiscussion(['comment_count' => 2]);
        $this->database()->table('posts')->where('id', 1)->update(['hidden_at' => Carbon::now(), 'hidden_user_id' => 1]);

        $question = $this->findSchemaEntry($this->fetchForumHtml('/d/1-how-do-i-bake-bread'), 'QAPage')['mainEntity'] ?? [];
        $this->assertArrayHasKey('acceptedAnswer', $question);
        $this->assertSame(2, $question['answerCount']);
    }

    #[Test]
    public function post_link_previews_an_off_page_answer_only_with_the_opening_post(): void
    {
        $this->extension('flarum-likes', 'flarum-mentions');
        $this->setting('seo_post_crawler', '1');
        $this->seedQnaWithAnswers(1, 'long', 45, acceptedAnswer: 44);

        $withOp = $this->findSchemaEntry($this->fetchForumHtml('/d/1-long/3'), 'QAPage')['mainEntity'];
        $this->assertSame('Question?', $withOp['text'] ?? null);
        $this->assertSame('Answer 44.', $withOp['acceptedAnswer']['text'] ?? null);

        $withoutOp = $this->findSchemaEntry($this->fetchForumHtml('/d/1-long/30'), 'QAPage')['mainEntity'];
        $this->assertArrayNotHasKey('text', $withoutOp);
        $this->assertArrayNotHasKey('acceptedAnswer', $withoutOp);
        $this->assertSame('Answer 20.', $withoutOp['suggestedAnswer'][0]['text'] ?? null);
    }

    /**
     * When the discussion view is replaced, fof/seo renders the accepted answer
     * itself, so its mentions must be looked up as the viewer: a guest must not
     * learn who wrote a post in a discussion they can't see.
     */
    #[Test]
    public function a_rendered_accepted_answer_looks_up_mentions_as_the_viewer(): void
    {
        $this->extension('flarum-likes', 'flarum-mentions');
        $this->extend((new Extend\Frontend('forum'))->content(function (Document $document) {
            $document->content = '<p>Custom discussion body.</p>';
        }, 10));
        $this->seedQnaWithAnswers(1, 'answers', 2, mentions: true, acceptedAnswer: 2);

        // Answer 2 (post 103) mentions post 152 in discussion 51. Give that post
        // a distinctive author, then hide its discussion from guests.
        $this->database()->table('users')->insert(['id' => 999, 'username' => 'secretauthor', 'email' => 'secret@machine.local', 'is_email_confirmed' => true, 'password' => 'secret', 'joined_at' => Carbon::now()]);
        $this->database()->table('posts')->where('id', 152)->update(['user_id' => 999]);
        $this->database()->table('discussions')->where('id', 51)->update(['hidden_at' => Carbon::now(), 'hidden_user_id' => 1]);

        $accepted = $this->findSchemaEntry($this->fetchForumHtml('/d/1-answers'), 'QAPage')['mainEntity']['acceptedAnswer']['text'] ?? '';
        $this->assertStringContainsString('Answer 2.', $accepted);
        $this->assertStringNotContainsString('secretauthor', $accepted);

        // The admin can see the hidden discussion, so the mention names its author.
        $adminAccepted = $this->findSchemaEntry($this->fetchForumHtml('/d/1-answers', 1), 'QAPage')['mainEntity']['acceptedAnswer']['text'] ?? '';
        $this->assertStringContainsString('secretauthor', $adminAccepted);
    }

    #[Test]
    public function qna_skips_gamification_counts_for_window_posts(): void
    {
        $this->extension('flarum-likes', 'flarum-mentions', 'fof-gamification');
        $this->setting('seo_post_crawler', '1');
        $this->setting('fof-gamification.firstPostOnly', '0');
        $this->prepareDatabase(['group_permission' => [['permission' => 'discussion.canSeeVotes', 'group_id' => Group::GUEST_ID]]]);
        $this->seedQnaWithAnswers(1, 'answers', 3);

        $upvoteQueries = [];
        $this->app()->getContainer()->make('events')->listen(QueryExecuted::class, function (QueryExecuted $query) use (&$upvoteQueries) {
            if (!str_contains($query->sql, 'upvotes_count')) {
                return;
            }

            foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
                if (($frame['class'] ?? '') === PageListener::class && ($frame['function'] ?? '') === 'determine') {
                    $upvoteQueries[] = $query->sql;
                    break;
                }
            }
        });

        $question = $this->findSchemaEntry($this->fetchForumHtml('/d/1-answers'), 'QAPage')['mainEntity'];
        $this->assertSame(1, $question['acceptedAnswer']['upvoteCount']);
        $this->assertSame([], $upvoteQueries);
    }

    #[Test]
    public function page_without_answers_falls_back_to_forum_posting(): void
    {
        $this->extension('flarum-likes', 'flarum-mentions');
        $this->setting('seo_post_crawler', '1');
        $this->seedQnaWithAnswers(1, 'long', 25);
        $this->database()->table('posts')->where('number', '>', 20)->update(['content' => '<t></t>']);

        $html = $this->fetchForumHtml('/d/1-long?page=2');
        $posting = $this->findSchemaEntry($html, 'DiscussionForumPosting');
        $this->assertNotNull($posting);
        $this->assertArrayNotHasKey('text', $posting);
        $this->assertArrayNotHasKey('comment', $posting);
        $this->assertSame(25, $posting['commentCount']);
    }

    /** @return array<string, array{string, bool}> */
    public static function discussionOverrides(): array
    {
        return [
            'included while the forum leaves replies out' => ['0', true],
            'excluded while the forum includes replies'   => ['1', false],
        ];
    }

    private function overrideIncludeReplies(bool $include): void
    {
        $this->prepareDatabase([
            'seo_meta' => [
                ['object_type' => 'discussions', 'object_id' => 1, 'title' => 'How do I bake bread?', 'include_replies' => $include, 'created_at' => Carbon::now()],
            ],
        ]);
    }

    /** The accepted answer is described either way; the override decides on the others. */
    #[Test]
    #[DataProvider('discussionOverrides')]
    public function a_discussion_can_override_whether_suggested_answers_are_described(string $forum, bool $include): void
    {
        $this->setting('seo_post_crawler', $forum);
        $this->seedQnaDiscussion();
        $this->overrideIncludeReplies($include);

        $question = $this->findSchemaEntry($this->fetchForumHtml('/d/1-how-do-i-bake-bread'), 'QAPage')['mainEntity'] ?? [];

        $this->assertStringContainsString('Use flour', $question['acceptedAnswer']['text'] ?? '');
        $this->assertCount($include ? 1 : 0, $question['suggestedAnswer'] ?? []);
    }

    #[Test]
    #[DataProvider('discussionOverrides')]
    public function the_override_applies_to_an_unanswered_qa_discussion(string $forum, bool $include): void
    {
        $this->setting('seo_post_crawler', $forum);
        $this->seedQnaDiscussion(['best_answer_post_id' => null]);
        $this->overrideIncludeReplies($include);

        $html = $this->fetchForumHtml('/d/1-how-do-i-bake-bread');

        if ($include) {
            $this->assertCount(2, $this->findSchemaEntry($html, 'QAPage')['mainEntity']['suggestedAnswer'] ?? []);
        } else {
            $this->assertNull($this->findSchemaEntry($html, 'QAPage'));
            $this->assertArrayNotHasKey('comment', $this->findSchemaEntry($html, 'DiscussionForumPosting') ?? ['comment' => null]);
        }
    }

    #[Test]
    public function unanswered_qa_discussion_falls_back_with_crawler_on(): void
    {
        $this->setting('seo_post_crawler', '1');
        $this->seedQnaDiscussion(['best_answer_post_id' => null, 'comment_count' => 1]);
        $this->database()->table('posts')->where('number', '>', 1)->delete();

        $this->assertForumPostingFallback();
    }

    #[Test]
    public function contentless_replies_fall_back_without_extra_queries_or_renders(): void
    {
        $this->setting('seo_post_crawler', '1');
        $this->seedQnaDiscussion(['best_answer_post_id' => null]);
        $this->database()->table('posts')->where('number', '>', 1)->update(['content' => '<t><p> </p></t>']);
        $this->database()->table('tags')->where('id', self::QNA_TAG_ID)->update(['is_qna' => false]);

        // Warm the formatter and metadata before comparing the same page twice.
        $this->fetchForumHtml('/d/1-how-do-i-bake-bread');
        $renders = [];
        $this->app()->getContainer()->make(\Flarum\Formatter\Formatter::class)->addRenderingCallback(
            function ($renderer, $context, $xml) use (&$renders) {
                if ($context instanceof Post) {
                    $renders[] = $context->id;
                }

                return $xml;
            }
        );
        // Core deletes expired tokens on a random 2% of requests.
        $loggedQueries = fn () => array_count_values(preg_grep(
            '/^delete from \W?\w*(access|email|password|registration)_tokens\b/',
            array_column($this->database()->getQueryLog(), 'query'),
            PREG_GREP_INVERT
        ));
        $this->database()->enableQueryLog();
        $this->database()->flushQueryLog();
        $plainHtml = $this->fetchForumHtml('/d/1-how-do-i-bake-bread');
        $plainQueries = $loggedQueries();
        $plainRenders = array_count_values($renders);

        $this->database()->table('tags')->where('id', self::QNA_TAG_ID)->update(['is_qna' => true]);
        $renders = [];
        $this->database()->flushQueryLog();
        $html = $this->assertForumPostingFallback();
        $fallbackQueries = $loggedQueries();
        $extraQueries = array_filter($fallbackQueries, fn (int $count, string $sql) => $count > ($plainQueries[$sql] ?? 0), ARRAY_FILTER_USE_BOTH);
        $this->assertLessThanOrEqual(array_sum($plainQueries), array_sum($fallbackQueries), "Run more often than on the plain page:\n".implode("\n", array_keys($extraQueries)));
        $this->assertSame($plainRenders, array_count_values($renders), 'Fallback must not format posts twice.');
        $this->assertSame($this->findSchemaEntry($plainHtml, 'DiscussionForumPosting'), $this->findSchemaEntry($html, 'DiscussionForumPosting'));
    }

    /** @return array<string, array{bool, bool}> */
    public static function unavailableAnswers(): array
    {
        return [
            'hidden, crawler off'  => [false, false],
            'hidden, crawler on'   => [false, true],
            'deleted, crawler off' => [true, false],
            'deleted, crawler on'  => [true, true],
        ];
    }

    #[Test]
    #[DataProvider('unavailableAnswers')]
    public function unavailable_accepted_answer_falls_back(bool $deleted, bool $crawler): void
    {
        $this->setting('seo_post_crawler', $crawler ? '1' : '0');
        $this->seedQnaDiscussion();
        $this->database()->table('posts')->where('id', 3)->delete();
        $accepted = $this->database()->table('posts')->where('id', 2);
        if ($deleted) {
            $accepted->delete();
        } else {
            $accepted->update(['hidden_at' => Carbon::now(), 'hidden_user_id' => 1]);
        }

        $this->assertForumPostingFallback();
    }

    /**
     * An accepted answer that renders to no text, image or video can't be an
     * Answer (Google requires `text`), so it counts as no answer at all.
     */
    #[Test]
    #[DataProvider('crawlerStates')]
    public function contentless_accepted_answer_alone_falls_back(bool $crawler): void
    {
        $this->setting('seo_post_crawler', $crawler ? '1' : '0');
        $this->seedQnaDiscussion();
        $this->database()->table('posts')->where('id', 3)->delete();
        $this->database()->table('posts')->where('id', 2)->update(['content' => '<t><p> </p></t>']);

        $this->assertForumPostingFallback();
    }

    #[Test]
    public function contentless_accepted_answer_is_dropped_but_suggested_answers_remain(): void
    {
        $this->setting('seo_post_crawler', '1');
        $this->seedQnaDiscussion();
        $this->database()->table('posts')->where('id', 2)->update(['content' => '<t><p> </p></t>']);

        $question = $this->findSchemaEntry($this->fetchForumHtml('/d/1-how-do-i-bake-bread'), 'QAPage')['mainEntity'] ?? [];

        $this->assertArrayNotHasKey('acceptedAnswer', $question);
        $this->assertSame(['Try a sourdough starter.'], array_column($question['suggestedAnswer'] ?? [], 'text'));
    }

    /**
     * A third party may replace the `discussion` driver. When a Q&A discussion
     * has no answer, that driver's output must stand: the fallback must not
     * write core's DiscussionForumPosting over it.
     */
    #[Test]
    #[DataProvider('crawlerStates')]
    public function fallback_leaves_a_replaced_discussion_driver_in_charge(bool $crawler): void
    {
        $this->extend((new SEO())->addExtender('discussion', ReplacementDiscussionDriver::class));
        $this->setting('seo_post_crawler', $crawler ? '1' : '0');
        $this->seedQnaDiscussion(['best_answer_post_id' => null, 'comment_count' => 1]);
        $this->database()->table('posts')->where('number', '>', 1)->delete();

        $html = $this->fetchForumHtml('/d/1-how-do-i-bake-bread');

        $this->assertNotNull($this->findSchemaEntry($html, 'Article'));
        $this->assertNull($this->findSchemaEntry($html, 'DiscussionForumPosting'));
        $this->assertNull($this->findSchemaEntry($html, 'QAPage'));
    }

    /** @return array<string, array{bool}> */
    public static function crawlerStates(): array
    {
        return ['crawler off' => [false], 'crawler on' => [true]];
    }

    private function assertForumPostingFallback(): string
    {
        $html = $this->fetchForumHtml('/d/1-how-do-i-bake-bread');
        $this->assertNull($this->findSchemaEntry($html, 'QAPage'));
        $posting = $this->findSchemaEntry($html, 'DiscussionForumPosting');
        $this->assertNotNull($posting);
        $this->assertSame('How do I bake bread?', $posting['headline']);
        $this->assertSame('How do I bake bread?', $posting['text']);
        $this->assertArrayNotHasKey('mainEntity', $posting);

        return $html;
    }

    #[Test]
    public function discussion_outside_a_qna_tag_falls_back_to_forum_posting(): void
    {
        $this->setting('seo_post_crawler', '1');

        $now = Carbon::now();

        // A discussion in a non-Q&A tag, even with the crawler enabled.
        $this->prepareDatabase([
            Tag::class => [
                ['id' => self::PLAIN_TAG_ID, 'name' => 'Chatter', 'slug' => 'chatter', 'description' => null, 'color' => '#000', 'position' => 0, 'is_restricted' => false, 'is_hidden' => false, 'is_qna' => false],
            ],
            Discussion::class => [
                ['id' => 1, 'title' => 'Just chatting', 'slug' => 'just-chatting', 'user_id' => 1, 'first_post_id' => 1, 'comment_count' => 1, 'created_at' => $now, 'last_posted_at' => $now],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>Hello.</p></t>', 'created_at' => $now],
            ],
            'discussion_tag' => [
                ['discussion_id' => 1, 'tag_id' => self::PLAIN_TAG_ID],
            ],
        ]);

        $html = $this->fetchForumHtml('/d/1-just-chatting');

        $this->assertNull(
            $this->findSchemaEntry($html, 'QAPage'),
            'Non-Q&A discussions must not become a QAPage.'
        );
        $this->assertNotNull(
            $this->findSchemaEntry($html, 'DiscussionForumPosting'),
            'Non-Q&A discussions fall back to DiscussionForumPosting.'
        );
    }

    public static function robotsIndexingRules(): array
    {
        return [
            'rule enabled'  => [true],
            'rule disabled' => [false],
        ];
    }

    #[Test]
    #[DataProvider('robotsIndexingRules')]
    public function qa_noindex_preserves_item_robots_directives(bool $noindex): void
    {
        $this->setting('seo_post_crawler', '1');
        $this->setting('seo_noindex_tags', $noindex ? '[1]' : '[]');
        $this->seedQnaDiscussion();
        $this->prepareDatabase([
            SeoMeta::class => [[
                'object_type'         => 'discussions',
                'object_id'           => 1,
                'created_at'          => Carbon::now(),
                'robots_nofollow'     => true,
                'robots_noarchive'    => true,
                'robots_noimageindex' => true,
                'robots_nosnippet'    => true,
            ]],
        ]);

        $html = $this->fetchForumHtml('/d/1-how-do-i-bake-bread');
        $this->assertNotNull($this->findSchemaEntry($html, 'QAPage'));
        $this->assertSame(
            ($noindex ? 'noindex' : 'index').', nofollow, noarchive, noimageindex, nosnippet',
            $this->findMetaByName($html, 'robots')
        );
    }
}

/**
 * Stands in for a third-party driver registered under the `discussion` name.
 */
class ReplacementDiscussionDriver implements PageDriverInterface
{
    public function extensionDependencies(): array
    {
        return [];
    }

    public function handleRoutes(): array
    {
        return ['discussion'];
    }

    public function handle(ServerRequestInterface $request, SeoProperties $properties): void
    {
        $properties->setSchemaJson('@type', 'Article');
    }
}
