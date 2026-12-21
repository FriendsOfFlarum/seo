import { extend } from 'flarum/common/extend';
import FormGroup from 'flarum/common/components/FormGroup';
import DoFollowDomains, { type DoFollowDomainsAttrs } from '../components/Forms/DoFollowDomains';

export const DOFOLLOW_DOMAINS_TYPE = 'fof-seo-dofollow-domains';

export default function extendFormGroup() {
  extend(FormGroup.prototype, 'customFieldComponents', function (items) {
    // As flarum/tags does: Flarum's patched `m` treats a `bidi` attr as its own two-way binding.
    items.add(DOFOLLOW_DOMAINS_TYPE, (attrs) => <DoFollowDomains {...(attrs as unknown as DoFollowDomainsAttrs)} settingValue={attrs.bidi} />);
  });
}
