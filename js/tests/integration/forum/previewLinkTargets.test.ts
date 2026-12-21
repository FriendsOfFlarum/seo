import { jest } from '@jest/globals';
import bootstrapForum from '@flarum/jest-config/src/bootstrap/forum';
import app from 'flarum/forum/app';
import ComposerPostPreview from 'flarum/forum/components/ComposerPostPreview';
import Stream from 'flarum/common/utils/Stream';
import m from 'mithril';
import extendComposerPostPreview, { linkTarget } from '../../../src/forum/previewLinkTargets';

const FORUM = 'https://forum.example.com';

beforeAll(() => {
  bootstrapForum();
  app.initializers.add('fof-seo', extendComposerPostPreview);
  app.boot();
});

beforeEach(() => {
  const attribute = app.forum.attribute.bind(app.forum);
  jest.spyOn(app.forum, 'attribute').mockImplementation(((key: string) => (key === 'baseUrl' ? FORUM : attribute(key))) as any);
});

afterEach(() => jest.restoreAllMocks());

it.each([
  ['https://example.org/page', '_blank'],
  ['https://forum.example.com/d/1', '_self'],
  ['https://www.forum.example.com/d/1', '_self'],
  ['https://FORUM.example.com./d/1', '_self'],
  ['/d/1', '_self'],
  ['//evil.test/d/1', '_blank'],
  ['https://forum.example.com.evil.test/', '_blank'],
  ['https://sub.forum.example.com/', '_blank'],
  ['d/1', '_blank'],
  ['', '_blank'],
])('opens %s in %s, as the rendered post does', (href, target) => {
  expect(linkTarget(href, FORUM)).toBe(target);
});

describe('the composer preview', () => {
  let root: HTMLElement;
  let content: Stream<string>;

  // Updates the preview the way s9e.TextFormatter.preview() does where it
  // matters here: nodes are reused by position, text is updated in place, and
  // an attribute the new markup lacks is removed from the reused element.
  function sync(current: Node, next: Node) {
    if (current.nodeType === Node.TEXT_NODE && next.nodeType === Node.TEXT_NODE) {
      if (current.nodeValue !== next.nodeValue) current.nodeValue = next.nodeValue;
      return;
    }

    if (current.nodeName !== next.nodeName || current.nodeType !== Node.ELEMENT_NODE) {
      current.parentNode!.replaceChild(next.cloneNode(true), current);
      return;
    }

    const el = current as Element;
    const want = next as Element;

    for (const { name } of Array.from(el.attributes)) if (!want.hasAttribute(name)) el.removeAttribute(name);
    for (const { name, value } of Array.from(want.attributes)) if (el.getAttribute(name) !== value) el.setAttribute(name, value);

    syncChildren(el, want);
  }

  function syncChildren(el: Node, want: Node) {
    const next = Array.from(want.childNodes);

    next.forEach((child, i) => (el.childNodes[i] ? sync(el.childNodes[i], child) : el.appendChild(child.cloneNode(true))));
    while (el.childNodes.length > next.length) el.removeChild(el.lastChild!);
  }

  function preview(text: string, element: HTMLElement) {
    const next = document.createElement('div');
    next.innerHTML = text;
    syncChildren(element, next);
  }

  beforeEach(() => {
    jest.useFakeTimers();
    (globalThis as any).s9e = { TextFormatter: { preview } };
    content = Stream('');
    root = document.createElement('div');
    document.body.appendChild(root);
  });

  afterEach(() => {
    m.mount(root, null);
    root.remove();
    jest.useRealTimers();
  });

  const mount = () => m.mount(root, { view: () => m(ComposerPostPreview, { composer: { isVisible: () => true, fields: { content } } }) });
  const targets = () => Array.from(root.querySelectorAll('a')).map((a) => [a.getAttribute('href'), a.getAttribute('target')]);
  const settle = async () => {
    jest.advanceTimersByTime(60);
    await Promise.resolve();
  };

  it('opens links off the forum in a new tab and leaves its own as they are', async () => {
    content('<p><a href="https://example.org/page">out</a> <a href="https://forum.example.com/d/1">in</a></p>');
    mount();
    await settle();

    expect(targets()).toEqual([
      ['https://example.org/page', '_blank'],
      ['https://forum.example.com/d/1', null],
    ]);
  });

  it('keeps the new tab while the text around a link is edited', async () => {
    content('<p>See <a href="https://example.org/page">link</a></p>');
    mount();
    await settle();

    content('<p>Now see <a href="https://example.org/page">link</a></p>');
    await settle();

    expect(targets()).toEqual([['https://example.org/page', '_blank']]);
  });

  it('follows a link whose address changes while typing', async () => {
    content('<p><a href="https://example.org/page">link</a></p>');
    mount();
    await settle();

    content('<p><a href="https://forum.example.com/d/1">link</a></p>');
    await settle();

    expect(targets()).toEqual([['https://forum.example.com/d/1', null]]);
  });

  it.each([['guide#installation'], ['page?at=10:30'], ['#section']])('opens the relative link %s in a new tab, as the saved post does', async (href) => {
    content(`<p><a href="${href}">link</a></p>`);
    mount();
    await settle();

    expect(targets()).toEqual([[href, '_blank']]);
  });

  it('leaves email links alone, as FormatLinks only handles URL tags', async () => {
    content('<p><a href="mailto:someone@example.org">someone@example.org</a></p>');
    mount();
    await settle();

    expect(targets()).toEqual([['mailto:someone@example.org', null]]);
  });

  it('leaves a target the formatter rendered itself, even on a reused link', async () => {
    content('<p><a href="https://example.org/page">link</a></p>');
    mount();
    await settle();

    content('<p><a href="https://forum.example.com/assets/files/a.pdf" target="_blank">file</a></p>');
    await settle();

    expect(targets()).toEqual([['https://forum.example.com/assets/files/a.pdf', '_blank']]);

    content('<p><a href="https://example.org/page" target="_top">link</a></p>');
    await settle();

    expect(targets()).toEqual([['https://example.org/page', '_top']]);
  });
});
