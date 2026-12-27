/**
 * Follow and read state of the record the detail page shows
 * (record-star-follow-and-unread-on-screen): the props of its
 * CnFollowToggle and the read-state requests the page sends.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 * @spec openspec/changes/archive/2026-12-05-record-star-follow-and-unread-on-screen/tasks.md
 */

/**
 * The register, schema and id a record is addressed by, or null when one is missing.
 *
 * @param {object|null} item The record as the store holds it
 * @return {{register: string, schema: string, id: string}|null} The address
 * @spec openspec/changes/archive/2026-12-05-record-star-follow-and-unread-on-screen/tasks.md
 */
export function recordAddress(item) {
	if (!item) {
		return null
	}

	const { register, schema, id } = addressParts(item)
	if (!isReference(register) || !isReference(schema) || !id) {
		return null
	}

	return { register: String(register), schema: String(schema), id: String(id) }
}

/**
 * The raw register, schema and id of a record: from `@self` first, then from
 * the record itself, the id falling back to its uuid.
 *
 * @param {object} item The record as the store holds it
 * @return {{register: unknown, schema: unknown, id: unknown}} The parts, unchecked
 */
function addressParts(item) {
	const self = item['@self'] || {}
	return {
		register: firstPresent(self.register, item.register),
		schema: firstPresent(self.schema, item.schema),
		id: firstPresent(self.id, item.id, item.uuid),
	}
}

/**
 * The first value that is neither undefined nor null, as `??` picks it.
 *
 * @param {...unknown} values The candidates, in order of preference
 * @return {unknown} The value, or undefined when none is present
 */
function firstPresent(...values) {
	return values.find((value) => value !== undefined && value !== null)
}

/**
 * Whether a register or schema value is a plain reference: present, and not
 * the expanded object a record read with `_extend` carries.
 *
 * @param {unknown} value The value
 * @return {boolean} Whether it addresses the record
 */
function isReference(value) {
	return !!value && typeof value !== 'object'
}

/**
 * Whether the user may manage the record's followers: only an explicit
 * `manage === true` in the record's `@self.can`, else in the page context's.
 *
 * @param {object} self The record's `@self` block.
 * @param {{can?: object|null}} context What the page learned beside the record.
 * @return {boolean} True when managing is allowed.
 */
function managesFollowers(self, context) {
	return (self.can ?? context.can ?? null)?.manage === true
}

/**
 * The CnFollowToggle props for a record, from its `@self` (D-1), or null
 * when the record has no address.
 *
 * `watcherCount` stays null when the server sent none, which hides the
 * count and the followers popover; `canManage` is true only for an explicit
 * `@self.can.manage === true` (D-6), so a missing answer hides the picker.
 * A record read without `@self.can` (a list row) takes `can` from the
 * context the page fetched for it. `notifies` is false only when the
 * record's schema is known to send watchers nothing (D-4); an unknown schema
 * keeps the toggle's default.
 *
 * @param {object|null} item The record as the store holds it
 * @param {{notifies?: boolean|null, can?: object|null}} context What the page learned beside the record
 * @return {object|null} The props
 * @spec openspec/changes/archive/2026-12-05-record-star-follow-and-unread-on-screen/tasks.md
 */
export function followProps(item, context = {}) {
	const address = recordAddress(item)
	if (address === null) {
		return null
	}

	const self = item['@self'] || {}
	return {
		register: address.register,
		schema: address.schema,
		objectId: address.id,
		...watchState(self),
		canManage: managesFollowers(self, context),
		notifies: context.notifies !== false,
	}
}

/**
 * The follow state a record's `@self` carries: whether the reader follows
 * it, their notify choice and the follower count, each null when not sent.
 *
 * @param {object} self The record's `@self`
 * @return {{watching: boolean, notify: boolean|null, watcherCount: number|null}} The state
 */
function watchState(self) {
	return {
		watching: self.watching === true,
		notify: typeof self.watchNotify === 'boolean' ? self.watchNotify : null,
		watcherCount:
			typeof self.watcherCount === 'number' ? self.watcherCount : null,
	}
}

/**
 * Whether a schema's notification rules send anything to the record's
 * followers (design D-4): true when one rule lists the `{"watchers": true}`
 * recipient, false when none does, null when the schema is not known.
 *
 * @param {object|null} schema The schema as the API returns it
 * @return {boolean|null} Whether following notifies
 * @spec openspec/changes/archive/2026-12-05-record-star-follow-and-unread-on-screen/specs/object-interactions/spec.md
 */
export function schemaNotifiesWatchers(schema) {
	if (!isObject(schema)) {
		return null
	}

	const rules = schema.configuration?.['x-openregister-notifications']
	return isObject(rules) && Object.values(rules).some(ruleNotifiesWatchers)
}

/**
 * Whether a value is a non-null object.
 *
 * @param {unknown} value The value to test
 * @return {boolean} Whether it is an object
 * @spec openspec/changes/archive/2026-12-05-record-star-follow-and-unread-on-screen/specs/object-interactions/spec.md
 */
function isObject(value) {
	return Boolean(value) && typeof value === 'object'
}

/**
 * Whether one notification rule lists the `{"watchers": true}` recipient.
 *
 * @param {object|null} rule One rule of `x-openregister-notifications`
 * @return {boolean} Whether the rule notifies the record's followers
 * @spec openspec/changes/archive/2026-12-05-record-star-follow-and-unread-on-screen/specs/object-interactions/spec.md
 */
function ruleNotifiesWatchers(rule) {
	return (
		Array.isArray(rule?.recipients)
		&& rule.recipients.some((recipient) => recipient?.watchers === true)
	)
}

