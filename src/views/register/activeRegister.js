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
 * The active register as the shell's boot read holds it in the register store:
 * its statistics and its schemas with their object totals, read in the page's
 * first wave. A deep-linked register page shows it while its own dashboard read
 * (sizes and the per-schema counts) is on its way, instead of a spinner.
 *
 * @param {object} route The current route; read only without a register item
 * @return {object|undefined} The register, marked `provisional`, if the list holds it
 * @spec openspec/specs/built-in-dashboards/spec.md
 */
export function findBootRegister(route) {
	const registerId = registerStore.getRegisterItem?.id || route.params.id
	if (!registerId) {
		return undefined
	}
	const register = findRegisterByIdentifier(registerStore.registerList, registerId)
	return register ? { ...register, provisional: true } : undefined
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
