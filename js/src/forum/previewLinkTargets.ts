import app from 'flarum/forum/app';
import { extend } from 'flarum/common/extend';
import ComposerPostPreview from 'flarum/forum/components/ComposerPostPreview';

/**
 * The tab a link opens in, as `FoF\Seo\Formatter\FormatLinks` decides it for a
 * rendered post: one on the forum's own host opens in place, any other in a
 * new tab.
 */
export function linkTarget(href: string | null, forumUrl: string): '_blank' | '_self' {
  return withoutWww(hostOf(forumUrl)) === withoutWww(linkHost(href ?? '')) ? '_self' : '_blank';
}

function linkHost(href: string): string {
  // A path on the forum; `//host/…` is absolute, and a scheme with no host
  // (`mailto:`) or a path-relative link addresses no page of ours.
  if (href.startsWith('/') && !href.startsWith('//')) {
    return hostOf(app.forum.attribute<string>('baseUrl'));
  }

  return href.startsWith('//') ? hostOf('http:' + href) : hostOf(href);
}

function hostOf(url: string): string {
  try {
    return new URL(url).hostname.toLowerCase().replace(/\.+$/, '');
  } catch {
    return '';
  }
}

function withoutWww(host: string): string {
  while (host.startsWith('www.') && host.slice(4).includes('.')) {
    host = host.slice(4);
  }

  return host;
}

// Web addresses and relative links. Another scheme, like an email address's
// `mailto:`, comes from a tag other than URL, which FormatLinks leaves alone.
const WEB_LINK = /^(https?:|(?![a-z][a-z0-9+.-]*:))/i;

function setTargets(element: HTMLElement) {
  const forumUrl = app.forum.attribute<string>('baseUrl');

  for (const link of Array.from(element.querySelectorAll('a'))) {
    // The preview removes a target its new markup lacks whenever it updates a
    // link, so one still here was rendered by the formatter or set below for
    // the same address.
    if (link.hasAttribute('target')) continue;

    const href = link.getAttribute('href') ?? '';

    if (WEB_LINK.test(href) && linkTarget(href, forumUrl) === '_blank') {
      link.setAttribute('target', '_blank');
    }
  }
}

/**
 * FormatLinks runs only when the server renders a post, never on the preview
 * the browser renders while it is written.
 */
export default function extendComposerPostPreview() {
  // `target` is observed because a preview update can remove it.
  extend(ComposerPostPreview.prototype, 'oncreate', function (this: ComposerPostPreview & { seoLinkObserver?: MutationObserver }) {
    const element = this.element as HTMLElement;

    this.seoLinkObserver = new MutationObserver(() => setTargets(element));
    this.seoLinkObserver.observe(element, { childList: true, subtree: true, attributes: true, attributeFilter: ['href', 'target'] });

    setTargets(element);
  });

  extend(ComposerPostPreview.prototype, 'onremove', function (this: ComposerPostPreview & { seoLinkObserver?: MutationObserver }) {
    this.seoLinkObserver?.disconnect();
  });
}