/**
 * Whether a schema is the one a record's `@self.schema` names, by id, uuid or slug.
 *
 * @param {object|null} schema The schema
 * @param {string} reference The record's schema reference
 * @return {boolean} Whether they match
 * @spec openspec/changes/archive/2026-12-05-record-star-follow-and-unread-on-screen/tasks.md
 */
export function schemaMatches(schema, reference) {
	if (!schema || reference === undefined || reference === null) {
		return false
	}

	return [schema.id, schema.uuid, schema.slug]
		.filter((value) => value !== undefined && value !== null)
		.some((value) => String(value) === String(reference))
}

/**
 * Fetch a record's `@self.can` for a record the page got without it, such
 * as a list row (D-6). Null when the read fails or carries none: the
 * picker then stays hidden, as for an answer of false.
 *
 * @param {{register: string, schema: string, id: string}} address The record's address
 * @param {Function} fetchFn The fetch to read it with
 * @return {Promise<object|null>} The `can` object
 * @spec openspec/changes/archive/2026-12-05-record-star-follow-and-unread-on-screen/tasks.md
 */
export async function fetchRecordCan(address, fetchFn = globalThis.fetch) {
	try {
		const response = await fetchFn(`${objectUrl(address)}?_extend=@self.can`, {
			headers: apiHeaders(),
		})
		if (response.ok !== true) {
			return null
		}

		return canOf(await response.json())
	} catch {
		return null
	}
}

/**
 * The `@self.can` object of a record read, or null when it carries none.
 *
 * @param {object|null} body The record as the API returned it
 * @return {object|null} The `can` object
 */
function canOf(body) {
	const can = body?.['@self']?.can
	return can && typeof can === 'object' ? can : null
}

/**
 * The API URL of a record, its address parts encoded.
 *
 * @param {{register: string, schema: string, id: string}} address The record's address
 * @return {string} The URL
 */
function objectUrl(address) {
	const parts = [address.register, address.schema, address.id].map(
		encodeURIComponent,
	)
	return `/index.php/apps/openregister/api/v1/objects/${parts.join('/')}`
}

/**
 * The headers of a JSON request to the OpenRegister API as the signed-in user.
 *
 * @return {object} The headers
 */
function apiHeaders() {
	return {
		Accept: 'application/json',
		'OCS-APIRequest': 'true',
		requesttoken: globalThis.OC?.requestToken,
	}
}

/**
 * The read-state URL of a record.
 *
 * @param {{register: string, schema: string, id: string}} address The record's address
 * @return {string} The URL
 * @spec openspec/changes/archive/2026-12-05-record-star-follow-and-unread-on-screen/tasks.md
 */
export function readStateUrl(address) {
	return `${objectUrl(address)}/read-state`
}

/**
 * Mark a record read (`PUT`) or unread (`DELETE`).
 *
 * A failure is reported as false rather than thrown: the read state is a
 * courtesy beside the record, and losing it must not break the page.
 *
 * @param {{address: {register: string, schema: string, id: string}, method: 'PUT'|'DELETE'}} change The record's address, and PUT to mark it read or DELETE unread
 * @param {Function} fetchFn The fetch to send it with
 * @return {Promise<boolean>} Whether the server accepted it
 * @spec openspec/changes/archive/2026-12-05-record-star-follow-and-unread-on-screen/tasks.md
 */
export async function sendReadState(
	{ address, method },
	fetchFn = globalThis.fetch,
) {
	try {
		const response = await fetchFn(readStateUrl(address), {
			method,
			headers: apiHeaders(),
		})
		// Read the (small) body: until it is read the browser keeps the
		// request open, so a page-load measurement never sees it finish.
		await response.text?.().catch(() => '')
		return response.ok === true
	} catch {
		return false
	}
}

/**
 * The record page's tabs that carry an unread badge, with the
 * `@self.unreadCounts` keys each one adds up.
 */
const TAB_UNREAD_KEYS = {
	files: ['files'],
	syncs: ['syncs'],
	emails: ['emails', 'messages'],
	events: ['events'],
	contacts: ['contacts'],
	deck: ['deck'],
}

/**
 * The unread badge of every tab that has one, from the record's
 * `@self.unreadCounts` (design D-1, D-3). A tab whose keys hold no positive
 * whole count is left out, so it shows no badge; anything the server sends
 * that is not a count is ignored.
 *
 * @param {object|null} item The record as the store holds it
 * @return {{[key: string]: number}} Tab key to unread count
 * @spec openspec/changes/archive/2026-12-05-record-star-follow-and-unread-on-screen/specs/object-read-state/spec.md#requirement-opening-a-records-page-marks-it-read-and-badges-its-tabs-req-ors-005
 */
export function unreadBadges(item) {
	const counts = item?.['@self']?.unreadCounts
	if (!isPlainObject(counts)) {
		return {}
	}

	const badges = {}
	for (const [tab, keys] of Object.entries(TAB_UNREAD_KEYS)) {
		const total = unreadTotal(counts, keys)
		if (total > 0) {
			badges[tab] = total
		}
	}

	return badges
}

/**
 * Whether a value is a plain object: not null, not an array.
 *
 * @param {unknown} value The value
 * @return {boolean} Whether it is one
 */
function isPlainObject(value) {
	return !!value && typeof value === 'object' && !Array.isArray(value)
}

/**
 * The sum of the positive whole counts under some `@self.unreadCounts` keys;
 * anything else under them counts as nothing.
 *
 * @param {object} counts The record's unread counts
 * @param {string[]} keys The keys to add up
 * @return {number} The total
 */
function unreadTotal(counts, keys) {
	return keys
		.map((key) => counts[key])
		.filter((count) => Number.isInteger(count) && count > 0)
		.reduce((sum, count) => sum + count, 0)
}
