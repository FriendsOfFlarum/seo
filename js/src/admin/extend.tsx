import app from 'flarum/admin/app';
import Extend from 'flarum/common/extenders';
import Link from 'flarum/common/components/Link';
import UploadImageButton from 'flarum/common/components/UploadImageButton';
import extractText from 'flarum/common/utils/extractText';
import isExtensionEnabled from 'flarum/admin/utils/isExtensionEnabled';
import type Mithril from 'mithril';
import SettingsPage from './Pages/SettingsPage';
import NoindexTagsSetting from './components/Forms/NoindexTagsSetting';
import { DOFOLLOW_DOMAINS_TYPE } from './extenders/extendFormGroup';
import { SEO_PERMISSION_CATEGORY } from './permissions';
import sitemapSettings from './sitemapSettings';

const field = (label: Mithril.Children, help: Mithril.Children, control?: Mithril.Children): Mithril.Children => (
  <div className="Form-group">
    <label>{label}</label>
    <div className="helpText">{help}</div>
    {control}
  </div>
);

const indexItem = (id: string, section: string, label: string, help: string) => ({
  id: `fof-seo-${id}`,
  section,
  label: extractText(app.translator.trans(label)),
  help: extractText(app.translator.trans(help)),
});

export default [
  new Extend.Admin() //
    .page(SettingsPage)
    .tab(() => ({ id: 'search', label: app.translator.trans('fof-seo.admin.tabs.search'), icon: 'fas fa-share-alt' }), 30)
    .tab(() => ({ id: 'indexing', label: app.translator.trans('fof-seo.admin.tabs.indexing'), icon: 'fas fa-robot' }), 20)
    .tab(() => ({ id: 'links', label: app.translator.trans('fof-seo.admin.tabs.links'), icon: 'fas fa-link' }), 10)
    .section(() => ({
      id: 'search-results',
      tab: 'search',
      icon: 'fas fa-search',
      label: app.translator.trans('fof-seo.admin.sections.search_results.label'),
      description: app.translator.trans('fof-seo.admin.settings.info.overview'),
    }))
    .section(() => ({
      id: 'social',
      tab: 'search',
      icon: 'fas fa-share-alt',
      label: app.translator.trans('fof-seo.admin.sections.social.label'),
    }))
    .section(() => ({
      id: 'structured-data',
      tab: 'search',
      icon: 'fas fa-code',
      label: app.translator.trans('fof-seo.admin.sections.structured_data.label'),
      description: app.translator.trans('fof-seo.admin.sections.structured_data.description'),
    }))
    .section(() => ({
      id: 'indexing',
      tab: 'indexing',
      icon: 'fas fa-robot',
      label: app.translator.trans('fof-seo.admin.settings.indexing.heading'),
    }))
    .section(() => ({
      id: 'links',
      tab: 'links',
      icon: 'fas fa-link',
      label: app.translator.trans('fof-seo.admin.sections.links.label'),
    }))
    .setting(
      () => ({
        setting: 'forum_description',
        type: 'textarea',
        label: app.translator.trans('core.admin.basics.forum_description_heading'),
        help: app.translator.trans('core.admin.basics.forum_description_text'),
        section: 'search-results',
      }),
      100
    )
    .customSetting(
      () =>
        field(
          app.translator.trans('fof-seo.admin.settings.social_media_image.heading'),
          [
            app.translator.trans('fof-seo.admin.settings.social_media_image.help_size'),
            ' ',
            app.translator.trans('fof-seo.admin.settings.social_media_image.help_usage'),
          ],
          <div className="social-media-uploader">
            <UploadImageButton
              name="seo_social_media_image"
              routePath="seo_social_media_image"
              value={app.data.settings['seo_social_media_image_path']}
              url={app.forum.attribute('seo_social_media_imageUrl')}
            />
          </div>
        ),
      80,
      'social'
    )
    .setting(
      () => ({
        setting: 'seo_twitter_card_size',
        type: 'select',
        label: app.translator.trans('fof-seo.admin.settings.twitter_card.heading'),
        help: app.translator.trans('fof-seo.admin.settings.twitter_card.help'),
        options: {
          large: app.translator.trans('fof-seo.admin.settings.twitter_card.option_large'),
          summary: app.translator.trans('fof-seo.admin.settings.twitter_card.option_summary'),
        },
        section: 'social',
      }),
      70
    )
    .setting(
      () => ({
        setting: 'seo_post_crawler',
        type: 'switch',
        label: app.translator.trans('fof-seo.admin.settings.structured_data.replies_label'),
        help: app.translator.trans('fof-seo.admin.settings.structured_data.replies_help'),
        section: 'structured-data',
      }),
      60
    )
    .setting(
      () => ({
        setting: 'seo_noindex_profiles',
        type: 'switch',
        label: app.translator.trans('fof-seo.admin.settings.indexing.profiles_label'),
        help: app.translator.trans('fof-seo.admin.settings.indexing.profiles_help'),
        section: 'indexing',
      }),
      50
    )
    .customSetting(
      () =>
        isExtensionEnabled('flarum-tags')
          ? field(
              app.translator.trans('fof-seo.admin.settings.indexing.tags_label'),
              app.translator.trans('fof-seo.admin.settings.indexing.tags_help'),
              <NoindexTagsSetting />
            )
          : null,
      40,
      'indexing'
    )
    .setting(
      () => ({
        setting: 'seo_dofollow_domains',
        type: DOFOLLOW_DOMAINS_TYPE,
        label: app.translator.trans('fof-seo.admin.settings.dofollow.label'),
        help: app.translator.trans('fof-seo.admin.settings.dofollow.help', {
          a: <Link external={true} href="https://github.com/FriendsOfFlarum/seo/blob/2.x/docs/do-follow-links.md" target="_blank" />,
        }),
        section: 'links',
      }),
      30
    )
    // The admin search can't read a label or help text out of a custom setting.
    .generalIndexItems('settings', () => [
      indexItem(
        'social-media-image',
        'social',
        'fof-seo.admin.settings.social_media_image.heading',
        'fof-seo.admin.settings.social_media_image.help_usage'
      ),
      {
        ...indexItem('noindex-tags', 'indexing', 'fof-seo.admin.settings.indexing.tags_label', 'fof-seo.admin.settings.indexing.tags_help'),
        visible: () => isExtensionEnabled('flarum-tags'),
      },
    ])
    .permission(
      () => ({
        icon: 'fas fa-search',
        label: app.translator.trans('fof-seo.admin.permissions.configure_seo'),
        permission: 'fof-seo.canConfigure',
      }),
      SEO_PERMISSION_CATEGORY,
      90
    ),
  new Extend.Conditional().whenExtensionEnabled('fof-sitemap', () => [sitemapSettings]),
];
