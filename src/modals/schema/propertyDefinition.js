/**
 * The schema property editor's form definition: the stored property laid over
 * the form defaults, and the fields a type change resets. Plain functions
 * without Vue, so jest tests them.
 */

/**
 * The numeric fields that read 0 when the stored property leaves them out.
 *
 * @type {string[]}
 */
const ZERO_DEFAULTS = [
	'order',
	'minLength',
	'maxLength',
	'minimum',
	'maximum',
	'multipleOf',
	'minItems',
	'maxItems',
]

/**
 * The number fields reset when the type becomes integer.
 *
 * @type {object}
 */
const NUMBER_RESETS = {
	minimum: 0,
	maximum: 0,
	multipleOf: 0,
	exclusiveMin: 0,
	exclusiveMax: 0,
}

/**
 * The array fields reset when the type is no longer array.
 *
 * @type {object}
 */
const ARRAY_RESETS = { minItems: 0, maxItems: 0 }

/**
 * The numeric fields of the stored property, 0 where it leaves them out.
 *
 * @param {object} stored The stored property.
 * @return {object}
 */
function zeroDefaults(stored) {
	const values = {}
	for (const key of ZERO_DEFAULTS) {
		values[key] = stored[key] ?? 0
	}
	return values
}

/**
 * An object configuration laid over its defaults, with '' for no query params.
 *
 * @param {object} defaults The form's default object configuration.
 * @param {object|undefined} stored The stored object configuration.
 * @return {object}
 */
function objectConfigurationOf(defaults, stored) {
	const own = stored || {}
	return {
		...defaults,
		...own,
		queryParams: own.queryParams ? own.queryParams : '',
	}
}

/**
 * The items configuration laid over its defaults, nested object configuration included.
 *
 * @param {object} defaults The form's default items configuration.
 * @param {object|undefined} stored The stored items configuration.
 * @return {object}
 */
function itemsOf(defaults, stored) {
	const own = stored || {}
	return {
		...defaults,
		...own,
		objectConfiguration: objectConfigurationOf(
			defaults.objectConfiguration,
			own.objectConfiguration,
		),
	}
}

/**
 * The file configuration laid over its defaults.
 *
 * @param {object} defaults The form's default file configuration.
 * @param {object|undefined} stored The stored file configuration.
 * @return {object}
 */
function fileConfigurationOf(defaults, stored) {
	return { ...defaults, ...(stored || {}) }
}

/**
 * The nested configurations of the stored property laid over the defaults.
 *
 * @param {object} defaults The form's property definition.
 * @param {object} stored The stored property.
 * @return {{objectConfiguration: object, fileConfiguration: object, items: object}}
 */
function nestedConfigurationsOf(defaults, stored) {
	return {
		objectConfiguration: objectConfigurationOf(
			defaults.objectConfiguration,
			stored.objectConfiguration,
		),
		fileConfiguration: fileConfigurationOf(
			defaults.fileConfiguration,
			stored.fileConfiguration,
		),
		items: itemsOf(defaults.items, stored.items),
	}
}

/**
 * The form's property definition with the stored property laid over it.
 *
 * @param {object} defaults The form's property definition.
 * @param {object} stored The stored property.
 * @return {object}
 */
export function mergePropertyDefinition(defaults, stored) {
	return {
		...defaults,
		...stored,
		...zeroDefaults(stored),
		oneOf: stored.oneOf ?? [],
		...nestedConfigurationsOf(defaults, stored),
	}
}

/**
 * The default value a type change sets: a boolean expects a boolean, the
 * other types expect a string.
 *
 * @param {string} newType The new type.
 * @param {string} oldType The previous type.
 * @return {object}
 */
function defaultReset(newType, oldType) {
	if (newType === 'boolean') {
		return { default: false }
	}
	return oldType === 'boolean' ? { default: '' } : {}
}

/**
 * Whether a type carries number bounds: number and integer do.
 *
 * @param {string} type The type.
 * @return {boolean}
 */
function isNumeric(type) {
	return type === 'number' || type === 'integer'
}

/**
 * The form fields a change of type resets. The number bounds are cleared
 * when the new type is neither number nor integer, and kept between those
 * two, because they still apply.
 *
 * @param {string} newType The new type.
 * @param {string} oldType The previous type.
 * @return {object} The fields and the values they reset to; empty when the type did not change.
 */
export function typeChangeResets(newType, oldType) {
	if (newType === oldType) {
		return {}
	}
	return {
		...defaultReset(newType, oldType),
		...(isNumeric(newType) ? {} : NUMBER_RESETS),
		...(newType !== 'array' ? ARRAY_RESETS : {}),
	}
}
