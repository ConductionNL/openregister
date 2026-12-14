import EntityDetail from './EntityDetail.vue'

/**
 * A detection decided by another reviewer under a hiding review policy is
 * marked as decided, without its ground (reviewer-owns-their-decisions 2.2).
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md#requirement-a-schema-can-hide-one-reviewers-decisions-from-another-req-rod-002
 */

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn(), patch: jest.fn() },
}))
jest.mock('@nextcloud/dialogs', () => ({ __esModule: true, showError: jest.fn() }))
jest.mock('@nextcloud/l10n', () => ({
	__esModule: true,
	t: (app, text) => text,
	translate: (app, text) => text,
}))
jest.mock('@nextcloud/router', () => ({
	__esModule: true,
	generateUrl: (path) => path,
}))
jest.mock('@nextcloud/vue', () => ({ __esModule: true }))
jest.mock('./EntityStatsTable.vue', () => ({ __esModule: true, default: {} }))
jest.mock('../../eventBus.js', () => ({
	__esModule: true,
	default: { on: jest.fn(), off: jest.fn() },
}))
jest.mock('../../services/menuActions.js', () => ({
	__esModule: true,
	refreshAction() {},
}))
jest.mock('../../store/store.js', () => ({
	__esModule: true,
	navigationStore: {
		sidebarState: { entities: false },
		setSidebarState: jest.fn(),
	},
}))

describe('EntityDetail decided by another reviewer', () => {
	const { decidedElsewhere } = EntityDetail.methods

	it('marks a relation whose decision the server hid', () => {
		expect(decidedElsewhere({ id: 1, decision: 'hidden', bases: null })).toBe(
			true,
		)
	})

	it("does not mark an undecided relation or the reader's own decision", () => {
		expect(decidedElsewhere({ id: 2 })).toBe(false)
		expect(
			decidedElsewhere({
				id: 3,
				decision: '7c1d0f5e-0000-4000-8000-000000000001',
				bases: ['5.1.2e'],
			}),
		).toBe(false)
		expect(decidedElsewhere(null)).toBe(false)
	})
})
