const webpackConfig = require('@nextcloud/webpack-vue-config')
const fs = require('fs')
const path = require('path')
const MiniCssExtractPlugin = require('mini-css-extract-plugin')
const TerserPlugin = require('terser-webpack-plugin')
const { VueLoaderPlugin } = require('vue-loader')
const LibraryStylesheetCopy = require('./scripts/library-stylesheet-copy.js')
const PageChunksManifest = require('./scripts/page-chunks-manifest.js')

const buildMode = process.env.NODE_ENV
const isDev = buildMode === 'development'
// Production builds disable source maps entirely. The full `source-map` devtool
// (and Terser's own source-map generation) added significant memory and time on
// top of compilation. Dropping them keeps the output minified while lowering peak
// memory. Dev keeps cheap, fast line-level maps.
webpackConfig.devtool = isDev ? 'cheap-source-map' : false

// Minify with Terser in production, two workers.
//
// This app minified with esbuild (through terser-webpack-plugin) to save build
// time and memory. esbuild's transform API does not drop unused declarations
// inside a module, and webpack leaves dropping the exports it found unused
// (`usedExports`) to the minifier. So every ESM library kept all of its exports.
// The whole of `@mdi/js` (~7,400 icon paths, ~2.8 MB) and the unused parts of
// other libraries shipped in the vendor chunks every OpenRegister page loads
// eagerly. Terser drops them: the main page's initial chunks go from 12.9 to
// 9.5 MB. The cost is build time and memory (measured on 4 cores: esbuild 61 s
// and 6.6 GB peak, Terser with two workers 173 s and 8.1 GB peak). The default
// `cpus - 1` workers are what drove the earlier ~12 GB peak, so two are used.
// License comments stay in the files.
if (!isDev) {
	webpackConfig.optimization = webpackConfig.optimization || {}
	webpackConfig.optimization.minimizer = [
		new TerserPlugin({
			parallel: 2,
			extractComments: false,
			terserOptions: {
				compress: { passes: 1 },
				mangle: true,
				format: {
					comments: /@license|@preserve|^!/,
				},
			},
		}),
	]

	// The base config keeps an in-memory cache (`cache: true`) in production.
	// A one-shot build never reuses it, so it only inflates the webpack main
	// process — the dominant memory consumer here. Disable it for the build.
	webpackConfig.cache = false

	// Deduplicate heavy shared deps (vue, @nextcloud/vue, pinia, the local
	// nextcloud-vue source, …) across entries into shared chunks instead of
	// re-bundling them into every entry. This cuts total `js/` size by ~70% and
	// roughly halves build RAM again. Because the entries are no longer
	// self-contained, each page must now load ALL of its entry's initial chunks
	// (see ScriptManifestLoader on the PHP side, fed by the manifest below).
	//
	// `graphqlExplorer` is EXCLUDED as well: it bundles React, GraphiQL and the
	// editor workers, which no other page needs, so sharing chunks would put them
	// in the vendor chunk every app page loads.
	//
	// `integrationGlobal` is injected on EVERY Nextcloud page via addInitScript,
	// so sharing chunks with it would (a) pull this app's vendor code onto every
	// page of the whole instance and (b) create a second webpack runtime
	// co-loading shared chunks with the page's real entry. It is built in its
	// own compilation (end of this file); it stays listed here so the rule holds
	// should it ever be put back into this one.
	// Split a chunk only when every entry it is reached from shares chunks.
	// A worker is its own unnamed entry point, so the explorer's editor workers
	// stay self-contained too.
	// `talkActions` runs on Talk's page and is added there as one script
	// (TalkAppScriptListener), so it must not need a shared chunk either.
	const selfContainedEntries = ['integrationGlobal', 'graphqlExplorer', 'talkActions']
	// Entries whose own initial chunk keeps its node_modules instead of sending
	// them to a shared vendor chunk. They run on another app's pages and need
	// little at load: `filesSidebar` (every Files page and every page embedding
	// the Files sidebar: @nextcloud/files and @nextcloud/l10n) and `mailSidebar`
	// (every Mail page: Vue and @nextcloud/l10n; the panel itself is lazy). In
	// the vendor group each could pull a shared vendor chunk onto those pages. Their lazy chunks still share code as before.
	const leanInitialEntries = ['filesSidebar', 'mailSidebar']
	const isLeanInitial = (chunk) => [...chunk.groupsIterable]
		.some((group) => leanInitialEntries.includes(group.name))
	const entriesOf = (group, seen = new Set()) => {
		if (seen.has(group)) {
			return []
		}
		seen.add(group)
		const parents = [...group.parentsIterable]
		return parents.length === 0 ? [group] : parents.flatMap((parent) => entriesOf(parent, seen))
	}
	const sharesChunks = (chunk) => [...chunk.groupsIterable]
		.flatMap((group) => entriesOf(group))
		.every((entry) => typeof entry.name === 'string' && !selfContainedEntries.includes(entry.name))

	// Vendor code is split per combination of entries that use it, NOT into one
	// named chunk: a single `openregister-vendor` chunk held the node_modules of
	// EVERY entry (22 MB), and the small mail and files sidebar entries, which
	// load on Mail and on every page with a Files sidebar, had to load all of it.
	webpackConfig.optimization.splitChunks = {
		chunks: (chunk) => sharesChunks(chunk),
		cacheGroups: {
			// Initial chunks only. A lazy chunk's dependencies stay with it (or
			// in webpack's default async splits), so a view or tab loaded on
			// demand does not grow the vendor chunk every page loads.
			vendor: {
				test: /[\\/]node_modules[\\/]/,
				chunks: (chunk) => chunk.canBeInitial() && sharesChunks(chunk) && !isLeanInitial(chunk),
				priority: 10,
				reuseExistingChunk: true,
			},
		},
	}

	// Emit js/openregister-entrypoints.json mapping each entry name to the
	// ordered list of initial JS chunks it needs. The PHP ScriptManifestLoader
	// reads this at render time and enqueues every chunk (split-chunk filenames
	// are content-hashed and change per build, so they cannot be hardcoded).
	webpackConfig.plugins.push({
		apply(compiler) {
			compiler.hooks.afterEmit.tap(
				'OpenRegisterEntrypointsManifest',
				(compilation) => {
					const manifest = {}
					for (const [name, entrypoint] of compilation.entrypoints) {
						manifest[name] = entrypoint
							.getFiles()
							.map((file) => file.split('?')[0])
							.filter((file) => file.endsWith('.js') || file.endsWith('.css'))
					}
					fs.writeFileSync(
						path.join(
							compiler.options.output.path,
							'openregister-entrypoints.json',
						),
						JSON.stringify(manifest, null, '\t') + '\n',
					)
				},
			)
		},
	})
}

