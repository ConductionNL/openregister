/**
 * The form values of the source edit modal.
 *
 * @spec exclude UI plumbing of the source edit modal.
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

const CONNECTION_FIELDS = ['host', 'port', 'dbname', 'user', 'credential', 'path']

/**
 * The connection form values held in a stored auth config.
 *
 * @param {object} authConfig The stored auth config
 * @return {object} The connection form values
 */
export function connectionOf(authConfig) {
	const fields = CONNECTION_FIELDS.map((key) => [key, authConfig[key] || ''])
	return {
		...Object.fromEntries(fields),
		writable: authConfig.writable === true,
		tables: Array.isArray(authConfig.tables) ? [...authConfig.tables] : [],
	}
}

/**
 * The auth config of a database source. It holds only non-secret connection
 * parts: the password stays behind the credential store.
 *
 * @param {object} connection The connection form values
 * @param {string} driver The database driver id
 * @return {object} The auth config
 */
export function authConfigOf(connection, driver) {
	const fields = CONNECTION_FIELDS.map((key) => [key, connection[key]])
	return {
		driver,
		...Object.fromEntries(fields),
		writable: connection.writable === true,
		tables: Array.isArray(connection.tables) ? [...connection.tables] : [],
	}
}

/**
 * The option with an id.
 *
 * @param {object} select The select state, with its options
 * @param {string} id The option id
 * @return {object|undefined} The option
 */
export function optionOf(select, id) {
	return select.options.find((option) => option.id === id)
}

/**
 * The select option of a registered source type.
 *
 * @param {{type: string, displayName: string}} entry The registered type
 * @return {{label: string, id: string}} The option, labelled by its display name
 */
function typeOption(entry) {
	return { label: entry.displayName || entry.type, id: entry.type }
}

/**
 * The options of the registered types a type list does not hold yet, once
 * each, in registration order. Entries without a type are skipped.
 *
 * @param {Array<{type: string, displayName: string}>} types The registered types
 * @param {Array<string>} knownIds The ids the list holds already
 * @return {Array<{label: string, id: string}>} The options to append
 */
export function newTypeOptions(types, knownIds) {
	const known = new Set(knownIds)
	const added = []
	for (const entry of types) {
		if (!entry?.type || known.has(entry.type)) continue
		added.push(typeOption(entry))
		known.add(entry.type)
	}
	return added
}

/**
 * The source fields of a closed modal.
 *
 * @spec exclude Form state of the source modal.
 * @return {object} The empty source
 */
function emptySourceItem() {
	return {
		id: '',
		title: '',
		description: '',
		databaseUrl: '',
		schedule: '',
		runAs: '',
	}
}

/**
 * The form state of a closed modal.
 *
 * @return {object} The state
 */
export function closedForm() {
	return {
		success: null,
		loading: false,
		actionLoading: false,
		actionMessage: '',
		error: false,
		hasUpdated: false,
		sourceItem: emptySourceItem(),
		connection: connectionOf({}),
	}
}
