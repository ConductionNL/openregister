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
	{ type: 'IBAN', label: 'IBANs', translate: true, forms: [PLACEHOLDER, 'first', 'last'] },
	{ type: 'SSN', label: 'BSN', translate: false, forms: [PLACEHOLDER, 'first', 'last'] },
	{ type: 'PHONE', label: 'Phone numbers', translate: true, forms: [PLACEHOLDER, 'first', 'last'] },
	{ type: 'EMAIL', label: 'Email addresses', translate: true, forms: [PLACEHOLDER, 'email-local'] },
	{ type: 'DATE', label: 'Dates', translate: true, forms: [PLACEHOLDER, 'generalise'] },
	{ type: 'ADDRESS', label: 'Addresses', translate: true, forms: [PLACEHOLDER, 'generalise'] },
]

/** The count a counted form starts with when it is chosen. */
export const DEFAULT_KEEP = 4

/**
 * The rows the screen edits, one per offered type, from the stored map.
 * A stored form the type does not offer is shown as the placeholder.
 *
 * @param {object|null} stored The stored `anonymisation.maskForms`
 * @return {Array<{type: string, form: string, n: number}>} The rows
 */
export function rowsFromMaskForms(stored) {
	const map = stored && typeof stored === 'object' ? stored : {}
	return MASK_FORM_TYPES.map(({ type, forms }) => {
		const entry = map[type]
		const form = entry && forms.includes(entry.form) ? entry.form : PLACEHOLDER
		const n = COUNTED_FORMS.includes(form) && Number.isInteger(entry.n) && entry.n >= 1 ? entry.n : DEFAULT_KEEP
		return { type, form, n }
	})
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
	const offered = MASK_FORM_TYPES.map(({ type }) => type)
	const result = {}
	if (stored && typeof stored === 'object') {
		for (const [type, entry] of Object.entries(stored)) {
			if (!offered.includes(type)) {
				result[type] = entry
			}
		}
	}
	for (const { type, form, n } of rows) {
		if (form === PLACEHOLDER) {
			continue
		}
		if (COUNTED_FORMS.includes(form)) {
			const keep = Number.parseInt(n, 10)
			result[type] = { form, n: Number.isInteger(keep) && keep >= 1 ? keep : DEFAULT_KEEP }
			continue
		}
		result[type] = { form }
	}
	return result
}
