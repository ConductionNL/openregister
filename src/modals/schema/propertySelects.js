/**
 * Select data of the schema property editor: the MIME types a file property
 * may allow, and the properties an inversed relation may point at. Plain data
 * and functions without Vue, so jest tests them.
 */

/**
 * The MIME types a file property may allow. The upload check enforces this
 * list (fileConfiguration.allowedMimeTypes).
 *
 * @type {string[]}
 */
export const MIME_TYPES = Object.freeze([
	'application/pdf',
	'image/jpeg',
	'image/png',
	'image/gif',
	'image/webp',
	'text/plain',
	'text/csv',
	'application/msword',
	'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
	'application/vnd.ms-excel',
	'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
	'application/vnd.oasis.opendocument.text',
	'application/vnd.oasis.opendocument.spreadsheet',
	'application/zip',
	'application/json',
	'application/xml',
])

/**
 * The select's fixed settings.
 *
 * @type {object}
 */
const PROPERTY_SELECT = { inputLabel: 'Select Property', multiple: false }

/**
 * An option's label: its label, else its value, else ''.
 *
 * @param {{label?: string, value?: string}} option The option.
 * @return {string}
 */
function optionLabel(option) {
	return option.label || option.value || ''
}

/**
 * One property of the target schema as an option.
 *
 * @param {string} key The property name.
 * @param {{title?: string, description?: string}} property The property.
 * @return {{value: string, label: string, title: string}}
 */
function propertyOption(key, property) {
	return {
		value: key,
		label: property.title || key,
		title: property.description || property.title || key,
	}
}

/**
 * The inversedBy select over the properties of the target schema; disabled
 * when there is no schema or it has no properties.
 *
 * @param {object|null|undefined} schema The target schema.
 * @return {object}
 */
export function inversedBySelect(schema) {
	if (!schema || !schema.properties) {
		return { ...PROPERTY_SELECT, options: [], disabled: true }
	}
	return {
		...PROPERTY_SELECT,
		options: Object.entries(schema.properties).map(([key, property]) =>
			propertyOption(key, property),
		),
		reduce: (option) => option.value,
		label: 'label',
		getOptionLabel: optionLabel,
		disabled: false,
	}
}
