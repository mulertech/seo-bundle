# Release notes for seo-bundle

## v1.9.0 - 2026-12-24

Addresses naming the front controller redirect to the clean ones. In the prod environment, /index.php/page answers a permanent redirect to /page, query string included, so search engines no longer index every page twice.

- Nothing to configure
- Only GET and HEAD requests are redirected: a POST would lose its body
- An application carrying its own redirect can drop it

## v1.8.0 - 2026-11-07

The founder described as a person of their own, linked to the organization both ways. Search engines and language models then read one company and one person, rather than several homonyms to reconcile across the blocks of a site.

- The organization carries an `@id`, `<website>/#organization`, repeated wherever it is named: the `provider` of a `Service`, the `publisher` of a `BlogPosting`, and the `worksFor` of the person
- `schema_org.founder_url`: the page presenting the founder. A path is resolved against the host of the current request. Once set, the `founder` of the organization carries the `@id` `<founder_url>#person` and the page as its `url`
- `schema_org_json_ld('person', {jobTitle, description?, image?, knowsAbout?, sameAs?})` renders the founder's `Person` block, with the same `@id` and `worksFor` pointing at the organization. It throws when `founder_name` or `founder_url` is missing, naming both settings. Malformed data throws an `InvalidArgumentException` naming the expected shape, like the other types
- An article whose author name equals `founder_name` points to the founder's `@id` and page
- Profiles belong to the entity they identify: those of the company stay in `getSocialUrls()`, those of the person go in the `sameAs` of `person`
- No breaking change: without `founder_url`, the founder is declared by name as before. The output of every block gains an `@id` once the website is known

## v1.7.0 - 2026-11-07

Social cards: the 1200x630 JPEG image platforms show when a page is shared, derived from the illustration the page already carries. LinkedIn refuses WebP and Facebook downgrades anything under 600x315 to a square thumbnail, so a site's own illustrations rarely qualify as they are.

- `SocialCardSourceProviderInterface` hands the bundle the illustration of one kind of page, as a `SocialCardSource` holding its path and a version that changes exactly when the image does. Providers are auto-tagged
- `SocialCardService::metaTagOptions()` returns the `image`, `imageWidth`, `imageHeight` and `imageType` options for `generateMetaTags()`, and throws when no provider declares the type, listing the declared ones
- Route `mulertech_seo_social_card`, `/social-card/{type}/image-{id}-{fingerprint}.jpg`: the card is derived on the first request, which only crawlers make, then served with a one-year immutable cache. The fingerprint comes from the version, so a replaced illustration gets a new address, and an outdated address redirects permanently to the current one
- One card per page: deriving a new one deletes the previous
- A card that cannot be derived is logged as an error and redirects, uncached, to `default_image`, so the next crawl gets the real card once the cause is fixed. Without `default_image` the request fails
- `social_card.directory` (default `%kernel.project_dir%/var/social-cards`) and `social_card.background` (default `#FFFFFF`, the colour transparency is flattened onto)
- Requires `ext-gd`

## v1.6.0 - 2026-09-30

`schema_org_json_ld('faqPage', items)` renders a schema.org `FAQPage` block from a list of `{question, answer}` items. `answer` passes through as HTML: render and sanitise markdown in the application.

- Malformed data throws an `InvalidArgumentException` naming the expected shape, for every type: `blogPosting` outside `BlogPostingSeoInterface`, `service` without a string `title`, `breadcrumbList` and `faqPage` items missing a key or holding the wrong type. These calls used to render nothing, so a broken block went unnoticed until the next SEO audit
- An unknown type throws, listing the valid ones
- An empty `breadcrumbList` or `faqPage` list renders nothing: Google rejects either without entries
- A `Service` without a description no longer declares `"description": ""`

## v1.5.1 - 2026-08-21

Addresses inside the structured data carried the tracking parameters the canonical had already dropped.
Two places built an address of their own: the Twig extension, for the `url` of a `service` and a `blogPosting`, and the breadcrumb, for an entry whose `url` is left null.
A page reached through `?fbclid=…` therefore named the tracked address in its structured data while the canonical, a few lines above, named the clean one.

The disagreement is the problem: the last entry of a breadcrumb is meant to be the page itself, and a `Service` url that contradicts the canonical describes a page that does not exist.

- `MetaTagService`, `SeoExtension` and `SchemaOrgService` share `CurrentUrlTrait`, so one rule
  governs every address a page declares about itself
- The parameters removed come from `canonical_ignored_parameters` rather than from the constant
  alone, so a site-specific parameter is stripped from the structured data as well, never from the
  canonical only
- README: the breadcrumb example builds its items with `url()`, not `path()`. A relative `item`
  leaves the trail pointing nowhere, schema.org reading it as an address in its own right
- No breaking change: the new constructor arguments default to `MetaTagService::TRACKING_PARAMETERS`,
  and an application declaring nothing behaves as before on clean URLs

## v1.5.0 - 2026-08-21

Structured data was encoded without `JSON_HEX_TAG`, so a value holding `</script>` closed the
element early and the rest of the payload landed in the page as markup rather than data. Any field
fed from the database could carry one, a blog post title first of all.

- `robots.groups` declares additional `User-agent` groups, and `robots.allow_paths` adds `Allow`
  lines to the `*` group. A crawler obeys the single group matching it best and ignores every other,
  `*` included, so a rule aimed at one robot had no way to be expressed, and a group carrying such a
  rule repeats whatever of `disallow_paths` should keep binding that robot
