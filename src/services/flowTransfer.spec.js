/*!
 * The pure helpers of the portable-flows client: the file name and the words
 * the import dialog uses for each outcome.
 *
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import {
	actionLabel,
	exportFilename,
	hasWork,
	versionOutcome,
} from './flowTransfer.js'

jest.mock('@nextcloud/l10n', () => ({
	translate: (app, s, vars = {}) =>
		s.replace(/\{(\w+)\}/g, (m, k) => (k in vars ? vars[k] : m)),
}))

describe('flowTransfer helpers', () => {
	it('names the export file after the count and the day', () => {
		const day = new Date('2026-12-21T10:00:00Z')
		expect(exportFilename(1, day)).toBe('flow-2026-12-21.json')
		expect(exportFilename(3, day)).toBe('flows-3-2026-12-21.json')
	})

	it('labels each action', () => {
		expect(actionLabel({ action: 'create' })).toBe('New')
		expect(actionLabel({ action: 'update' })).toBe('Changed')
		expect(actionLabel({ action: 'unchanged' })).toBe('Unchanged')
		expect(actionLabel({ action: 'failed' })).toBe('Failed')
	})

	it('says which version a flow ends up on', () => {
		expect(
			versionOutcome({ action: 'update', draft: 'existing', draftVersion: 3 }),
		).toBe('Updates draft version 3.')
		expect(versionOutcome({ action: 'update', draft: null })).toBe(
			'Details updated. The version stays the same.',
		)
		expect(versionOutcome({ action: 'failed', message: 'refused' })).toBe(
			'refused',
		)
		expect(versionOutcome({ action: 'unchanged' })).toBe('')
	})

	it('has work only when something is created or changed', () => {
		expect(hasWork(null)).toBe(false)
		expect(hasWork({ summary: { create: 0, update: 0 } })).toBe(false)
		expect(hasWork({ summary: { create: 0, update: 2 } })).toBe(true)
	})
})
