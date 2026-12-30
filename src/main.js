import {
	buildManifest,
	CnPageRenderer,
	createLeanWebHistory,
	defaultPageTypes,
	registerBuiltinDashboardWidgets,
	registerIcons,
} from '@conduction/nextcloud-vue'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { createApp, h } from 'vue'
// eslint-disable-next-line n/no-unpublished-import
import { createRouter, createWebHistory } from 'vue-router'
import App from './App.vue'
import customComponents from './customComponents.js'
import deletedCellFormatters from './deletedCellFormatters.js'
import deletedRowActions, { refreshDeletedPageAfterChanges } from './deletedRowActions.js'
import appIcons from './icons.js'
import { ensureIntegrationRegistry } from './integrations/bootstrap.js'
import bundledManifest from './manifest.json'
import menuLayout from './menu-layout.json'
import pinia from './pinia.js'
import registry from './registry.js'
import {
	registerLibraryTranslations,
	whenLibraryTranslated,
} from './services/libraryTranslations.js'

import './services/axiosDefaults.js'
// The library's stylesheet is not imported here: the build copies it to
// css/nextcloud-vue.css and templates/index.php links it, so the browser keeps
// it parsed between loads instead of this bundle inserting ~1.4 MB of CSS text
// on every page load (scripts/library-stylesheet-copy.js).
import 'gridstack/dist/gridstack.min.css'

// Register nextcloud-vue's own catalogue for the reader's language. The library
// translates every label it draws under its own `nextcloud-vue` app id, and
// nothing registers that catalogue unless the host app asks: every leaf app's
// bootstrap calls this, and openregister's never did. So on this page a Dutch
// reader got OpenRegister's strings in Dutch and every library string in
// English, the object metadata's Archiving group included ("Archiving" instead
// of "Archivering"). First, so no library label resolves before it lands.
// Every other entry makes the same call; src/tests/entry-translations.spec.js
// holds them to it.
const libraryTranslationsReady = registerLibraryTranslations()

// Navigation icons — registered by name so CnAppNav (manifest-driven
// MainMenu) can resolve each menu item's `icon` against ICON_MAP.

// Install the in-page integration registry on window.OCA.OpenRegister and
// pre-register the 5 always-on built-ins (files/notes/tags/tasks/audit) plus
// the 18 leaf descriptors. OR is the producer of this registry — every
// consumer app's bootstrap reaches into the same singleton — so registering
// the defaults here means object-detail surfaces inside OR itself exercise
// the full set without depending on a consumer app's wiring.
//
// Idempotent — the same helper is also invoked from settings.js,
// files-sidebar.js and mail-sidebar.js so the registry is consistently
// populated regardless of which entry bundle loaded first on the page.
ensureIntegrationRegistry()
// Providers that are advertised in OCS capabilities but are NOT in nc-vue's
// leafIntegrations[], so nothing else registers them JS-side. Each gets a
// generic descriptor here; the tab + widget come from the registry's
// resolveWidget AD-19 fallback to the default CnIntegrationTab /
// CnIntegrationCard set via the leaf descriptor.
//
// The OCS side MUST be a subset of the JS side — a provider the backend
// advertises but the frontend cannot render is an integration a user is
// offered and then finds does nothing. `kvk` and `opencorporates` were added
// PHP-side (CompanyLookupController + KvkProvider / OpenCorporatesProvider)
// without descriptors, and decidesk's integration-registry e2e has been red on
// `development` ever since, naming exactly those two.
//
// A list rather than three copied blocks: the next provider added PHP-side
// needs one line here, and the omission that caused this drift is harder to
// repeat.
const GENERIC_INTEGRATION_DESCRIPTORS = [
	{
		// Ships a richer dedicated tab (CnXwikiTab) that consumer apps register
		// separately, which is why it is absent from leafIntegrations[].
		id: 'xwiki',
		label: t('openregister', 'Articles'),
		icon: 'FileDocumentMultiple',
		order: 31,
		referenceType: 'xwiki',
	},
	{
		id: 'kvk',
		label: t('openregister', 'KvK company register'),
		icon: 'OfficeBuilding',
		order: 32,
		referenceType: 'kvk',
	},
	{
		id: 'opencorporates',
		// Not wrapped in t(): the label is the bare product name. No locale has ever
		// carried a value differing from it — the app's own backend catalogue leaves
		// it English in all 37 — whereas "KvK company register" above is real prose
		// and is translated in twelve of them.
		label: 'OpenCorporates',
		icon: 'OfficeBuildingOutline',
		order: 33,
		referenceType: 'opencorporates',
	},
	{
		// The server-side face is BrpPersonProvider; without this entry its
		// tab was advertised and never mounted (#2454).
		id: 'brp-haalcentraal',
		label: t('openregister', 'BRP Person Register (HaalCentraal)'),
		icon: 'AccountSearch',
		order: 34,
		referenceType: 'brp-haalcentraal',
	},
	{
		// The server-side face is MessageDispatchProvider (#2454).
		id: 'message-dispatch',
		label: t('openregister', 'Outbound messaging (SMS / WhatsApp)'),
		icon: 'MessageText',
		order: 35,
		referenceType: 'message-dispatch',
	},
]

