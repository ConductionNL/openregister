/**
 * The conversions between a property's code-list, role and help-text
 * annotations and the property form.
 *
 * @spec openspec/specs/skos-concept-registers/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import {
	codedConfigOf,
	conceptsAnnotation,
	conceptTreeParams,
	fetchConceptTree,
	helpAnnotation,
	helpTextsOf,
} from './codeListForm.js'

const FULL_FORM = {
	scheme: ' https://example.org/scheme ',
	store: 'notation',
	branch: ' https://example.org/branch ',
	maxDepth: '2',
	leafOnly: true,
	allowDeprecated: true,
	contextProperty: ' context ',
	scoreProperty: ' score ',
}

describe('codeListForm reading a stored declaration', () => {
	it('gives empty fields without a declaration', () => {
		expect(codedConfigOf(undefined)).toEqual({
			scheme: '',
			store: 'uri',
			branch: '',
			maxDepth: '',
			leafOnly: false,
			allowDeprecated: false,
			contextProperty: '',
			scoreProperty: '',
		})
	})

	it('reads every field of a full declaration', () => {
		expect(
			codedConfigOf({
				scheme: 's',
				store: 'notation',
				branch: 'b',
				maxDepth: 0,
				leafOnly: true,
				allowDeprecated: 'yes',
				contextProperty: 'c',
				score: { property: 'p' },
			}),
		).toEqual({
			scheme: 's',
			store: 'notation',
			branch: 'b',
			maxDepth: '0',
			leafOnly: true,
			allowDeprecated: false,
			contextProperty: 'c',
			scoreProperty: 'p',
		})
	})

	it('reads a single help string as the Dutch text', () => {
		expect(helpTextsOf('Uitleg')).toEqual({ nl: 'Uitleg', en: '' })
		expect(helpTextsOf({ en: 'Help' })).toEqual({ nl: '', en: 'Help' })
		expect(helpTextsOf(undefined)).toEqual({ nl: '', en: '' })
	})
})

describe('codeListForm writing the annotations', () => {
	it('writes no declaration without a scheme', () => {
		expect(conceptsAnnotation({ scheme: '  ', store: 'uri' })).toBeUndefined()
	})

	it('writes the trimmed fields that are set, in a stable order', () => {
		const declaration = conceptsAnnotation(FULL_FORM)
		expect(declaration).toEqual({
			scheme: 'https://example.org/scheme',
			store: 'notation',
			branch: 'https://example.org/branch',
			maxDepth: 2,
			leafOnly: true,
			allowDeprecated: true,
			contextProperty: 'context',
			score: { property: 'score' },
		})
		expect(Object.keys(declaration)[0]).toBe('scheme')
	})

	it('leaves out a depth that is not a number', () => {
		expect(
			conceptsAnnotation({ scheme: 's', store: 'uri', maxDepth: 'deep' }),
		).toEqual({
			scheme: 's',
			store: 'uri',
		})
	})

	it('writes the help texts that carry something, or nothing', () => {
		expect(helpAnnotation(' Uitleg ', '  ')).toEqual({ nl: 'Uitleg' })
		expect(helpAnnotation('', undefined)).toBeUndefined()
	})
})

describe('codeListForm concept tree', () => {
	afterEach(() => {
		delete globalThis.fetch
	})

	it('asks for the tree with the declaration as written', () => {
		expect(
			Object.fromEntries(
				conceptTreeParams(FULL_FORM, 'https://example.org/scheme'),
			),
		).toEqual({
			scheme: 'https://example.org/scheme',
			tree: '1',
			branch: 'https://example.org/branch',
			store: 'notation',
			maxDepth: '2',
			leafOnly: 'true',
			allowDeprecated: 'true',
		})
		expect(Object.fromEntries(conceptTreeParams({}, 's'))).toEqual({
			scheme: 's',
			tree: '1',
		})
	})

	it('answers the tree the endpoint gives', async () => {
		globalThis.fetch = jest.fn(async () => ({
			ok: true,
			json: async () => ({ tree: [{ id: 1 }] }),
		}))
		await expect(
			fetchConceptTree(new URLSearchParams({ scheme: 's' })),
		).resolves.toEqual({
			tree: [{ id: 1 }],
			error: '',
		})
		expect(globalThis.fetch.mock.calls[0][0]).toContain(
			'vocabulary/options?scheme=s',
		)
	})

	it('says why a scheme could not be read', async () => {
		globalThis.fetch = jest.fn(async () => ({ ok: false }))
		const refused = await fetchConceptTree(new URLSearchParams())
		expect(refused.tree).toEqual([])
		expect(refused.error).toContain('could not be read')

		globalThis.fetch = jest.fn(async () => {
			throw new Error('offline')
		})
		await expect(fetchConceptTree(new URLSearchParams())).resolves.toEqual({
			tree: [],
			error: 'Error: offline',
		})
	})
})
