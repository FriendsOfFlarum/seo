import { jest } from '@jest/globals';
import bootstrapAdmin from '@flarum/jest-config/src/bootstrap/admin';
import app from 'flarum/admin/app';
import FormGroup from 'flarum/common/components/FormGroup';
import Stream from 'flarum/common/utils/Stream';
import mq from 'mithril-query';
import DoFollowDomains, { forumHost, normalizeDomain } from '../../../src/admin/components/Forms/DoFollowDomains';
import extendFormGroup, { DOFOLLOW_DOMAINS_TYPE } from '../../../src/admin/extenders/extendFormGroup';
import loadTranslations from '../loadTranslations';

beforeAll(() => {
  bootstrapAdmin();
  loadTranslations();
  app.initializers.add('fof-seo', extendFormGroup);
  app.boot();
});

beforeEach(() => {
  const attribute = app.forum.attribute.bind(app.forum);
  jest.spyOn(app.forum, 'attribute').mockImplementation(((key: string) => (key === 'baseUrl' ? 'https://forum.example.com' : attribute(key))) as any);
});

afterEach(() => jest.restoreAllMocks());

function render(stored?: string) {
  const setting = Stream<string>(stored ?? '[]');
  const out = mq(DoFollowDomains, { settingValue: setting, label: 'Do-follow domains', help: 'Help' });

  return { setting, out };
}

/** An event from the test DOM's own document, which `new Event()` isn't. */
function fire(el: HTMLElement, type: string, props: Record<string, unknown> = {}) {
  const event = el.ownerDocument.createEvent('Event');
  event.initEvent(type, true, true);
  Object.assign(event, props);
  el.dispatchEvent(event);
}

const row = (n: number) => `.FlarumSEO-DoFollowList-item:nth-child(${n + 1})`;
const values = (out: any) => out.find('input').map((input: HTMLInputElement) => input.value);

it.each([
  ['https://forum.example.com', 'forum.example.com'],
  ['https://community.example.co.uk:8443/forum', 'community.example.co.uk'],
  ['http://192.0.2.1:8080', '192.0.2.1'],
])('shows the full forum hostname from %s as always followed', (baseUrl, hostname) => {
  jest.spyOn(app.forum, 'attribute').mockReturnValue(baseUrl);

  expect(forumHost()).toBe(hostname);
});

it.each([
  ['flarum.org', 'flarum.org'],
  ['  Flarum.ORG ', 'flarum.org'],
  ['https://www.flarum.org/docs?x=1#y', 'flarum.org'],
  ['http://user@example.com:8080/', 'example.com'],
  ['flarum.org:8080', 'flarum.org'],
  ['localhost:3000/x', 'localhost'],
  ['//cdn.example.com', 'cdn.example.com'],
  ['example.com.', 'example.com'],
  ['www.www.example.com', 'example.com'],
  ['www.com', 'www.com'],
  ['bücher.de', 'xn--bcher-kva.de'],
  ['   ', ''],
  ['http://', ''],
])('reduces %p to the hostname links are compared with (%p)', (input, expected) => {
  expect(normalizeDomain(input)).toBe(expected);
});

it('lists the saved domains as editable rows', () => {
  const { out } = render('["flarum.org","github.com"]');

  expect(values(out)).toEqual(['forum.example.com', 'flarum.org', 'github.com', '']);
});

it.each([[''], ['not json'], ['{"a":1}']])('reads a stored %p as an empty list', (stored) => {
  const { out } = render(stored);

  expect(values(out).slice(1, -1)).toEqual([]);
});

it('drops stored entries that are not strings', () => {
  const { out } = render('["flarum.org",3]');

  expect(values(out).slice(1, -1)).toEqual(['flarum.org']);
});

it('adds a typed domain to the page setting, normalised', () => {
  const { out, setting } = render('["flarum.org"]');

  out.setValue('.FlarumSEO-DoFollowList-new input', 'https://www.GitHub.com/');

  expect(setting()).toBe('["flarum.org","github.com"]');
  expect(out.first('.FlarumSEO-DoFollowList-new input').value).toBe('');
});

it('adds a typed domain with Enter or the add button', () => {
  const { out, setting } = render();

  const input = out.first('.FlarumSEO-DoFollowList-new input');
  input.value = 'flarum.org';
  out.trigger('.FlarumSEO-DoFollowList-new input', 'input');
  fire(input, 'keydown', { key: 'Enter' });
  out.redraw();
  expect(setting()).toBe('["flarum.org"]');

  input.value = 'github.com';
  out.trigger('.FlarumSEO-DoFollowList-new input', 'input');
  out.click('.FlarumSEO-DoFollowList-new button');
  expect(setting()).toBe('["flarum.org","github.com"]');
});

it('lets other keys through to the new-domain field', () => {
  const { out } = render();
  const input = out.first('.FlarumSEO-DoFollowList-new input');

  for (const key of ['a', 'Tab', 'Backspace']) {
    const event = input.ownerDocument.createEvent('Event');
    event.initEvent('keydown', true, true);
    Object.assign(event, { key });
    input.dispatchEvent(event);

    expect(event.defaultPrevented).toBe(false);
  }
});

it('does not add a domain that is already listed or empty', () => {
  const { out, setting } = render('["flarum.org"]');

  for (const typed of ['www.flarum.org', '  ']) {
    const input = out.first('.FlarumSEO-DoFollowList-new input');
    input.value = typed;
    out.trigger('.FlarumSEO-DoFollowList-new input', 'input');
    out.should.have('.FlarumSEO-DoFollowList-new button[disabled]');
  }

  expect(setting()).toBe('["flarum.org"]');
});

it('removes a domain', () => {
  const { out, setting } = render('["flarum.org","github.com"]');

  out.click(`${row(1)} button`);

  expect(setting()).toBe('["github.com"]');
});

it('normalises an edited domain and drops it when emptied', () => {
  const { out, setting } = render('["flarum.org","github.com"]');

  out.setValue(`${row(1)} input`, 'HTTPS://Docs.Flarum.org/');
  expect(setting()).toBe('["docs.flarum.org","github.com"]');

  out.setValue(`${row(1)} input`, '');
  expect(setting()).toBe('["github.com"]');
});

it('keeps a row while its text is cleared to be retyped', () => {
  const { out, setting } = render('["flarum.org"]');

  out.first(`${row(1)} input`).value = '';
  out.trigger(`${row(1)} input`, 'input');

  expect(setting()).toBe('[""]');
  expect(out.find('input')).toHaveLength(3);
});

it('removes only the cleared row when its remove button ends the edit', () => {
  const { out, setting } = render('["flarum.org","github.com"]');

  out.first(`${row(1)} input`).value = '';
  out.trigger(`${row(1)} input`, 'input');
  // Clicking the button blurs the field first, so the edit ends before the click lands.
  // Dispatched on the elements directly, so no redraw runs in between: mithril-query would redraw.
  fire(out.first(`${row(1)} input`), 'change');
  fire(out.first(`${row(1)} button`), 'click');

  expect(setting()).toBe('["github.com"]');
});

it('is what a setting of its type renders on a settings page', () => {
  const stream = Stream<string>('["flarum.org"]');
  const out = mq(FormGroup, { type: DOFOLLOW_DOMAINS_TYPE, stream, label: 'Do-follow domains', help: 'Help' });

  out.setValue('.FlarumSEO-DoFollowList-new input', 'github.com');

  expect(stream()).toBe('["flarum.org","github.com"]');
});
