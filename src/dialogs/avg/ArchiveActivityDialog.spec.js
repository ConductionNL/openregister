/*!
 * ArchiveActivityDialog asks before archiving: nothing is archived until the
 * Archive button is pressed, then the activity is archived, the page's lists
 * reload and the dialog closes; a failure stays in the dialog.
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { emit } from '@nextcloud/event-bus'
import ArchiveActivityDialog from './ArchiveActivityDialog.vue'
import { avgStore } from '../../store/store.js'

jest.mock('@nextcloud/vue', () => ({}))
jest.mock('@conduction/nextcloud-vue', () => ({ CnDialog: {} }))
jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
jest.mock('@nextcloud/event-bus', () => ({ emit: jest.fn(), subscribe: jest.fn(), unsubscribe: jest.fn() }))
jest.mock('../../store/store.js', () => ({
	avgStore: { archiveActivity: jest.fn(), getError: null },
}))

/**
 * Build the dialog's instance with its emits recorded.
 *
 * @param {object|null} row The row the record list passes
 * @return {object} The component options bound to a context with `$emit`
 */
function dialog(row) {
	const emitted = []
	const ctx = {
		...ArchiveActivityDialog.methods,
		row,
		saving: false,
		error: null,
		$emit: (name) => emitted.push(name),
	}
	Object.defineProperty(ctx, 'identifier', {
		get: () => ArchiveActivityDialog.computed.identifier.call(ctx),
	})
	return { ctx, emitted }
}

describe('ArchiveActivityDialog', () => {
	beforeEach(() => {
		jest.clearAllMocks()
		avgStore.getError = null
	})

	it('names the activity by uuid, then id, then code', () => {
		const identifier = ArchiveActivityDialog.computed.identifier
		expect(identifier.call({ row: { uuid: 'u', id: 'i', code: 'c' } })).toBe('u')
		expect(identifier.call({ row: { id: 'i', code: 'c' } })).toBe('i')
		expect(identifier.call({ row: { code: 'c' } })).toBe('c')
		expect(identifier.call({ row: null })).toBeNull()
	})

	it('archives the activity, reloads the lists and closes', async () => {
		avgStore.archiveActivity.mockResolvedValue(true)
		const { ctx, emitted } = dialog({ uuid: 'abc' })

		await ctx.onArchive()

		expect(avgStore.archiveActivity).toHaveBeenCalledWith('abc')
		expect(emit).toHaveBeenCalledWith('cn:page:refresh', {})
		expect(emitted).toEqual(['saved', 'close'])
		expect(ctx.saving).toBe(false)
	})

	it('archives nothing for a row without an identifier', async () => {
		const { ctx, emitted } = dialog(null)

		await ctx.onArchive()

		expect(avgStore.archiveActivity).not.toHaveBeenCalled()
		expect(emitted).toEqual([])
	})

	it('keeps the dialog open and shows the error when archiving fails', async () => {
		avgStore.archiveActivity.mockRejectedValue(new Error('boom'))
		avgStore.getError = 'Failed to archive processing activity'
		const { ctx, emitted } = dialog({ uuid: 'abc' })

		await ctx.onArchive()

		expect(ctx.error).toBe('Failed to archive processing activity')
		expect(emitted).toEqual([])
		expect(emit).not.toHaveBeenCalled()
		expect(ctx.saving).toBe(false)
	})
})