webpackConfig.stats = {
	colors: true,
	modules: false,
}

// TypeScript handling.
//
// ⚠️ REPLACE the base config's TypeScript rule — do not push a second one.
// `@nextcloud/webpack-vue-config@5` shipped NO `.ts` rule, which is why this
// app added its own with `transpileOnly: true`. Version 7 introduced one
// (`rules.js`, `test: /\.tsx?$/` using a bare `'ts-loader'` with no options),
// so pushing left TWO rules matching every `.ts` file — and the base one type
// checks.
//
// The effect was 218 `[tsl] ERROR` type errors out of `src/store/modules/search.ts`
// (TS2345/TS2683/TS7006, all pre-existing under `strict: true`), failing the
// build. Those are real type debt, but they are NOT Vue 3 work, and a
// framework migration is the wrong change to smuggle a new 218-error type gate
// into. Replacing keeps exactly the previous behaviour: one transpile-only rule.
//
// Turning the type check on deliberately is worth doing — separately.
const nonTsRules = webpackConfig.module.rules.filter(
	(rule) => String(rule.test) !== String(/\.tsx?$/),
)
webpackConfig.module.rules = [
	...nonTsRules,
	// The library's English catalogue, which the global script fetches on every
	// page (src/services/libraryTranslations.js), without the ~2,950 strings that
	// translate to themselves: ~165 KB -> ~5 KB per page. Plurals stay whole.
	{
		test: /[\\/]@conduction[\\/]nextcloud-vue[\\/]l10n[\\/]en\.json$/,
		type: 'json',
		use: [path.join(__dirname, 'scripts', 'lean-library-catalogue-loader.js')],
	},
	{
		test: /\.(ts|tsx)$/,
		exclude: /node_modules/,
		use: {
			loader: 'ts-loader',
			options: {
				transpileOnly: true,
				appendTsSuffixTo: [/\.vue$/],
			},
		},
	},
	// @nextcloud/vue declares no `sideEffects`, so ONE named import from its
	// index (`import { NcButton } from '@nextcloud/vue'`) kept every component
	// it lists, with their stylesheets, emoji-mart, the date picker and the
	// markdown stack. The public access-link page shipped 6.5 MB of script for
	// a handful of components, the public form 7.7 MB, to visitors who always
	// load them cold. The index only imports and re-exports, so marking it free
	// of side effects lets webpack link each name to its own module; each
	// component's modules and CSS keep theirs. The same rule as nextcloud-vue's
	// `withLeanBundles` (NEXTCLOUD_VUE_INDEX_RULE, 2.228+), kept here while this
	// app pins an older nextcloud-vue.
	{
		test: /[\\/]node_modules[\\/]@nextcloud[\\/]vue[\\/]dist[\\/]index\.mjs$/,
		sideEffects: false,
	},
	// @nextcloud/vue's NcSelect and NcSelectUsers read two body custom
	// properties with getComputedStyle() in every setup(): each read forces a
	// full style recalculation during the first render (~73 ms on Registers,
	// five selects). The values are page-wide theme tokens, so read them once
	// per page (scripts/body-style-once-loader.js).
	{
		test: /[\\/]node_modules[\\/]@nextcloud[\\/]vue[\\/]dist[\\/]chunks[\\/](NcSelect|NcSelectUsers|NcProgressBar)(-[\w-]+)?\.mjs$/,
		use: [path.join(__dirname, 'scripts', 'body-style-once-loader.js')],
	},
]

