import app from 'flarum/admin/app';
import ExtensionPage, { type ExtensionPageAttrs } from 'flarum/admin/components/ExtensionPage';
import type { TabItem } from 'flarum/common/components/Tabs';
import type ItemList from 'flarum/common/utils/ItemList';
import type Mithril from 'mithril';

import HealthCheck from './HealthCheck';
import RegisterToSearchEngines from './RegisterToSearchEngines';

const CORE_SETTINGS = ['forum_description'];

const LEGACY_TABS = new Map([
  ['settings', 'search'],
  ['sitemap', 'health'],
  ['ssl', 'health'],
]);

/**
 * Where an old link should go: links named the tab `?page=`, and some tabs have since
 * moved or been merged. Returns nothing when the link is current.
 */
export function legacyTab(tab: string | undefined, page: string | undefined): string | undefined {
  const requested = tab || page;

  if (!requested) return undefined;

  return LEGACY_TABS.get(requested) ?? (tab ? undefined : requested);
}

export default class SettingsPage extends ExtensionPage {
  oninit(vnode: Mithril.Vnode<ExtensionPageAttrs, this>) {
    super.oninit(vnode);

    this.redirectLegacyTab(this.attrs.tab);
  }

  // Core reuses this page when only the tab changes, so an old link followed from here lands in onbeforeupdate.
  onbeforeupdate(vnode: Mithril.VnodeDOM<ExtensionPageAttrs, this>) {
    super.onbeforeupdate(vnode);

    this.redirectLegacyTab(vnode.attrs.tab);
  }

  /**
   * Core keys the page on every route param but `tab`, so a redirect that changed
   * another param would remount it and lose unsaved changes.
   */
  redirectLegacyTab(tab: string | undefined) {
    const page = m.route.param('page');
    const target = legacyTab(tab, typeof page === 'string' ? page : undefined);

    if (target) {
      m.route.set(app.route('extension', { id: this.extension.id, tab: target }), undefined, { replace: true });
    }
  }

  /**
   * Leaves the forum description, which belongs to the Basics page, out of the reset.
   */
  settingsFormControls(): ItemList<Mithril.Children> {
    const items = super.settingsFormControls();

    if (items.has('reset')) {
      const settings = (app.registry.getSettings(this.extension.id) || [])
        .filter((e): e is Exclude<typeof e, () => Mithril.Children> => typeof e !== 'function')
        .filter((e) => !CORE_SETTINGS.includes(e.setting))
        .map((e) => ({ key: e.setting, label: e.label }));

      items.setContent(
        'reset',
        this.resetButton(
          settings,
          app.translator.trans(
            'core.admin.extension.reset_settings.title_extension',
            { extensionTitle: this.extension.extra['flarum-extension'].title },
            true
          ),
          this.extension.id
        )
      );
    }

    return items;
  }

  pageTabItems(): ItemList<TabItem> {
    const items = super.pageTabItems();

    items.add('health', { id: 'health', label: app.translator.trans('fof-seo.admin.header.health_check'), icon: 'fas fa-heartbeat' }, 100);
    items.add(
      'search-engines',
      { id: 'search-engines', label: app.translator.trans('fof-seo.admin.header.search_engines_info'), icon: 'fas fa-search' },
      5
    );

    return items;
  }

  pageTabContent(tab: string, vnode: Mithril.VnodeDOM<ExtensionPageAttrs, this>): Mithril.Children {
    const content = this.infoPages()[tab];

    if (!content) return super.pageTabContent(tab, vnode);

    return (
      <div className="FlarumSEO">
        <div className="FlarumSeoPage-container">{content()}</div>
      </div>
    );
  }

  infoPages(): Record<string, () => Mithril.Children> {
    return {
      health: () => <HealthCheck />,
      'search-engines': () => <RegisterToSearchEngines />,
    };
  }
}
