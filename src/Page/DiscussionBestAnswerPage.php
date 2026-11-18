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

use Flarum\Database\Eloquent\Collection;
use Flarum\Discussion\Discussion as FlarumDiscussion;
use Flarum\Discussion\DiscussionRepository;
use Flarum\Extension\ExtensionManager;
use Flarum\Foundation\DispatchEventsTrait;
use Flarum\Http\SlugManager;
use Flarum\Http\UrlGenerator;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\Tags\Tag;
use Flarum\User\UserRepository;
use FoF\Seo\Indexability\IndexabilityPolicy;
use FoF\Seo\SeoMeta\SeoMeta;
use FoF\Seo\SeoProperties;
use FoF\Seo\Support\AuthorSchema;
use FoF\Seo\Support\PostDates;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Events\Dispatcher;
use Psr\Http\Message\ServerRequestInterface;

class DiscussionBestAnswerPage implements PageDriverInterface
{
    use DispatchEventsTrait;

    protected Dispatcher $events;

    public function __construct(
        protected readonly SettingsRepositoryInterface $settingsRepositoryInterface,
        protected readonly DiscussionRepository $discussionRepository,
        protected readonly UserRepository $userRepository,
        protected readonly ExtensionManager $extensionManager,
        protected readonly UrlGenerator $urlGenerator,
        Dispatcher $events,
        protected readonly SlugManager $slugManager,
        protected readonly IndexabilityPolicy $indexability,
        protected readonly AuthorSchema $authorSchema,
        protected readonly DiscussionContext $context,
        protected readonly DiscussionPage $discussionPage,
        protected readonly Container $container,
    ) {
        $this->events = $events;
    }

    public function extensionDependencies(): array
    {
        return ['flarum-tags'];
    }

    public function handleRoutes(): array
    {
        return ['discussion'];
    }