// Add .ts and .tsx to resolve extensions and '@' alias
webpackConfig.resolve = webpackConfig.resolve || {}
webpackConfig.resolve.extensions = [
	'.ts',
	'.tsx',
	'.js',
	'.jsx',
	'.vue',
	'.json',
	...(webpackConfig.resolve.extensions || []),
]
// ==================================================
//                      NOTE:
//           DO NOT REMOVE THE ALIASES,
// THESE MAKE THE DEVELOPMENT ENVIRONMENT FUNCTIONAL
// ==================================================
// Use local source when available (monorepo dev), otherwise fall back to npm package
// Set OR_SKIP_LOCAL_NCVUE=1 in the env to bypass this alias when the
// apps-extra/nextcloud-vue submodule is on an unrelated branch (e.g. during
// dist-based verification of feature/integration-leaves-consolidated).
// `USE_LOCAL_LIB=false` is the fleet-wide switch (OR_SKIP_LOCAL_NCVUE stays for
// compatibility): it forces the published package even when a sibling checkout is
// present, so a local build can reproduce what CI and production build — they have
// no sibling, so they always resolve the npm dist.
const localLib = path.resolve(__dirname, '../nextcloud-vue/src')
// ⚠️ USE_LOCAL_LIB is opt-IN (ADR-090). Building against a developer's working
// checkout is the wrong default for a build that can ship.
let useLocalLib =
	fs.existsSync(localLib)
	&& !process.env.OR_SKIP_LOCAL_NCVUE
	&& process.env.USE_LOCAL_LIB === 'true'

// The sibling checkout is validated against THIS app's own declared range.
// The previous test was `/^2\./`, on the comment's premise that a bad sibling
// would be `1.0.0-beta.*`. The sibling today is 2.0.5 while this app declares
// 2.2.0-vue3.16 — both match `/^2\./` — so the test waved through a version the
// app never asked for.
//
// The failure that skew produces is not obvious from the version alone. Building
// against the sibling also pulls packages out of the SIBLING's node_modules, and
// a stale vue-demi shim there (its postinstall picks v2/v2.7/v3 and does not
// re-run on `npm install`) yields errors of the form
//   export 'default' (imported as 'Vue') was not found in 'vue'
// — a Vue-2-shaped failure from a library that is itself Vue 3.
//
// Fail CLOSED: if the check cannot run, the sibling is refused. A guard that
// degrades to "allow" is not a guard.
if (useLocalLib) {
	const siblingPkgPath = path.resolve(__dirname, '../nextcloud-vue/package.json')
	let siblingVersion = 'unreadable'
	let satisfied = false
	try {
		// eslint-disable-next-line n/no-extraneous-require
		const semver = require('semver')
		const required =
			require('./package.json').dependencies['@conduction/nextcloud-vue']
		siblingVersion = JSON.parse(fs.readFileSync(siblingPkgPath, 'utf8')).version
		satisfied = semver.satisfies(siblingVersion, required, {
			includePrerelease: true,
		})
	} catch (e) {
		satisfied = false
	}

	if (!satisfied) {
		// eslint-disable-next-line no-console
		console.warn(
			'[openregister/webpack] Ignoring the sibling @conduction/nextcloud-vue checkout: '
				+ `version ${siblingVersion} does not satisfy this app's declared range. `
				+ 'Building against the installed npm package instead.',
		)
		useLocalLib = false
	}
}

