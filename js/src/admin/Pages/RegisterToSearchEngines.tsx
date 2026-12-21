import app from 'flarum/admin/app';
import Page from 'flarum/common/components/Page';
import Button from 'flarum/common/components/Button';
import Link from 'flarum/common/components/Link';
import saveSettings from 'flarum/admin/utils/saveSettings';
import Icon from 'flarum/common/components/Icon';
import isExtensionEnabled from 'flarum/admin/utils/isExtensionEnabled';
import type Mithril from 'mithril';

const external = (href: string, label: string) => (
  <Link external={true} href={href} target="_blank">
    {label} <Icon name="fas fa-external-link-alt" />
  </Link>
);

export default class RegisterToSearchEngines extends Page {
  saving: boolean = false;
  hasConfirmed: boolean = false;

  oninit(vnode: Mithril.Vnode<{}, this>) {
    super.oninit(vnode);

    this.hasConfirmed = app.data.settings.seo_reviewed_search_engines === '1';
  }

  view() {
    const sitemapUrl = app.forum.attribute<string>('baseUrl') + '/sitemap.xml';

    return (
      <div>
        <h2>{app.translator.trans('fof-seo.admin.pages.search_engines.heading')}</h2>
        <p>{app.translator.trans('fof-seo.admin.pages.search_engines.intro')}</p>
        <p>
          {isExtensionEnabled('fof-sitemap')
            ? app.translator.trans('fof-seo.admin.pages.search_engines.sitemap_url', {
                url: external(sitemapUrl, sitemapUrl),
              })
            : app.translator.trans(
                app.data.extensions['fof-sitemap']
                  ? 'fof-seo.admin.pages.search_engines.sitemap_disabled'
                  : 'fof-seo.admin.pages.search_engines.sitemap_missing',
                {
                  a: <Link href={app.route('extension', { id: 'fof-seo', tab: 'health' })} />,
                }
              )}
        </p>
        <h4>Google</h4>
        <p>
          {app.translator.trans('fof-seo.admin.pages.search_engines.google', {
            link: external('https://search.google.com/search-console', 'Google Search Console'),
            b: <b />,
          })}
        </p>
        <h4>Bing</h4>
        <p>
          {app.translator.trans('fof-seo.admin.pages.search_engines.bing', {
            link: external('https://www.bing.com/webmasters', 'Bing Webmaster Tools'),
          })}
        </p>
        <h4>Yandex</h4>
        <p>
          {app.translator.trans('fof-seo.admin.pages.search_engines.yandex', {
            link: external('https://webmaster.yandex.com', 'Yandex Webmaster'),
          })}
        </p>
        {this.hasConfirmed ? null : (
          <Button className="Button" onclick={() => this.confirm()} icon="fas fa-check" loading={this.saving}>
            {app.translator.trans('fof-seo.admin.pages.search_engines.confirm_button')}
          </Button>
        )}
      </div>
    );
  }

  confirm() {
    if (this.saving) return;

    this.saving = true;

    saveSettings({ seo_reviewed_search_engines: true })
      .then(() => {
        this.hasConfirmed = true;
        app.alerts.show({ type: 'success' }, app.translator.trans('core.admin.settings.saved_message'));
      })
      .catch(() => {})
      .then(() => {
        this.saving = false;
        m.redraw();
      });
  }
}
