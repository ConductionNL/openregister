/*!
 * The code-list annotations of a schema property, read into the form and
 * written back: a block is written only when it carries something.
 *
 * @spec openspec/specs/skos-concept-registers/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import {
	codedConfigFrom,
	conceptsAnnotation,
	conceptTreeParams,
	helpAnnotation,
	helpTextsFrom,
} from './codeListAnnotations.js'

describe('codeListAnnotations', () => {
	it('reads a stored concepts block into the form', () => {
		expect(
			codedConfigFrom({
				scheme: 'https://example.org/scheme',
				store: 'notation',
				branch: 'b1',
				maxDepth: 0,
				leafOnly: true,
				allowDeprecated: true,
				contextProperty: 'ctx',
				score: { property: 'score' },
			}),
		).toEqual({
			scheme: 'https://example.org/scheme',
			store: 'notation',
			branch: 'b1',
			maxDepth: '0',
			leafOnly: true,
			allowDeprecated: true,
			contextProperty: 'ctx',
			scoreProperty: 'score',
		})
	})

	it('gives an empty form for a property without a concepts block', () => {
		expect(codedConfigFrom(undefined)).toEqual({
			scheme: '',
			store: 'uri',
			branch: '',
			maxDepth: '',
			leafOnly: false,
			allowDeprecated: false,
			contextProperty: '',
			scoreProperty: '',
		})
		expect(codedConfigFrom({ store: 'other', leafOnly: 'yes' })).toMatchObject({
			store: 'uri',
			leafOnly: false,
		})
	})

	it('reads help as a Dutch string or per language', () => {
		expect(helpTextsFrom('Alleen NL')).toEqual({ nl: 'Alleen NL', en: '' })
		expect(helpTextsFrom({ en: 'Help' })).toEqual({ nl: '', en: 'Help' })
		expect(helpTextsFrom(undefined)).toEqual({ nl: '', en: '' })
	})

	it('writes the concepts block with only the keys that carry something', () => {
		expect(
			conceptsAnnotation({
				scheme: ' https://example.org/scheme ',
				store: 'uri',
				branch: ' b1 ',
				maxDepth: '3',
				leafOnly: true,
				allowDeprecated: false,
				contextProperty: ' ctx ',
				scoreProperty: ' score ',
			}),
		).toEqual({
			scheme: 'https://example.org/scheme',
			store: 'uri',
			branch: 'b1',
			maxDepth: 3,
			leafOnly: true,
			contextProperty: 'ctx',
			score: { property: 'score' },
		})
	})

	it('keeps the written key order and drops a depth that is not a number', () => {
		const written = conceptsAnnotation({
			scheme: 's',
			store: 'notation',
			branch: '',
			maxDepth: 'deep',
			leafOnly: false,
			allowDeprecated: true,
			contextProperty: '',
			scoreProperty: '',
		})
		expect(written).toEqual({
			scheme: 's',
			store: 'notation',
			allowDeprecated: true,
		})
		expect(Object.keys(written)).toEqual(['scheme', 'store', 'allowDeprecated'])
	})

	it('writes no concepts block without a scheme', () => {
		expect(
			conceptsAnnotation({ scheme: '   ', store: 'uri', branch: 'b' }),
		).toBeUndefined()
	})

	it('writes help only for the languages that carry text', () => {
		expect(helpAnnotation(' Hulp ', '')).toEqual({ nl: 'Hulp' })
		expect(helpAnnotation('', ' Help ')).toEqual({ en: 'Help' })
		expect(helpAnnotation('  ', undefined)).toBeUndefined()
	})

	it('builds the tree query with only the options that are set', () => {
		expect(
			conceptTreeParams({
				scheme: ' https://example.org/scheme ',
				store: 'notation',
				branch: ' b1 ',
				maxDepth: 0,
				leafOnly: true,
				allowDeprecated: false,
			}).toString(),
		).toBe(
			'scheme=https%3A%2F%2Fexample.org%2Fscheme&tree=1&branch=b1&store=notation&maxDepth=0&leafOnly=true',
		)
		expect(
			conceptTreeParams({
				scheme: 's',
				store: '',
				maxDepth: '',
				allowDeprecated: true,
			}).toString(),
		).toBe('scheme=s&tree=1&allowDeprecated=true')
	})

	it('builds no tree query without a scheme', () => {
		expect(conceptTreeParams({ scheme: ' ' })).toBeNull()
	})
})
