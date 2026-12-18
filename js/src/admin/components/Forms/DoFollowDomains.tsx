import app from 'flarum/admin/app';
import Component, { type ComponentAttrs } from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import Icon from 'flarum/common/components/Icon';
import extractText from 'flarum/common/utils/extractText';
import Stream from 'flarum/common/utils/Stream';
import type Mithril from 'mithril';

export interface DoFollowDomainsAttrs extends ComponentAttrs {
  /** The page's `seo_dofollow_domains` setting: a JSON array of domains. */
  settingValue: Stream<string>;
  label: Mithril.Children;
  help: Mithril.Children;
}

export function forumHost(): string {
  return new URL(app.forum.attribute<string>('baseUrl')).hostname;
}

/**
 * Reduces a typed domain or pasted URL to its hostname, without `www.`.
 */
export function normalizeDomain(input: string): string {
  const value = input.trim();

  if (value === '') return '';

  try {
    const url = new URL(/^[a-z][a-z0-9+.-]*:\/\//i.test(value) ? value : `http://${value.replace(/^\/\//, '')}`);

    let host = url.hostname.replace(/\.$/, '');

    // Repeated, so the formatter's own pass leaves the result as it is; never down to a bare suffix such as `com`.
    while (host.startsWith('www.') && host.slice(4).includes('.')) host = host.slice(4);

    return host;
  } catch {
    return '';
  }
}

export default class DoFollowDomains extends Component<DoFollowDomainsAttrs> {
  newDomain: Stream<string> = Stream('');

  /** A stored value that isn't a JSON list reads as empty, and entries that aren't strings are dropped, rather than breaking the page. */
  domains(): string[] {
    try {
      const value = JSON.parse(this.attrs.settingValue() || '[]');

      return Array.isArray(value) ? value.filter((domain): domain is string => typeof domain === 'string') : [];
    } catch {
      return [];
    }
  }

  view() {
    const domains = this.domains();
    const canAdd = this.candidate() !== null;

    return (
      <div className="Form-group">
        <label>{this.attrs.label}</label>
        <div className="helpText">{this.attrs.help}</div>

        <ul className="FlarumSEO-DoFollowList">
          <li className="FlarumSEO-DoFollowList-item">
            <input
              className="FormControl"
              type="text"
              value={forumHost()}
              readonly
              aria-label={extractText(app.translator.trans('fof-seo.admin.settings.dofollow.forum_label'))}
            />
            <span className="FlarumSEO-DoFollowList-lock">
              <Icon name="fas fa-lock" />
            </span>
          </li>

          {domains.map((domain, index) => (
            <li className="FlarumSEO-DoFollowList-item">
              <input
                className="FormControl"
                type="text"
                value={domain}
                aria-label={extractText(app.translator.trans('fof-seo.admin.settings.dofollow.domain_label'))}
                oninput={(e: InputEvent) => this.set(index, (e.target as HTMLInputElement).value)}
                onchange={(e: Event) => this.finishEdit(index, (e.target as HTMLInputElement).value)}
              />
              <Button
                className="Button Button--icon"
                icon="fas fa-times"
                aria-label={extractText(app.translator.trans('fof-seo.admin.settings.dofollow.remove', { domain }))}
                onclick={() => this.remove(index, domain)}
              />
            </li>
          ))}

          <li className="FlarumSEO-DoFollowList-item FlarumSEO-DoFollowList-new">
            <input
              className="FormControl"
              type="text"
              value={this.newDomain()}
              placeholder={extractText(app.translator.trans('fof-seo.admin.settings.dofollow.add_placeholder'))}
              aria-label={extractText(app.translator.trans('fof-seo.admin.settings.dofollow.add_placeholder'))}
              oninput={(e: InputEvent) => this.newDomain((e.target as HTMLInputElement).value)}
              // Leaving the field adds what was typed, rather than dropping it unseen.
              onchange={() => this.add()}
              onkeydown={(e: KeyboardEvent) => {
                // Returning false from a Mithril handler cancels the key, so this mustn't.
                if (e.key === 'Enter') {
                  e.preventDefault();
                  this.add();
                }
              }}
            />
            <Button
              className={`Button Button--icon ${canAdd ? 'Button--primary' : ''}`}
              icon="fas fa-plus"
              aria-label={extractText(app.translator.trans('fof-seo.admin.settings.dofollow.add'))}
              disabled={!canAdd}
              onclick={() => this.add()}
            />
          </li>
        </ul>
      </div>
    );
  }

  /** The typed domain, normalised, unless it is empty or already listed. */
  candidate(): string | null {
    const domain = normalizeDomain(this.newDomain());

    return domain === '' || this.domains().includes(domain) ? null : domain;
  }

  add() {
    const domain = this.candidate();

    if (domain !== null) {
      this.save([...this.domains(), domain]);
      this.newDomain('');
    }
  }

  /** A row emptied while it is edited stays until the edit is done. */
  set(index: number, value: string) {
    const domains = this.domains();
    domains[index] = value;
    this.save(domains);
  }

  finishEdit(index: number, value: string) {
    const domain = normalizeDomain(value);
    const domains = this.domains();

    if (domain === '') {
      domains.splice(index, 1);
    } else {
      domains[index] = domain;
    }

    this.save(domains);
  }

  /**
   * Clicking remove on a row being edited ends the edit first, which may already
   * have removed or rewritten that row: `rendered` is what the button was drawn for.
   */
  remove(index: number, rendered: string) {
    const domains = this.domains();

    if (index < domains.length && normalizeDomain(domains[index]) === normalizeDomain(rendered)) {
      domains.splice(index, 1);
      this.save(domains);
    }
  }

  save(domains: string[]) {
    this.attrs.settingValue(JSON.stringify(domains));
  }
}
