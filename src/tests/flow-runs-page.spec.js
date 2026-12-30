/*!
 * The Flows page's Runs this week tab opens a real list: the manifest declares
 * the /flow-runs page, the run page it opens rows on is registered, and the
 * Flows table carries the run-health columns the flows source offers.
 *
 * Each of these fails silently in the browser: a tab link without a route
 * lands on the dashboard, and a column the page override drops is just absent.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import fs from 'fs'
import path from 'path'

const manifest = JSON.parse(fs.readFileSync(path.resolve(__dirname, '../manifest.json'), 'utf8'))
const mainSource = fs.readFileSync(path.resolve(__dirname, '../main.js'), 'utf8')
const pageByRoute = (route) => manifest.pages.find((page) => page.route === route)

describe('flow runs page', () => {
	it('declares /flow-runs as an index over the flowRuns source with no app filter', () => {
		const page = pageByRoute('/flow-runs')

		expect(page).toBeDefined()
		expect(page.type).toBe('index')
		expect(page.config.entitySource).toBe('flowRuns')
		expect(page.config.app).toBeUndefined()
		expect(page.config.runsRoute).toBe('/flow-runs')
		expect(page.config.flowsRoute).toBe('/flows')
	})

	it('opens a row on the run page, a route main.js registers', () => {
		const page = pageByRoute('/flow-runs')

		expect(page.config.rowRoute).toBe('flow-run-detail')
		expect(mainSource).toContain("name: 'flow-run-detail'")
		expect(mainSource).toContain("path: '/flow-runs/:uuid'")
	})

	it('keeps page ids unique', () => {
		const ids = manifest.pages.map((page) => page.id)

		expect(new Set(ids).size).toBe(ids.length)
	})

	it('shows the last run and the runs this week on the flow list', () => {
		const keys = pageByRoute('/flows').config.columns.map((column) => column.key)

		expect(keys).toEqual(expect.arrayContaining(['lastRunLabel', 'runsThisWeek']))
	})
})
