/**
 * Initial state of the schema property form (EditSchemaProperty).
 *
 * Each function returns a fresh object, so one form never shares nested
 * state with the next.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { translate as t } from '@nextcloud/l10n'

const PROPERTY_TYPES = [
	'string',
	'number',
	'integer',
	'object',
	'array',
	'boolean',
	'dictionary',
	'file',
	'oneOf',
	'NcFile',
	'NcMail',
	'NcContact',
	'NcNote',
	'NcTodo',
	'NcCalendarEvent',
	'NcTalk',
	'NcDeck',
]

const STRING_FORMATS = [
	'text',
	'markdown',
	'html',
	'date-time',
	'date',
	'time',
	'duration',
	'email',
	'idn-email',
	'hostname',
	'idn-hostname',
	'ipv4',
	'ipv6',
	'uri',
	'uri-reference',
	'iri',
	'iri-reference',
	'uuid',
	'uri-template',
	'json-pointer',
	'relative-json-pointer',
	'regex',
	'url',
	'color',
	'color-hex',
	'color-hex-alpha',
	'color-rgb',
	'color-rgba',
	'color-hsl',
	'color-hsla',
]

/**
 * The code list, hierarchy and lifecycle settings of a property.
 *
 * Held apart from the property definition because the annotation is only
 * written when a scheme is named: an empty x-openregister-concepts block on
 * every property would read as "bound to nothing" rather than as "not a
 * code list".
 *
 * @spec openspec/specs/entity-management-modals/spec.md
 * @return {object}
 */
export function emptyCodedConfig() {
	return {
		scheme: '',
		store: 'uri',
		branch: '',
		maxDepth: '',
		leafOnly: false,
		allowDeprecated: false,
		contextProperty: '',
		scoreProperty: '',
	}
}

/**
 * The ways a coded value can be stored.
 *
 * @spec openspec/specs/entity-management-modals/spec.md
 * @return {Array<object>}
 */
export function codedStoreOptions() {
	return [
		{ value: 'uri', label: t('openregister', 'The concept URI') },
		{ value: 'notation', label: t('openregister', 'The notation') },
	]
}

/**
 * The semantic roles a property can play.
 *
 * @spec openspec/specs/entity-management-modals/spec.md
 * @return {Array<object>}
 */
export function semanticRoleOptions() {
	return [
		{ value: '', label: t('openregister', 'Nothing in particular') },
		{ value: 'title', label: t('openregister', 'The title') },
		{ value: 'status', label: t('openregister', 'The status') },
		{ value: 'assignee', label: t('openregister', 'The assignee') },
		{ value: 'term', label: t('openregister', 'The term') },
	]
}

/**
 * The facet settings of a property.
 *
 * @spec openspec/specs/entity-management-modals/spec.md
 * @return {object}
 */
export function emptyFacetConfig() {
	return {
		aggregated: true,
		title: '',
		description: '',
		order: '',
	}
}

/**
 * The object-reference settings of a property or its items.
 *
 * @spec openspec/specs/entity-management-modals/spec.md
 * @return {object}
 */
function emptyObjectConfiguration() {
	return {
		handling: 'nested-object',
		schema: '',
		queryParams: '', // Extra query parameters for $ref
	}
}

/**
 * The property definition a new property starts from.
 *
 * @spec openspec/specs/entity-management-modals/spec.md
 * @return {object}
 */
export function emptyPropertyDefinition() {
	return {
		...emptyPropertyText(),
		...emptyPropertyDisplay(),
		...emptyPropertyLimits(),
		...emptyPropertyRelation(),
		items: emptyItemsDefinition(),
		objectConfiguration: emptyObjectConfiguration(),
		fileConfiguration: emptyFileConfiguration(),
		oneOf: [],
	}
}

/**
 * The descriptive fields of a new property.
 *
 * @spec openspec/specs/entity-management-modals/spec.md
 * @return {object}
 */
function emptyPropertyText() {
	return {
		description: '',
		title: '',
		type: 'string',
		format: '',
		pattern: '',
		default: '',
	}
}

/**
 * The behaviour and display fields of a new property.
 *
 * @spec openspec/specs/entity-management-modals/spec.md
 * @return {object}
 */
function emptyPropertyDisplay() {
	return {
		behavior: '',
		required: false,
		deprecated: false,
		translatable: false,
		visible: true,
		hideOnCollection: false,
		facetable: true,
		indexed: false,
		searchable: false,
		order: 0,
	}
}

