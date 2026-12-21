import type Mithril from 'mithril';
/** Read when rendered, so a change saved on FoF SEO's own page shows straight away. */
export declare function profilesNoindexed(): boolean;
export declare function profilesNote(): Mithril.Children;
/**
 * With profiles noindexed, fof/sitemap's own profile options would change nothing,
 * so its profiles section shows a note instead. Needs fof/sitemap 3.3.0 or later:
 * on earlier versions these keys aren't registered and nothing changes.
 */
declare const _default: import("flarum/common/extenders/Admin").default;
export default _default;
