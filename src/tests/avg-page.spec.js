/*!
 * The AVG page (story openregister#21926): declared as a dashboard with five
 * tabs, the activities created, edited and archived through the declared
 * actions, the accountability and compliance tabs reading their endpoints,
 * and the DSAR and Cases tabs mounting registered widgets. Every function the
 * old AvgIndex view offered is reachable from this declaration.
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import fs from 'fs'
import path from 'path'

const ROOT = path.resolve(__dirname, '..', '..')
const read = (...parts) => fs.readFileSync(path.join(ROOT, ...parts), 'utf8')
const readJson = (...parts) => JSON.parse(read(...parts))

const API = '/apps/openregister/api/v1/avg'

const fragment = readJson('src', 'manifest.d', 'avg-page.json')
const base = readJson('src', 'manifest.json')
const registry = read('src', 'registry.js')
const page = fragment.pages.find((p) => p.id === 'avg')
const widgets = Object.fromEntries(page.config.widgets.map((w) => [w.id, w]))

describe('the AVG page', () => {
	it('is a dashboard at /avg, and no longer a routed custom page', () => {
		expect(page.type).toBe('dashboard')
		expect(page.route).toBe('/avg')
		const custom = base.pages.filter((p) => p.id === 'avg' || p.component === 'AvgIndex')
		expect(custom).toEqual([])
	})

	it('has the tabs Activities, Accountability, DSAR, Cases and Compliance, in that order', () => {
		const tabs = widgets['avg-tabs']
		expect(tabs.type).toBe('tabs')
		expect(tabs.content.tabs.map((tab) => tab.label)).toEqual([
			'Activities',
			'Accountability',
			'DSAR',
			'Cases',
			'Compliance',
		])
		tabs.content.tabs.forEach((tab) => {
			expect(widgets[tab.widgetId]).toBeDefined()
		})
		expect(page.config.layout.map((l) => l.widgetId)).toEqual(['avg-tabs'])
	})

	it('lists the processing activities and creates, edits and archives them', () => {
		const activities = widgets['avg-activities']
		expect(activities.type).toBe('record-list')
		expect(activities.content.endpointSource.url).toBe(`${API}/processing-activities`)

		const create = page.config.headerActions.find((a) => a.id === 'avg-new-activity')
		expect(create).toMatchObject({ type: 'open-modal', target: 'EditActivityDialog' })

		const [edit, archive] = activities.content.rowActions
		expect(edit).toMatchObject({ type: 'open-modal', target: 'EditActivityDialog' })
		// Archiving asks first: the row action opens the confirm dialog, which
		// does the DELETE itself.
		expect(archive).toMatchObject({ type: 'open-modal', target: 'ArchiveActivityDialog' })
		expect(archive.endpoint).toBeUndefined()
	})

	it('opens an activity on its detail page, read from its own endpoint', () => {
		const activities = widgets['avg-activities'].content
		expect(activities).toMatchObject({ rowRoute: 'avg-activity', rowIdField: 'uuid' })

		const detail = fragment.pages.find((p) => p.id === 'avg-activity')
		expect(detail).toMatchObject({
			route: '/avg/activities/:id',
			type: 'detail',
			config: {
				entitySource: 'endpoint',
				sourceConfig: { url: `${API}/processing-activities/{id}` },
			},
		})
	})

	it('reads the accountability document and the compliance scan from their endpoints', () => {
		expect(widgets['avg-accountability'].content.endpointSource).toEqual({
			url: `${API}/accountability`,
			responsePath: 'activities',
		})
		expect(widgets['avg-compliance'].content.endpointSource).toEqual({
			url: `${API}/compliance`,
			// The scan answers { issues: { unannotatedSchemasWithPii: [...] } }; the list reads the array.
			responsePath: 'issues.unannotatedSchemasWithPii',
		})
	})

	it('mounts the DSAR and Cases tabs from registered widgets, and the activity dialog from a registered modal', () => {
		expect(widgets['avg-dsar']).toMatchObject({ type: 'custom', component: 'AvgDsarWidget' })
		expect(widgets['avg-cases']).toMatchObject({ type: 'custom', component: 'AvgCasesWidget' })
		expect(registry).toMatch(/AvgDsarWidget: widget\(\(\) => import\('\.\/views\/avg\/widgets\/AvgDsarWidget\.vue'\)\)/)
		expect(registry).toMatch(/AvgCasesWidget: widget\(\(\) => import\('\.\/views\/avg\/widgets\/AvgCasesWidget\.vue'\)\)/)
		expect(registry).toMatch(/EditActivityDialog: modal\(\(\) => import\('\.\/dialogs\/avg\/EditActivityDialog\.vue'\)\)/)
	})
})
