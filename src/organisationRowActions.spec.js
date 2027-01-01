/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md
 */

import {
	addUserToOrganisation,
	canEditOrganisation,
	createOrganisation,
	editOrganisation,
	goToOrganisation,
	organisationWebsite,
	setActiveOrganisation,
} from './organisationRowActions.js'

const mockOrganisation = { setActiveOrganisationById: jest.fn(), setOrganisationItem: jest.fn() }
let mockUser = null
const mockNavigation = { setTransferData: jest.fn(), setModal: jest.fn() }
const mockReload = jest.fn()
const mockShowError = jest.fn()

jest.mock('./pinia.js', () => ({}))
jest.mock('@nextcloud/auth', () => ({ getCurrentUser: () => mockUser }))
jest.mock('./store/modules/organisation.js', () => ({ useOrganisationStore: () => mockOrganisation }))
jest.mock('./store/modules/navigation.js', () => ({ useNavigationStore: () => mockNavigation }))
jest.mock('./services/AppInitializationService.js', () => ({ reloadAppData: () => mockReload() }))
jest.mock('@nextcloud/dialogs', () => ({ showSuccess: jest.fn(), showError: (m) => mockShowError(m) }))
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars) => text.replace(/\{(\w+)\}/g, (_, k) => vars?.[k] ?? ''),
}))

beforeEach(() => jest.clearAllMocks())

describe('organisation row actions', () => {
	it('makes the row active and reloads the app data', async () => {
		mockOrganisation.setActiveOrganisationById.mockResolvedValue()
		await setActiveOrganisation({ uuid: 'u1' })
		expect(mockOrganisation.setActiveOrganisationById).toHaveBeenCalledWith('u1')
		expect(mockReload).toHaveBeenCalled()
	})

	it('reports a refused switch and reloads nothing', async () => {
		mockOrganisation.setActiveOrganisationById.mockRejectedValue(new Error('denied'))
		await setActiveOrganisation({ uuid: 'u1' })
		expect(mockShowError).toHaveBeenCalledWith('Failed to change active organisation: denied')
		expect(mockReload).not.toHaveBeenCalled()
	})

	it('opens the add-user modal for the row', () => {
		addUserToOrganisation({ uuid: 'u2' })
		expect(mockNavigation.setTransferData).toHaveBeenCalledWith({ organisationUuid: 'u2' })
		expect(mockNavigation.setModal).toHaveBeenCalledWith('joinOrganisation')
	})

	it('makes a website absolute and leaves one with a scheme alone', () => {
		expect(organisationWebsite({ website: 'acme.nl' })).toBe('https://acme.nl')
		expect(organisationWebsite({ website: 'http://acme.nl' })).toBe('http://acme.nl')
		expect(organisationWebsite({})).toBe(null)
	})

	it('opens the website in a new tab, and nothing without one', () => {
		const open = jest.spyOn(window, 'open').mockImplementation(() => null)
		goToOrganisation({ website: 'acme.nl' })
		goToOrganisation({})
		expect(open).toHaveBeenCalledTimes(1)
		expect(open).toHaveBeenCalledWith('https://acme.nl', '_blank')
		open.mockRestore()
	})

	it('offers Edit to an admin and to the owner only', () => {
		mockUser = { uid: 'anna', isAdmin: false }
		expect(canEditOrganisation({ owner: 'anna' })).toBe(true)
		expect(canEditOrganisation({ owner: 'bob' })).toBe(false)
		mockUser = { uid: 'root', isAdmin: true }
		expect(canEditOrganisation({ owner: 'bob' })).toBe(true)
		mockUser = null
		expect(canEditOrganisation({ owner: undefined })).toBe(false)
	})

	it('opens the form for an organisation the user may edit, and not for another', () => {
		mockUser = { uid: 'anna', isAdmin: false }
		editOrganisation({ uuid: 'u3', owner: 'bob' })
		expect(mockNavigation.setModal).not.toHaveBeenCalled()
		editOrganisation({ uuid: 'u3', owner: 'anna' })
		expect(mockOrganisation.setOrganisationItem).toHaveBeenCalledWith({ uuid: 'u3', owner: 'anna' })
		expect(mockNavigation.setModal).toHaveBeenCalledWith('editOrganisation')
	})

	it('opens an empty form to create an organisation', () => {
		createOrganisation()
		expect(mockOrganisation.setOrganisationItem).toHaveBeenCalledWith(null)
		expect(mockNavigation.setModal).toHaveBeenCalledWith('editOrganisation')
	})
})

describe('the registered organisation handlers', () => {
	it('take the row from the scope nextcloud-vue calls them with', async () => {
		const { default: handlers } = await import('./organisationRowActions.js')
		handlers.addUserToOrganisation({ actionId: 'add-user', item: { uuid: 'u2' } })
		expect(mockNavigation.setTransferData).toHaveBeenCalledWith({ organisationUuid: 'u2' })
	})

	it('open the add-user dialog without an organisation from the header', async () => {
		const { default: handlers } = await import('./organisationRowActions.js')
		handlers.addUserToOrganisation({ actionId: 'add-user' })
		expect(mockNavigation.setTransferData).toHaveBeenCalledWith({ organisationUuid: null })
		expect(mockNavigation.setModal).toHaveBeenCalledWith('joinOrganisation')
	})
})

describe('the organisation page declares the same Edit gate', () => {
	it('shows Edit only to an admin or the owner', () => {
		const manifest = require('./manifest.json')
		const page = manifest.pages.find((candidate) => candidate.id === 'organisation')
		const edit = page.config.actions.find((action) => action.id === 'edit')

		expect(edit.handler).toBe('editOrganisation')
		expect(edit.visibleWhen).toEqual({
			any: [
				{ readerGroups: ['admin'] },
				{ field: 'owner', op: 'eq', value: '@me' },
			],
		})
	})
})
