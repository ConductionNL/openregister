/*!
 * The schema import store: provider list, browse query, preview and import
 * requests, and the server's error model kept on the thrown error.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { createPinia, setActivePinia } from 'pinia'
import {
	decisionComplete,
	parseErrorText,
	planKey,
	SchemaImportError,
	suggestedDecision,
	useSchemaImportStore,
} from './schemaImport.js'

// Escapes parameters like @nextcloud/l10n does, unless `escape: false`.
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, s, vars = {}, count, options = {}) =>
		s.replace(/{(\w+)}/g, (m, k) => {
			if (!(k in vars)) {
				return m
			}
			const value = String(vars[k])
			return options.escape === false
				? value
				: value.replace(/'/g, '&#39;').replace(/</g, '&lt;')
		}),
}))

/**
 * A fetch answer.
 *
 * @param {object} body The JSON body.
 * @param {number} status The status.
 * @return {object} The response.
 */
function answer(body, status = 200) {
	return {
		ok: status >= 200 && status < 300,
		status,
		json: () => Promise.resolve(body),
	}
}

beforeEach(() => {
	setActivePinia(createPinia())
	global.OC = { requestToken: 'token' }
	global.fetch = jest.fn()
})

describe('useSchemaImportStore', () => {
	it('loads the providers', async () => {
		fetch.mockResolvedValue(answer({ results: [{ id: 'don' }] }))
		const store = useSchemaImportStore()
		await store.loadProviders()
		expect(fetch.mock.calls[0][0]).toBe(
			'/index.php/apps/openregister/api/schema-providers',
		)
		expect(store.providers).toEqual([{ id: 'don' }])
		expect(store.providersLoading).toBe(false)
	})

	it('browses with search, path and page', async () => {
		fetch.mockResolvedValue(
			answer({ items: [{ id: 'api' }], hasMore: true, page: 2, q: 'api' }),
		)
		const store = useSchemaImportStore()
		await store.browse('don', { q: 'api', path: 'a b', page: 2 })
		expect(fetch.mock.calls[0][0]).toBe(
			'/index.php/apps/openregister/api/schema-providers/don/browse?q=api&path=a+b&page=2',
		)
		expect(store.browseResult).toMatchObject({
			items: [{ id: 'api' }],
			hasMore: true,
			page: 2,
		})
	})

	it('posts the preview and the import', async () => {
		fetch.mockResolvedValueOnce(answer({ slug: 'don-api' }))
		fetch.mockResolvedValueOnce(
			answer({ requested: 1, created: [{ id: 3 }] }, 207),
		)
		const store = useSchemaImportStore()
		await store.loadPreview('don', { reference: 'api' })
		await store.importSchema('don', { reference: 'api', slug: 'don-api' })
		expect(fetch.mock.calls[0][1]).toMatchObject({
			method: 'POST',
			body: JSON.stringify({ reference: 'api' }),
		})
		expect(fetch.mock.calls[1][0]).toContain('/schema-providers/don/import')
		expect(store.preview.slug).toBe('don-api')
		expect(store.result.requested).toBe(1)
	})

	it('posts an own file to the upload routes', async () => {
		fetch.mockResolvedValue(answer({ slug: 'boom' }))
		const store = useSchemaImportStore()
		await store.loadUploadPreview({ content: 'x' })
		await store.importUpload({ content: 'x' })
		expect(fetch.mock.calls[0][0]).toContain('/schema-import/upload/preview')
		expect(fetch.mock.calls[1][0]).toContain('/schema-import/upload/import')
	})

	it('keeps the error model on a refusal', async () => {
		fetch.mockResolvedValue(
			answer(
				{
					error: 'rdf_parse_failed',
					message: 'Bad',
					detail: { line: 42, message: 'unexpected token' },
				},
				422,
			),
		)
		const store = useSchemaImportStore()
		const error = await store.loadUploadPreview({ content: 'x' }).catch((e) => e)
		expect(error).toBeInstanceOf(SchemaImportError)
		expect(error.code).toBe('rdf_parse_failed')
		expect(error.status).toBe(422)
		expect(parseErrorText(error)).toBe('Line 42: unexpected token')
		expect(store.previewLoading).toBe(false)
	})

	it('shows the parser message as text, quotes not HTML-escaped', () => {
		const error = new SchemaImportError(
			{
				error: 'rdf_parse_failed',
				detail: { line: 3, message: "expected '.' after <x>" },
			},
			422,
		)
		expect(parseErrorText(error)).toBe("Line 3: expected '.' after <x>")
	})

	it('shows a parse error without a line as the parser message alone', () => {
		const error = new SchemaImportError(
			{
				error: 'rdf_parse_failed',
				detail: { message: 'unexpected end of input' },
			},
			422,
		)
		expect(parseErrorText(error)).toBe('unexpected end of input')
	})

	it('says the function is not available on a 404, not that the file was unreadable', () => {
		const error = new SchemaImportError({ message: 'The file could not be read.' }, 404)
		expect(parseErrorText(error)).toBe('Not available')
	})

	it('says an unresolved host could not be looked up, not that it is unsafe', () => {
		const error = new SchemaImportError(
			{
				error: 'host_unresolved',
				message: 'This address could not be looked up. Try again in a moment.',
				detail: { url: 'https://static.example.org/a.json' },
			},
			502,
		)
		expect(parseErrorText(error)).toBe(
			'This address could not be looked up. Try again in a moment.',
		)
		expect(parseErrorText(error)).not.toContain('public')
	})

	it('falls back to its own message when the body is not JSON', async () => {
		fetch.mockResolvedValue({
			ok: false,
			status: 502,
			json: () => Promise.reject(new Error('x')),
		})
		const store = useSchemaImportStore()
		const error = await store.loadProviders().catch((e) => e)
		expect(error.message).toBe('The providers could not be loaded.')
		expect(error.code).toBe('unknown')
		expect(parseErrorText(error)).toBe('The providers could not be loaded.')
	})

	it('forgets preview and result on reset', () => {
		const store = useSchemaImportStore()
		store.preview = {}
		store.result = {}
		store.reset()
		expect(store.preview).toBeNull()
		expect(store.result).toBeNull()
	})
})

