<?php

/*
 * This file is part of fof/seo.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace FoF\Seo\Tests\unit\Formatter;

use Flarum\Foundation\Application;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\Testing\unit\TestCase;
use FoF\Seo\Formatter\FormatLinks;
use Mockery as m;
use PHPUnit\Framework\Attributes\DataProvider;
use s9e\TextFormatter\Renderer;

class FormatLinksTest extends TestCase
{
    public function tearDown(): void
    {
        m::close();
        parent::tearDown();
    }

    /**
     * The do-follow list always contains the forum's own domain, so links
     * pointing to it should not receive a nofollow.
     */
    public function test_internal_link_does_not_get_nofollow(): void
    {
        $formatter = $this->makeFormatter(forumUrl: 'https://forum.example.com', doFollow: []);

        $xml = '<t><URL url="https://forum.example.com/d/1">link</URL></t>';

        $result = $formatter->__invoke(m::mock(Renderer::class), null, $xml);

        // Do-follow links (the forum's own domain) must pass ranking signals:
        // no `nofollow`, and no `ugc` (which Google also treats as nofollow).
        $this->assertStringContainsString('rel="noopener"', $result);
        $this->assertStringNotContainsString('ugc', $result);
        $this->assertStringNotContainsString('nofollow', $result);
    }

    /**
     * External links on a domain not in the do-follow list receive `ugc` and
     * `nofollow` (untrusted user-generated content).
     */
    public function test_external_link_gets_nofollow(): void
    {
        $formatter = $this->makeFormatter(forumUrl: 'https://forum.example.com', doFollow: []);

        $xml = '<t><URL url="https://external.test/path">link</URL></t>';

        $result = $formatter->__invoke(m::mock(Renderer::class), null, $xml);

        $this->assertStringContainsString('rel="ugc noopener nofollow"', $result);
    }

    /**
     * Domains on the do-follow list must pass ranking signals — no `nofollow`
     * and no `ugc` (GH #113).
     */
    public function test_dofollow_listed_external_link_does_not_get_nofollow(): void
    {
        $formatter = $this->makeFormatter(
            forumUrl: 'https://forum.example.com',
            doFollow: ['trusted.test'],
        );

        $xml = '<t><URL url="https://trusted.test/page">link</URL></t>';

        $result = $formatter->__invoke(m::mock(Renderer::class), null, $xml);

        $this->assertStringContainsString('rel="noopener"', $result);
        $this->assertStringNotContainsString('ugc', $result);
        $this->assertStringNotContainsString('nofollow', $result);
    }

    /**
     * External links open in a new tab.
     */
    public function test_external_link_opens_in_new_tab(): void
    {
        $formatter = $this->makeFormatter(forumUrl: 'https://forum.example.com', doFollow: []);

        $xml = '<t><URL url="https://external.test/path">link</URL></t>';

        $result = $formatter->__invoke(m::mock(Renderer::class), null, $xml);

        $this->assertStringContainsString('target="_blank"', $result);
    }

    /**
     * Internal links stay in the same tab.
     */
    public function test_internal_link_stays_in_same_tab(): void
    {
        $formatter = $this->makeFormatter(forumUrl: 'https://forum.example.com', doFollow: []);

        $xml = '<t><URL url="https://forum.example.com/d/1">link</URL></t>';

        $result = $formatter->__invoke(m::mock(Renderer::class), null, $xml);

        $this->assertStringContainsString('target="_self"', $result);
    }

    /**
     * A sibling of the forum's host is another site: only the forum's own host
     * and its subdomains are followed without being listed.
     */
    public function test_different_subdomain_of_same_second_level_domain_is_treated_as_external(): void
    {
        $formatter = $this->makeFormatter(forumUrl: 'https://forum.example.com', doFollow: []);

        $xml = '<t><URL url="https://www.example.com/page">link</URL></t>';

        $result = $formatter->__invoke(m::mock(Renderer::class), null, $xml);

        $this->assertStringContainsString('nofollow', $result);
    }

    /**
     * A link written as a path is a link to this forum.
     *
     * `[text](/d/123)` is how people link between discussions most of the
     * time. It has no host, so matching on the domain alone read it as a
     * foreign site and gave it `nofollow` — the forum telling search engines
     * not to follow its own links — and sent it to a new tab.
     */
    public function test_relative_link_is_internal(): void
    {
        $formatter = $this->makeFormatter(forumUrl: 'https://forum.example.com', doFollow: []);

        $xml = '<t><URL url="/d/25182">FriendsOfFlarum OAuth</URL></t>';

        $result = $formatter->__invoke(m::mock(Renderer::class), null, $xml);

        $this->assertStringContainsString('rel="noopener"', $result);
        $this->assertStringNotContainsString('ugc', $result);
        $this->assertStringNotContainsString('nofollow', $result);
    }

    /**
     * A relative link stays in the tab the reader is already in.
     */
    public function test_relative_link_stays_in_same_tab(): void
    {
        $formatter = $this->makeFormatter(forumUrl: 'https://forum.example.com', doFollow: []);

        $xml = '<t><URL url="/d/25182">link</URL></t>';

        $result = $formatter->__invoke(m::mock(Renderer::class), null, $xml);

        $this->assertStringContainsString('target="_self"', $result);
        $this->assertStringNotContainsString('target="_blank"', $result);
    }

    /**
     * A protocol-relative link is absolute, and is not ours.
     *
     * `//evil.test/d/1` has no scheme, but it is not a path on this forum —
     * read as one it would look like it, which is how a link off the forum
     * could be dressed up as a do-follow link on it.
     */
    public function test_protocol_relative_link_is_external(): void
    {
        $formatter = $this->makeFormatter(forumUrl: 'https://forum.example.com', doFollow: []);

        $xml = '<t><URL url="//evil.test/d/1">link</URL></t>';

        $result = $formatter->__invoke(m::mock(Renderer::class), null, $xml);

        $this->assertStringContainsString('nofollow', $result);
    }

    /**
     * A `mailto:` link is not a page on the forum, and not a page anywhere.
     */
    public function test_mailto_link_is_not_treated_as_internal(): void
    {
        $formatter = $this->makeFormatter(forumUrl: 'https://forum.example.com', doFollow: []);

        $xml = '<t><URL url="mailto:someone@example.com">mail</URL></t>';

        $result = $formatter->__invoke(m::mock(Renderer::class), null, $xml);

        $this->assertStringContainsString('nofollow', $result);
    }

    /**
     * Explicit target attributes on the source XML should be preserved, not overwritten.
     */
    public function test_existing_target_attribute_is_preserved(): void
    {
        $formatter = $this->makeFormatter(forumUrl: 'https://forum.example.com', doFollow: []);

        $xml = '<t><URL url="https://external.test/" target="_custom">link</URL></t>';

        $result = $formatter->__invoke(m::mock(Renderer::class), null, $xml);

        $this->assertStringContainsString('target="_custom"', $result);
        $this->assertStringNotContainsString('target="_blank"', $result);
    }

    /**
     * Stored XML is not re-validated at render time, so a URL tag from imported
     * markup can lack its url. It must not take the post down (issue #192).
     */
    public function test_url_tag_without_url_is_treated_as_external(): void
    {
        $formatter = $this->makeFormatter(forumUrl: 'https://forum.example.com', doFollow: []);

        $xml = '<t><URL>link</URL></t>';
        $result = $formatter->__invoke(m::mock(Renderer::class), null, $xml);

        $this->assertStringContainsString('rel="ugc noopener nofollow"', $result);
        $this->assertStringContainsString('target="_blank"', $result);
    }

    /**
     * When the do-follow settings string is empty JSON/null, the list falls
     * back to an empty array (plus the internal domain).
     */
    public function test_empty_dofollow_setting_does_not_error(): void
    {
        $formatter = $this->makeFormatter(forumUrl: 'https://forum.example.com', doFollow: null);

        $this->assertEquals(['forum.example.com'], $formatter->getDoFollowList() + ['forum.example.com']);
    }

    /**
     * A listed domain covers itself and its subdomains, whatever the number
     * of labels, and nothing that merely ends in the same characters.
     *
     * @return array<string, array{list<mixed>, string, bool}>
     */
    public static function doFollowMatches(): array
    {
        return [
            'subdomain of a listed domain'       => [['flarum.org'], 'https://docs.flarum.org/x', true],
            'www of a listed domain'             => [['flarum.org'], 'https://www.flarum.org/x', true],
            'three-label domain'                 => [['bbc.co.uk'], 'https://www.bbc.co.uk/news', true],
            'sibling under a shared suffix'      => [['bbc.co.uk'], 'https://other.co.uk/', false],
            'listed subdomain'                   => [['docs.flarum.org'], 'https://docs.flarum.org/x', true],
            'parent of a listed subdomain'       => [['docs.flarum.org'], 'https://flarum.org/x', false],
            'other subdomain of listed one'      => [['docs.flarum.org'], 'https://blog.flarum.org/x', false],
            'same ending, different domain'      => [['flarum.org'], 'https://evilflarum.org/x', false],
            'mixed-case link host'               => [['flarum.org'], 'https://Docs.Flarum.ORG/x', true],
            'entry saved before normalizing'     => [['https://www.Flarum.org/path'], 'https://flarum.org/x', true],
            'entry with a trailing dot'          => [['flarum.org.'], 'https://flarum.org/x', true],
            'subdomain of the forum'             => [[], 'https://cdn.forum.example.com/x', true],
            'non-string entries are ignored'     => [[['flarum.org'], 42, null], 'https://flarum.org/x', false],
            'repeated www, as the page saves it' => [['www.www.example.org'], 'https://example.org/x', true],
            'www is not stripped to a suffix'    => [['www.com'], 'https://other.com/x', false],
            'unicode entry, punycoded link'      => [['bücher.de'], 'https://xn--bcher-kva.de/x', true],
        ];
    }

    /**
     * @param list<mixed> $doFollow
     */
    #[DataProvider('doFollowMatches')]
    public function test_dofollow_matching(array $doFollow, string $url, bool $followed): void
    {
        $formatter = $this->makeFormatter(forumUrl: 'https://forum.example.com', doFollow: $doFollow);

        $result = $formatter->__invoke(m::mock(Renderer::class), null, '<t><URL url="'.htmlspecialchars($url).'">link</URL></t>');

        $this->assertStringContainsString($followed ? 'rel="noopener"' : 'rel="ugc noopener nofollow"', $result);
    }

    /**
     * Only the forum's own host stays in the tab; its subdomains are other sites.
     */
    public function test_subdomain_of_the_forum_opens_in_new_tab(): void
    {
        $formatter = $this->makeFormatter(forumUrl: 'https://forum.example.com', doFollow: []);

        $result = $formatter->__invoke(m::mock(Renderer::class), null, '<t><URL url="https://cdn.forum.example.com/x">link</URL></t>');

        $this->assertStringContainsString('target="_blank"', $result);
    }

    /**
     * `www.` in front of the forum's host, or missing from it, is the same forum.
     *
     * @return array<string, array{string, string}>
     */
    public static function forumHostVariants(): array
    {
        return [
            'www link, bare forum' => ['https://example.com', 'https://www.example.com/d/1'],
            'bare link, www forum' => ['https://www.example.com', 'https://example.com/d/1'],
        ];
    }

    #[DataProvider('forumHostVariants')]
    public function test_www_variant_of_the_forum_is_internal(string $forumUrl, string $url): void
    {
        $formatter = $this->makeFormatter(forumUrl: $forumUrl, doFollow: []);

        $result = $formatter->__invoke(m::mock(Renderer::class), null, '<t><URL url="'.$url.'">link</URL></t>');

        $this->assertStringContainsString('rel="noopener"', $result);
        $this->assertStringContainsString('target="_self"', $result);
    }

    public function test_a_stored_object_is_not_a_list(): void
    {
        $formatter = $this->makeFormatter(forumUrl: 'https://forum.example.com', doFollow: null, raw: '{"old":"trusted.test"}');

        $result = $formatter->__invoke(m::mock(Renderer::class), null, '<t><URL url="https://trusted.test/">link</URL></t>');

        $this->assertStringContainsString('rel="ugc noopener nofollow"', $result);
    }

    public function test_mixed_case_forum_host_is_internal(): void
    {
        $formatter = $this->makeFormatter(forumUrl: 'https://forum.example.com', doFollow: []);

        $result = $formatter->__invoke(m::mock(Renderer::class), null, '<t><URL url="https://Forum.Example.com/d/1">link</URL></t>');

        $this->assertStringContainsString('rel="noopener"', $result);
        $this->assertStringContainsString('target="_self"', $result);
    }

    /**
     * @param list<mixed>|null $doFollow null simulates an unset setting
     */
    private function makeFormatter(string $forumUrl, ?array $doFollow, ?string $raw = null): FormatLinks
    {
        $app = m::mock(Application::class);
        $app->shouldReceive('url')->andReturn($forumUrl);

        $settings = m::mock(SettingsRepositoryInterface::class);
        $settings->shouldReceive('get')
            ->with('seo_dofollow_domains', '')
            ->andReturn($raw ?? ($doFollow === null ? '' : json_encode($doFollow)));

        return new FormatLinks($app, $settings);
    }
}