// The connector app answers to `integriq` on development and `openconnector`
// on beta/main. `requiredApp` is read back by nc-vue as
// `isAppInstalled(requiredApp)`, which looks the string up in
// `OC.appswebroots` — so the wrong spelling does not error, it reports the
// connector as missing and every descriptor below renders its "not installed"
// state on an instance where the connector is installed and working. Resolve
// against what the page actually has, newest spelling first.
const CONNECTOR_APP_IDS = ['integriq', 'openconnector']

/**
 * The page's app webroots, or null when the page has none.
 *
 * @return {object|null} `OC.appswebroots`.
 */
function appWebroots() {
	return (typeof OC !== 'undefined' && OC && OC.appswebroots) || null
}

/**
 * The first connector app id the webroots name, newest spelling first.
 *
 * @param {object|null} webroots The page's app webroots.
 * @return {string|undefined} The installed id, or undefined when none is.
 */
function installedConnectorAppId(webroots) {
	return webroots
		? CONNECTOR_APP_IDS.find((id) => Object.hasOwn(webroots, id))
		: undefined
}

/**
 * The connector app id this instance registered.
 *
 * @return {string} The installed id, or the canonical name when neither is
 *   present (in which case "not installed" is the truthful answer anyway).
 */
function connectorAppId() {
	try {
		const found = installedConnectorAppId(appWebroots())
		if (found) {
			return found
		}
	} catch (e) {
		// eslint-disable-next-line no-console
		console.warn('[main] could not resolve the connector app id', e)
	}

	return CONNECTOR_APP_IDS[0]
}

try {
	const registry = window?.OCA?.OpenRegister?.integrations
	const pending = registry?.register
		? GENERIC_INTEGRATION_DESCRIPTORS.filter((d) => !registry.has?.(d.id))
		: []
	if (pending.length > 0) {
		import('@conduction/nextcloud-vue')
			.then(({ CnIntegrationTab, CnIntegrationCard }) => {
				pending.forEach((descriptor) => {
					registry.register({
						...descriptor,
						requiredApp: connectorAppId(),
						group: 'external',
						tab: CnIntegrationTab,
						widget: CnIntegrationCard,
						defaultSize: { w: 4, h: 3 },
					})
				})
			})
			.catch((e) =>
				// eslint-disable-next-line no-console
				console.error(
					'[main] failed to register generic integration descriptors',
					e,
				),
			)
	}
} catch (e) {
	// eslint-disable-next-line no-console
	console.error('[main] integration registry guard failed', e)
}

registerIcons(appIcons)

// nc-vue declares `sideEffects: ["**/*.css", …]`, which lets webpack drop the
// bare imports that register the built-in dashboard widgets. Without this call
// the `stat` and `object-table` widgets render "Widget not available" while
// `chart` (registered inline) still works — an asymmetry that took a while to
// identify on larpingapp. Call it explicitly at bootstrap.
registerBuiltinDashboardWidgets()

// Shallow-clone CnPageRenderer because the lib's barrel exports are
// non-extensible (webpack ESM module records) and vue-router stores the
// component options object it is handed. Cloning gives the router an
// extensible object without altering the lib's internals.
const RoutePageRenderer = { ...CnPageRenderer }

// The manifest→menu pipeline (fragment merge, canonical relocations, duplicate
// removals, and promotion of config/integration entries into the settings
// foldout) lives in @conduction/nextcloud-vue's buildManifest(), so every
// manifest-v2 app shares one implementation. See src/menu-layout.json for this
// app's relocations / removals / settingsSection.