describe('plan helpers', () => {
	it('starts a reference on its suggestion', () => {
		expect(suggestedDecision({ suggested: 'inline' })).toEqual({
			mode: 'inline',
		})
		expect(suggestedDecision({ suggested: 'bound', boundTo: 'org' })).toEqual({
			mode: 'bound',
			schema: 'org',
		})
		expect(suggestedDecision({ suggested: 'bound' })).toEqual({ mode: null })
		expect(suggestedDecision({})).toEqual({ mode: 'imported' })
	})

	it('accepts only complete decisions', () => {
		expect(decisionComplete(undefined)).toBe(false)
		expect(decisionComplete({ mode: 'other' })).toBe(false)
		expect(decisionComplete({ mode: 'bound' })).toBe(false)
		expect(decisionComplete({ mode: 'bound', schema: 'org' })).toBe(true)
		expect(decisionComplete({ mode: 'imported' })).toBe(true)
	})

	it('keys a reference by property, else by URL', () => {
		expect(planKey({ property: 'owner', resolvedUrl: 'u' })).toBe('owner')
		expect(planKey({ resolvedUrl: 'u' })).toBe('u')
		expect(planKey(null)).toBe('')
	})
})

describe('source update', () => {
	it('checks a schema and posts a reimport', async () => {
		fetch.mockResolvedValueOnce(answer({ classification: 'safe' }))
		fetch.mockResolvedValueOnce(answer({ schema: { id: 4 } }))
		const store = useSchemaImportStore()
		await store.checkSourceUpdate(4)
		const applied = await store.reimport(4, { apply: true })
		expect(fetch.mock.calls[0][0]).toBe(
			'/index.php/apps/openregister/api/schemas/4/source-update',
		)
		expect(fetch.mock.calls[1][0]).toBe(
			'/index.php/apps/openregister/api/schemas/4/reimport',
		)
		expect(fetch.mock.calls[1][1].body).toBe(JSON.stringify({ apply: true }))
		expect(store.updateCheck.classification).toBe('safe')
		expect(applied.schema.id).toBe(4)
	})
})
