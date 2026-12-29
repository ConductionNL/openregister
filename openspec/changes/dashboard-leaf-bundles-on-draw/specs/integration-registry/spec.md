# Delta: integration-registry

## MODIFIED Requirements

### Requirement: A leaf's client half MUST be loaded on consuming pages

A cross-app leaf (ADR-066) ships in two halves: a server-side `LeafDescriptor`
and the Vue components that render it. The components live in the PROVIDING
app's bundle, and Nextcloud serves only the current app's scripts, so the system
MUST enqueue a providing app's leaf bundle on the pages of apps that consume
OpenRegister. Without it the descriptor reaches OCS discovery, satisfies the
parity gate on both halves, and renders nothing.

The bundle enqueued MUST be a dedicated `<app>-leaves` entry, never the app's
main bundle: a main bundle carries a whole SPA and putting one on another app's
page trades a feature for a performance regression.

Loading MUST be skipped, silently and without enqueuing anything, when the
providing app is disabled, ships no built `js/<app>-leaves.js`, or is the app
whose page is rendering. It MUST be skipped for apps that ship no OpenRegister
register descriptor of their own, which have no objects for a leaf to attach to.

On the Nextcloud Dashboard the leaf bundles MUST NOT be page scripts: Nextcloud
calls every widget's `load()` on every Dashboard render, also when the user's
layout does not hold the widget. The integrations widget MUST hand the bundle
URLs to its tile, and the tile MUST load them only when it is drawn.

#### Scenario: The Nextcloud dashboard widget loads the leaf bundles its grid draws
- GIVEN planninq declares a `render-surface` leaf and ships `js/planninq-leaves.js`
- AND the user placed OpenRegister's integrations widget on the Nextcloud dashboard
- WHEN the dashboard draws that widget
- THEN the tile MUST load planninq's translations for the user's language and then `planninq-leaves`, in that order
- AND a disabled providing app, one without a built bundle, and built-in leaves MUST NOT be loaded

#### Scenario: A Dashboard without the integrations tile loads no leaf bundle
- GIVEN planninq declares a `render-surface` leaf and ships `js/planninq-leaves.js`
- AND the user's Dashboard layout does not hold OpenRegister's integrations widget
- WHEN the Dashboard is rendered
- THEN `planninq-leaves` and planninq's translations MUST NOT be on the page
- @e2e exclude no screen of its own; asserted by phpunit:Dashboard\IntegrationDashboardWidgetTest::testLoadingHandsTheLeafBundlesToTheTileInsteadOfEnqueuingThem and jest:src/user-dashboard.spec.js 'loads no leaf bundle while there is no tile'
