import bootstrapAdmin from '@flarum/jest-config/src/bootstrap/admin';
import app from 'flarum/admin/app';
import mq from 'mithril-query';
import extendSitemapSettingsPage from '../../../src/admin/extenders/extendSitemapSettingsPage';
import loadTranslations from '../loadTranslations';

// Stands in for fof/sitemap's page, which registers under this namespace and path.
class SitemapSettingsPage {
  renderUserSettings(): any {
    return <div className="sitemap-profile-options" />;
  }
}

beforeAll(() => {
  bootstrapAdmin();
  // Extensions' modules register when their admin.js loads, before any initializer runs.
  flarum.reg.add('fof-sitemap', 'admin/components/SitemapSettingsPage', SitemapSettingsPage);
  loadTranslations();
  app.initializers.add('fof-seo', extendSitemapSettingsPage);
  app.boot();
});

function renderUserSettings(noindexProfiles: unknown) {
  app.data.settings.seo_noindex_profiles = noindexProfiles as string;

  return mq({ view: () => new SitemapSettingsPage().renderUserSettings() });
}

describe('fof/sitemap settings page', () => {
  it.each([[true], ['1']])('shows the note instead of the profile options when profiles are noindexed (%p)', (value) => {
    const out = renderUserSettings(value);

    out.should.not.have('.sitemap-profile-options');
    out.should.have(`.helpText a[href$="${app.route('extension', { id: 'fof-seo', tab: 'settings' })}"]`);
  });

  it.each([[false], ['0'], [''], [undefined]])('keeps the profile options when profiles are indexed (%p)', (value) => {
    const out = renderUserSettings(value);

    out.should.have('.sitemap-profile-options');
    out.should.not.have('.helpText');
  });
});
