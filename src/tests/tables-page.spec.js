/*!
 * The tables page is a declared index page with the reader's register and
 * schema pick, and every action it names has a registered handler.
 *
 * @spec openspec/changes/declarative-pages-own-gap-2-tables/specs/openregister-app-manifest/spec.md
 * @license EUPL-1.2
 * @copyright 2027 Conduction B.V.
 */

jest.mock('../store/store.js', () => ({}))

import fs from 'fs'
import path from 'path'
import objectListActions from '../handlers/objectListActions.js'

const manifest = JSON.parse(
	fs.readFileSync(path.resolve(__dirname, '..', 'manifest.json'), 'utf8'),
)
const page = manifest.pages.find((p) => p.id === 'tables')

describe('the tables page', () => {
	it('is an index page on /tables with the source picker', () => {
		expect(page.route).toBe('/tables')
		expect(page.type).toBe('index')
		expect(page.component).toBeUndefined()
		expect(page.config.sourcePicker).toBe(true)
	})

	it('offers the table, cards, board, calendar, tree, map and gallery views', () => {
		expect(page.config.viewModes).toEqual([
			'table', 'cards', 'board', 'calendar', 'tree', 'map', 'gallery',
		])
	})

	it('names only row and bulk handlers that are registered', () => {
		const named = [
			...page.config.actions.map((a) => a.handler),
			...page.config.bulkActions.map((a) => a.handler),
		]
		expect(named.sort()).toEqual(Object.keys(objectListActions).sort())
	})

	it('keeps mass copy, delete, export and the step runner', () => {
		expect(page.config.showMassCopy).toBe(true)
		expect(page.config.showMassDelete).toBe(true)
		expect(page.config.exportFormats).toEqual([{ id: 'csv', label: 'CSV (.csv)' }])
		expect(page.config.bulkTransitions).toBe(true)
	})
})