webpackConfig.resolve.alias = {
	...(webpackConfig.resolve.alias || {}),
	'@': path.resolve(__dirname, 'src'),
	// Deep imports of the library's dist modules (the global script imports the
	// integration registry and the l10n module directly, not the barrel) map
	// onto the same files in the sibling checkout's src/. Listed before the
	// package alias, which would otherwise turn them into src/dist/esm/....
	// Two dist files have no same-named source file: the generated stylesheet
	// module and a compiled SFC (the dashboard tile's widget grid).
	...(useLocalLib
		? {
			'@conduction/nextcloud-vue/dist/esm/library-style.js$': path.join(localLib, 'css/index.css'),
			'@conduction/nextcloud-vue/dist/esm/components/CnIntegrationWidgetGrid/CnIntegrationWidgetGrid.vue.js$': path.join(localLib, 'components/CnIntegrationWidgetGrid/CnIntegrationWidgetGrid.vue'),
		}
		: {}),
	...(useLocalLib ? { '@conduction/nextcloud-vue/dist/esm': localLib } : {}),
	...(useLocalLib ? { '@conduction/nextcloud-vue': localLib } : {}),
	// Deduplicate shared packages so the aliased library source uses
	// the same instances as the app (prevents dual-Pinia / dual-Vue bugs).
	//
	// ⚠️ `@nextcloud/vue@9`, `@nextcloud/dialogs@7` and `vue-router@5` ship an
	// `exports` map with NO `main` and NO `module`. webpack applies an exports
	// map to a PACKAGE REQUEST, never to an already-absolutised path, so a
	// Vue-2-era DIRECTORY alias resolves to nothing and every import fails with
	// `Can't resolve '@nextcloud/vue'`. Alias the absolute FILE for those.
	// `vue`, `pinia` and `vue-router` still carry `main`/`module`, but pinning
	// the file keeps every consumer on one copy regardless.
	vue$: path.resolve(
		__dirname,
		'node_modules/vue/dist/vue.runtime.esm-bundler.js',
	),
	pinia$: path.resolve(__dirname, 'node_modules/pinia/dist/pinia.js'),
	// `dist/vue-router.js` — NOT `.mjs`, which does not exist. This is the file
	// the package's own `exports['.'].import` (and `module`) names, so the alias
	// reproduces default resolution exactly while still guaranteeing that
	// @nextcloud/vue's chunks and this app share ONE router copy.
	'vue-router$': path.resolve(
		__dirname,
		'node_modules/vue-router/dist/vue-router.js',
	),
	'@nextcloud/vue$': path.resolve(
		__dirname,
		'node_modules/@nextcloud/vue/dist/index.mjs',
	),
	// Shim for floating-vue compatibility: adds getScrollParents (0.x API) as alias for getOverflowAncestors (1.x API)
	'@floating-ui/dom$': path.resolve(__dirname, 'src/shims/floating-ui-dom.js'),
	'@floating-ui/dom-actual': path.resolve(
		__dirname,
		'node_modules/@floating-ui/dom',
	),
}
// @nextcloud/vue ships .cjs/.mjs; allow .js requests to resolve to .cjs (for dist
// subpaths) when no .js file exists. The .js file comes FIRST: with .cjs first,
// every package that ships both builds resolved to its CommonJS one, which
// webpack cannot tree-shake. vue-router then loaded its .cjs build, with
// @vue/devtools-api, @vue/devtools-kit and a buffer polyfill, and zod and
// others came in whole.
webpackConfig.resolve.extensionAlias = {
	'.js': ['.js', '.cjs'],
	...webpackConfig.resolve.extensionAlias,
}
// When using local nextcloud-vue (../nextcloud-vue/src), resolve its deps from this app's node_modules
webpackConfig.resolve.modules = [
	path.resolve(__dirname, 'node_modules'),
	...(webpackConfig.resolve.modules || ['node_modules']),
]

