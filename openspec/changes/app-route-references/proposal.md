## Why

A link to a page or an object in a fleet app should show as a Nextcloud reference card (icon, title, one line of detail) wherever Nextcloud renders references: Talk, Text, Deck, Mail, Collectives, and Conduction surfaces such as decidiq's agenda item links (decidiq#3660, change `agenda-item-links`). Today it almost never does.

What OpenRegister already has, measured on `main` on 1 January 2027:

- `ObjectReferenceProvider` (`openregister-ref-objects`) resolves four URL shapes, all under `/apps/openregister/` (`lib/Service/Reference/object-url-shapes.json`: the hash route `#/registers/{r}/schemas/{s}/objects/{uuid}`, `api/objects/...`, `api/v1/objects/...` and `objects/{r}/{s}/{uuid}`). It builds a good card: title, summary and image come from the schema's `x-openregister-card` declaration, the card's link points into the owning app through the deep link registry, a failed RBAC read returns `null` without leaking metadata, the card is cached per user and invalidated when the object is saved (`ReferencePreviewInvalidation`).
- `AbstractSchemaReferenceProvider` gives one (register, schema) pair its own Smart Picker entry, but only through a hand-written PHP subclass per schema. No fleet app has written one (`gh search code --owner ConductionNL "extends AbstractSchemaReferenceProvider"` finds only OpenRegister's own tests and docs), and no fleet app registers any reference provider at all.
- Apps already declare where their objects live: `deepLinks` in `src/manifest.json` (dossiq 51, humaniq 37, decidiq 7, filinq 6, learniq 5, pipelinq 5, planninq 5, buildiq 1) and `detail` pages carrying `route`, `config.register` and `config.schema` (shillinq 37, dossiq 16, portaliq 15, decidiq 13 and more).

The gap: the address a user actually copies is the app's own route, such as `/apps/dossiq/cases/{uuid}` or `/apps/decidiq/#/meetings/{uuid}`. No provider matches it, so Nextcloud falls back to an anonymous OpenGraph fetch of a login page, or shows a bare link. `ReferencePreviewInvalidation` already invalidates the reference cache under the deep link URL, so the intent was always that these URLs resolve; nothing resolves them yet. Pages that are not objects (a list page, a dashboard page) have no card either, and the Smart Picker offers one undifferentiated "Register objects" entry instead of "Dossiq", "Pipelinq" and so on.

Writing twenty providers by hand would repeat the same parsing, access check and caching twenty times, against the fleet rule that pages are manifest configuration and code is generic.

## What Changes

- **OpenRegister resolves declared app routes.** Every `deepLinks[].urlTemplate` and every `detail` page route of an app that builds on OpenRegister becomes a recognised reference shape, in history and hash form, with or without `/index.php`. A match resolves to the same object card the OpenRegister URL gives. No app code.
- **Manifest pages that are not objects get a page card**: the page's title, the app's name and the app's icon, shown only to users for whom the app is enabled and the page is visible.
- **One Smart Picker entry per app that asks for it** through a new optional manifest block `references.picker`, searching only that app's declared schemas, under the same RBAC and multitenancy as OpenRegister's search, and inserting the app's own route.
- **A viewer who cannot read the target gets a "No access" card** instead of `null`: the same card for an object that is hidden and one that does not exist, carrying nothing about the target. Callers such as `CnPlaceLinks` recognise it by its rich object type `conduction-no-access`. This modifies the RBAC scenario of `schema-scoped-reference-providers`.
- **Public pages** (a share token, no user) resolve only what an anonymous reader may read.
- **Performance**: one route index per app, built from the declarations and cached until the app is enabled, disabled or upgraded; one object read per resolved link; per-request memoisation of schema and register lookups; every URL of an object shares one cache prefix, so one invalidation on save covers the OpenRegister URL and every app route.
- **A fleet reference contract** for apps that do not build on OpenRegister (Launchpad, Keepiq, Thematiq, Versioniq): they write their own provider and follow the same card, "No access", caching and public rules, so callers treat every fleet card alike.

## Capabilities

### New Capabilities

- `app-route-references`: declared app routes and manifest pages resolve to reference cards, per-app Smart Picker entries, the "No access" card, public resolution, caching, and the contract standalone fleet apps follow.

### Modified Capabilities

- `schema-scoped-reference-providers`: an object the caller may not read resolves to the "No access" card instead of `null`.

## Impact

- **OpenRegister**: `lib/Service/Reference/` (route index, resolver, page card, no-access card), `lib/Reference/ObjectReferenceProvider.php`, `lib/AppHost/Reference/AbstractSchemaReferenceProvider.php`, `lib/Service/Object/ReferencePreviewInvalidation.php`, the search provider, `src/reference/` (widget), docs `docs/Technical/building-an-app-on-apphost.md`.
- **@conduction/nextcloud-vue**: `src/schemas/app-manifest-v2.schema.json` gains the optional `references` block; `CnPlaceLinks` (decidiq#3660) renders `conduction-no-access`.
- **Fleet apps on OpenRegister**: adopt by declaration only (manifest and `x-openregister-card` on their schemas), no PHP.
- **Standalone fleet apps**: each writes its own `IReferenceProvider` in its own repo, following the contract in this change.
- **Not changed**: Nextcloud Tables, Deck, Files and other Nextcloud apps keep their own providers. Gaps found in Tables are drafted for upstream by Ruben, outside this change.
- **Backward compatibility**: the four OpenRegister URL shapes keep resolving exactly as today; an app without a `references` block keeps its current behaviour apart from its declared routes now resolving.
