/**
 * The tab a link opens in, as `FoF\Seo\Formatter\FormatLinks` decides it for a
 * rendered post: one on the forum's own host opens in place, any other in a
 * new tab.
 */
export declare function linkTarget(href: string | null, forumUrl: string): '_blank' | '_self';
/**
 * FormatLinks runs only when the server renders a post, never on the preview
 * the browser renders while it is written.
 */
export default function extendComposerPostPreview(): void;
