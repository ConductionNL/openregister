/*!
 * The tables page is a manifest index page whose register and schema the
 * reader picks, not the hand-written SearchIndex view.
 *
 * @spec openspec/changes/declarative-pages-own-gap-2
 * @license EUPL-1.2
 * @copyright 2027 Conduction B.V.
 */

import fs from 'fs'
import path from 'path'

const manifest = JSON.parse(
	fs.readFileSync(path.join(__dirname, '..', 'manifest.json'), 'utf8'),
)
const page = manifest.pages.find((candidate) => candidate.id === 'tables')

describe('the tables page', () => {
	it('is an index page on /tables', () => {
		expect(page).toMatchObject({ route: '/tables', type: 'index' })
		expect(page.component).toBeUndefined()
	})

	it('lets the reader pick the register and schema', () => {
		expect(page.config.sourcePicker).toBe(true)
	})

	it('offers the presentations SearchIndex offered', () => {
		expect(page.config.viewModes).toEqual(
			expect.arrayContaining(['table', 'cards', 'map', 'board', 'calendar', 'tree', 'gallery']),
		)
	})

	it('adds the schema\'s bulk actions from OpenRegister to the selection strip', () => {
		expect(page.config.actionsFrom).toBe('openregister')
	})
})

describe('the tables page bulk actions', () => {
	it('names a registered handler for Migrate and Validate', () => {
		const handlers = Object.fromEntries(
			page.config.bulkActions.map((action) => [action.id, action.handler]),
		)

		expect(handlers).toMatchObject({
			migrate: 'openBulkMigrate',
			validate: 'openBulkValidate',
		})
	})

	it('opens the bulk job modal for Change status and Calculate', () => {
		const jobs = page.config.bulkActions
			.filter((action) => action.type === 'open-modal')
			.map((action) => [action.id, action.target, action.props.job])

		expect(jobs).toEqual([
			['transition', 'TablesBulkJobModal', 'transition'],
			['recompute', 'TablesBulkJobModal', 'recompute'],
		])
	})
})
