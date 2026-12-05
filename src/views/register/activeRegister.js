import { findRegisterByIdentifier } from '../../services/matchRegister.js'
import { dashboardStore, registerStore } from '../../store/store.js'

/**
 * The active register in the dashboard store: the register store's item,
 * falling back to the route's `:id` on a deep link or page refresh.
 *
 * @param {object} route The current route; read only without a register item
 * @return {object|undefined} The register record, if the dashboard holds it
 */
export function findActiveRegister(route) {
	const registerId = registerStore.getRegisterItem?.id || route.params.id
	if (!registerId) {
		return undefined
	}
	// By id, uuid or slug, as RegisterMapper::find() resolves it: a link from
	// another app can only name the slug.
	return findRegisterByIdentifier(dashboardStore.registers, registerId)
}

/**
 * Whether a register identifier is the numeric database id, as opposed to a
 * slug or uuid that a cross-app link may carry. Reads keyed on the register
 * id (stats, charts) can go out with a numeric seed before the register
 * itself has been read.
 *
 * @spec openspec/specs/built-in-dashboards/spec.md
 * @param {string|number|null|undefined} identifier The id, uuid or slug
 * @return {boolean} True for a positive integer id
 */
export function isNumericId(identifier) {
	return /^[1-9]\d*$/.test(String(identifier ?? ''))
}
