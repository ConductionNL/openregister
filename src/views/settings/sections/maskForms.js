/**
 * The mask form per entity type of the anonymisation settings (REQ-PIS-010):
 * which types the screen offers, which forms each type may take, and the
 * conversion between the stored `anonymisation.maskForms` map and the rows the
 * screen edits.
 *
 * @spec openspec/changes/archive/2026-12-07-anonymisation-placeholder-id-scope/tasks.md#task-9.5
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

/** The default form: the value is replaced by its placeholder. */
export const PLACEHOLDER = 'placeholder'

/** The forms that keep part of the value and need a count. */
export const COUNTED_FORMS = ['first', 'last']

/**
 * The entity types the screen offers, each with the forms that make sense for
 * it. The label is a catalogue key, or a code that is not translated.
 */
export const MASK_FORM_TYPES = [
	{
		type: 'IBAN',
		label: 'IBANs',
		translate: true,
		forms: [PLACEHOLDER, 'first', 'last'],
	},
	{
		type: 'SSN',
		label: 'BSN',
		translate: false,
		forms: [PLACEHOLDER, 'first', 'last'],
	},
	{
		type: 'PHONE',
		label: 'Phone numbers',
		translate: true,
		forms: [PLACEHOLDER, 'first', 'last'],
	},
	{
		type: 'EMAIL',
		label: 'Email addresses',
		translate: true,
		forms: [PLACEHOLDER, 'email-local'],
	},
	{
		type: 'DATE',
		label: 'Dates',
		translate: true,
		forms: [PLACEHOLDER, 'generalise'],
	},
	{
		type: 'ADDRESS',
		label: 'Addresses',
		translate: true,
		forms: [PLACEHOLDER, 'generalise'],
	},
]

/** The count a counted form starts with when it is chosen. */
export const DEFAULT_KEEP = 4

/**
 * Whether a value is a non-null object, as a stored map or entry must be.
 *
 * @param {unknown} value The value
 * @return {boolean} Whether it is an object
 */
function isObject(value) {
	return Boolean(value) && typeof value === 'object'
}

/**
 * The form a row shows for a stored entry: its form when the type offers
 * it, else the placeholder.
 *
 * @param {object|undefined} entry The stored entry of the type
 * @param {Array<string>} forms The forms the type offers
 * @return {string} The form
 */
function formOf(entry, forms) {
	return entry && forms.includes(entry.form) ? entry.form : PLACEHOLDER
}

/**
 * The count a row shows: the stored one for a counted form when it is a
 * positive integer, else the default.
 *
 * @param {string} form The row's form
 * @param {object|undefined} entry The stored entry of the type
 * @return {number} The count
 */
function storedCountOf(form, entry) {
	return COUNTED_FORMS.includes(form) && Number.isInteger(entry.n) && entry.n >= 1
		? entry.n
		: DEFAULT_KEEP
}

/**
 * The count to save from what the screen holds: a positive integer, else
 * the default.
 *
 * @param {unknown} n The count the row holds
 * @return {number} The count
 */
function keepCountOf(n) {
	const keep = Number.parseInt(n, 10)
	return Number.isInteger(keep) && keep >= 1 ? keep : DEFAULT_KEEP
}

/**
 * The rows the screen edits, one per offered type, from the stored map.
 * A stored form the type does not offer is shown as the placeholder.
 *
 * @param {object|null} stored The stored `anonymisation.maskForms`
 * @return {Array<{type: string, form: string, n: number}>} The rows
 */
export function rowsFromMaskForms(stored) {
	const map = isObject(stored) ? stored : {}
	return MASK_FORM_TYPES.map(({ type, forms }) => {
		const entry = map[type]
		const form = formOf(entry, forms)
		return { type, form, n: storedCountOf(form, entry) }
	})
}

/**
 * The stored entries of types the screen does not offer, kept as they were.
 *
 * @param {object|null} stored The stored map
 * @return {object} Those entries, by type
 */
function unofferedEntries(stored) {
	const offered = MASK_FORM_TYPES.map(({ type }) => type)
	const kept = {}
	if (isObject(stored)) {
		for (const [type, entry] of Object.entries(stored)) {
			if (!offered.includes(type)) {
				kept[type] = entry
			}
		}
	}
	return kept
}

/**
 * The entry to save for a row, or null for the placeholder (the default).
 *
 * @param {{form: string, n: number}} row The row
 * @return {object|null} The entry
 */
function entryFromRow({ form, n }) {
	if (form === PLACEHOLDER) {
		return null
	}
	return COUNTED_FORMS.includes(form) ? { form, n: keepCountOf(n) } : { form }
}

/**
 * The map to save from the rows. The placeholder is the default, so a row on
 * it is left out; a stored type the screen does not offer is kept as it was.
 *
 * @param {Array<{type: string, form: string, n: number}>} rows The rows
 * @param {object|null} stored The stored map, for types the screen does not offer
 * @return {object} The `anonymisation.maskForms` to save
 */
export function maskFormsFromRows(rows, stored = null) {
	const result = unofferedEntries(stored)
	for (const row of rows) {
		const entry = entryFromRow(row)
		if (entry) {
			result[row.type] = entry
		}
	}
	return result
}