const appId = 'openregister'
webpackConfig.entry = {
	main: {
		import: path.join(__dirname, 'src', 'main.js'),
		filename: appId + '-main.js',
	},
	// Global registry bootstrap (universal-shared-integration-registry).
	// Loaded on EVERY page via \OCP\Util::addInitScript so the shared
	// integration registry is installed + populated everywhere, letting
	// leaves render inside any consuming app's detail page without that
	// app bootstrapping the registry itself. Kept separate + tiny.
	integrationGlobal: {
		import: path.join(__dirname, 'src', 'integration-global.js'),
		filename: appId + '-integration-global.js',
	},
	adminSettings: {
		import: path.join(__dirname, 'src', 'settings.js'),
		filename: appId + '-settings.js',
	},
	filesSidebar: {
		import: path.join(__dirname, 'src', 'files-sidebar.js'),
		filename: appId + '-filesSidebar.js',
	},
	mailSidebar: {
		import: path.join(__dirname, 'src', 'mail-sidebar.js'),
		filename: appId + '-mail-sidebar.js',
	},
	// The Talk message action "Save chat to object" (files-leaf-save-to-object).
	// Added to Talk's page by TalkAppScriptListener with Util::addScript, so it
	// is one self-contained file (see selfContainedEntries); the picker is lazy.
	talkActions: {
		import: path.join(__dirname, 'src', 'talk-actions.js'),
		filename: appId + '-talk-actions.js',
	},
	// ADR-019 Phase E (Option B): umbrella widget for NC user-dashboard.
	// Loaded by `OCA\OpenRegister\Dashboard\IntegrationDashboardWidget::load()`
	// which calls `Util::addScript('openregister', 'openregister-user-dashboard')`.
	userDashboard: {
		import: path.join(__dirname, 'src', 'user-dashboard.js'),
		filename: appId + '-user-dashboard.js',
	},
	// The public page a person with an access link lands on (#4061).
	// Loaded by templates/accessLink.php from AccessLinkPageController::show().
	accessLink: {
		import: path.join(__dirname, 'src', 'access-link.js'),
		filename: appId + '-access-link.js',
	},
	// The public page of a form open to visitors without an account.
	// Loaded by templates/publicForm.php from PublicFormPageController::show().
	publicForm: {
		import: path.join(__dirname, 'src', 'public-form.js'),
		filename: appId + '-public-form.js',
	},
	// The GraphQL explorer, bundled so the page loads no script from outside the
	// instance (api-explorer-in-the-app). Loaded by templates/graphqlExplorer.php
	// from GraphQLController::explorer().
	graphqlExplorer: {
		import: path.join(__dirname, 'src', 'graphqlExplorer.js'),
		filename: appId + '-graphqlExplorer.js',
	},
}

// Replace VueLoaderPlugin (don't push — duplicates break templates when using local package)
const otherPlugins = (webpackConfig.plugins || []).filter(
	(p) => p.constructor.name !== 'VueLoaderPlugin',
)
webpackConfig.plugins = [new VueLoaderPlugin(), ...otherPlugins]

// nextcloud-vue's stylesheet goes to css/nextcloud-vue.css, which
// templates/index.php links, instead of the main bundle inserting it as text:
// a linked sheet stays parsed between page loads.
webpackConfig.plugins.push(new LibraryStylesheetCopy({ target: path.join(__dirname, 'css', 'nextcloud-vue.css') }))

