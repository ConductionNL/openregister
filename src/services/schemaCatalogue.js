/**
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
 * @spec openspec/changes/modelling-type-catalogue-metadata/tasks.md#4.1
 */
export function classifications() {
	return [
		{ id: 'open', label: t('openregister', 'Public') },
		{ id: 'internal', label: t('openregister', 'Internal') },
		{ id: 'confidential', label: t('openregister', 'Confidential') },
		{ id: 'strictly-confidential', label: t('openregister', 'Strictly confidential') },
	]
}

/**
 * The update frequencies.
 *
 * @return {Array<{id: string, label: string}>}
 * @spec openspec/changes/modelling-type-catalogue-metadata/tasks.md#4.1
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
 * @spec openspec/changes/modelling-type-catalogue-metadata/tasks.md#4.1
 */
export function catalogueVocabulary() {
	return { classifications: classifications(), updateFrequencies: updateFrequencies() }
}

/**
 * The schemas list column for the classification: its label per value, and
 * the values the header filter offers.
 *
 * @return {object}
 * @spec openspec/changes/modelling-type-catalogue-metadata/tasks.md#4.2
 */
export function classificationColumn() {
	const options = classifications()
	return {
		key: 'classification',
		label: t('openregister', 'Classification'),
		sortable: true,
		enum: options.map((option) => option.id),
		enumLabels: Object.fromEntries(options.map((option) => [option.id, option.label])),
	}
}

/**
 * The label of a stored classification, or nothing when none is set.
 *
 * @param {string|null|undefined} id The stored value
 * @return {string}
 * @spec openspec/changes/modelling-type-catalogue-metadata/tasks.md#4.2
 */
export function classificationLabel(id) {
	if (!id) {
		return ''
	}

	return classifications().find((option) => option.id === id)?.label ?? id
}
