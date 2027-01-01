/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The organisations index's row actions as named handlers, so the manifest
 * can declare them (`config.actions[].handler`) instead of a hand-written page.
 * Each takes the organisation row.
 *
 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md
 */

import { getCurrentUser } from '@nextcloud/auth'
import { translate as t } from '@nextcloud/l10n'
import { rowHandlers } from './actionRow.js'
import pinia from './pinia.js'
import { useNavigationStore } from './store/modules/navigation.js'
import { useOrganisationStore } from './store/modules/organisation.js'

/**
 * Make the organisation active and reload the app's data for it.
 *
 * @param {object} organisation The row
 * @return {Promise<void>}
 */
export async function setActiveOrganisation(organisation) {
	// Loaded on use, as in customComponents.js: the handler registry is
	// imported at boot and by page tests that have no dialogs module.
	const [{ showError, showSuccess }, { reloadAppData }] = await Promise.all([
		import('@nextcloud/dialogs'),
		import('./services/AppInitializationService.js'),
	])
	try {
		await useOrganisationStore(pinia).setActiveOrganisationById(organisation.uuid)
		showSuccess(t('openregister', 'Active organisation changed successfully'))
		await reloadAppData()
	} catch (error) {
		showError(t('openregister', 'Failed to change active organisation: {error}', { error: error.message }))
	}
}

/**
 * Open the modal that adds a user to the organisation.
 *
 * @param {object} organisation The row
 * @return {void}
 */
export function addUserToOrganisation(organisation) {
	const navigation = useNavigationStore(pinia)
	navigation.setTransferData({ organisationUuid: organisation?.uuid ?? null })
	navigation.setModal('joinOrganisation')
}

/**
 * The organisation's website as an absolute URL, or null without one.
 *
 * @param {object} organisation The row
 * @return {string|null} The URL
 */
export function organisationWebsite(organisation) {
	const website = organisation?.website
	if (!website) {
		return null
	}
	const absolute = website.startsWith('http://') || website.startsWith('https://')
	return absolute ? website : `https://${website}`
}

/**
 * Open the organisation's website in a new tab.
 *
 * @param {object} organisation The row
 * @return {void}
 */
export function goToOrganisation(organisation) {
	const url = organisationWebsite(organisation)
	if (url) {
		window.open(url, '_blank', 'noopener,noreferrer')
	}
}

/**
 * Whether the current user may edit the organisation: an admin, or its owner.
 * The server checks again; this only decides whether Edit is offered.
 *
 * @param {object} organisation The row
 * @return {boolean} True when Edit is offered
 */
export function canEditOrganisation(organisation) {
	const user = getCurrentUser()
	return user?.isAdmin === true || (Boolean(user?.uid) && organisation?.owner === user.uid)
}

/**
 * Open the organisation form for the row, when the user may edit it.
 *
 * @param {object} organisation The row
 * @return {void}
 */
export function editOrganisation(organisation) {
	if (!canEditOrganisation(organisation)) {
		return
	}
	useOrganisationStore(pinia).setOrganisationItem(organisation)
	useNavigationStore(pinia).setModal('editOrganisation')
}

/**
 * Open an empty organisation form (the page's Create organisation action).
 *
 * @return {void}
 */
export function createOrganisation() {
	useOrganisationStore(pinia).setOrganisationItem(null)
	useNavigationStore(pinia).setModal('editOrganisation')
}

export default rowHandlers({
	setActiveOrganisation,
	editOrganisation,
	createOrganisation,
	addUserToOrganisation,
	goToOrganisation,
})
