import bootstrapAdmin from '@flarum/jest-config/src/bootstrap/admin';
import app from 'flarum/admin/app';
import mq from 'mithril-query';
import sitemapSettings from '../../../src/admin/sitemapSettings';
import loadTranslations from '../loadTranslations';

const EXCLUDE_USERS = 'fof-sitemap.excludeUsers';
const USER_MINIMUM = 'fof-sitemap.model.user.comments.minimum_item_threshold';

beforeAll(() => {
  bootstrapAdmin();
  loadTranslations();

  // Stands in for fof/sitemap 3.3.0, whose extenders run before FoF SEO's.
  app.beforeMount(() => {
    app.registry
      .for('fof-sitemap')
      .registerSetting(
        { setting: EXCLUDE_USERS, type: 'boolean', label: 'Leave user profiles out', help: 'Profiles are left out', section: 'profiles' },
        100
      )
      .registerSetting(
        Object.assign(() => <div className="sitemap-user-minimum" />, { section: 'profiles' }),
        90,
        USER_MINIMUM
      );
  });
  sitemapSettings.extend(app, { name: 'fof-seo', exports: {} } as any);

  app.boot();
});

const settings = () => app.registry.getSettings('fof-sitemap') as any[];

/** Builds each setting as AdminPage.buildSettingComponent does: callbacks run with the page as `this`. */
function renderProfiles(noindexProfiles: unknown) {
  app.data.settings.seo_noindex_profiles = noindexProfiles as string;

  const page: any = {
    buildSettingComponent(entry: any) {
      return typeof entry === 'function' ? entry.call(page) : <div className="sitemap-setting" data-setting={entry.setting} />;
    },
  };

  return mq({ view: () => <div>{settings().map((setting) => page.buildSettingComponent(setting))}</div> });
}

describe("fof/sitemap's profile settings", () => {
  it('stay keyed by their setting names, in their section', () => {
    expect(settings().map((setting) => setting.setting)).toEqual([EXCLUDE_USERS, USER_MINIMUM]);
    expect(settings().every((setting) => setting.section === 'profiles')).toBe(true);
  });

  it.each([[true], ['1']])('show the note instead when profiles are noindexed (%p)', (value) => {
    const out = renderProfiles(value);

    out.should.not.have('.sitemap-setting');
    out.should.not.have('.sitemap-user-minimum');
    out.should.have(`.helpText a[href$="${app.route('extension', { id: 'fof-seo', tab: 'indexing' })}"]`);
  });

  it.each([[false], ['0'], [''], [undefined]])('are unchanged when profiles are indexed (%p)', (value) => {
    const out = renderProfiles(value);

    out.should.have(`.sitemap-setting[data-setting="${EXCLUDE_USERS}"]`);
    out.should.have('.sitemap-user-minimum');
    out.should.not.have('.helpText');
  });

  it("keep the profile switch in admin search while it's shown", () => {
    const [excludeUsers] = settings();

    expect(excludeUsers.label).toBe('Leave user profiles out');
    expect(excludeUsers.help).toBe('Profiles are left out');

    app.data.settings.seo_noindex_profiles = '0';
    expect(excludeUsers.visible()).toBe(true);

    app.data.settings.seo_noindex_profiles = '1';
    expect(excludeUsers.visible()).toBe(false);
  });
});