- The `*` group no longer opens with `Allow: /` when `disallow_paths` closes `/`: equal-length rules
  tie, the tie goes to the allow, and the site stayed crawlable while the configuration said the
  opposite
- A configuration holding `/` in both `allow_paths` and `disallow_paths`, or in a group's `allow` and
  `disallow`, is refused when the container compiles rather than settled silently in favour of the
  allow
- A robots group declaring neither `allow` nor `disallow` is refused as well: it leaves its crawler
  unrestricted, which is already what omitting the group does
- `schema_org.logo` and `schema_org.founder_name` extend the Organization schema. A logo path is
  resolved against the host of the current request, as `default_image` already was
- `schema_org_json_ld()` takes a `nonce` argument, for pages served under a Content Security Policy
  naming a nonce for `script-src`
- An image or a logo that cannot be resolved names itself in the error, along with the setting to fix
- No breaking change for a configuration that meant what it said: every new key has a default and the
  `nonce` argument is optional. The refusals reject only rules that cancelled each other out

## v1.4.0 - 2026-08-20

`og:image` and `twitter:image` are now absolute, and the image can declare its dimensions.

A relative `default_image` was emitted as-is. Facebook resolves a bare path out of leniency, which is what made the omission so easy to miss: the markup looks right and the preview works on the platform most people test with, while LinkedIn, WhatsApp and Slack drop the image entirely.
A path is now resolved against the host of the current request, so one configured value serves every environment.

- `image` passed as an option is absolutised the same way; a value that already carries a scheme, or a protocol-relative `//host/…`, is left alone
- New options `imageWidth`, `imageHeight`, `imageAlt`, `imageType`, emitted as `og:image:width`, `og:image:height`, `og:image:alt`, `og:image:type` and `twitter:image:alt`. Declared dimensions let Facebook settle on the large card during the first crawl instead of fetching the image to decide
- New config keys `default_image_width`, `default_image_height` and `default_image_alt`, so the fallback image declares itself without every call site repeating it. They describe `default_image` alone: a page supplying its own `image` never inherits them, since a declared size contradicting the file is worse than none
- `og:image:type` falls back to the extension, and stays absent when the extension is unknown: announcing the wrong MIME type is worse than announcing none
- `generateMetaTags()` accepts `int` option values, so dimensions need no casting at the call site
- Behaviour change: a relative image with no active request now throws `LogicException`, where it was previously emitted unresolved. Building an absolute URL requires a host, and a silently relative tag is the failure this release exists to remove

## v1.3.0 - 2026-08-16

Canonical and `og:url` no longer carry tracking parameters.
They were built from the full request URI, so a page reached through `?utm_source=…` or `?fbclid=…` declared the tracked address as its canonical one.
Search engines then treat that address as the page's official URL, and anyone resharing from it propagates the parameter, crediting a campaign with visits that came from somewhere else.
Only parameters naming a *source* are removed. Parameters that change what the page shows are kept: canonicalising `/blog?page=2` to `/blog` would declare page 2 a duplicate of page 1 and drop it from the index.

- Defaults, exposed as `MetaTagService::TRACKING_PARAMETERS`: `utm_source`, `utm_medium`, `utm_campaign`, `utm_term`, `utm_content`, `utm_id`, `gclid`, `gbraid`, `wbraid`, `fbclid`, `msclkid`, `ttclid`, `twclid`, `igshid`, `mc_cid`, `mc_eid`, `yclid`, `_ga`, `ref_src`
- New `canonical_ignored_parameters` config key for site-specific parameters. Declaring it **replaces** the default list rather than adding to it, so repeat the defaults you still want
- No breaking change: the constructor argument is optional, the config key defaults to the list above, and an application that declares neither behaves as before on clean URLs

## v1.2.0 - 2026-06-04

Add Symfony 8 support — the bundle now allows `^8.0` (tested against Symfony 8.1) alongside the existing `^6.4 || ^7.0` constraints. No breaking changes.

## v1.1.0 - 2026-05-28

Add `/llms.txt` support — environment-agnostic, provider pattern like the sitemap.

- Curated link sections configurable under `llms` (title, summary, notes, sections)
- Dynamic sections via auto-tagged collectors (`LlmsSectionProviderInterface`)
- Per-section `priority` so curated and provider sections can be interleaved freely
- Route toggleable through `llms.enabled`

## v1.0.3 - 2026-04-20

SearchAction `target` is now an `EntryPoint` object with `urlTemplate`, per schema.org spec — prevents search engines from crawling the literal `{search_term_string}` placeholder URL.

## v1.0.2 - 2026-04-10

Register Sitemap and Robots controllers as public services in MulerTechSeoBundle

## v1.0.1 - 2026-04-10

Remove export-ignore for templates in .gitattributes

## v1.0.0 - 2026-04-10

Features

- Meta tags — OpenGraph, Twitter Cards, canonical URL, with automatic title/description truncation
- Schema.org JSON-LD — LocalBusiness/Organization, WebSite with SearchAction, BreadcrumbList, BlogPosting, Service
- Sitemap XML — provider pattern with auto-tagged collectors (SitemapUrlProviderInterface)
- Robots.txt — environment-aware (prod: allow + sitemap reference, non-prod: disallow all)
- Twig integration — schema_org_json_ld() function and seo_meta.html.twig partial
- Fully configurable — organization type, areas served, offers, disallow paths, default image/locale
- Decoupled — interfaces for company info (SeoCompanyInfoProviderInterface) and blog posts (BlogPostingSeoInterface)
- Optional SEO fields — SeoFieldsTrait adds metaDescription/metaKeywords to any Doctrine entity
