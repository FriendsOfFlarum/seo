import ExtensionPage, { type ExtensionPageAttrs } from 'flarum/admin/components/ExtensionPage';
import type { TabItem } from 'flarum/common/components/Tabs';
import type ItemList from 'flarum/common/utils/ItemList';
import type Mithril from 'mithril';
/**
 * Where an old link should go: links named the tab `?page=`, and some tabs have since
 * moved or been merged. Returns nothing when the link is current.
 */
export declare function legacyTab(tab: string | undefined, page: string | undefined): string | undefined;
export default class SettingsPage extends ExtensionPage {
    oninit(vnode: Mithril.Vnode<ExtensionPageAttrs, this>): void;
    onbeforeupdate(vnode: Mithril.VnodeDOM<ExtensionPageAttrs, this>): void;
    /**
     * Core keys the page on every route param but `tab`, so a redirect that changed
     * another param would remount it and lose unsaved changes.
     */
    redirectLegacyTab(tab: string | undefined): void;
    /**
     * Leaves the forum description, which belongs to the Basics page, out of the reset.
     */
    settingsFormControls(): ItemList<Mithril.Children>;
    pageTabItems(): ItemList<TabItem>;
    pageTabContent(tab: string, vnode: Mithril.VnodeDOM<ExtensionPageAttrs, this>): Mithril.Children;
    infoPages(): Record<string, () => Mithril.Children>;
}
