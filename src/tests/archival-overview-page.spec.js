/**
 * The Archival page (board OrArchivering): declared, in the Administration
 * group, every widget reading the one overview endpoint, and every string it
 * shows translated.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import fs from 'fs'
import path from 'path'

const ROOT = path.resolve(__dirname, '..', '..')
const read = (...parts) => fs.readFileSync(path.join(ROOT, ...parts), 'utf8')
const readJson = (...parts) => JSON.parse(read(...parts))

const OVERVIEW = '/apps/openregister/api/v1/archival/overview'
const HELD_BACK = '/apps/openregister/api/v1/archival/held-back'

const fragment = readJson('src', 'manifest.d', 'archival-overview-page.json')
const menuLayout = readJson('src', 'menu-layout.json')
const nlJs = read('l10n', 'nl.js')
// The page's labels are frontend strings, so they live in the frontend
// catalogue (l10n/nl.js) only; the backend nl.json no longer carries them.
const nl = (() => {
	let translations = {}
	const OC = {
		L10N: {
			register: (app, t) => {
				translations = t
			},
		},
	}
	new Function('OC', nlJs)(OC)
	return translations
})()
const page = fragment.pages.find((p) => p.id === 'archival')
const widgets = Object.fromEntries(page.config.widgets.map((w) => [w.id, w]))

describe('the Archival page', () => {
	it('is a dashboard at /archival with the draw-up action', () => {
		expect(page.type).toBe('dashboard')
		expect(page.route).toBe('/archival')
		const action = page.config.headerActions.find(
			(a) => a.id === 'draw-up-destruction-list',
		)
		expect(action).toMatchObject({
			type: 'api-call',
			method: 'POST',
			variant: 'primary',
			url: '/apps/openregister/api/v1/archival/destruction-lists/draw-up',
		})
	})

	it('sits in the Administration group with a registered icon', () => {
		const entry = fragment.menu.find((m) => m.id === 'Archival')
		expect(entry.route).toBe('archival')
		expect(menuLayout.relocations.Archival).toBe('AdministrationGroup')
		expect(read('src', 'icons.js')).toMatch(
			new RegExp(
				`import ${entry.icon} from 'vue-material-design-icons/${entry.icon}.vue'`,
			),
		)
	})

	it('holds the four tabs the board draws, each naming a declared widget', () => {
		const tabs = widgets['archival-tabs'].content.tabs
		expect(tabs.map((t) => t.label)).toEqual([
			'Destruction lists',
			'Legal holds',
			'Transfer to e-Depot',
			'Selection list',
		])
		for (const tab of tabs) {
			for (const id of tab.widgetIds || [tab.widgetId]) {
				expect(widgets[id]).toBeDefined()
			}
		}
	})

	it('reads every list and fact card from the overview endpoint', () => {
		const readers = page.config.widgets.filter((w) => w.content.endpointSource)
		expect(readers.map((w) => w.id).sort()).toEqual([
			'destruction-lists',
			'edepot-facts',
			'held-back',
			'legal-holds',
			'selection-list-facts',
			'selection-list-versions',
			'transfers',
		])
		for (const w of readers) {
			// The held-back table reads the retention dry run (appraisal-inherited-from-a-parent REQ-AIP-003).
			expect(w.content.endpointSource.url).toBe(
				w.id === 'held-back' ? HELD_BACK : OVERVIEW,
			)
		}
		expect(widgets['held-off-lists'].content.visibleWhen.endpoint).toBe(OVERVIEW)
	})

	it('approves and rejects a list in review through the existing endpoints', () => {
		const actions = widgets['destruction-lists'].content.rowActions
		expect(actions.map((a) => a.endpoint)).toEqual([
			'/apps/openregister/api/v1/archival/destruction-lists/{uuid}/approve',
			'/apps/openregister/api/v1/archival/destruction-lists/{uuid}/reject',
		])
	})

	it('hands an approved transfer list to the e-Depot from its row (#4048)', () => {
		const handover = widgets.transfers.content.rowActions.find((a) =>
			a.endpoint.startsWith('/apps/openregister/api/v1/transfers?'),
		)
		// POST /api/transfers reads transferListUuid from the request and refuses a list that is not approved.
		expect(handover).toMatchObject({
			label: 'Transfer to e-Depot',
			endpoint: '/apps/openregister/api/v1/transfers?transferListUuid={uuid}',
			visibleWhen: { field: 'status', value: 'approved' },
		})
		expect(handover.method).toBeUndefined()
	})

	it('releases a legal hold from its row, asking the reason the release requires (#4048)', () => {
		const release = widgets['legal-holds'].content.rowActions.find(
			(a) => a.target === 'CnActionDialog',
		)
		expect(release).toMatchObject({
			label: 'Release legal hold',
			type: 'open-modal',
		})
		const config = release.props.config
		// The dialog takes the list row as its record (nextcloud-vue CnActionDialog `row`), so @objectId is the held record.
		expect(config.confirm.request).toEqual({
			method: 'DELETE',
			url: '/apps/openregister/api/v1/archival/legal-holds/@objectId',
		})
		expect(config.reason.required).not.toBe(false)
		for (const s of [
			config.title,
			config.confirm.label,
			config.reason.label,
			config.doneText,
		]) {
			expect([s, nl[s]]).toEqual([s, expect.any(String)])
		}
	})

	it('translates every label it shows into Dutch, in the frontend catalogue', () => {
		const strings = [
			page.title,
			page.config.description,
			...page.config.headerActions.flatMap((a) => [a.label, a.successMessage]),
		]
		for (const w of page.config.widgets) {
			const c = w.content
			strings.push(
				w.title,
				c.emptyText,
				c.errorText,
				c.text,
				c.rowActionsLabel,
			)
			for (const col of c.columns || []) strings.push(col.label)
			for (const a of c.rowActions || []) strings.push(a.label)
			for (const t of c.tabs || []) strings.push(t.label)
			for (const f of c.fields || []) strings.push(f.label)
		}
		for (const s of strings.filter((x) => typeof x === 'string')) {
			expect([s, nl[s]]).toEqual([s, expect.any(String)])
			// The bundle is a key in either catalogue layout: `"k": "v"` as
			// hand-merged, or `"k" : "v"` as the l10n tooling serialises it.
			const quoted = JSON.stringify(s).replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
			expect(nlJs).toMatch(new RegExp(quoted + '\\s*:'))
		}
		expect(nl.Archiving).toBe('Archivering')
	})
})
