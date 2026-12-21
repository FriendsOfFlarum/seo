import bootstrapAdmin from '@flarum/jest-config/src/bootstrap/admin';
import { legacyTab } from '../../../src/admin/Pages/SettingsPage';

beforeAll(() => bootstrapAdmin());

it.each([
  ['settings', undefined, 'search'],
  ['sitemap', undefined, 'health'],
  ['ssl', undefined, 'health'],
  [undefined, 'search-engines', 'search-engines'],
  [undefined, 'settings', 'search'],
  [undefined, 'ssl', 'health'],
])('sends ?tab=%p&page=%p to %p', (tab, page, expected) => {
  expect(legacyTab(tab, page)).toBe(expected);
});

it.each([
  [undefined, undefined],
  ['health', undefined],
  ['search', undefined],
  ['search-engines', undefined],
  ['health', 'ssl'],
  ['constructor', undefined],
  ['__proto__', undefined],
])('leaves ?tab=%p&page=%p alone', (tab, page) => {
  expect(legacyTab(tab, page)).toBeUndefined();
});
