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
use Flarum\Discussion\Discussion;
use Flarum\Extension\ExtensionManager;
use Flarum\Foundation\ErrorHandling\LogReporter;
use Flarum\Frontend\Document;
use Flarum\Http\RequestUtil;
use Flarum\Post\CommentPost;
use Flarum\Post\Post;
use Flarum\User\Guest;
use Flarum\User\User;
use FoF\Seo\Support\AuthorSchema;
use FoF\Seo\Support\PostMedia;
use Illuminate\Contracts\View\View;
use Psr\Http\Message\ServerRequestInterface;
use WeakReference;

/** @internal */
final class PageWindow
{
    use LoadsMentionRelations;

    private readonly User $actor;
    private readonly bool $supported;
    /** @var WeakReference<ServerRequestInterface>|null */
    private readonly ?WeakReference $request;
    private CommentPost|null|false $firstPost = false;

    /** @var int[] The posts core listed for this page, in order. */
    private readonly array $pagePostIds;

    /** @var array<int, object> */
    private array $posts = [];

    /** @var array<int, object> */
    private array $users = [];

    /** @var Collection<int, CommentPost>|null */
    private ?Collection $window = null;
    private bool $openingPostCounted = false;

    /** @var array<int, User|null> */
    private array $loadedUsers = [];

    /** @var array<int, array<string, mixed>> */
    private array $media = [];

    /** @var array<int, true> */
    private array $upvotesVisible = [];

    private bool $countsLikes = false;

    public function __construct(
        Discussion $discussion,
        private readonly ExtensionManager $extensionManager,
        private readonly LogReporter $log,
        ?ServerRequestInterface $request,
    ) {
        $this->request = $request === null ? null : WeakReference::create($request);
        $this->actor = $request === null ? new Guest() : RequestUtil::getActor($request);

        $document = $request?->getAttribute('fofSeoDocument');
        $api = $document instanceof Document ? ($document->payload['apiDocument'] ?? null) : null;
        $this->supported = $document instanceof Document
            && $document->content instanceof View
            && $document->content->name() === 'flarum.forum::frontend.content.discussion'
            && ($api->data->type ?? null) === 'discussions'
            && (string) ($api->data->id ?? '') === (string) $discussion->id
            && is_array($api->meta->pagePostIds ?? null);
        $this->pagePostIds = $this->supported ? array_map(intval(...), $api->meta->pagePostIds) : [];

        if ($this->supported) {
            foreach ($api->included ?? [] as $resource) {
                if (($resource->type ?? null) === 'posts' && isset($resource->id)) {
                    $this->posts[(int) $resource->id] ??= $resource;
                } elseif (($resource->type ?? null) === 'users' && isset($resource->id)) {
                    $this->users[(int) $resource->id] ??= $resource->attributes ?? (object) [];
                }
            }
        }
    }

    public function hasRequest(): bool
    {
        return $this->request !== null;
    }

    public static function eligible(Post $post): bool
    {
        return $post->type === 'comment' && $post->hidden_at === null && !$post->is_private;
    }

    /** @return Collection<int, CommentPost> */
    private function posts(Discussion $discussion): Collection
    {
        if ($this->window === null) {
            $position = array_flip($this->pagePostIds);

            $posts = $discussion->posts()->whereIn('posts.id', array_filter([...$this->pagePostIds, $discussion->first_post_id]))
                ->get(['posts.id', 'posts.number', 'posts.type', 'posts.user_id', 'posts.created_at', 'posts.edited_at', 'posts.hidden_at', 'posts.is_private'])
                ->filter(fn (Post $post) => $post instanceof CommentPost && self::eligible($post));

            $this->openingPostCounted = $posts->contains('id', $discussion->first_post_id);
            $this->window = $posts->filter(fn (CommentPost $post) => isset($position[$post->id]))
                ->sortBy(fn (CommentPost $post) => $position[$post->id])
                ->values();
        }

        return $this->window;
    }

