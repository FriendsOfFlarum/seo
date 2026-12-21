import app from 'flarum/admin/app';
import { override } from 'flarum/common/extend';
import Link from 'flarum/common/components/Link';

const SITEMAP_SETTINGS_PAGE = 'ext:fof/sitemap/admin/components/SitemapSettingsPage';

export default function extendSitemapSettingsPage() {
  // With profiles noindexed, fof/sitemap's own profile options would change nothing.
  override(SITEMAP_SETTINGS_PAGE, 'renderUserSettings', function (original: () => unknown) {
    const noindexed = app.data.settings.seo_noindex_profiles as unknown as string | boolean | undefined;

    if (!noindexed || noindexed === '0') return original();

    return (
      <div className="Form-group">
        <label>{app.translator.trans('fof-seo.admin.sitemap_settings.profiles_label')}</label>
        <div className="helpText">
          {app.translator.trans('fof-seo.admin.sitemap_settings.profiles_noindexed', {
            a: <Link href={app.route('extension', { id: 'fof-seo', tab: 'settings' })} />,
          })}
        </div>
      </div>
    );
  });
}
