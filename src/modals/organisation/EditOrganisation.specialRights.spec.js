/*!
 * The organisation modal decides who may change special rights: an
 * administrator, the organisation's owner, or the creator of a new one.
 * Everybody else sees the Special rights tab read-only.
 *
 * @spec openspec/specs/organisation-special-rights/spec.md#requirement-only-an-administrator-or-the-owner-changes-special-rights-req-osr-005
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { getCurrentUser } from '@nextcloud/auth'
import EditOrganisation from './EditOrganisation.vue'

jest.mock('../../store/store.js', () => ({
	navigationStore: {},
	organisationStore: { organisationItem: null, saveOrganisation: jest.fn() },
}))
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => text,
	translatePlural: (app, one) => one,
}))
jest.mock('@nextcloud/dialogs', () => ({
	showError: jest.fn(),
	showSuccess: jest.fn(),
}))
jest.mock('@nextcloud/vue', () => ({}))
jest.mock('vue-material-design-icons/AccountCircle.vue', () => ({}))
jest.mock('vue-material-design-icons/AccountMinus.vue', () => ({}))
jest.mock('vue-material-design-icons/AccountMultiple.vue', () => ({}))
jest.mock('vue-material-design-icons/AccountPlus.vue', () => ({}))
jest.mock('vue-material-design-icons/Cancel.vue', () => ({}))
jest.mock('vue-material-design-icons/Cog.vue', () => ({}))
jest.mock('vue-material-design-icons/ContentSaveOutline.vue', () => ({}))
jest.mock('vue-material-design-icons/Database.vue', () => ({}))
jest.mock('vue-material-design-icons/Plus.vue', () => ({}))
jest.mock('vue-material-design-icons/Shield.vue', () => ({}))
jest.mock('../../components/RbacTable.vue', () => ({}))
jest.mock('../../components/tabs/AppTab.vue', () => ({}))
jest.mock('../../components/tabs/AppTabs.vue', () => ({}))
jest.mock('./RemoveUserDialog.vue', () => ({}))
jest.mock('@nextcloud/auth', () => ({ getCurrentUser: jest.fn() }))

const { canChangeSpecialRights } = EditOrganisation.computed

/**
 * Whether the caller may change special rights on this organisation.
 *
 * @param {object|null} organisationItem The organisation being edited
 * @param {object|null} user The signed-in user
 * @return {boolean} The answer
 */
function may(organisationItem, user) {
	getCurrentUser.mockReturnValue(user)
	return canChangeSpecialRights.call({ organisationStore: { organisationItem } })
}

describe('EditOrganisation — who may change special rights', () => {
	it('lets the owner change them', () => {
		expect(
			may({ uuid: 'org-1', owner: 'anna' }, { uid: 'anna', isAdmin: false }),
		).toBe(true)
	})

	it('lets an administrator change them', () => {
		expect(
			may({ uuid: 'org-1', owner: 'anna' }, { uid: 'root', isAdmin: true }),
		).toBe(true)
	})

	it('shows them read-only to a member who is not the owner', () => {
		expect(
			may({ uuid: 'org-1', owner: 'anna' }, { uid: 'bram', isAdmin: false }),
		).toBe(false)
	})

	it('shows them read-only on an organisation without an owner', () => {
		expect(
			may({ uuid: 'org-1', owner: '' }, { uid: 'bram', isAdmin: false }),
		).toBe(false)
	})

	it('lets the creator of a new organisation set them', () => {
		expect(may({}, { uid: 'bram', isAdmin: false })).toBe(true)
	})
})
