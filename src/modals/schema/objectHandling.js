/**
 * The object-handling select of the schema property editor: how an object
 * property stores its value. The labels are translated where they are built,
 * so the l10n scanner sees every literal.
 */
import { translate as t } from '@nextcloud/l10n'

/**
 * One handling option.
 *
 * @param {string} value The stored handling.
 * @param {string} label The translated label.
 * @param {string} description The translated description.
 * @return {{value: string, label: string, description: string}}
 */
function option(value, label, description) {
	return { value, label, description }
}

/**
 * The option that stores a separate object shown inside its parent.
 *
 * @return {object}
 */
function nestedSchemaOption() {
	return option(
		'nested-schema',
		t('openregister', 'Nested schema'),
		t(
			'openregister',
			'Store as a separate object, shown inside the parent in responses',
		),
	)
}

/**
 * The options that keep the object with its parent.
 *
 * @return {Array<object>}
 */
function nestedOptions() {
	return [
		option(
			'nested-object',
			t('openregister', 'Nested object'),
			t('openregister', 'Store the data inside the parent object'),
		),
		nestedSchemaOption(),
	]
}

/**
 * The options that link the object from its parent.
 *
 * @return {Array<object>}
 */
function linkedOptions() {
	return [
		option(
			'related-schema',
			t('openregister', 'Related schema'),
			t('openregister', 'Store as a separate object, linked by its ID'),
		),
		option(
			'uri',
			t('openregister', 'URI reference'),
			t('openregister', 'Link to an external object by its URI'),
		),
	]
}

/**
 * An option's label: its label, else its value, else ''.
 *
 * @param {{label?: string, value?: string}} choice The option.
 * @return {string}
 */
function optionLabel(choice) {
	return choice.label || choice.value || ''
}

/**
 * The object-handling select.
 *
 * @return {object}
 */
export function objectHandlingSelect() {
	return {
		inputLabel: 'Object Handling',
		multiple: false,
		options: [...nestedOptions(), ...linkedOptions()],
		reduce: (choice) => choice.value,
		label: 'label',
		getOptionLabel: optionLabel,
	}
}
