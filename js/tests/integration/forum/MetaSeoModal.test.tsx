import { jest } from '@jest/globals';
import bootstrapForum from '@flarum/jest-config/src/bootstrap/forum';
import app from 'flarum/forum/app';
import ModalManagerState from 'flarum/common/states/ModalManagerState';
import mq from 'mithril-query';
import Select from 'flarum/common/components/Select';
import MetaSeoModal from '../../../src/common/Components/MetaSeoModal';
import SeoMeta from '../../../src/common/Models/SeoMeta';
import loadTranslations from '../loadTranslations';

beforeAll(() => {
  bootstrapForum();
  loadTranslations();
  app.boot();
});

function render(attributes: Record<string, unknown>) {
  const meta = new SeoMeta({ type: 'seoMeta', id: '1', attributes: { autoUpdateData: false, ...attributes } } as any, app.store);

  return mq(MetaSeoModal, { object: { seoMeta: () => meta }, state: new ModalManagerState(), animateShow: () => {}, animateHide: () => {} });
}

const placeholders = (out: any) => out.find('textarea').map((textarea: HTMLTextAreaElement) => textarea.placeholder);

it('suggests the page description in the custom X and Open Graph descriptions alike', () => {
  const description = 'A discussion about baking bread at home.';
  const out = render({ description, twitterDescription: '', openGraphDescription: '' });

  // Meta description, keywords, X description, Open Graph description.
  expect(placeholders(out).slice(-2)).toEqual([description, description]);
});

it('closes when the meta of an object cannot be loaded', async () => {
  const find = jest.spyOn(app.store, 'find').mockRejectedValue(new Error('Not found'));
  const animateHide = jest.fn();

  mq(MetaSeoModal, { objectType: 'widgets', objectId: 1, state: new ModalManagerState(), animateShow: () => {}, animateHide });
  await new Promise((resolve) => setTimeout(resolve));

  expect(find).toHaveBeenCalledWith('seo_meta', 'widgets-1');
  expect(animateHide).toHaveBeenCalled();

  find.mockRestore();
});

describe('include replies', () => {
  const meta = (attributes: Record<string, unknown>) =>
    new SeoMeta({ type: 'seoMeta', id: '1', attributes: { objectType: 'discussions', autoUpdateData: true, ...attributes } } as any, app.store);

  const open = (seoMeta: SeoMeta) =>
    mq(MetaSeoModal, { object: { seoMeta: () => seoMeta }, state: new ModalManagerState(), animateShow: () => {}, animateHide: () => {} });

  // mithril-query's setValue() hands core's Select its old value, so call its handler.
  function select(out: any, value: string) {
    const find = (node: any): any => {
      if (!node || typeof node !== 'object') return null;
      if (Array.isArray(node)) return node.map(find).find(Boolean);
      if (node.tag === Select) return node;
      return find(node.instance) ?? find(node.children);
    };

    find(out.rootEl.vnodes).attrs.onchange(value);
    out.redraw();
  }

  it.each([
    [null, 'default'],
    [true, 'include'],
    [false, 'exclude'],
  ])('shows a stored %s as "%s"', (includeReplies, value) => {
    const out = open(meta({ includeReplies }));

    expect(out.first('.SeoIncludeReplies select').getAttribute('value')).toBe(value);
  });

  it.each([
    ['include', true],
    ['exclude', false],
    ['default', null],
  ])('saves "%s" as %s, with automatic updates left on', (value, includeReplies) => {
    const seoMeta = meta({ includeReplies: includeReplies === null ? true : null });
    const save = jest.spyOn(seoMeta, 'save').mockResolvedValue(undefined as any);
    const out = open(seoMeta);

    select(out, value);
    out.trigger('form', 'submit');

    expect(save).toHaveBeenCalledWith(expect.objectContaining({ includeReplies, autoUpdateData: true }));
  });

  it('is only offered for discussions', () => {
    expect(open(meta({ objectType: 'tags' })).find('.SeoIncludeReplies')).toHaveLength(0);
  });
});