/**
 * The item definition of a new array property.
 *
 * @spec openspec/specs/entity-management-modals/spec.md
 * @return {object}
 */
function emptyItemsDefinition() {
	return {
		cascadeDelete: false,
		$ref: '',
		type: '',
		inversedBy: '',
		register: '',
		writeBack: false,
		removeAfterWriteBack: false,
		objectConfiguration: emptyObjectConfiguration(),
	}
}

/**
 * The length, number and array limits of a new property.
 *
 * @spec openspec/specs/entity-management-modals/spec.md
 * @return {object}
 */
function emptyPropertyLimits() {
	return {
		minLength: 0,
		maxLength: 0,
		example: '',
		immutable: false,
		minimum: 0,
		maximum: 0,
		multipleOf: 0,
		exclusiveMin: false,
		exclusiveMax: false,
		minItems: 0,
		maxItems: 0,
	}
}

/**
 * The relation fields of a new property.
 *
 * @spec openspec/specs/entity-management-modals/spec.md
 * @return {object}
 */
function emptyPropertyRelation() {
	return {
		cascadeDelete: false,
		inversedBy: '',
		$ref: '',
		register: '',
		writeBack: false,
		removeAfterWriteBack: false,
	}
}

/**
 * The file configuration of a new property.
 *
 * @spec openspec/specs/entity-management-modals/spec.md
 * @return {object}
 */
function emptyFileConfiguration() {
	return {
		handling: 'ignore',
		allowedMimeTypes: [],
		location: '',
		maxSize: 0,
	}
}

/**
 * The select of a property's type.
 *
 * @spec openspec/specs/entity-management-modals/spec.md
 * @return {object}
 */
export function propertyTypeSelect() {
	return {
		inputLabel: 'Type*',
		multiple: false,
		options: [...PROPERTY_TYPES],
	}
}

/**
 * The select of an array's item type: every type except array and oneOf.
 *
 * @spec openspec/specs/entity-management-modals/spec.md
 * @return {object}
 */
export function itemsTypeSelect() {
	return {
		inputLabel: 'Sub type',
		multiple: false,
		options: PROPERTY_TYPES.filter(
			(type) => type !== 'array' && type !== 'oneOf',
		),
	}
}

/**
 * The geometry formats an object property can declare. The server validates a
 * value against them on save (GeoJsonGeometryValidator::declaredGeoType()).
 *
 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-001-a-geometry-is-validated-on-save
 */
export const GEO_FORMATS = Object.freeze([
	'geo:point',
	'geo:linestring',
	'geo:polygon',
	'geo:multipolygon',
	'geo:geometry',
])

/**
 * The label a functional administrator reads for each geometry format, so the
 * select names a shape instead of its `geo:` id.
 *
 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-001-a-geometry-is-validated-on-save
 */
const GEO_FORMAT_LABELS = Object.freeze({
	'geo:point': () => t('openregister', 'Point'),
	'geo:linestring': () => t('openregister', 'Line'),
	'geo:polygon': () => t('openregister', 'Polygon'),
	'geo:multipolygon': () => t('openregister', 'Multipolygon'),
	'geo:geometry': () => t('openregister', 'Any geometry'),
})

/**
 * The geometry formats as select options: the stored `geo:` id with its
 * translated label. A format without a label shows under its id.
 *
 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-001-a-geometry-is-validated-on-save
 * @return {Array<{id: string, label: string}>} One option per geometry format
 */
export function geoFormatOptions() {
	return GEO_FORMATS.map((id) => ({
		id,
		label: GEO_FORMAT_LABELS[id] ? GEO_FORMAT_LABELS[id]() : id,
	}))
}

/**
 * The select of a property's format: the geometry formats for an object, the
 * string formats otherwise. The geometry options carry a translated label and
 * reduce to their id, so the property still stores `geo:point` and friends.
 *
 * @spec openspec/specs/entity-management-modals/spec.md
 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-001-a-geometry-is-validated-on-save
 * @param {string} [type] The property type
 * @return {object}
 */
export function formatSelect(type = 'string') {
	if (type === 'object') {
		return {
			inputLabel: 'Format',
			multiple: false,
			options: geoFormatOptions(),
			reduce: (option) => option.id,
		}
	}

	return {
		inputLabel: 'Format',
		multiple: false,
		options: [...STRING_FORMATS],
	}
}

