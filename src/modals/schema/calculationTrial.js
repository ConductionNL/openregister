/**
 * The calculation trial of the schema property editor: the expression and the
 * sample object as the form holds them, parsed for the evaluate endpoint.
 * Plain functions without Vue, so jest tests them.
 */

/**
 * The route that evaluates a calculation against a sample object.
 *
 * @type {string}
 */
export const CALCULATION_EVALUATE_URL =
	'/apps/openregister/api/v1/schemas/calculation-evaluate'

/**
 * The expression and sample of a trial, or null when either is not valid JSON.
 * An empty expression reads as null and an empty sample as an empty object.
 *
 * @param {string} expressionText The expression as JSON text.
 * @param {string} sampleText The sample object as JSON text.
 * @return {{expression: object|null, sample: object}|null}
 */
export function parseCalculationTrial(expressionText, sampleText) {
	try {
		return {
			expression: JSON.parse(expressionText || 'null'),
			sample: JSON.parse(sampleText || '{}'),
		}
	} catch {
		return null
	}
}
