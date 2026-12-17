# Do-follow link list

By default, every link to an external domain in a post receives a
`rel="nofollow"` attribute (and opens in a new tab). This discourages people from
spamming your forum with links purely to gain referral "link juice".

The **do-follow list** lets you exempt domains you trust — links to them keep
their normal (followed) status. Use it for your own sites, partner/company
websites, or any source you're happy to vouch for.

## Managing the list

Under *Administration → Extensions → FoF SEO → SEO settings → Links*, add
domains to **Do-follow domains**, then save the page with the other settings.

Enter a domain without the `https://` scheme. Links to it and to its
subdomains are followed: `flarum.org` covers `flarum.org`, `www.flarum.org` and
`docs.flarum.org`. To follow one subdomain but not the rest of the site, enter
that subdomain, for example `docs.flarum.org`; hosts under it are followed too. A
pasted URL is reduced to its hostname, and a leading `www.` is removed. Domains
are compared without regard to case.

Don't enter a suffix that many sites share, such as `co.uk` or `github.io`:
every site under it would be followed, including any your members set up to post
links to.

Your forum's own domain and its subdomains are always followed, with or without
`www.`, and links to it open in the same tab. The forum's domain is shown first
in the list.

## Is there a limit?

There's no hard limit, but the whole list is stored in Flarum's settings and the
formatter checks every external link in a post against it. Keep the list focused —
a very large list can slow down rendering.
