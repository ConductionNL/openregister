// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
//
// eslint 10 + @nextcloud/eslint-config 9 — the same stack Nextcloud's own apps
// run (nextcloud/forms is the reference). Flat config, ESM.
//
// This file is the fleet's canonical shape. Copy it verbatim into an app; the
// only parts that should ever differ are the last two blocks (app-specific
// globals and file-scoped exemptions).
//
// WHY `.mjs` AND NOT `"type": "module"` IN package.json
// -----------------------------------------------------
// `@nextcloud/eslint-config@9` is `"type": "module"`, so the config importing it
// must be ESM. forms achieves that by making the whole package ESM; these apps
// cannot — `webpack.config.js`, `vitest.config.js` and the `tests/**` CLI
// checkers are CommonJS and would stop parsing. Naming the config `.mjs` scopes
// the module system to the one file that needs it.
//
// 🔴 NODE 22 IS REQUIRED, NOT PREFERRED
// -------------------------------------
// `@nextcloud/eslint-config@9` declares `engines.node: ^22.14 || ^24 || >=26`
// and imports `findPackageJSON` from `node:module`, an API that first exists in
// 22.14. On Node 20 eslint dies before linting a single file with
// `SyntaxError: … does not provide an export named 'findPackageJSON'`, and npm
// reports the mismatch only as an EBADENGINE warning it continues past.
//
// 🔴 THE PEER DEPENDENCIES ARE LOAD-BEARING
// -----------------------------------------
// `vue-eslint-parser` is NOT a dependency of `@nextcloud/eslint-config` — it is
// a peer of the `eslint-plugin-vue@10` it bundles, so the APP must supply it,
// at `^10`. If a stale `eslint-plugin-vue@^9` / `vue-eslint-parser@^9` is left
// in devDependencies it hoists over the bundled copy, `vue/base/setup-for-vue`
// then supplies NO parser, and `typescript-eslint/base` — which also claims
// `**/*.vue` — parses every SFC as TypeScript. Every `.vue` file fails with
// `Parsing error: Expression expected`, and because eslint reports a parse
// failure as ONE finding and lints nothing else in that file, the whole Vue
// layer goes unchecked while the problem count looks small.
// `@typescript-eslint/parser` must likewise be resolvable from the top level:
// `vue-eslint-parser` requires it by name for `<script>` blocks.
//
// 🔴 AND package.json CARRIES AN `overrides` ENTRY FOR THIS (no comments are
// possible there, so it is explained here):
//
//   "overrides": { "@conduction/nextcloud-vue": { "eslint": "$eslint" } }
//
// `@conduction/nextcloud-vue` declares `eslint: "^8.56.0 || ^9.0.0"` as a peer.
// It is marked OPTIONAL, which means npm will not INSTALL it — but if eslint is
// present anyway, the version must still satisfy that range, so a fresh
// `npm install` fails with ERESOLVE against eslint 10. The peer exists only
// because nc-vue ships an eslint preset (`@conduction/nextcloud-vue/eslint`),
// which this config no longer imports, so the constraint is inert for us.
// `$eslint` pins it to whatever the root declares. Drop the override once
// nc-vue widens the range to include ^10 (ConductionNL/nextcloud-vue).
//
// ⚠️ An EXISTING lockfile hides this: `npm ci` does not re-resolve peers, so an
// app can look fine until someone adds a dependency.
//
// WHAT THIS FILE NO LONGER NEEDS
// ------------------------------
// `conductionVue3Fixes` and the `FlatCompat` bridge to the eslintrc-era
// `@nextcloud` config are GONE. That preset existed to patch a Vue-2 ruleset.
// Measured against v9's `recommended` with `--print-config`, every one of its
// jobs is already done: 21 of 21 `vue/no-deprecated-*` rules are enabled, and
// `vue/no-v-model-argument` / `vue/no-v-for-template-key` — the two rules the
// preset had to switch off because they are inverted under Vue 3 — are not
// enabled at all, so there is nothing left to disable.
import { recommended } from '@nextcloud/eslint-config'
import eslintConfigPrettier from 'eslint-config-prettier'