    /** Core's comment count leaves out hidden and private posts, so the opening post isn't always in it. */
    public function replyCount(Discussion $discussion): int
    {
        $openingPost = $this->firstPost($discussion);
        if ($openingPost === null) {
            $this->posts($discussion);
        }

        return max(0, $discussion->comment_count - ($openingPost !== null || $this->openingPostCounted ? 1 : 0));
    }

    private function payloadBody(Post $post): ?string
    {
        $resource = $this->posts[$post->id] ?? null;
        $attributes = $resource->attributes ?? null;

        return isset($resource->relationships->discussion)
            && is_string($attributes->contentHtml ?? null)
            && ($attributes->renderFailed ?? false) === false
            ? $attributes->contentHtml
            : null;
    }

    public function firstPost(Discussion $discussion): ?CommentPost
    {
        if (!$this->supported) {
            if ($this->firstPost === false) {
                $this->firstPost = $this->loadPost($discussion, $discussion->first_post_id);
            }

            return $this->firstPost;
        }

        if (!in_array($discussion->first_post_id, $this->pagePostIds, true)) {
            return null;
        }

        $post = $this->posts($discussion)->find($discussion->first_post_id);

        return $post !== null && $this->payloadBody($post) !== null ? $post : null;
    }

    /** @return Collection<int, CommentPost> */
    public function replies(Discussion $discussion): Collection
    {
        if (!$this->supported) {
            return new Collection();
        }

        return $this->posts($discussion)->filter(fn (CommentPost $post) => $post->id !== $discussion->first_post_id
            && $this->payloadBody($post) !== null);
    }

    public function acceptedAnswer(Discussion $discussion, ?int $id): ?CommentPost
    {
        if ($id === null || $id === $discussion->first_post_id) {
            return null;
        }

        if (!$this->supported) {
            return $this->loadPost($discussion, $id);
        }

        if (in_array($id, $this->pagePostIds, true)) {
            $post = $this->posts($discussion)->find($id);

            return $post !== null && $this->payloadBody($post) !== null ? $post : null;
        }

        // The preview shows core's body, so one core couldn't give isn't rendered here instead.
        $attributes = $this->posts[$id]->attributes ?? null;
        if ($attributes !== null && (!is_string($attributes->contentHtml ?? null) || ($attributes->renderFailed ?? false) !== false)) {
            return null;
        }

        return $this->firstPost($discussion) !== null ? $this->loadPost($discussion, $id) : null;
    }

    private function loadPost(Discussion $discussion, ?int $id): ?CommentPost
    {
        if ($id === null) {
            return null;
        }

        $counts = [];
        if ($this->extensionManager->isEnabled('flarum-likes')) {
            $counts[] = 'likes';
        }

        $post = $discussion->posts()->whereVisibleTo($this->actor)
            ->where('posts.id', $id)->withCount($counts)->first();

        return $post instanceof CommentPost && self::eligible($post) ? $post : null;
    }

    /**
     * @param Collection<int, covariant Post> $replies
     * @param array<int, array<string, mixed>> $replyMedia
     */
    public function prepare(Discussion $discussion, ?CommentPost $firstPost, Collection $replies, array $replyMedia = [], bool $includeUpvotes = false): void
    {
        $this->media += $replyMedia;
        $posts = new Collection($replies->all());
        if ($firstPost !== null) {
            $posts->push($firstPost);
        }

        $this->loadCounts($discussion, $posts, $includeUpvotes);

        $missingBodies = new Collection();
        foreach ($posts as $post) {
            if (!$post instanceof CommentPost || !self::eligible($post) || isset($this->media[$post->id])) {
                continue;
            }

            $body = $this->payloadBody($post);
            if ($body !== null) {
                $this->media[$post->id] = PostMedia::schemaFields($body);
            } elseif (!in_array($post->id, $this->pagePostIds, true)) {
                $this->media[$post->id] = [];
                $missingBodies->push($post);
            }
        }

        $this->loadAuthors(array_merge([$discussion->user_id], $replies->pluck('user_id')->all()), $missingBodies->pluck('user_id')->all());
        $this->renderMissingBodies($discussion, $missingBodies);
    }