// js/openregister-page-chunks.json: route -> the lazy chunks of the view it
// renders. templates/index.php carries the current route's chunks as script
// tags ahead of the entry, so the view is installed before the app mounts and
// paints in the entry's own task, instead of after Nextcloud core's
// DOMContentLoaded work (scripts/page-chunks-manifest.js).
webpackConfig.plugins.push(new PageChunksManifest({
	registry: path.join(__dirname, 'src', 'registry.js'),
	manifests: [
		path.join(__dirname, 'src', 'manifest.json'),
		...fs.readdirSync(path.join(__dirname, 'src', 'manifest.d'))
			.filter((file) => file.endsWith('.json'))
			.sort()
			.map((file) => path.join(__dirname, 'src', 'manifest.d', file)),
	],
	entry: 'main',
	filename: 'openregister-page-chunks.json',
	// A view heavier than this (the Dashboard's charts, 1.1 MB; register
	// detail, 1.6 MB) costs more parsing ahead of the entry than it saves:
	// measured on the Dashboard, its total load got ~40 ms slower, while the
	// index views (680-730 KB) painted their main region 60-105 ms earlier.
	maxBytes: 900 * 1024,
}))

// Force @nextcloud/dialogs to resolve from this app's node_modules, preventing
// a nested copy from a sibling checkout leaking in. v7 is exports-map-only, so
// this must name the absolute FILE (see the alias block above).
webpackConfig.resolve.alias['@nextcloud/dialogs$'] = path.resolve(
	__dirname,
	'node_modules/@nextcloud/dialogs/dist/index.mjs',
)

// The base config sets `output.clean: true`, which wipes js/ on every build.
// Some assets under js/ are hand-written static files served as-is — NOT
// webpack entries — so they must survive the clean, otherwise the build
// deletes them and they come back as a spurious deletion in the next diff.
//
// Keep this list in sync with `git ls-files js/`. Anything TRACKED in js/ that
// no entry in `webpackConfig.entry` emits belongs here. Today that is:
//
//   openregister-push-client.js  \  Web Push opt-in client + Service Worker.
//   openregister-push-sw.js      /  Without these the toggle reports
//                                   "browser does not support web push".
//
//   openregister-flow-operator.js   Registers the "Run an OpenRegister flow"
//                                   operation with the workflowengine admin
//                                   UI. Loaded by
//                                   FlowEngineRegistrationListener.php:86 via
//                                   \OCP\Util::addScript(). Losing it 404s
//                                   that script and the operator silently
//                                   stops appearing in Flow settings.
//
// This predicate previously matched only `openregister-push-`, so every build
// deleted the flow-operator script. It was picked up as a deletion and shipped
// in a PR at least once (#2381) before being caught.
const KEPT_STATIC_ASSETS = ['openregister-push-', 'openregister-flow-operator']
// The global script is emitted by its own compilation (below) into the same
// js/ folder: each compilation cleans only its own files.
const isGlobalScriptAsset = (asset) => asset.startsWith('openregister-integration-global') || asset.startsWith('openregister-global-')
webpackConfig.output.clean = {
	keep: (asset) => isGlobalScriptAsset(asset) || KEPT_STATIC_ASSETS.some((name) => asset.includes(name)),
}

// Code-splitting (frontend-code-splitting-and-fetch-efficiency): dynamically
// imported view chunks are fetched at runtime relative to output.publicPath.
// The default resolves to `/apps/{app}/js/`, which 404s when the app is served
// from `/custom_apps/{app}/js/` (dev/custom installs). `'auto'` derives the base
// from the currently-executing script's URL (document.currentScript), so chunks
// load correctly whether the app lives under apps/ or custom_apps/.
webpackConfig.output.publicPath = 'auto'

// The global script (integrationGlobal) is built as its OWN compilation.
//
// It runs on every Nextcloud page, so its initial chunk holds only the
// registry bootstrap; every integration tab and card it registers is a lazy
// chunk. In a shared compilation those lazy chunks are the SAME chunk groups
// as the main entry's (both reach the library's builtin descriptors), so their
// dependencies could be left out only when both parents already held them:
// with a small global script, every one of them carried the whole dependency
// tree again (~6 MB each, ~200 chunks; the build ran out of memory). A second
// compilation gives the global script its own chunk graph: its lazy chunks
// share one `openregister-global-lazy-vendor` chunk, fetched the first time a
// tab it registered renders, and the main entries build exactly as before.
// Its own uniqueName gives it its own chunk-loading global, so the two
// webpack runtimes on one page never install each other's chunks.
const { integrationGlobal, ...pageEntries } = webpackConfig.entry
webpackConfig.entry = pageEntries

// The global script keeps style-loader (it is one file added to every page);
// the page entries below extract their component styles.
const styleLoaderRules = webpackConfig.module.rules