    public function handle(
        ServerRequestInterface $request,
        SeoProperties $properties
    ): void {
        $discussion = $this->context->resolve($request);

        if ($discussion === null) {
            return;
        }

        $discussionSlug = $this->slugManager->forResource(FlarumDiscussion::class)->toSlug($discussion);

        if (!$this->discussionPage->isQnaDiscussion($discussion)) {
            return;
        }

        /** @var Collection<int, Tag> $discussionTags */
        $discussionTags = $discussion->tags;

        $crawlerEnabled = $this->settingsRepositoryInterface->get('seo_post_crawler', 0) == 1;

        $enableLikes = $this->extensionManager->isEnabled('flarum-likes');

        $bestAnswerId = $discussion->best_answer_post_id;

        $window = $this->context->window($discussion);
        $limit = (int) $this->settingsRepositoryInterface->get('seo_post_crawler_limit', 100);
        $replies = $crawlerEnabled ? $window->replies($discussion, $limit) : new Collection();
        $posts = new Collection($replies->all());
        $acceptedAnswer = $window->acceptedAnswer($discussion, $bestAnswerId);
        if ($acceptedAnswer !== null && !$posts->contains('id', $acceptedAnswer->id)) {
            $posts->push($acceptedAnswer);
        }

        $firstPost = $posts->isEmpty() ? null : $window->firstPost($discussion);
        if ($posts->isNotEmpty()) {
            $window->prepare($discussion, $firstPost, $posts);
        }

        $answerSchema = [];
        $replyMedia = [];

        foreach ($posts as $post) {
            $replyMedia[$post->id] = $window->media($post);
            if ($replyMedia[$post->id] === []) {
                continue;
            }

            // Temp post. text/image/video from the rendered HTML so an
            // image-only answer carries `image` instead of an empty `text`
            // (Google's "Either 'text', 'image' or 'video'" rule).
            $generatedPost = [
                '@type'         => 'Answer',
                'datePublished' => PostDates::published($post),
                // A `#post-{id}` fragment keeps each answer URL unique even when
                // post `number` collides on old discussions — Google requires
                // unique URLs across suggestedAnswer items.
                'url'           => $this->urlGenerator->to('forum')->route('discussion', ['id' => $discussionSlug, 'near' => $post->number]).'#post-'.$post->id,
            ] + $replyMedia[$post->id];

            // When the answer itself was last edited; omitted if never.
            if (($dateModified = PostDates::modified($post)) !== null) {
                $generatedPost['dateModified'] = $dateModified;
            }

            // `author` is recommended on an Answer; AuthorSchema yields a
            // "[deleted]" Person for a removed user (with a name, so the
            // `author.name` requirement is met) rather than omitting it.
            $generatedPost['author'] = $window->author($this->authorSchema, $post->user_id);

            // Upvote/like count
            $generatedPost['upvoteCount'] = $enableLikes ? (int) $post->getAttribute('likes_count') : 0;

            if ($bestAnswerId === $post->id) {
                $answerSchema['acceptedAnswer'] = $generatedPost;
            } else {
                $answerSchema['suggestedAnswer'][] = $generatedPost;
            }
        }

        if ($answerSchema === []) {
            // Describe it like any other discussion, through whichever driver
            // is registered as `discussion`. A replacement that isn't a
            // DiscussionPage owns the page itself, so leave its output alone.
            // Resolved here, not injected: PageManager builds this driver.
            $discussionDriver = $this->container->make(PageManager::class)->getExtenders('discussion')['discussion'] ?? null;

            if ($discussionDriver instanceof DiscussionPage) {
                $discussionDriver->buildForumPosting($discussion, $properties, $crawlerEnabled ? $replies : null, $replyMedia);
            }

            return;
        }

        // Get seo-meta-date
        $seoMeta = SeoMeta::findByModelOrCreate($discussion);

        // Run events in case the model was created
        $this->dispatchEventsFor($seoMeta);

        // Update ld-json
        $properties
            ->setSchemaJson('@type', 'QAPage')

            // Set page type article
            ->setMetaPropertyTag('og:type', 'article');

        // Generate data
        $properties->generateTagsFromMetaData($seoMeta);

        if ($firstPost === null) {
            $properties->removeSchemaJson('image')->removeSchemaJson('description');
        }

        // Optional fof/discussion-views integration: expose the view count.
        if ($this->extensionManager->isEnabled('fof-discussion-views')) {
            $properties->setSchemaJson('interactionStatistic', [
                [
                    '@type'                => 'InteractionCounter',
                    'interactionType'      => 'https://schema.org/ViewAction',
                    'userInteractionCount' => (int) $discussion->getAttribute('view_count'),
                ],
            ]);
        }

        // Optional fof/discussion-language integration: a discussion's own
        // language drives inLanguage, overriding the viewer's locale.
        if ($this->extensionManager->isEnabled('fof-discussion-language')) {
            $languageCode = data_get($discussion->getAttribute('language'), 'code');

            if ($languageCode !== null) {
                $properties->setSchemaJson('inLanguage', $languageCode);
            }
        }

        // Update topic url
        $properties->setUrl($this->urlGenerator->to('forum')->route('discussion', ['id' => $discussionSlug]), false);

        // The question is the opening post: published with the discussion,
        // modified when that post was edited (omitted when it never was).
        $questionPublished = $discussion->created_at?->toIso8601String();
        $questionModified = $firstPost === null ? null : PostDates::modified($firstPost);

        // Like a DiscussionForumPosting, the page's dates (and so the
        // `article:*_time` tags) are the question's, not the stored SEO row's
        // from generateTagsFromMetaData().
        if ($questionPublished !== null) {
            $properties->setSchemaJson('datePublished', $questionPublished);
        }

        if ($questionModified !== null) {
            $properties->setSchemaJson('dateModified', $questionModified);
        } else {
            $properties->removeSchemaJson('dateModified');
        }

        // Schema
        $mainEntity = [
            '@type'       => 'Question',
            'name'        => $seoMeta->title,
            'answerCount' => max(0, $discussion->comment_count - 1),
        ];

        if ($questionPublished !== null) {
            $mainEntity['datePublished'] = $questionPublished;
        }

        if ($questionModified !== null) {
            $mainEntity['dateModified'] = $questionModified;
        }

        // text/image/video for the question (its first post).
        $questionMedia = $firstPost === null ? [] : $window->media($firstPost);

        // Drop `text` when it merely repeats the question `name` — Google
        // rejects identical sibling values ("unique values are required").
        if (($questionMedia['text'] ?? null) === $mainEntity['name']) {
            unset($questionMedia['text']);
        }

        $mainEntity += $questionMedia;

        // `author` is required on the Question; AuthorSchema yields a
        // "[deleted]" Person for a removed starter rather than omitting it.
        $mainEntity['author'] = $window->author($this->authorSchema, $discussion->user_id);

        // Upvotes on the question itself (the first post), when likes are available.
        if ($enableLikes && $firstPost !== null) {
            $mainEntity['upvoteCount'] = (int) $firstPost->getAttribute('likes_count');
        }

        // Breadcrumb: Home › Tags › {primary lineage} › {discussion title}, one
        // trail per primary lineage (secondary tags excluded).
        $this->context->breadcrumb($discussion)->emitDiscussionTrails($properties, $discussionTags, $discussion->title);

        $properties->setSchemaJson('mainEntity', $mainEntity + $answerSchema);

        // Keep discussions in admin-excluded tags out of the index (GH #117).
        if ($this->indexability->tagsNoindexed($discussionTags)) {
            $properties->addRobotsDirectives(['noindex']);
        }
    }
}