    /**
     * @param array<int|null> $ids
     * @param array<int|null> $renderAuthors
     */
    private function loadAuthors(array $ids, array $renderAuthors): void
    {
        $missing = [];
        foreach ($ids as $id) {
            if ($id !== null && $this->userAttributes($id) === null && !array_key_exists($id, $this->loadedUsers)) {
                $missing[] = $id;
            }
        }

        foreach ($renderAuthors as $id) {
            if ($id !== null && !array_key_exists($id, $this->loadedUsers)) {
                $missing[] = $id;
            }
        }

        if ($missing !== []) {
            $users = User::query()->whereVisibleTo($this->actor)->findMany(array_unique($missing))->keyBy('id');
            foreach ($missing as $id) {
                $this->loadedUsers[$id] = $users->get($id);
            }
        }
    }

    private function userAttributes(int $id): ?object
    {
        $attributes = $this->users[$id] ?? null;

        return is_string($attributes->displayName ?? null) && is_string($attributes->slug ?? null) ? $attributes : null;
    }

    /** @return array<string, string> */
    public function author(AuthorSchema $schema, ?int $id): array
    {
        if ($id === null) {
            return $schema->forUser(null);
        }

        $attributes = $this->userAttributes($id);
        if ($attributes !== null) {
            return $schema->forProfile($attributes->displayName, $attributes->slug);
        }

        $user = $this->loadedUsers[$id] ?? null;

        return $user === null ? $schema->unknown() : $schema->forUser($user);
    }

    /** @param Collection<int, Post> $posts */
    private function loadCounts(Discussion $discussion, Collection $posts, bool $includeUpvotes): void
    {
        $this->countsLikes = $this->extensionManager->isEnabled('flarum-likes');
        if ($this->countsLikes) {
            foreach ($posts as $post) {
                $likes = $this->posts[$post->id]->attributes->likesCount ?? null;
                if ($likes !== null) {
                    $post->setAttribute('likes_count', (int) $likes);
                }
            }
            $posts->filter(fn (Post $post) => $post->getAttribute('likes_count') === null)->loadCount('likes');
        }

        if ($includeUpvotes && $this->extensionManager->isEnabled('fof-gamification')) {
            foreach ($posts as $post) {
                if (!$post->relationLoaded('discussion')) {
                    $post->setRelation('discussion', $discussion);
                }
            }

            // The same checks fof/gamification applies before it shows a post's votes.
            $visible = $this->actor->can('canSeeVotes', $discussion)
                ? $posts->filter(fn (Post $post) => $this->actor->can('canSeeVotes', $post))
                : new Collection();

            foreach ($visible as $post) {
                $this->upvotesVisible[$post->id] = true;
            }

            $visible->filter(fn (Post $post) => $post->getAttribute('upvotes_count') === null)->loadCount('upvotes');
        }
    }

    /** The likes and upvotes the actor may see, or null when neither likes nor visible upvotes apply. */
    public function approvalCount(Post $post): ?int
    {
        $upvotes = isset($this->upvotesVisible[$post->id]) ? (int) $post->getAttribute('upvotes_count') : null;

        if ($this->countsLikes) {
            return (int) $post->getAttribute('likes_count') + (int) $upvotes;
        }

        return $upvotes;
    }

    /** @param Collection<int, CommentPost> $posts */
    private function renderMissingBodies(Discussion $discussion, Collection $posts): void
    {
        $renderable = $posts->map(function (CommentPost $post) use ($discussion) {
            $model = clone $post;
            $model->setRelation('discussion', $discussion);
            $model->setRelation('user', $model->user_id === null ? null : $this->loadedUsers[$model->user_id] ?? null);

            return $model;
        });

        $renderable->load($this->mentionRelations($this->actor));
        foreach ($renderable as $post) {
            try {
                $this->media[$post->id] = PostMedia::schemaFields($post->formatContent($this->request?->get()));
            } catch (\Exception $exception) {
                $this->log->report($exception);
            }
        }
    }

    /** @return array<string, mixed> */
    public function media(Post $post): array
    {
        return $this->media[$post->id] ?? [];
    }
}
