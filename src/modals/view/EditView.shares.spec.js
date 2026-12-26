/*!
 * The view edit modal sends its user shares where the server reads them: in
 * the one `sharedWith` list as `{ user, mode }`, next to the group shares,
 * and reads them back from that list (openregister#4046).
 *
 * @spec openspec/specs/saved-search-views/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import EditView from './EditView.vue'

jest.mock('../../components/RbacTable.vue', () => ({}))
jest.mock('../../components/tabs/AppTab.vue', () => ({}))
jest.mock('../../components/tabs/AppTabs.vue', () => ({}))
jest.mock('../organisation/RemoveUserDialog.vue', () => ({}))
jest.mock('@nextcloud/dialogs', () => ({}))
jest.mock('@nextcloud/vue', () => ({}))
jest.mock('vue-material-design-icons/AccountCircle.vue', () => ({}))
jest.mock('vue-material-design-icons/AccountMinus.vue', () => ({}))
jest.mock('vue-material-design-icons/AccountMultiple.vue', () => ({}))
jest.mock('vue-material-design-icons/AccountPlus.vue', () => ({}))
jest.mock('vue-material-design-icons/Cancel.vue', () => ({}))
jest.mock('vue-material-design-icons/Close.vue', () => ({}))
jest.mock('vue-material-design-icons/Cog.vue', () => ({}))
jest.mock('vue-material-design-icons/ContentSave.vue', () => ({}))
jest.mock('vue-material-design-icons/ContentSaveOutline.vue', () => ({}))
jest.mock('vue-material-design-icons/Database.vue', () => ({}))
jest.mock('vue-material-design-icons/Plus.vue', () => ({}))
jest.mock('vue-material-design-icons/ShareVariant.vue', () => ({}))
jest.mock('vue-material-design-icons/Shield.vue', () => ({}))
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => text,
	translatePlural: (app, one) => one,
	t: (app, text) => text,
	n: (app, one) => one,
}))
jest.mock('../../store/store.js', () => ({
	applicationStore: {},
	navigationStore: {},
	organisationStore: {},
	viewsStore: {},
}))

/**
 * A form context holding the given choices.
 *
 * @param {Array<object>} selectedGroups The chosen groups
 * @param {Array<object>} selectedUsers The chosen users
 * @return {object} The context
 */
function formWith(selectedGroups, selectedUsers) {
	return {
		...EditView.data.call({}),
		viewData: {
			name: ' Open cases ',
			description: '',
			isPublic: false,
			isDefault: false,
			query: {},
		},
		selectedGroups,
		selectedUsers,
	}
}

describe('EditView shares', () => {
	it('sends chosen users inside sharedWith, not as a separate list', () => {
		const update = EditView.methods.viewUpdate.call(
			formWith(
				[{ id: 'staff', mode: 'write' }, { id: 'all' }],
				[{ id: 'ann' }, { id: 'bob', mode: 'write' }],
			),
		)

		expect(update.sharedWith).toEqual([
			{ group: 'staff', mode: 'write' },
			{ group: 'all', mode: 'read' },
			{ user: 'ann', mode: 'read' },
			{ user: 'bob', mode: 'write' },
		])
		expect(update).not.toHaveProperty('sharedUsers')
		expect(update.name).toBe('Open cases')
	})

	it('sends an empty share list when nobody is chosen', () => {
		const update = EditView.methods.viewUpdate.call(formWith([], []))

		expect(update.sharedWith).toEqual([])
	})

	it('reads user and group shares apart from the one list', () => {
		const ctx = EditView.data.call({})
		EditView.watch.view.handler.call(ctx, {
			name: 'Mine',
			sharedWith: [
				{ group: 'staff', mode: 'write' },
				{ user: 'ann' },
				{ user: 'bob', mode: 'write' },
			],
		})

		expect(ctx.selectedGroups).toEqual([
			{ id: 'staff', name: 'staff', mode: 'write' },
		])
		expect(ctx.selectedUsers).toEqual([
			{ id: 'ann', name: 'ann', mode: 'read' },
			{ id: 'bob', name: 'bob', mode: 'write' },
		])
	})

	it('round-trips: what is loaded is sent back unchanged', () => {
		const sharedWith = [
			{ group: 'staff', mode: 'write' },
			{ user: 'ann', mode: 'read' },
		]
		const ctx = EditView.data.call({})
		EditView.watch.view.handler.call(ctx, {
			name: 'Mine',
			query: {},
			sharedWith,
		})

		expect(EditView.methods.viewUpdate.call(ctx).sharedWith).toEqual(sharedWith)
	})
})