// Collect the app's manifest.d/*.json fragments — require.context is resolved
// by this app's own webpack build, so it stays app-local — then hand the base
// manifest, fragments, and menu-layout to the shared pipeline.
// `require.context` is a WEBPACK build-time API, not CommonJS `require`: the
// bundler rewrites this call at compile time and no `require` exists at
// runtime. eslint's browser globals therefore report `no-undef` correctly —
// the code is right and the linter is right. Scoped to this one identifier so
// a genuinely undefined name elsewhere in the file still fails.
/* global require */
const fragmentCtx = require.context('./manifest.d/', false, /\.json$/)
const fragments = fragmentCtx
	.keys()
	.sort()
	.map((key) => fragmentCtx(key))
const mergedManifest = buildManifest(bundledManifest, fragments, menuLayout)

/**
 * Build the vue-router config from the manifest. Each manifest page becomes one
 * route whose `name` IS `page.id` (the lib's contract — CnPageRenderer matches
 * `$route.name === page.id`). Pages whose `route` declares a `:` parameter get
 * `props: true` so route params reach the dispatched component.
 *
 * @param {object} manifest The bundled manifest (with `pages[]`).
 * @return {Array<object>} vue-router 4/5 routes config.
 */
function routesFromManifest(manifest) {
	const routes = manifest.pages.map((page) => ({
		name: page.id,
		path: page.route,
		component: RoutePageRenderer,
		props: page.route.includes(':'),
	}))
	// Catch-all redirect to the dashboard, preserving prior router behaviour.
	//
	// ⚠️ vue-router 4 REMOVED the bare `path: '*'` wildcard. It does not error —
	// it simply never matches, so an unknown route renders the shell with an
	// empty <main> and no console output. The named-param form is the
	// replacement.
	routes.push({ path: '/:pathMatch(.*)*', redirect: '/' })
	return routes
}

/**
 * The router base for THIS page load.
 *
 * ⚠️ `generateUrl('/apps/openregister')` alone is not enough. Nextcloud serves
 * the app under BOTH `/apps/openregister/...` and
 * `/index.php/apps/openregister/...`, but `generateUrl()` returns only the form
 * the instance is configured for. A visitor arriving on the other form falls
 * outside the router base, vue-router cannot resolve the path, and the
 * catch-all above redirects to `/`: they land on the Dashboard with no error
 * and the deep link is silently swallowed. This app's e2e harness deep-links
 * via the `/index.php` form, so pinning the other one would break every one of
 * those.
 *
 * @return {string} The base path vue-router should strip from the URL.
 */
function routerBase() {
	const match = window.location.pathname.match(/^(.*\/apps\/openregister)(?:\/|$)/)
	return match ? match[1] : generateUrl('/apps/openregister')
}

// History mode. This app ran on HASH mode as a workaround for #133: the PHP
// backend registered exactly one frontend route — `dashboard#page` at `/` — and
// no catch-all serving the SPA shell for deep sub-paths like `/registers` or
// `/schemas`, so a bookmark or full-page load never reached the SPA and the
// grouped index pages rendered empty (no Add button, no list).
//
// `dashboard#catchAll` in appinfo/routes.php now serves the shell on any
// sub-path, which removes the cause rather than working around it. Verified by
// requesting a NONSENSE path: /apps/openregister/zzz-nonsense answered 404
// before and 401 after — an enumerated path would have proved nothing.
// The task deep link: /flow-tasks/:uuid, the one stable address every VTODO
// URL and notification button carries (flow-task-inbox-projections). It is a
// consuming-app route on CnAppRoot's own <router-view>, NOT a manifest page:
// a task is a native entity, so none of the typed page archetypes can render
// it (the built-in `detail` type resolves register+schema), and gate-69's
// custom-page ratchet exists precisely so a screen like this does not grow
// the manifest's bespoke-page count. The inbox LIST stays declarative (the
// `flow-task-inbox` manifest page over the `tasks` entity source); this
// route only resolves the record address. Fold it back into the manifest the
// day nc-vue ships a task page type the way it shipped `flow`.
//
// Registered BEFORE createRouter so the manifest's `/:pathMatch(.*)*`
// fallback (matched by rank, not order) can never swallow a cold deep-link
// load — which is exactly what happened when this address was a hash
// redirect: every notification button landed on the dashboard.
const routes = routesFromManifest(mergedManifest)
routes.push({
	name: 'flow-task-detail',
	path: '/flow-tasks/:uuid',
	component: () => import('./views/task/FlowTaskDetail.vue'),
	props: true,
})

// The run page: /flow-runs/:uuid, registered here for the same reason and
// on the same terms as the task one above. It used to resolve the run to
// its flow and hand over to the editor; since flow-and-run-detail-pages it
// is a page of its own (status, the failed step, steps, objects, tasks,
// context, raw log), and "Show on the canvas" opens the editor replay.
//
// Registered here for the same ranking reason: the manifest's
// `/:pathMatch(.*)*` fallback would otherwise swallow a cold load.
routes.push({
	name: 'flow-run-detail',
	path: '/flow-runs/:uuid',
	component: () => import('./views/flows/FlowRunDetail.vue'),
	props: true,
})

