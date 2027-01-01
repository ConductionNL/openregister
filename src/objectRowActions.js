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
	const self = object?.['@self'] ?? {}
	const register = self.register ?? object?.register
	const schema = self.schema ?? object?.schema
	const id = self.id ?? self.uuid ?? object?.id ?? object?.uuid
	if (!register || !schema || !id) {
		return null
	}
	return { register: String(register), schema: String(schema), id: String(id) }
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
	const address = objectAddress(object)
	if (!address) {
		showError(t('openregister', 'Error'))
		return false
	}
	const store = useObjectStore(pinia)
	const type = `${address.register}-${address.schema}`
	ensureTypeWithSlugs(store, { type, register: address.register, schema: address.schema, slugs: {} })
	const answer = await store.unlockObject(type, address.id)
	if (!answer) {
		showError(store.lifecycleError?.message || t('openregister', 'Error'))
		return false
	}
	showSuccess(t('openregister', 'Object unlocked successfully'))
	return true
}

export default rowHandlers({
	lockObject,
	unlockObject,
})
