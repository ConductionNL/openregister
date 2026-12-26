/*!
 * Characterisation of the detector label and the statements payload.
 *
 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-precision-and-recall-are-measured-over-a-named-corpus-and-published-with-the-detector-version-req-adi-002
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { detectorLabel, statementsPayload } from './anonymisationDisclosure.js'

describe('detectorLabel', () => {
	it('prefers the model, with its version when known', () => {
		expect(
			detectorLabel({
				engine: 'presidio',
				model: 'spacy',
				modelVersion: '3.7',
				patternSetVersion: '1.0.0',
			}),
		).toBe('spacy 3.7')
		expect(
			detectorLabel({
				engine: 'presidio',
				model: 'spacy',
				modelVersion: 'unknown',
			}),
		).toBe('spacy')
		expect(detectorLabel({ model: 'spacy', modelVersion: '' })).toBe('spacy')
	})

	it('names a pattern set by its engine, regex when none is named', () => {
		expect(
			detectorLabel({
				engine: 'regex',
				patternSetVersion: '2.1.0',
				model: 'unknown',
			}),
		).toBe('regex 2.1.0')
		expect(detectorLabel({ patternSetVersion: '2.1.0' })).toBe('regex 2.1.0')
		expect(
			detectorLabel({
				engine: 'custom',
				patternSetVersion: '2.1.0',
				model: '',
			}),
		).toBe('custom 2.1.0')
	})

	it('falls back to the engine, with its version when known', () => {
		expect(
			detectorLabel({ engine: 'openanonymiser', engineVersion: '0.9' }),
		).toBe('openanonymiser 0.9')
		expect(
			detectorLabel({
				engine: 'openanonymiser',
				engineVersion: 'unknown',
				patternSetVersion: 'unknown',
			}),
		).toBe('openanonymiser')
		expect(detectorLabel({ engineVersion: '0.9' })).toBe('undefined 0.9')
		expect(detectorLabel({})).toBe('unknown')
		expect(detectorLabel({ model: 42, engine: 'x' })).toBe('x')
	})
})

describe('statementsPayload', () => {
	const state = {
		backends: {
			regex: {
				name: 'regex',
				statement: {
					declaredBy: 'product',
					trainingUse: 'excluded',
					retention: 'none',
				},
			},
			llm: {
				name: 'llm',
				statement: {
					declaredBy: 'admin',
					trainingUse: 'unknown',
					retention: 'P30D',
				},
			},
			hybrid: {
				name: 'hybrid',
				statement: {
					declaredBy: 'admin',
					trainingUse: 'excluded',
					retention: 'none',
				},
			},
			bare: { name: 'bare' },
			presidio: {
				name: 'presidio',
				statement: {
					declaredBy: 'admin',
					trainingUse: 'excluded',
					retention: 'none',
				},
			},
		},
	}

	it('keeps the administrator statements and replaces the stated backend', () => {
		expect(
			statementsPayload(state, {
				name: 'presidio',
				statement: { trainingUse: 'permitted', retention: ' P1Y ' },
			}),
		).toEqual({
			llm: { trainingUse: 'unknown', retention: 'P30D' },
			presidio: { trainingUse: 'permitted', retention: 'P1Y' },
		})
	})

	it('keeps the backend order of the state, the stated backend last when new', () => {
		expect(
			Object.keys(
				statementsPayload(state, {
					name: 'regex',
					statement: { trainingUse: 'excluded', retention: 'none' },
				}),
			),
		).toEqual(['llm', 'presidio', 'regex'])
	})

	it('states a single backend when there is no state', () => {
		expect(
			statementsPayload(null, {
				name: 'llm',
				statement: { trainingUse: 'excluded', retention: 'none' },
			}),
		).toEqual({
			llm: { trainingUse: 'excluded', retention: 'none' },
		})
	})
})