const globalConfig = {
	...webpackConfig,
	name: 'integrationGlobal',
	entry: { integrationGlobal },
	output: {
		...webpackConfig.output,
		clean: { keep: (asset) => !isGlobalScriptAsset(asset) },
		uniqueName: 'openregisterGlobal',
		chunkFilename: appId + '-global-[name].js?v=[contenthash]',
	},
	// Without the entrypoints manifest: the global script is one file, added
	// by IntegrationGlobalScriptListener with Util::addInitScript.
	module: { ...webpackConfig.module, rules: styleLoaderRules },
	plugins: [
		new VueLoaderPlugin(),
		...webpackConfig.plugins.filter((p) => !(p instanceof VueLoaderPlugin) && p.constructor !== Object),
	],
	optimization: {
		...webpackConfig.optimization,
		...(isDev
			? {}
			: {
				splitChunks: {
					chunks: 'async',
					cacheGroups: {
						default: false,
						defaultVendors: false,
						vendor: {
							// Modules two or more lazy chunks share (src/shims too:
							// the floating-ui shim was copied into each). A module
							// one chunk uses stays in it, so the reader's l10n
							// catalogue, loaded at boot, stays its own small chunk.
							test: /[\\/](node_modules|src[\\/]shims)[\\/]/,
							name: 'lazy-vendor',
							chunks: 'async',
							minChunks: 2,
							enforce: true,
						},
					},
				},
			}),
	},
}

// Component styles of the page entries go to stylesheets instead of the ~150
// <style> tags their chunks inserted while they evaluated (~0.9 MB of css as
// JS strings on every OpenRegister page): a linked sheet stays parsed between
// loads and is not inserted inside the entry's task. An entry's initial
// chunks' sheets are listed in js/openregister-entrypoints.json beside its
// scripts and linked by ScriptManifestLoader::addEntryScripts; a route's view
// sheets are listed in js/openregister-page-chunks.json and linked by
// addPageScripts; any other lazy chunk's sheet loads with the chunk. The
// sheets stay in js/, so every build cleans them. Order warnings are between
// independent, scoped component sheets that two lazy chunks share.
//
// @nextcloud/vue's own component css stays on style-loader. Nextcloud core and
// other apps insert the same @nextcloud/vue build's NcButton css as <style>
// tags at runtime, after every linked sheet, so a linked copy of a rule that
// overrides it (NcAppNavigationSettings: `.button-vue__text { font-weight:
// normal }`) would lose to them and the navigation's Advanced button would
// turn bold (nextcloud-vue docs/lean-bundles.md, the same-build caveat).
const NEXTCLOUD_VUE_CSS = /[\\/]node_modules[\\/]@nextcloud[\\/]vue[\\/]/
webpackConfig.module = {
	...webpackConfig.module,
	rules: styleLoaderRules.flatMap((rule) => (Array.isArray(rule.use) && rule.use[0] === 'style-loader'
		? [
			{ ...rule, include: NEXTCLOUD_VUE_CSS },
			{ ...rule, exclude: NEXTCLOUD_VUE_CSS, use: [MiniCssExtractPlugin.loader, ...rule.use.slice(1)] },
		]
		: [rule])),
}
webpackConfig.plugins.push(new MiniCssExtractPlugin({
	filename: appId + '-[name].css',
	chunkFilename: appId + '-[name].css?v=[contenthash]',
	ignoreOrder: true,
}))

// Entries a listener adds with one Util::addScript call (no manifest, so no
// linked sheet): a sheet in their initial chunks would never load.
const SCRIPT_ONLY_ENTRIES = ['talkActions', 'userDashboard']
webpackConfig.plugins.push({
	apply(compiler) {
		compiler.hooks.afterEmit.tap('ScriptOnlyEntriesHaveNoSheet', (compilation) => {
			for (const name of SCRIPT_ONLY_ENTRIES) {
				const sheets = (compilation.entrypoints.get(name)?.getFiles() || []).filter((file) => file.split('?')[0].endsWith('.css'))
				if (sheets.length > 0) {
					compilation.errors.push(new Error(name + ' is added as one script, but its initial chunks emit ' + sheets.join(', ') + '.'))
				}
			}
		})
	},
})

module.exports = [webpackConfig, globalConfig]
