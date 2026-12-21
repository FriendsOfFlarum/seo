import app from 'flarum/admin/app';
import Extend from 'flarum/common/extenders';
import Link from 'flarum/common/components/Link';
import type ExtensionPage from 'flarum/admin/components/ExtensionPage';
import type { SettingConfigInput } from 'flarum/admin/utils/AdminRegistry';
import type { SettingsComponentOptions } from 'flarum/admin/components/AdminPage';
import type Mithril from 'mithril';

const EXCLUDE_USERS = 'fof-sitemap.excludeUsers';
const USER_MINIMUM = 'fof-sitemap.model.user.comments.minimum_item_threshold';

/** Read when rendered, so a change saved on FoF SEO's own page shows straight away. */
export function profilesNoindexed(): boolean {
  const value = app.data.settings.seo_noindex_profiles as unknown as string | boolean | undefined;

  return !!value && value !== '0';
}

export function profilesNote(): Mithril.Children {
  return (
    <div className="Form-group">
      <div className="helpText">
        {app.translator.trans('fof-seo.admin.sitemap_settings.profiles_noindexed', {
          a: <Link href={app.route('extension', { id: 'fof-seo', tab: 'indexing' })} />,
        })}
      </div>
    </div>
  );
}

/**
 * With profiles noindexed, fof/sitemap's own profile options would change nothing,
 * so its profiles section shows a note instead. Needs fof/sitemap 3.3.0 or later:
 * on earlier versions these keys aren't registered and nothing changes.
 */
export default new Extend.Admin('fof-sitemap')
  .replaceSetting(EXCLUDE_USERS, (original) => {
    const { label, help } = original as SettingsComponentOptions;

    // A function setting keeps its search entry only through these; Reset skips it either way.
    return Object.assign(
      function (this: ExtensionPage) {
        return profilesNoindexed() ? profilesNote() : this.buildSettingComponent(original);
      },
      { setting: EXCLUDE_USERS, label, help, visible: () => !profilesNoindexed() }
    ) as SettingConfigInput;
  })
  .replaceSetting(
    USER_MINIMUM,
    (original) =>
      Object.assign(
        function (this: ExtensionPage) {
          return profilesNoindexed() ? null : this.buildSettingComponent(original as SettingsComponentOptions);
        },
        { setting: USER_MINIMUM }
      ) as SettingConfigInput
  );
