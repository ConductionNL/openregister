/**
 * The handoff actions an object page offers, read from the availability
 * endpoint (semantic-object-handoff-engine, REST surface).
 *
 * A handoff the server reports `available` is offered with its provider's
 * name. One that is `unavailable` is offered only in queue mode, explained:
 * it waits until an app that can receive it is installed. In hide mode
 * (the default) an unavailable handoff is not offered at all. A parked
 * (`queued`) handoff shows as a disabled entry saying it waits.
 *
 * @spec openspec/changes/semantic-object-handoff-engine/specs/semantic-object-handoff/spec.md
 */

/**
 * The availability / execute URL path of one object.
 *
 * @param {{register: string|number, schema: string|number, id: string|number}} ctx The object's register, schema and id
 * @param {string} [handoffId] A handoff id, for the execute URL
 * @return {string} The path below /apps/openregister
 */
export function handoffsPath(ctx, handoffId = '') {
	const base = `/apps/openregister/api/objects/${encodeURIComponent(ctx.register)}/${encodeURIComponent(ctx.schema)}/${encodeURIComponent(ctx.id)}/handoffs`
	return handoffId === '' ? base : `${base}/${encodeURIComponent(handoffId)}`
}

/**
 * The short name of a semantic kind URI: its fragment or last path part.
 *
 * @param {string} uri The kind URI, e.g. https://schema.org/Case or ns#Case
 * @return {string} The name, e.g. Case
 */
export function kindName(uri) {
	const text = String(uri || '')
	const cut = Math.max(text.lastIndexOf('#'), text.lastIndexOf('/'))
	return cut >= 0 ? text.slice(cut + 1) : text
}

/**
 * The entries to show in the actions menu, in the server's order.
 *
 * @param {Array<object>} items The `handoffs` list of the availability answer
 * @return {Array<{id: string, state: string, kind: string, provider: string, disabled: boolean}>} The offered entries
 */
export function offeredHandoffs(items) {
	if (!Array.isArray(items)) {
		return []
	}
	return items
		.filter((item) => item && typeof item.id === 'string' && item.id !== '')
		.filter((item) => item.state === 'available'
			|| item.state === 'queued'
			|| (item.state === 'unavailable' && item.whenUnavailable === 'queue'))
		.map((item) => ({
			id: item.id,
			state: item.state,
			kind: kindName(item.targetSemanticType),
			provider: item.provider?.title || item.provider?.schema || '',
			disabled: item.state === 'queued',
		}))
}