export default [
	...recommended,

	{
		// 🔴 SCOPED, and it must be. Flat config resolves a rule's plugin from the
		// config object the rule sits in, and v9 also lints `.json` (it ships
		// `@eslint/json`), where `jsdoc` is not registered. An unscoped `jsdoc/*`
		// override aborts the entire run with "The jsdoc plugin is not defined in
		// your configuration file" — a hard config error, not a lint finding.
		//
		// 🔴 THE `ignores` ARE PART OF THAT SCOPE, NOT AN OPINION. v9 registers the
		// jsdoc plugin ONLY inside `nextcloud/documentation/*`, and every one of
		// those blocks carries exactly this ignore list — Nextcloud does not
		// require JSDoc in tests. Referencing a `jsdoc/*` rule for a test file
		// therefore names a plugin that is not registered there, and eslint
		// refuses to run at all. Measured: with `lint: "eslint src tests"` this
		// took out ALL 12 files under tests/ while src/ was fine.
		files: ['**/*.js', '**/*.mjs', '**/*.ts', '**/*.tsx', '**/*.vue'],
		ignores: [
			'**/*.test.*',
			'**/*.spec.*',
			'**/*.cy.*',
			'**/test/**',
			'**/tests/**',
			'**/__tests__/**',
			'**/__mocks__/**',
		],
		rules: {
			// `@spec` (hydra gate-16 / gate-19 traceability) and `@visual` (the
			// visual-coverage gate) are this fleet's own JSDoc tags. v9 configures
			// `jsdoc/check-tag-names` with no `definedTags`, so without this every
			// annotation reports as an invalid tag name.
			//
			// It must be passed as RULE OPTIONS: once a preset has configured the
			// rule, it reads `definedTags` from its own options object and
			// `settings.jsdoc.definedTags` is ignored.
			'jsdoc/check-tag-names': ['error', { definedTags: ['spec', 'visual'] }],
		},
	},

	{
		// REQ-PPC-008: every word a user reads goes through `t()` / `n()`, so a
		// bare string in a template is an untranslated string. Scoped to the
		// app's own components; tests render fixtures and are not UI.
		files: ['src/**/*.vue'],
		rules: {
			'vue/no-bare-strings-in-template': 'error',
		},
	},

	{
		// The baseline: the 77 components that held bare strings when the
		// rule landed (705 findings, 5 Dec 2026), mostly admin settings views.
		// A RATCHET, not an exemption list to grow: a file leaves this list when
		// its strings are wrapped and translated in every locale, and no file
		// is ever added. A new component is held to the rule from its first line.
		files: [
			'src/components/RbacTable.vue',
			'src/components/cards/ConfigurationCard.vue',
			'src/components/cards/RegisterSchemaCard.vue',
			'src/components/files-sidebar/ExtractionTab.vue',
			'src/components/i18n/RegisterLanguagesEditor.vue',
			'src/components/object-relations/RelatedObjectsTable.vue',
			'src/components/shared/SettingsSection.vue',
			'src/components/shared/ViewModeSwitch.vue',
			'src/dialogs/settings/ClearCacheDialog.vue',
			'src/dialogs/settings/ClearTableDialog.vue',
			'src/dialogs/settings/RebaseConfirmationDialog.vue',
			'src/modals/application/EditApplication.vue',
			'src/modals/configuration/DeleteConfiguration.vue',
			'src/modals/configuration/EditConfiguration.vue',
			'src/modals/configuration/ExportConfiguration.vue',
			'src/modals/configuration/ImportConfiguration.vue',
			'src/modals/configuration/ViewConfiguration.vue',
			'src/modals/consumers/ConsumerGrantModal.vue',
			'src/modals/endpoint/DeleteEndpoint.vue',
			'src/modals/object/CopyObject.vue',
			'src/modals/object/DeleteObject.vue',
			'src/modals/object/DownloadObject.vue',
			'src/modals/object/LockObject.vue',
			'src/modals/object/MergeObject.vue',
			'src/modals/object/MigrationObject.vue',
			'src/modals/object/UploadObject.vue',
			'src/modals/object/ViewObject.vue',
			'src/modals/objectAuditTrail/ViewObjectAuditTrail.vue',
			'src/modals/organisation/DeleteOrganisation.vue',
			'src/modals/organisation/RemoveUserDialog.vue',
			'src/modals/register/DeleteRegister.vue',
			'src/modals/register/ImportRegister.vue',
			'src/modals/schema/DeleteSchema.vue',
			'src/modals/schema/DeleteSchemaObjects.vue',
			'src/modals/schema/DeleteSchemaProperty.vue',
			'src/modals/schema/EditSchemaProperty.vue',
			'src/modals/schema/ExploreSchema.vue',
			'src/modals/schema/UploadSchema.vue',
			'src/modals/schema/ValidateSchema.vue',
			'src/modals/settings/ClearCacheModal.vue',
			'src/modals/settings/LLMConfigModal.vue',
			'src/modals/settings/MassValidateModal.vue',
			'src/modals/settings/llm/LlmOllamaUrlField.vue',
			'src/modals/settings/vectorization/VectorizationPrediction.vue',
			'src/modals/settings/vectorization/VectorizationProgress.vue',
			'src/modals/source/DeleteSource.vue',
			'src/modals/source/ViewSource.vue',
			'src/sidebars/logs/SearchTrailSideBar.vue',
			'src/sidebars/register/RegisterSideBar.vue',
			'src/views/Endpoint/EndpointDetails.vue',
			'src/views/Endpoint/EndpointsIndex.vue',
			'src/views/application/ApplicationDetails.vue',
			'src/views/configuration/ConfigurationsIndex.vue',
			'src/views/deleted/DeletedIndex.vue',
			'src/views/flows/FlowOverview.vue',
			'src/views/flows/FlowRunDetail.vue',
			'src/views/integration/IntegrationsView.vue',
			'src/views/object/ObjectDetails.vue',
			'src/views/object/ObjectsIndex.vue',
			'src/views/object/ObjectsList.vue',
			'src/views/register/DetailChartGrid.vue',
			'src/views/register/RegisterApi.vue',
			'src/views/register/RegisterDetail.vue',
			'src/views/register/RegisterModelDiagram.vue',
			'src/views/schema/SchemaDetails.vue',
			'src/views/settings/sections/ApiTokenConfiguration.vue',
			'src/views/settings/sections/CacheManagement.vue',
			'src/views/settings/sections/FileConfiguration.vue',
			'src/views/settings/sections/LlmConfiguration.vue',
			'src/views/settings/sections/LogIntegrity.vue',
			'src/views/settings/sections/MultitenancyConfiguration.vue',
			'src/views/settings/sections/PermissionMatrix.vue',
			'src/views/settings/sections/PushNotificationsConfiguration.vue',
			'src/views/settings/sections/RbacConfiguration.vue',
			'src/views/settings/sections/RetentionConfiguration.vue',
			'src/views/settings/sections/SectionSaveActions.vue',
			'src/views/settings/sections/StatisticsOverview.vue',
		],
		rules: {
			'vue/no-bare-strings-in-template': 'off',
		},
	},

	{
		// `t` and `n` are imported for translation wiring that is not always called
		// yet. For `.ts`/`.vue` v9 turns the CORE `no-unused-vars` off and drives
		// `@typescript-eslint/no-unused-vars` instead, so the pattern belongs on
		// the TS rule.
		//
		// 🔴 SCOPED for the same reason as the block above: in an unscoped object
		// this applies to plain `.js` too, where v9 has NOT registered
		// `@typescript-eslint`, and eslint then refuses to run at all with
		// "could not find plugin @typescript-eslint".
		//
		// ⚠️ The swap is per-file-type, not global: `--print-config` on a `.js`
		// file reports `@typescript-eslint/no-unused-vars: undefined` and core
		// `no-unused-vars: [2, …]`. Plain `.js` therefore gets no ignore pattern
		// from here, which is deliberate — widening it would hide dead bindings.
		files: ['**/*.ts', '**/*.tsx', '**/*.vue'],
		rules: {
			'@typescript-eslint/no-unused-vars': [
				'error',
				{
					varsIgnorePattern: '^(t|n)$',
					argsIgnorePattern: '^_',
					ignoreRestSiblings: true,
				},
			],
		},
	},

	{
		// Node-side CLI checkers under tests/ legitimately use console and
		// process.exit, and ship as plain JS with no shebang. A GLOB, not a file
		// list: an explicit list silently stopped covering every new checker.
		files: ['tests/**/*.js', 'tests/**/*.mjs', 'tests/**/*.ts'],
		rules: {
			'no-console': 'off',
			'n/no-process-exit': 'off',
			'n/hashbang': 'off',
			// Tests import devDependencies by definition; this rule is about what
			// ships in the published package, which tests/ never does.
			'n/no-unpublished-import': 'off',
		},
	},

	{
		// `_` / `__` as a deliberate throwaway binding — `catch (_)`, a discarded
		// destructuring slot. Narrow on purpose: the pattern matches UNDERSCORES
		// ONLY, so a real name that happens to start with `_` is still reported.
		//
		// 🔴 `.js` / `.mjs` ONLY, NOT `.ts`. The CORE rule is not TypeScript-aware:
		// applied to a `.ts` file it reads the parameter NAMES inside a function
		// TYPE as bindings and reports them unused. Measured on humaniq —
		//
		//   t?: (app: string, key: string) => string
		//
		// produced four `no-unused-vars` errors for `app` and `key`, which are
		// documentation, not variables. The same mis-scoping made every unused
		// `catch (e)` in a `.ts` spec report TWICE, once per rule.
		//
		// v9 already turns the core rule off for `.ts` and drives
		// `@typescript-eslint/no-unused-vars` instead; naming `.ts` here switched
		// it back on. TypeScript files are handled by the block below.
		files: ['tests/**/*.js', 'tests/**/*.mjs'],
		rules: {
			'no-unused-vars': [
				'error',
				{
					// vars/caught: UNDERSCORES ONLY, so a real name that merely
					// starts with `_` is still reported.
					varsIgnorePattern: '^_+$',
					caughtErrors: 'all',
					caughtErrorsIgnorePattern: '^_+$',
					// args: leading underscore, which is what NC's own TypeScript
					// block uses (`argsIgnorePattern: '^_'`) — a positional
					// parameter often has to keep a descriptive name to document
					// the signature even when the body ignores it.
					argsIgnorePattern: '^_',
					ignoreRestSiblings: true,
				},
			],
		},
	},

	{
		// The TypeScript half of the block above. Same intent, same patterns, on
		// the rule that actually understands the language: it knows a name inside
		// a function type is not a binding, so type annotations stay quiet while a
		// genuinely dead local is still reported.
		files: ['tests/**/*.ts', 'tests/**/*.tsx'],
		rules: {
			'@typescript-eslint/no-unused-vars': [
				'error',
				{
					varsIgnorePattern: '^_+$',
					caughtErrors: 'all',
					caughtErrorsIgnorePattern: '^_+$',
					argsIgnorePattern: '^_',
					ignoreRestSiblings: true,
				},
			],
		},
	},

	{
		// 🔴 Node-side CLI tooling under `scripts/`, which is COMMONJS. Flat
		// config defaults every `.js` to ESM with browser-ish globals, so without
		// this block eslint reports the CommonJS wrapper itself as undefined
		// identifiers. Measured on this app: 52 of the 233 errors under
		// `tests/` + `scripts/` were `no-undef`, ALL of them in `scripts/`, and
		// all five names were the environment rather than a typo — `process` 23,
		// `require` 20, `__dirname` 6, `__filename` 2, `module` 1.
		//
		// This is describing the environment, not relaxing a rule, and it is the
		// same argument the test-globals block below makes: declaring them keeps
		// `no-undef` able to do its real job, which is catching a genuinely
		// misspelled identifier. Suppressing the rule instead would bury that.
		//
		// `no-console` is off because printing its report is what a CLI checker
		// is FOR.
		//
		// 🔴 NO `n/*` ENTRIES HERE, DELIBERATELY. `eslint-plugin-n` is NOT
		// registered for these files under eslint 10 + @nextcloud/eslint-config
		// 9, so `'n/no-process-exit': 'off'` would be dead config that reads as
		// if it were doing something. Measured both ways on this app: 0 `n/`
		// findings with the entries and 0 without.
		//
		// What DID report was the opposite — four `scripts/*.js` carried
		// `/* eslint-disable n/no-process-exit */` and `/* eslint-disable
		// n/shebang */` left over from the eslintrc era, and an inline disable
		// naming an unregistered plugin is itself an error ("Definition for rule
		// 'n/shebang' was not found"). Those 8 comments are removed; do not add
		// `n/*` rules back to replace them.
		//
		// ⚠️ `.js` and `.cjs` ONLY. A `scripts/*.mjs` is genuinely ESM and must
		// keep the default `sourceType`, or `import` stops parsing there.
		files: ['scripts/**/*.js', 'scripts/**/*.cjs'],
		languageOptions: {
			sourceType: 'commonjs',
			globals: {
				require: 'readonly',
				module: 'writable',
				exports: 'writable',
				process: 'readonly',
				__dirname: 'readonly',
				__filename: 'readonly',
				console: 'readonly',
				Buffer: 'readonly',
				global: 'readonly',
				URL: 'readonly',
				TextEncoder: 'readonly',
				TextDecoder: 'readonly',
			},
		},
		rules: {
			'no-console': 'off',
		},
	},

	{
		// The ESM half of the block above. A `scripts/*.mjs` is genuinely a module
		// and must keep the default `sourceType`, so it gets Node's globals but
		// none of the CommonJS wrapper. Measured: `process` reported undefined 2x
		// in hermiq's generate-opengemeenten-icons.mjs and 4x in openregister's
		// l10n/runtime-check.mjs, which the `.js`/`.cjs` block deliberately does
		// not match.
		files: ['scripts/**/*.mjs', 'tests/**/*.mjs'],
		languageOptions: {
			globals: {
				process: 'readonly',
				console: 'readonly',
				Buffer: 'readonly',
				global: 'readonly',
				URL: 'readonly',
				TextEncoder: 'readonly',
				TextDecoder: 'readonly',
			},
		},
		rules: {
			'no-console': 'off',
		},
	},

	{
		// eslint must not try to PARSE a shell script. `tests/e2e/seed.test.sh`
		// matches the `**/*.test.*` glob some presets use, and eslint then reads
		// it as JavaScript and reports "Parsing error: Unexpected character" —
		// a finding about a file it should never have opened.
		ignores: ['**/*.sh', '**/*.bash'],
	},


	{
		// Test globals. Several apps keep their spec files INSIDE `src/`, which the
		// lint script scans, and neither `@nextcloud/eslint-config` nor the runner
		// declares the framework globals. Without this, `no-undef` reports every
		// `describe` / `it` / `expect` as undefined: 1203 findings in openregister
		// alone, all from 7 identifiers.
		//
		// This is describing the environment, not relaxing a rule — the same reason
		// a webpack `require.context` file declares `require`. It matters that they
		// are declared rather than suppressed: 1203 fake findings would bury any
		// REAL `no-undef` in the same app, and `no-undef` is the rule that catches
		// a genuine typo'd identifier.
		files: [
			'**/*.{test,spec}.{js,mjs,ts,tsx,vue}',
			'**/{test,tests,__tests__,__mocks__}/**/*.{js,mjs,ts,tsx,vue}',
		],
		languageOptions: {
			globals: {
				describe: 'readonly',
				it: 'readonly',
				test: 'readonly',
				expect: 'readonly',
				beforeEach: 'readonly',
				afterEach: 'readonly',
				beforeAll: 'readonly',
				afterAll: 'readonly',
				vi: 'readonly',
				jest: 'readonly',
				suite: 'readonly',
			},
		},
	},

	// eslint-config-prettier LAST OF THE PRESETS, and it has to be: it only turns
	// rules OFF, and what it turns off is everything prettier owns — including the
	// `@stylistic/*` family v9 introduces (`indent`, `quotes`, `semi`).
	//
	// Those three AGREE with @nextcloud/prettier-config (tab / single / never),
	// which is why Nextcloud ships both packages. Agreement is not the point: two
	// tools formatting the same bytes is the unfixable state this fleet already
	// hit with php-cs-fixer and PHPCS, so exactly one of them is allowed an
	// opinion and prettier is it. `prettier --check` runs as its own CI job.
	//
	// NOTE: forms additionally uses `eslint-plugin-prettier/recommended`, which
	// reports prettier violations AS eslint errors. Deliberately not adopted —
	// this fleet already runs `prettier --check` separately, and doing both means
	// one defect reported twice in two places.
	eslintConfigPrettier,

	{
		// AFTER eslint-config-prettier, because prettier's config does NOT cover
		// this rule and it has to stay off. `@stylistic/exp-list-style` rewrites a
		// wrapped expression list to put a trailing comma before the closing paren
		// (`… : v,)`), which prettier immediately reformats back — the two tools
		// fight over the same bytes forever. `nextcloud/forms` disables exactly
		// this rule in its own flat config, so switching it off is matching
		// Nextcloud's resolution rather than diverging from it.
		name: 'conduction/prettier-jurisdiction',
		rules: {
			'@stylistic/exp-list-style': 'off',
		},
	},

	{
		// Golden fixtures record what the code under test was given, and an
		// empty key is one of the inputs it has to survive (an empty slug in the
		// slug/id lookup, an empty CSV header in the row import). The rule
		// guards hand-written JSON; here the "" key is the test, not a typo.
		// The same holds for PHP_INT_MAX (an offset past every page): PHP reads
		// it exactly, and only a JavaScript reader would round it.
		name: 'conduction/golden-fixtures-empty-keys',
		files: ['tests/**/fixtures/*.json'],
		rules: {
			'json/no-empty-keys': 'off',
			'json/no-unsafe-values': 'off',
		},
	},
]
