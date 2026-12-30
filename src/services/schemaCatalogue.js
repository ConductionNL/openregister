/*!
 * The closed catalogue vocabularies of a schema, with their labels, for the
 * schema dialog's Catalogue tab and the schemas list (change
 * modelling-type-catalogue-metadata, design D-2). The values are the ones
 * `SchemaCatalogue` accepts on save.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { translate as t } from '@nextcloud/l10n'

/**
 * The classifications, in order of restriction.
 *
 * @return {Array<{id: string, label: string}>}
 * @spec openspec/changes/archive/2026-12-05-modelling-type-catalogue-metadata/tasks.md#4.1
 */
export function classifications() {
	return [
		{ id: 'open', label: t('openregister', 'Public') },
		{ id: 'internal', label: t('openregister', 'Internal') },
		{ id: 'confidential', label: t('openregister', 'Confidential') },
		{
			id: 'strictly-confidential',
			label: t('openregister', 'Strictly confidential'),
		},
	]
}

/**
 * The update frequencies.
 *
 * @return {Array<{id: string, label: string}>}
 * @spec openspec/changes/archive/2026-12-05-modelling-type-catalogue-metadata/tasks.md#4.1
 */
export function updateFrequencies() {
	return [
		{ id: 'realtime', label: t('openregister', 'Real time') },
		{ id: 'daily', label: t('openregister', 'Daily') },
		{ id: 'weekly', label: t('openregister', 'Weekly') },
		{ id: 'monthly', label: t('openregister', 'Monthly') },
		{ id: 'yearly', label: t('openregister', 'Yearly') },
		{ id: 'irregular', label: t('openregister', 'Irregular') },
	]
}

/**
 * Both vocabularies, in the shape CnSchemaFormDialog's `catalogueVocabulary` takes.
 *
 * @return {{classifications: Array<object>, updateFrequencies: Array<object>}}
 * @spec openspec/changes/archive/2026-12-05-modelling-type-catalogue-metadata/tasks.md#4.1
 */
export function catalogueVocabulary() {
	return {
		classifications: classifications(),
		updateFrequencies: updateFrequencies(),
	}
}

/**
 * The schemas list column for the classification: its label per value, and
 * the values the header filter offers.
 *
 * @return {object}
 * @spec openspec/changes/archive/2026-12-05-modelling-type-catalogue-metadata/tasks.md#4.2
 */
export function classificationColumn() {
	const options = classifications()
	return {
		key: 'classification',
		label: t('openregister', 'Classification'),
		sortable: true,
		enum: options.map((option) => option.id),
		enumLabels: Object.fromEntries(
			options.map((option) => [option.id, option.label]),
		),
	}
}

/**
 * The label of a stored classification, or nothing when none is set.
 *
 * @param {string|null|undefined} id The stored value
 * @return {string}
 * @spec openspec/changes/archive/2026-12-05-modelling-type-catalogue-metadata/tasks.md#4.2
 */
export function classificationLabel(id) {
	if (!id) {
		return ''
	}

	return classifications().find((option) => option.id === id)?.label ?? id
}

/**
 * A schema's catalogue description as the rows of its Catalogue card, in the
 * board's order: owner, contact person, source system, update frequency and
 * confidentiality. An unset row has an empty value.
 *
 * @param {object|null} schema The schema
 * @return {Array<{key: string, label: string, value: string}>}
 * @spec openspec/changes/archive/2026-12-05-modelling-type-catalogue-metadata/tasks.md#4.2
 */
export function catalogueRows(schema) {
	const catalogue = schema?.catalogue || {}
	const contact = contactValue(catalogue)
	const source = joinParts(catalogue.sourceSystem) || importedFrom(schema)
	const frequency = frequencyValue(catalogue)
	const classification = classificationLabel(schema?.classification)
	return [
		['owner', t('openregister', 'Owner'), ownerValue(catalogue)],
		['contact', t('openregister', 'Contact person'), contact],
		['sourceSystem', t('openregister', 'Source system'), source],
		['updateFrequency', t('openregister', 'Update frequency'), frequency],
		['classification', t('openregister', 'Confidentiality'), classification],
	].map(([key, label, value]) => ({ key, label, value }))
}

/**
 * Where an imported schema came from, for an empty source system: the host of its upstream URL, else its provider id.
 *
 * @param {object|null} schema The schema
 * @return {string} The origin, or '' for a schema that was not imported
 * @spec exclude helper of catalogueRows
 */
function importedFrom(schema) {
	const imported = schema?.configuration?.importSource
	if (!imported) {
		return ''
	}
	try {
		return new URL(imported.upstream?.url).host
	} catch {
		return typeof imported.provider === 'string' ? imported.provider : ''
	}
}

/**
 * Join the non-empty string parts with a comma.
 *
 * @param {...unknown} parts The parts
 * @return {string} The joined text
 * @spec exclude helper of catalogueRows
 */
function joinParts(...parts) {
	return parts
		.filter((part) => typeof part === 'string' && part.trim() !== '')
		.join(', ')
}

/**
 * The owner row's value.
 *
 * @param {object} catalogue The catalogue description
 * @return {string} The value
 * @spec exclude helper of catalogueRows
 */
function ownerValue(catalogue) {
	return joinParts(
		catalogue.maintainer?.organisation,
		catalogue.maintainer?.department,
	)
}

/**
 * The contact person row's value.
 *
 * @param {object} catalogue The catalogue description
 * @return {string} The value
 * @spec exclude helper of catalogueRows
 */
function contactValue(catalogue) {
	return joinParts(catalogue.contact?.name, catalogue.contact?.email)
}

/**
 * The update frequency row's value.
 *
 * @param {object} catalogue The catalogue description
 * @return {string} The value
 * @spec exclude helper of catalogueRows
 */
function frequencyValue(catalogue) {
	const frequency = updateFrequencies().find(
		(option) => option.id === catalogue.updateFrequency,
	)
	return frequency?.label ?? joinParts(catalogue.updateFrequency)
}
