/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md
 */
import {
	addUserToOrganisation,
	goToOrganisation,
	organisationWebsite,
	setActiveOrganisation,
} from './organisationRowActions.js'

const mockOrganisation = { setActiveOrganisationById: jest.fn() }
const mockNavigation = { setTransferData: jest.fn(), setModal: jest.fn() }
const mockReload = jest.fn()
const mockShowError = jest.fn()

jest.mock('./pinia.js', () => ({}))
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
})
