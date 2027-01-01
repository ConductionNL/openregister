/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The objects index's lock and unlock row actions as named handlers, so the
 * manifest can declare them (`config.actions[].handler`) instead of the
 * hand-written objects list. Each takes the object row.
 *
 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md
 */

import { translate as t } from '@nextcloud/l10n'
import { rowHandlers } from './actionRow.js'
import pinia from './pinia.js'
import { useNavigationStore } from './store/modules/navigation.js'
import { useObjectStore } from './store/modules/object.js'
import { ensureTypeWithSlugs } from './store/objectTypeSlugs.js'

/**
 * The register, schema and id a row names, read from its `@self` block.
 *
 * @param {object} object The row
 * @return {{register: string, schema: string, id: string}|null} The address, or null when a part is missing
 */
export function objectAddress(object) {
	const row = object ?? {}
	const self = row['@self'] ?? {}
	const address = {
		register: firstSet(self.register, row.register),
		schema: firstSet(self.schema, row.schema),
		id: firstSet(self.id, self.uuid, row.id, row.uuid),
	}
	if (Object.values(address).some((part) => !part)) {
		return null
	}
	return Object.fromEntries(Object.entries(address).map(([key, value]) => [key, String(value)]))
}

/**
 * The first value that is neither undefined nor null.
 *
 * @param {...*} values The candidates, in order
 * @return {*} The first set value, or undefined
 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md#requirement-the-objects-and-organisations-pages-are-declared-index-pages
 */
function firstSet(...values) {
	return values.find((value) => value !== undefined && value !== null)
}

/**
 * The store's object type for an address, registered with the store first.
 *
 * @param {object} store The object store
 * @param {{register: string, schema: string}} address The object's address
 * @return {string} The type
 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md#requirement-the-objects-and-organisations-pages-are-declared-index-pages
 */
function storeType(store, address) {
	const type = `${address.register}-${address.schema}`
	ensureTypeWithSlugs(store, { type, register: address.register, schema: address.schema, slugs: {} })
	return type
}

/**
 * Open the lock dialog for the object, as the objects list did.
 *
 * @param {object} object The row
 * @return {void}
 */
export function lockObject(object) {
	useObjectStore(pinia).setObjectItem(object)
	useNavigationStore(pinia).setModal('lockObject')
}

/**
 * Unlock the object and say whether it worked.
 *
 * @param {object} object The row
 * @return {Promise<boolean>} True when the object was unlocked
 */
export async function unlockObject(object) {
	const { showError, showSuccess } = await import('@nextcloud/dialogs')
	const error = await unlockError(object)
	if (error) {
		showError(error)
		return false
	}
	showSuccess(t('openregister', 'Object unlocked successfully'))
	return true
}

/**
 * Ask the store to unlock the object.
 *
 * @param {object} object The row
 * @return {Promise<string|null>} Why it failed, or null when it is unlocked
 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md#requirement-the-objects-and-organisations-pages-are-declared-index-pages
 */
async function unlockError(object) {
	const address = objectAddress(object)
	if (!address) {
		return t('openregister', 'Error')
	}
	const store = useObjectStore(pinia)
	const answer = await store.unlockObject(storeType(store, address), address.id)
	return answer ? null : (store.lifecycleError?.message || t('openregister', 'Error'))
}

export default rowHandlers({
	lockObject,
	unlockObject,
})