// The flow overview: /flows/:id/overview (flow-and-run-detail-pages). What a
// flow does, its health, versions and runs, without the canvas. The `flows`
// index rows open it through `rowRoute: flow-overview`. The editor keeps
// /flows/:id, because nextcloud-vue hardcodes /flows/new as the add route
// and /flows/{id} as the editor's save redirect, and every `?run=` link
// lands there. A route here, not a manifest page, for the same gate-69
// reason as the two above.
routes.push({
	name: 'flow-overview',
	path: '/flows/:id/overview',
	component: () => import('./views/flows/FlowOverview.vue'),
	props: true,
})

// Workflow progress: /flows/:id/progress (tasks-progress-report). How a
// flow's work is going per step, from GET /api/flows/{id}/progress, linked
// from the flow sidebar. A route here, not a manifest page, for the same
// gate-69 reason as the overview above.
routes.push({
	name: 'flow-progress',
	path: '/flows/:id/progress',
	component: () => import('./views/flows/FlowProgress.vue'),
	props: true,
})

/**
 * The manifest's named handlers as v2 registry entries.
 *
 * @param {Object<string, function(): void>} handlers Handler functions by the name a manifest action uses.
 * @return {Object<string, {kind: string, handler: function(): void}>} One `kind: 'handler'` entry per handler.
 */
function handlerEntries(handlers) {
	return Object.fromEntries(
		Object.entries(handlers).map(([name, handler]) => [
			name,
			{ kind: 'handler', handler },
		]),
	)
}

// A link from the hash-mode days (`/apps/openregister/#/schemas/5`) still
// reaches this page: apps and bookmarks carry them (dossiq's "Manage object
// types" opens `#/registers/dossiq`). History mode ignores the hash, so the
// catch-all sent every such link to the Dashboard (openregister#2942). The
// hash path becomes the URL path before the router reads it.
// @spec openspec/specs/deep-link-registry/spec.md#requirement-cross-app-deep-linking-shall-work-with-hash-based-and-history-mode-routing
const legacyHashPath = window.location.hash.startsWith('#/')
	? window.location.hash.slice(1)
	: null
if (legacyHashPath !== null) {
	window.history.replaceState(
		window.history.state,
		'',
		routerBase() + legacyHashPath,
	)
}

const router = createRouter({
	// The lean history saves the scroll position without a forced layout when the page is left.
	history: createLeanWebHistory(createWebHistory, routerBase()),
	routes,
})

// Pass shallow copies of the registry maps to App.vue → CnAppRoot. The lib
// exports `defaultPageTypes` (and our `registry`) FROZEN in some bundle shapes,
// and anything that later attaches per-component caches to them throws
// "object is not extensible". Cloning here yields extensible objects without
// changing the values the lib resolves at render time.
// The header-action handlers the manifest names (Add integration, Daily
// report by e-mail) join the registry as `kind: 'handler'` entries: CnIndexPage
// resolves a handler name there first, and the legacy `customComponents` prop
// is deprecated for v2 manifests (ADR-036, a console warning on every load).
const registryProp = {
	...registry,
	...handlerEntries(customComponents),
	...handlerEntries(deletedRowActions),
}
// The deleted page's review dialogs announce on the app's own bus; the
// declared index re-reads its rows on `cn:page:refresh`.
refreshDeletedPageAfterChanges()
const pageTypesProp = { ...defaultPageTypes }

const app = createApp({
	render: () =>
		h(App, {
			manifest: mergedManifest,
			registry: registryProp,
			pageTypes: pageTypesProp,
			formatters: { ...deletedCellFormatters },
		}),
})

app.mixin({ methods: { t, n } })
app.use(pinia)
app.use(router)

// ⚠️ Mount on the app's OWN host element (templates/index.php renders
// `<div id="openregister">`), NOT on `#content`.
//
// Vue 2's `$mount('#content')` REPLACED Nextcloud's own `layout.user.php`
// wrapper. Vue 3's `mount()` renders INSIDE the matched element instead, so
// mounting `#content` would nest the whole app inside core's wrapper and leave
// the template's own container empty. Naming the app's element sidesteps the
// question of which div wins entirely.
whenLibraryTranslated(libraryTranslationsReady, () => app.mount('#openregister'))
