import Component, { type ComponentAttrs } from 'flarum/common/Component';
import Stream from 'flarum/common/utils/Stream';
import type Mithril from 'mithril';
export interface DoFollowDomainsAttrs extends ComponentAttrs {
    /** The page's `seo_dofollow_domains` setting: a JSON array of domains. */
    settingValue: Stream<string>;
    label: Mithril.Children;
    help: Mithril.Children;
}
export declare function forumHost(): string;
/**
 * Reduces a typed domain or pasted URL to its hostname, without `www.`.
 */
export declare function normalizeDomain(input: string): string;
export default class DoFollowDomains extends Component<DoFollowDomainsAttrs> {
    newDomain: Stream<string>;
    /** A stored value that isn't a JSON list reads as empty, and entries that aren't strings are dropped, rather than breaking the page. */
    domains(): string[];
    view(): JSX.Element;
    /** The typed domain, normalised, unless it is empty or already listed. */
    candidate(): string | null;
    add(): void;
    /** A row emptied while it is edited stays until the edit is done. */
    set(index: number, value: string): void;
    finishEdit(index: number, value: string): void;
    /**
     * Clicking remove on a row being edited ends the edit first, which may already
     * have removed or rewritten that row: `rendered` is what the button was drawn for.
     */
    remove(index: number, rendered: string): void;
    save(domains: string[]): void;
}