/**
 * Whether a property type offers a format choice.
 *
 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-001-a-geometry-is-validated-on-save
 * @param {string} type The property type
 * @return {boolean}
 */
export function hasFormatChoice(type) {
	return type === 'string' || type === 'object'
}

/**
 * The ways an object property's value can be stored: label and description per handling.
 */
const OBJECT_HANDLING_TEXTS = Object.freeze({
	'nested-object': () => [
		t('openregister', 'Nested object'),
		t('openregister', 'Store the data inside the parent object'),
	],
	'nested-schema': () => [
		t('openregister', 'Nested schema'),
		t(
			'openregister',
			'Store as a separate object, shown inside the parent in responses',
		),
	],
	'related-schema': () => [
		t('openregister', 'Related schema'),
		t('openregister', 'Store as a separate object, linked by its ID'),
	],
	uri: () => [
		t('openregister', 'URI reference'),
		t('openregister', 'Link to an external object by its URI'),
	],
})

/**
 * The object-handling choices as select options with a translated label and description.
 *
 * @spec openspec/specs/entity-management-modals/spec.md
 * @return {Array<{value: string, label: string, description: string}>} One option per handling
 */
export function objectHandlingOptions() {
	return Object.entries(OBJECT_HANDLING_TEXTS).map(([value, texts]) => {
		const [label, description] = texts()
		return { value, label, description }
	})
}

/**
 * The label of a select option: its label, else its value, else nothing.
 *
 * @param {object} option The option
 * @return {string} The label
 */
function optionLabel(option) {
	return option.label || option.value || ''
}

/**
 * The select of an object property's handling.
 *
 * @spec openspec/specs/entity-management-modals/spec.md
 * @return {object} The select configuration, under `handling`
 */
export function objectHandlingSelect() {
	return {
		handling: {
			inputLabel: 'Object Handling',
			multiple: false,
			options: objectHandlingOptions(),
			reduce: (option) => option.value,
			label: 'label',
			getOptionLabel: optionLabel,
		},
	}
}

/**
 * The MIME types a file property can allow; the upload check enforces the
 * chosen ones (fileConfiguration.allowedMimeTypes).
 *
 * @type {ReadonlyArray<string>}
 */
export const FILE_MIME_TYPES = Object.freeze([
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
 * The select of the property on the related schema that points back
 * (`inversedBy`); disabled while no schema with properties is chosen.
 *
 * @spec openspec/specs/entity-management-modals/spec.md
 * @param {object|null|undefined} schema The related schema
 * @return {object} The select configuration
 */
export function inversedBySelect(schema) {
	const base = { inputLabel: 'Select Property', multiple: false }
	if (!schema || !schema.properties) {
		return { ...base, options: [], disabled: true }
	}
	return {
		...base,
		options: propertyChoices(schema.properties),
		reduce: (option) => option.value,
		label: 'label',
		getOptionLabel: optionLabel,
		disabled: false,
	}
}

/**
 * A schema's properties as select options: the key, its title and its description.
 *
 * @param {object} properties The schema's properties, by key
 * @return {Array<{value: string, label: string, title: string}>} One option per property
 */
function propertyChoices(properties) {
	return Object.keys(properties).map((key) => ({
		value: key,
		label: properties[key].title || key,
		title: properties[key].description || properties[key].title || key,
	}))
}

/** The numeric bounds an integer property starts at 0. */
const INTEGER_RESETS = Object.freeze({
	minimum: 0,
	maximum: 0,
	multipleOf: 0,
	exclusiveMin: 0,
	exclusiveMax: 0,
})

/** The item counts a property that is not an array starts at 0. */
const ARRAY_RESETS = Object.freeze({ minItems: 0, maxItems: 0 })

/**
 * The fields a property resets when its type changes: a boolean expects a
 * boolean default and the other types a string, an integer starts its
 * numeric bounds at 0, and a type other than array starts the item counts at 0.
 *
 * @spec openspec/specs/entity-management-modals/spec.md
 * @param {string} newType The type chosen now
 * @param {string} oldType The type before
 * @return {object} The fields to set, with their reset values
 */
export function typeChangeResets(newType, oldType) {
	const resets = {}
	if (newType === 'boolean') {
		resets.default = false
	} else if (oldType === 'boolean') {
		resets.default = ''
	}
	return {
		...resets,
		...(newType === 'integer' ? INTEGER_RESETS : {}),
		...(newType === 'array' ? {} : ARRAY_RESETS),
	}
}
