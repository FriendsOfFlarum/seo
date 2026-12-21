<?php

/*
 * This file is part of fof/seo.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace FoF\Seo\Formatter;

use Flarum\Foundation\Application;
use Flarum\Settings\SettingsRepositoryInterface;
use Psr\Http\Message\ServerRequestInterface as Request;
use s9e\TextFormatter\Renderer;
use s9e\TextFormatter\Utils;

class FormatLinks
{
    protected string $internalDomain = '';

    /**
     * @var array<int, string> List of allowed domains to follow
     */
    protected array $doFollowList = [];

    /**
     * The formatter is built for every post rendered, so the normalised list is
     * kept for as long as the stored value is unchanged.
     *
     * @var array{0: string, 1: array<int, string>}|null
     */
    private static ?array $normalized = null;

    public function __construct(
        protected readonly Application $app,
        protected readonly SettingsRepositoryInterface $settings,
    ) {
        $this->internalDomain = $this->urlToDomain($this->app->url());
        $this->doFollowList = array_filter(array_merge($this->getDoFollowList(), [$this->withoutWww($this->internalDomain)]));
    }

    /**
     * @param Renderer     $renderer
     * @param mixed        $context
     * @param string       $xml
     * @param Request|null $request
     *
     * @return string
     */
    public function __invoke(Renderer $renderer, mixed $context, string $xml, ?Request $request = null): string
    {
        return Utils::replaceAttributes($xml, 'URL', function (array $attributes): array {
            // This runs on stored XML, which is not parsed again when it renders.
            // A URL tag with no url (imported or legacy markup) is treated as a
            // link to an unknown site rather than failing every page showing it.
            $url = $attributes['url'] ?? '';

            $domain = $this->isRelativeToForum($url)
                ? $this->internalDomain
                : $this->urlToDomain($url);

            // Do-follow domains (the forum itself + the configured allow-list)
            // should pass ranking signals, so they get neither `nofollow` nor
            // `ugc` (Google treats `ugc` as a nofollow hint too). Untrusted
            // user-generated links get both.
            $attributes['rel'] = $this->addNofollow($domain) ? 'ugc noopener nofollow' : 'noopener';

            // Open link in new tab
            if (!isset($attributes['target'])) {
                $attributes['target'] = $this->openInNewTab($domain) ? '_blank' : '_self';
            }

            return $attributes;
        });
    }

    /**
     * Do we need to add a nofollow to this link?
     */
    private function addNofollow(string $domain): bool
    {
        foreach ($this->doFollowList as $followed) {
            if ($domain === $followed || str_ends_with($domain, '.'.$followed)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Is the link an internal link?
     */
    private function openInNewTab(string $domain): bool
    {
        return $this->withoutWww($this->internalDomain) !== $this->withoutWww($domain);
    }

    /**
     * Load the do-follow list.
     *
     * @return array<int, string>
     */
    public function getDoFollowList(): array
    {
        $raw = (string) $this->settings->get('seo_dofollow_domains', '');

        if (self::$normalized === null || self::$normalized[0] !== $raw) {
            $list = json_decode($raw, true);

            // Entries saved before the settings page normalised them may carry a
            // scheme, path, `www.`, capitals or a non-ASCII host.
            $domains = is_array($list) && array_is_list($list)
                ? array_map(fn ($entry) => is_string($entry) ? $this->normalizeDomain($entry) : '', $list)
                : [];

            self::$normalized = [$raw, array_values(array_filter($domains, fn (string $domain) => $domain !== ''))];
        }

        return self::$normalized[1];
    }

    /**
     * Is this URL a path on the forum itself?
     *
     * `[text](/d/123)` is how people link between discussions most of the
     * time. There is no host to match against the do-follow list, so without
     * this it read as a foreign site: the forum told search engines not to
     * follow its own links, and opened them in a new tab.
     */
    private function isRelativeToForum(string $url): bool
    {
        // A scheme with no host — `mailto:`, `tel:` — does not address a page
        // on this or any other site.
        if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $url)) {
            return false;
        }

        // `//evil.test/x` has no scheme but is absolute. Read as a path it
        // would look like one of ours, which is how a link off the forum could
        // be dressed up as a do-follow link on it.
        if (str_starts_with($url, '//')) {
            return false;
        }

        // A path-relative link like `d/1` resolves against whichever page it
        // is read on, which is not knowable here.
        return str_starts_with($url, '/');
    }

    private function urlToDomain(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) ? rtrim(strtolower($host), '.') : '';
    }

    /**
     * Reduce a do-follow entry to the form the settings page saves.
     */
    private function normalizeDomain(string $entry): string
    {
        $entry = trim($entry);

        if ($entry === '') {
            return '';
        }

        if (!preg_match('~^[a-z][a-z0-9+.-]*://~i', $entry)) {
            $entry = 'http://'.ltrim($entry, '/');
        }

        $domain = $this->urlToDomain($entry);

        if (preg_match('/[^\x00-\x7F]/', $domain) && function_exists('idn_to_ascii')) {
            $domain = idn_to_ascii($domain, 0, INTL_IDNA_VARIANT_UTS46) ?: '';
        }

        return $this->withoutWww($domain);
    }

    /**
     * Repeated, as the settings page does, but never down to a bare suffix such as `com`.
     */
    private function withoutWww(string $domain): string
    {
        while (str_starts_with($domain, 'www.') && str_contains(substr($domain, 4), '.')) {
            $domain = substr($domain, 4);
        }

        return $domain;
    }
}
